<?php

namespace Tests\Feature\Sealed;

use App\Http\Controllers\API\DepotventeController;
use App\Http\Controllers\API\PurchaseController;
use App\Http\Controllers\API\SealedArchiveController;
use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use App\Models\SealedFormatAuthorization;
use App\Models\Delegation;
use App\Models\Sealed;
use App\Models\User;
use App\Services\Sealed\SealedFormatPolicy;
use App\Services\Sealed\SealedUsage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdditionalSealedFormatsTest extends TestCase
{
    use DatabaseTransactions;

    private function coop(bool $enabled): Agribusiness
    {
        $coop = Agribusiness::factory()->create();
        if ($enabled) {
            SealedFormatAuthorization::create(['format' => 'order_year_country_sequence', 'agribusiness_id' => $coop->id]);
        }
        return $coop;
    }

    public function test_creation_a_l_usage_autorisee(): void
    {
        $user = User::factory()->coop($this->coop(true))->create();
        app(SealedUsage::class)->markUsed($user, '25010000001');
        $this->assertDatabaseHas('sealeds', ['code' => '25010000001', 'statut' => 'USED']);
    }

    public function test_creation_a_l_usage_interdite(): void
    {
        $user = User::factory()->coop($this->coop(false))->create();
        app(SealedUsage::class)->markUsed($user, '25010000001');
        $this->assertDatabaseMissing('sealeds', ['code' => '25010000001']);
    }

    public function test_scelle_present_refuse_au_chargement_sans_autorisation(): void
    {
        Sealed::factory()->create(['code' => '25010000001', 'statut' => 'USED']);
        $usage = app(SealedUsage::class);
        $this->assertNull($usage->findOrCreateForPurchasedCode('25010000001', $this->coop(false)));
        $this->assertNotNull($usage->findOrCreateForPurchasedCode('25010000001', $this->coop(true)));
    }

    public function test_formats_separes_dans_les_series_historiques(): void
    {
        $ancien = Sealed::factory()->create(['code' => '10232400039330']);
        $nouveau = Sealed::factory()->create(['code' => '25010000001']);
        $codes = [$ancien->code, $nouveau->code];
        $this->assertSame([$ancien->code], Sealed::withoutAdditionalFormats()->whereIn('code', $codes)->pluck('code')->all());
        $this->assertSame([$nouveau->code], Sealed::additionalFormats()->whereIn('code', $codes)->pluck('code')->all());
    }

    public function test_autorisation_lue_une_seule_fois_pour_un_lot(): void
    {
        $coop = $this->coop(true);
        SealedFormatPolicy::definitions();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        \Illuminate\Support\Facades\DB::flushQueryLog();
        try {
            app(SealedFormatPolicy::class)->assertCodes(array_fill(0, 1000, '25010000001'), $coop);
            $this->assertCount(1, \Illuminate\Support\Facades\DB::getQueryLog());
        } finally {
            \Illuminate\Support\Facades\DB::disableQueryLog();
        }
    }

    /** @dataProvider entreesAchat */
    public function test_refus_avant_ecriture_achat(string $controller, string $method, bool $json): void
    {
        $user = User::factory()->coop($this->coop(false))->create();
        $weights = [['code' => '25010000001', 'weight' => 50]];
        $request = Request::create('/', 'POST', ['weights' => $json ? json_encode($weights) : $weights]);
        $request->setUserResolver(fn () => $user);
        $this->expectException(ValidationException::class);
        app($controller)->$method($request);
    }

    public function entreesAchat(): array
    {
        return [
            [PurchaseController::class, 'store', true],
            [PurchaseController::class, 'storeFromSms', false],
            [DepotventeController::class, 'store', true],
            [DepotventeController::class, 'storeFromSms', false],
        ];
    }

    public function test_attribution_plage_refusee_a_une_cooperative_non_autorisee(): void
    {
        $coop = $this->coop(false);
        $mapping = AgribusinessDelegationMapping::create([
            'agribusiness_reference' => $coop->reference, 'delegation_group' => 'TEST',
        ]);
        $this->expectException(ValidationException::class);
        AgribusinessSealedRange::create([
            'agribusiness_delegation_mapping_id' => $mapping->id,
            'start_range' => '25010000001', 'end_range' => '25011000000',
        ]);
    }

    public function test_une_plage_autorisee_conserve_ses_onze_chiffres(): void
    {
        $coop = $this->coop(true);
        $mapping = AgribusinessDelegationMapping::create([
            'agribusiness_reference' => $coop->reference, 'delegation_group' => 'TEST',
        ]);
        $range = AgribusinessSealedRange::create([
            'agribusiness_delegation_mapping_id' => $mapping->id,
            'start_range' => '25010000001', 'end_range' => '25011000000',
        ]);
        $this->assertSame('25010000001', $range->fresh()->start_range);
        $this->assertSame('25011000000', $range->fresh()->end_range);
    }

    public function test_une_plage_ne_peut_pas_traverser_les_annees(): void
    {
        $this->expectException(ValidationException::class);
        app(SealedFormatPolicy::class)->assertRange('25012000000', '26010000001', $this->coop(true));
    }

    /** @dataProvider versions */
    public function test_regex_uniquement_pour_les_cooperatives_autorisees(string $version): void
    {
        foreach ([false, true] as $enabled) {
            $coop = $this->coop($enabled);
            $delegation = Delegation::factory()->create();
            $coop->update(['delegation_id' => $delegation->id]);
            AgribusinessDelegationMapping::create([
                'agribusiness_reference' => $coop->reference, 'delegation_group' => 'TEST',
            ]);
            $user = User::factory()->coop($coop)->create();
            $request = Request::create('/', 'GET');
            $request->headers->set('version-app', $version);
            $request->setUserResolver(fn () => $user);
            $data = (new SealedArchiveController())->infos($request)->getData(true);
            $this->assertSame(200, $data['status']);
            $this->assertSame($enabled, array_key_exists('regex', $data));
            $this->assertSame($enabled, array_key_exists('sealed_ranges', $data));
            $this->assertSame($enabled, array_key_exists('sealed_formats', $data));
            $this->assertSame($version === '1.26.0', is_string($data['base']));
            if ($enabled) {
                $this->assertSame(config('sealed-formats.order_year_country_sequence.regex'), $data['regex']);
                $this->assertSame(SealedFormatPolicy::ranges(), $data['sealed_ranges']);
                $this->assertSame(['order_year_country_sequence'], array_keys($data['sealed_formats']));
            }
        }
    }

    public function versions(): array
    {
        return [['1.26.0'], ['1.27.0']];
    }
}
