<?php

namespace Tests\Feature\Dashboard;

use App\Http\Controllers\Admin\DashboardController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE SCRIPT DES STATISTIQUES NE DOIT PAS ÊTRE MIS EN CACHE
 * ============================================================================
 *
 * public/js/stats.js remplit TOUTES les cartes du tableau de bord : le gabarit
 * ne pose que des emplacements vides, et c'est ce fichier qui va chercher les
 * valeurs puis les écrit.
 *
 * ----------------------------------------------------------------------------
 *  LA PANNE QUE CE TEST EMPÊCHE
 * ----------------------------------------------------------------------------
 *
 * stats.js était servi SANS aucun paramètre de version. Un navigateur qui en
 * gardait une copie ne la remplaçait jamais — et n'exécutait donc pas les appels
 * ajoutés depuis. Les cartes correspondantes restaient indéfiniment sur
 * « Chargement en cours... ».
 *
 * ⚠️ Le reste du site utilise « ?asset_version= », qui ne protège de RIEN :
 * cette valeur est la chaîne vide, parce que « ASSET_VERSION= » figure dans le
 * .env et qu'un défaut ne s'applique que si la clé est absente. On ne s'appuie
 * donc pas dessus ici : asset_versionne() date le fichier par lui-même.
 *
 * C'est une panne particulièrement pénible à diagnostiquer : le serveur n'est
 * jamais appelé, donc ses journaux sont vides ; la page s'affiche sans erreur ;
 * et elle ne se reproduit pas chez qui a vidé son cache. Ce test est une seconde
 * chance de la repérer.
 */
class StatsScriptCacheBustingTest extends TestCase
{
    use DatabaseTransactions;

    /** Le tableau de bord rendu pour un profil national. */
    private function tableauDeBord(): string
    {
        $this->actingAs(User::factory()->create(['type' => 'CONSEIL']));

        return view('backend.dashboard.index', [
            'data' => app(DashboardController::class)->formatData(),
        ])->render();
    }

    public function test_le_script_des_statistiques_porte_un_parametre_de_version(): void
    {
        $rendu = $this->tableauDeBord();

        // La version doit VALOIR quelque chose : « ?v= » suivi de rien serait
        // constant, donc aussi inutile que pas de paramètre du tout.
        $this->assertMatchesRegularExpression(
            '#js/stats\.js\?v=\d+#',
            $rendu,
            "stats.js est servi sans version utilisable : les navigateurs garderont "
            . "leur copie et n'exécuteront pas les indicateurs ajoutés depuis."
        );
    }

}
