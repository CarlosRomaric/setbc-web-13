<?php

namespace Tests\Feature\Sealed;

use App\Models\Agribusiness;
use App\Models\SealedFormat;
use App\Services\Sealed\SealedFormatPolicy;
use App\Services\Sealed\SealedFormatRegistry;
use Database\Seeders\SealedFormatToutesCooperativesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SealedFormatToutesCooperativesSeederTest extends TestCase
{
    use DatabaseTransactions;

    private function seed_regle(): void
    {
        $this->seed(SealedFormatToutesCooperativesSeeder::class);
        app(SealedFormatRegistry::class)->forget();
    }

    public function test_la_regle_sapplique_a_une_cooperative_sans_habilitation(): void
    {
        $coop = Agribusiness::factory()->create();
        $this->seed_regle();

        $format = SealedFormat::where('code', SealedFormatToutesCooperativesSeeder::CODE)->firstOrFail();
        $this->assertTrue($format->applies_to_all);
        $this->assertTrue($format->is_active);
        $this->assertSame(11, $format->length);
        $this->assertDatabaseMissing('sealed_format_authorizations', ['format' => $format->code]);

        $policy = app(SealedFormatPolicy::class);
        foreach (['23010000001', '24011500000', '25011999999', '26012000000'] as $code) {
            $this->assertTrue($policy->enabled($coop->fresh(), $code), $code);
        }
        foreach (['22010000001', '27010000001', '23010000000', '23012000001', '24015000000', '23020000001'] as $code) {
            $this->assertFalse($policy->enabled($coop->fresh(), $code), $code);
        }
    }

    public function test_relance_sans_doublon_et_reactive_une_regle_supprimee(): void
    {
        $this->seed_regle();
        SealedFormat::where('code', SealedFormatToutesCooperativesSeeder::CODE)
            ->update(['is_active' => false, 'applies_to_all' => false, 'regex' => '^0$']);

        $this->seed_regle();

        $this->assertSame(1, SealedFormat::where('code', SealedFormatToutesCooperativesSeeder::CODE)->count());
        $format = SealedFormat::where('code', SealedFormatToutesCooperativesSeeder::CODE)->firstOrFail();
        $this->assertTrue($format->is_active);
        $this->assertTrue($format->applies_to_all);
        $this->assertSame(SealedFormatToutesCooperativesSeeder::REGEX, $format->regex);
    }
}
