<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Database\Seeders\RejeuAchatsProducteurAbsentSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * Le rejeu recrée un achat refusé « producteur n'existe pas » seulement si
 * aucun de ses scellés n'a déjà servi — en base ou plus haut dans le rejeu.
 */
class RejeuAchatsProducteurAbsentSeederTest extends TestCase
{
    use DatabaseTransactions;
    use NeutralizesShutdownObservers;

    private User $delegue;
    private Year $year;
    private array $fichiersAvant = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->neutralizeShutdownObservers();

        $speculation = Speculation::where('speculation_name', 'Cacao')->first()
            ?? Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->year = Year::factory()->create(['speculation_id' => $speculation->id, 'state' => 1, 'price' => 1000]);

        $dr = Delegation::factory()->create(['delegation_name' => 'ABIDJAN']);
        $coop = Agribusiness::factory()->forDelegation($dr)->create(['pos_id' => 'POS-1']);
        $this->delegue = User::factory()->coop($coop)->create(['departement' => 'Grand-Lahou', 'username_panelys' => '2250700000000']);

        DB::table('telescope_entries')->where('created_at', '>=', '2026-11-13')->where('created_at', '<', '2026-11-14')->delete();
        $this->fichiersAvant = File::glob(storage_path('app/rejeu/*.csv'));
    }

    protected function tearDown(): void
    {
        foreach (array_diff(File::glob(storage_path('app/rejeu/*.csv')), $this->fichiersAvant) as $f) {
            File::delete($f);
        }
        foreach (['REJEU_APPLIQUER', 'REJEU_DEPUIS', 'REJEU_JUSQUA'] as $cle) {
            putenv($cle);
            unset($_ENV[$cle], $_SERVER[$cle]);
        }

        parent::tearDown();
    }

    private function telescope(string $quand, array $contenu): void
    {
        DB::table('telescope_entries')->insert([
            'uuid' => (string) Str::uuid(),
            'batch_id' => (string) Str::uuid(),
            'type' => 'request',
            'content' => json_encode($contenu),
            'created_at' => $quand,
        ]);
    }

    private function refusSynchro(string $quand, string $identifier, string $phone): void
    {
        $this->telescope($quand, [
            'controller_action' => 'App\\Http\\Controllers\\API\\FarmerController@syncFarmer',
            'user' => ['id' => $this->delegue->id],
            'payload' => ['farmers' => [[
                'identifier' => $identifier, 'lastname' => 'BONY', 'firstname' => 'KOUADIO',
                'phone' => $phone, 'residence' => 'Gouabo', 'birthday' => '1988-05-06', 'birth_place' => 'Gouabo',
            ]]],
            'response_status' => 200,
            'response' => ['status' => 'partial_success', 'data' => [
                'quota_exceeded' => [['identifier' => $identifier]], 'quota_exceeded_count' => 1,
            ]],
        ]);
    }

    private function refusAchat(string $quand, string $id, string $farmerId, string $phone, array $sacs, int $push = 0, bool $sms = false): void
    {
        $poids = array_map(fn ($code) => ['code' => $code, 'weight' => '60.5'], $sacs);

        $this->telescope($quand, [
            'controller_action' => 'App\\Http\\Controllers\\API\\PurchaseController@' . ($sms ? 'storeFromSms' : 'store'),
            'user' => ['id' => $this->delegue->id],
            'payload' => [
                'id' => $id, 'farmer_id' => $farmerId, 'phone' => $phone, 'amount_push' => $push,
                'type' => 'GROUPEE', 'year_id' => $this->year->id, 'speculation_name' => 'Cacao',
                'weights' => $sms ? $poids : json_encode($poids),
            ],
            'response_status' => $sms ? 200 : 400,
            'response' => ['success' => false, 'message' => "Ce producteur n'existe pas" . ($sms ? '' : '.')],
        ]);
    }

    private function rejouer(bool $appliquer): void
    {
        $env = ['REJEU_DEPUIS' => '2026-11-13 00:00', 'REJEU_JUSQUA' => '2026-11-14 00:00', 'REJEU_APPLIQUER' => $appliquer ? '1' : '0'];
        foreach ($env as $cle => $valeur) {
            putenv("{$cle}={$valeur}");
            $_ENV[$cle] = $_SERVER[$cle] = $valeur;
        }

        app(RejeuAchatsProducteurAbsentSeeder::class)->run();
    }

    private function decor(): array
    {
        $u = strtoupper(Str::random(6));
        $existant = Farmer::factory()->create(['phone' => '05' . random_int(10000000, 99999999), 'agribusiness_id' => $this->delegue->agribusiness_id]);
        $dejaUtilise = 'U' . $u . '01';
        $autre = Purchase::factory()->create(['farmer_id' => $existant->id, 'user_id' => $this->delegue->id, 'year_id' => $this->year->id]);
        PurchaseItem::create(['purchase_id' => $autre->id, 'code' => $dejaUtilise, 'weight' => 60, 'amount' => 0]);

        $nouveau = 'TQ' . $u;
        $this->refusSynchro('2026-11-13 08:00:00', $nouveau, '0799' . random_int(100000, 999999));
        // 1. producteur refusé à la synchro : à créer, avec lui.
        $this->refusAchat('2026-11-13 08:05:00', "A-{$u}", $nouveau, '', ["S{$u}1", "S{$u}2"]);
        // 2. le même achat renvoyé sous un autre id : scellés déjà repris.
        $this->refusAchat('2026-11-13 08:10:00', "B-{$u}", $nouveau, '', ["S{$u}1", "S{$u}2"]);
        // 3. producteur jamais vu à la synchro : introuvable.
        $this->refusAchat('2026-11-13 08:15:00', "C-{$u}", 'TQINCONNU' . $u, '', ["S{$u}3"]);
        // 4. producteur existant, part carte push, par sms/store.
        $this->refusAchat('2026-11-13 08:20:00', "D-{$u}", (string) $existant->id, (string) $existant->phone, ["S{$u}4"], 5000, true);
        // 5. scellé déjà utilisé par un autre achat.
        $this->refusAchat('2026-11-13 08:25:00', "E-{$u}", (string) $existant->id, (string) $existant->phone, [$dejaUtilise, "S{$u}5"]);

        return [$u, $nouveau, $existant];
    }

    public function test_la_simulation_n_ecrit_rien(): void
    {
        [$u, $nouveau] = $this->decor();

        $this->rejouer(false);

        $this->assertFalse(Purchase::where('reference_synchro', 'like', "%-{$u}")->exists());
        $this->assertFalse(Farmer::where('id', $nouveau)->exists());
    }

    public function test_l_application_ne_recree_que_les_achats_aux_scelles_libres(): void
    {
        [$u, $nouveau, $existant] = $this->decor();

        $this->rejouer(true);

        $crees = Purchase::where('reference_synchro', 'like', "%-{$u}")->pluck('reference_synchro')->map(fn ($r) => trim($r))->sort()->values()->all();
        $this->assertSame(["A-{$u}", "D-{$u}"], $crees);

        // 1. producteur créé depuis la fiche refusée, achat espèces payé.
        $farmer = Farmer::find($nouveau);
        $this->assertNotNull($farmer);
        $this->assertSame('-2', trim((string) $farmer->kyc));
        $this->assertSame('BONY', $farmer->lastname);
        $a = Purchase::where('reference_synchro', "A-{$u}")->first();
        $this->assertSame('PAYE', $a->status);
        $this->assertSame((string) $nouveau, trim((string) $a->farmer_id));
        $this->assertSame(2, $a->purchaseItems()->count());
        $this->assertEquals(121000, (float) $a->purchaseItems()->sum('amount'));
        $this->assertMatchesRegularExpression('/^P-\d{3}-\d{4}$/', trim($a->reference));

        // 4. part push : impayé, à relancer.
        $d = Purchase::where('reference_synchro', "D-{$u}")->first();
        $this->assertSame('IMPAYE', $d->status);
        $this->assertSame((string) $existant->id, trim((string) $d->farmer_id));
        $this->assertTrue(PaiementFailed::where('reference', $d->reference)->where('amount', 5000)->exists());

        // 5. le scellé non utilisé de l'achat refusé n'a pas été consommé.
        $this->assertFalse(PurchaseItem::where('code', "S{$u}5")->exists());

        // Rejouer une seconde fois ne crée rien de plus.
        $this->rejouer(true);
        $this->assertSame(2, Purchase::where('reference_synchro', 'like', "%-{$u}")->count());
    }
}
