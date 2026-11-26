<?php

namespace Tests\Feature\Chargement;

use App\Console\Commands\ChangeStatusChargements;
use App\Models\Chargement;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  chargement:statut : UN CHARGEMENT « DÉMARRÉ » SANS SCAN DEPUIS 3 MIN
 *  PASSE « EN ATTENTE »
 * ============================================================================
 *
 * La commande tourne toutes les 3 min. Son ancienne requête (auto-jointure sur
 * tout chargement_items) prenait ~3 min en prod et bloquait les mises en pause
 * des TPE ; la règle, elle, ne change pas.
 */
class StatutChargementInactifTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
    }

    public function test_un_chargement_demarre_sans_scan_depuis_3_minutes_passe_en_attente(): void
    {
        $this->acheter($this->delegueA, ['07242500000701' => 60, '07242500000702' => 60]);
        $chargement = $this->chargementScanne(['07242500000701', '07242500000702'], 'Démarré');
        $this->dernierScanIlYa($chargement, 5);

        $this->artisan('chargement:statut')->assertExitCode(0);

        $this->assertSame('En attente', $chargement->fresh()->status);
    }

    public function test_un_scan_recent_garde_le_chargement_demarre(): void
    {
        $this->acheter($this->delegueA, ['07242500000711' => 60, '07242500000712' => 60]);
        $chargement = $this->chargementScanne(['07242500000711', '07242500000712'], 'Démarré');
        $this->dernierScanIlYa($chargement, 10);
        // Le dernier sac seul est récent : c'est lui qui compte.
        DB::table('chargement_items')
            ->where('chargement_id', $chargement->id)
            ->limit(1)
            ->update(['created_at' => now()->subMinute()]);

        $this->artisan('chargement:statut')->assertExitCode(0);

        $this->assertSame('Démarré', $chargement->fresh()->status);
    }

    public function test_les_autres_statuts_et_les_chargements_vides_ne_bougent_pas(): void
    {
        $this->acheter($this->delegueA, ['07242500000721' => 60, '07242500000722' => 60]);
        $enPause = $this->chargementScanne(['07242500000721'], 'En pause');
        $termine = $this->chargementScanne(['07242500000722'], 'Terminé');
        $vide = $this->chargementScanne([], 'Démarré');
        $this->dernierScanIlYa($enPause, 30);
        $this->dernierScanIlYa($termine, 30);

        $this->artisan('chargement:statut')->assertExitCode(0);

        $this->assertSame('En pause', $enPause->fresh()->status);
        $this->assertSame('Terminé', $termine->fresh()->status);
        $this->assertSame('Démarré', $vide->fresh()->status);
    }

    public function test_un_chargement_verrouille_est_laisse_au_passage_suivant_sans_bloquer_les_autres(): void
    {
        // 19/11/2026 : une ligne tenue par une autre transaction arrêtait
        // l'UPDATE global 3 à 5 min, et tout chargements gelait derrière lui.
        $this->acheter($this->delegueA, ['07242500000731' => 60, '07242500000732' => 60]);
        $verrouille = $this->chargementScanne(['07242500000731'], 'Démarré');
        $libre = $this->chargementScanne(['07242500000732'], 'Démarré');
        $this->dernierScanIlYa($verrouille, 5);
        $this->dernierScanIlYa($libre, 5);

        $this->app->instance(ChangeStatusChargements::class, new class((string) $verrouille->id) extends ChangeStatusChargements {
            private $idVerrouille;

            public function __construct(string $idVerrouille)
            {
                parent::__construct();
                $this->idVerrouille = $idVerrouille;
            }

            protected function basculer(string $id, string $limite): int
            {
                if ($id === $this->idVerrouille) {
                    throw new QueryException('update [chargements] ...', [], new \PDOException('[SQL Server]Lock request time out period exceeded.'));
                }

                return parent::basculer($id, $limite);
            }
        });

        $this->artisan('chargement:statut')->assertExitCode(0);

        $this->assertSame('Démarré', $verrouille->fresh()->status);
        $this->assertSame('En attente', $libre->fresh()->status);
    }

    public function test_un_scan_arrive_entre_la_lecture_et_la_bascule_garde_le_chargement_demarre(): void
    {
        $this->acheter($this->delegueA, ['07242500000741' => 60]);
        $chargement = $this->chargementScanne(['07242500000741'], 'Démarré');
        $this->dernierScanIlYa($chargement, 5);

        // Le TPE scanne juste après la lecture des candidats : la bascule
        // revérifie la règle sur la ligne, elle ne se fie pas à la liste.
        $this->app->instance(ChangeStatusChargements::class, new class extends ChangeStatusChargements {
            protected function basculer(string $id, string $limite): int
            {
                DB::table('chargement_items')->where('chargement_id', $id)->update(['created_at' => now()]);

                return parent::basculer($id, $limite);
            }
        });

        $this->artisan('chargement:statut')->assertExitCode(0);

        $this->assertSame('Démarré', $chargement->fresh()->status);
    }

    private function dernierScanIlYa(Chargement $chargement, int $minutes): void
    {
        DB::table('chargement_items')
            ->where('chargement_id', $chargement->id)
            ->update(['created_at' => now()->subMinutes($minutes)]);
    }
}
