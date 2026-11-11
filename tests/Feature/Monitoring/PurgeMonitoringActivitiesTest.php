<?php

namespace Tests\Feature\Monitoring;

use App\Models\MonitoringActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * La purge du journal monitoring_activities garde au moins un an d'historique,
 * efface le plus ancien d'abord et s'arrête à son plafond par passage.
 */
class PurgeMonitoringActivitiesTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function activite(string $quand): int
    {
        $activite = MonitoringActivity::create([
            'user_id' => (string) $this->user->id,
            'activity_type' => 'GENERIC_WEB_REQUEST',
            'status' => 'success',
        ]);

        // created_at est posé à part : la date d'une vraie ligne vient du serveur.
        DB::table('monitoring_activities')->where('id', $activite->id)
            ->update(['created_at' => now()->modify($quand)]);

        return $activite->id;
    }

    private function existe(int $id): bool
    {
        return DB::table('monitoring_activities')->where('id', $id)->exists();
    }

    public function test_efface_ce_qui_a_plus_d_un_an_et_garde_le_reste(): void
    {
        $vieille = $this->activite('-400 days');
        $limite = $this->activite('-366 days');
        $recente = $this->activite('-364 days');
        $daujourdhui = $this->activite('-1 hour');

        $this->artisan('monitoring-activities:purge', ['--pause' => 0])->assertExitCode(0);

        $this->assertFalse($this->existe($vieille));
        $this->assertFalse($this->existe($limite));
        $this->assertTrue($this->existe($recente));
        $this->assertTrue($this->existe($daujourdhui));
    }

    public function test_refuse_une_conservation_de_moins_d_un_an(): void
    {
        $id = $this->activite('-200 days');

        $this->artisan('monitoring-activities:purge', ['--days' => 180])->assertExitCode(1);

        $this->assertTrue($this->existe($id));
    }

    public function test_le_plafond_arrete_la_purge_et_commence_par_les_plus_anciennes(): void
    {
        $ids = [];
        foreach (['-500 days', '-480 days', '-460 days', '-440 days', '-420 days'] as $quand) {
            $ids[] = $this->activite($quand);
        }

        $this->artisan('monitoring-activities:purge', ['--batch' => 2, '--max-rows' => 3, '--pause' => 0])
            ->assertExitCode(0);

        $this->assertFalse($this->existe($ids[0]));
        $this->assertFalse($this->existe($ids[1]));
        $this->assertFalse($this->existe($ids[2]));
        $this->assertTrue($this->existe($ids[3]));
        $this->assertTrue($this->existe($ids[4]));
    }

    public function test_le_mode_essai_n_efface_rien(): void
    {
        $id = $this->activite('-400 days');

        $this->artisan('monitoring-activities:purge', ['--dry-run' => true])->assertExitCode(0);

        $this->assertTrue($this->existe($id));
    }
}
