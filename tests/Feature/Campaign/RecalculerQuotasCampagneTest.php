<?php

namespace Tests\Feature\Campaign;

use App\Actions\RecalculerQuotasCampagne;
use App\Models\Farmer;
use App\Models\Plot;
use App\Models\QuotaFarmer;
use App\Models\Speculation;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Le recalcul ensembliste doit donner, pour chaque producteur qui a des
 * parcelles, le même quota que l'ancienne boucle :
 *   rendement × somme des surfaces × 1,05
 */
class RecalculerQuotasCampagneTest extends TestCase
{
    use DatabaseTransactions;

    private function parcelle(Farmer $farmer, float $surface, Speculation $speculation): void
    {
        Plot::query()->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'area' => $surface,
            'farmer_id' => $farmer->id,
            'speculation_id' => $speculation->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_calcule_le_quota_par_producteur_et_remplace_les_anciens(): void
    {
        $speculation = Speculation::factory()->create();
        $year = Year::factory()->create(['yield' => 500]);
        $a = Farmer::factory()->create();
        $b = Farmer::factory()->create();
        $sansParcelle = Farmer::factory()->create();

        $this->parcelle($a, 2, $speculation);
        $this->parcelle($a, 1.5, $speculation);
        $this->parcelle($b, 4, $speculation);

        // Un ancien quota qui doit disparaître.
        DB::table('quota_farmers')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'quota' => 123,
            'farmer_id' => $sansParcelle->id,
            'year_id' => $year->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (new RecalculerQuotasCampagne())->handle($year);

        $quotas = DB::table('quota_farmers')->where('year_id', $year->id)->pluck('quota', 'farmer_id');

        // 500 × 3,5 × 1,05 = 1837,5 ; 500 × 4 × 1,05 = 2100
        $this->assertEqualsWithDelta(1837.5, $quotas[(string) $a->id], 0.001);
        $this->assertEqualsWithDelta(2100.0, $quotas[(string) $b->id], 0.001);
        $this->assertArrayNotHasKey((string) $sansParcelle->id, $quotas->all());

        // Les UUID générés par la base sont valides et distincts.
        $ids = DB::table('quota_farmers')->where('year_id', $year->id)->pluck('id');
        $this->assertCount($ids->count(), $ids->unique());
        $ids->each(fn ($id) => $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id));
    }

    public function test_n_affecte_pas_les_quotas_des_autres_campagnes(): void
    {
        $year = Year::factory()->create(['yield' => 500]);
        $autre = Year::factory()->create();
        $farmer = Farmer::factory()->create();

        DB::table('quota_farmers')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'quota' => 77,
            'farmer_id' => $farmer->id,
            'year_id' => $autre->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (new RecalculerQuotasCampagne())->handle($year);

        $this->assertDatabaseHas('quota_farmers', ['year_id' => $autre->id, 'quota' => 77]);
    }
}
