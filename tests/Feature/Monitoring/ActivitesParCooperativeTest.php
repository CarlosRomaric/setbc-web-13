<?php

namespace Tests\Feature\Monitoring;

use App\Models\Agribusiness;
use App\Models\MonitoringActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Les activités d'une coopérative se lisent par la colonne
 * monitoring_activities.agribusiness_id, sans jointure sur « users » : c'est
 * ce qui permet à SQL Server d'utiliser idx_agribusiness_date au lieu de
 * parcourir toute la table (233 Go lus par affichage le 06/11/2026).
 */
class ActivitesParCooperativeTest extends TestCase
{
    use DatabaseTransactions;

    private function activite(User $user, ?Agribusiness $coop): MonitoringActivity
    {
        return MonitoringActivity::create([
            'user_id' => (string) $user->id,
            'activity_type' => 'DELEGUE_LOGIN',
            'status' => 'success',
            'agribusiness_id' => $coop ? (string) $coop->id : null,
        ]);
    }

    public function test_la_relation_lit_la_colonne_agribusiness_id_sans_passer_par_users(): void
    {
        $coop = Agribusiness::factory()->create();
        $autre = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create();
        $delegueAutre = User::factory()->coop($autre)->create();

        $aLaCoop = $this->activite($delegue, $coop);
        $this->activite($delegueAutre, $autre);

        $relation = $coop->monitoringActivities();

        $this->assertStringNotContainsString('users', $relation->toSql());
        $this->assertSame([$aLaCoop->id], $relation->pluck('id')->all());
    }

    public function test_une_activite_garde_la_cooperative_du_moment_ou_elle_a_ete_ecrite(): void
    {
        $ancienne = Agribusiness::factory()->create();
        $nouvelle = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($ancienne)->create();

        $activite = $this->activite($delegue, $ancienne);
        $delegue->update(['agribusiness_id' => (string) $nouvelle->id]);

        $this->assertTrue($ancienne->monitoringActivities()->whereKey($activite->id)->exists());
        $this->assertFalse($nouvelle->monitoringActivities()->whereKey($activite->id)->exists());
    }
}
