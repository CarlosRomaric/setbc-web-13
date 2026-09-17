<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Models\Year;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES BORNES DE DATE DE « TOTAL CHARGÉ DU JOUR / DU MOIS »
 * ============================================================================
 *
 * Ces deux cartes restaient sur « Chargement en cours... » en recette. Le
 * serveur ne renvoyait rien parce que la requête levait une erreur SQL :
 *
 *     SQLSTATE[22007] La conversion d'un type de données nvarchar en type de
 *     données datetime a créé une valeur hors limites.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE TEST EST ÉCRIT AINSI
 * ----------------------------------------------------------------------------
 *
 * Le défaut ne se reproduit PAS sur le MySQL du poste de développement : il
 * naît de la langue de la session SQL Server, qui lit les dates en ordre
 * jour-mois-année et rejette donc « 2026-09-17 00:00:00 ». En local, la même
 * borne passe sans broncher — c'est précisément pour cela qu'elle avait été
 * écrite ainsi et qu'aucun test ne l'avait arrêtée.
 *
 * On ne peut donc pas tester le symptôme. On teste la CAUSE : la forme exacte
 * des bornes envoyées au moteur. Si quelqu'un revient un jour à un espace, ce
 * test devient rouge ici, sur MySQL, au lieu d'attendre le déploiement en
 * recette pour se manifester.
 *
 * ⚠️ Un test qui vérifierait seulement « la valeur retournée vaut 0 » serait
 * vert dans les deux cas : en local tout passe. L'assertion doit porter sur la
 * borne, pas sur le résultat.
 */
class BornesChargementSqlServerTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Les paramètres date-heure envoyés au moteur pendant l'appel.
     *
     * On écoute les requêtes réellement exécutées : c'est la seule façon de voir
     * ce qui part vers la base, après tout ce que le constructeur de requêtes a
     * pu faire du texte au passage.
     *
     * @return string[]
     */
    private function bornesEnvoyees(callable $appel): array
    {
        $bornes = [];

        DB::listen(function ($requete) use (&$bornes) {
            foreach ($requete->bindings as $valeur) {
                // Tout ce qui ressemble à une date suivie d'une heure. Les autres
                // paramètres (identifiants, etc.) ne nous intéressent pas.
                if (is_string($valeur) && preg_match('/^\d{4}-\d{2}-\d{2}.\d{2}:\d{2}:\d{2}$/', $valeur)) {
                    $bornes[] = $valeur;
                }
            }
        });

        $appel();

        return $bornes;
    }

    /** Un compte national et une campagne en cours : le cas des cartes concernées. */
    private function preparer(): User
    {
        Year::factory()->create(['state' => 1]);

        return User::factory()->create(['type' => 'CONSEIL']);
    }

    /**
     * @dataProvider lesDeuxCartes
     */
    public function test_les_bornes_partent_au_format_iso_8601(string $methode): void
    {
        $utilisateur = $this->preparer();
        $service = new StatsService();

        $bornes = $this->bornesEnvoyees(function () use ($service, $methode, $utilisateur) {
            $service->{$methode}($utilisateur, null, 'tout');
        });

        $this->assertNotEmpty(
            $bornes,
            "Aucune borne de date n'a été envoyée : la requête n'a pas été exécutée, "
            . "et ce test ne vérifie donc plus rien. Une campagne en cours est-elle bien créée ?"
        );

        foreach ($bornes as $borne) {
            $this->assertMatchesRegularExpression(
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/',
                $borne,
                "La borne « {$borne} » sépare la date et l'heure par une espace. SQL Server "
                . "la lira selon la langue de la session — en français, en jour-mois-année — "
                . "et refusera « valeur hors limites ». Il faut le « T » de l'ISO 8601."
            );
        }
    }

    /** @return array<string, array<int, string>> */
    public function lesDeuxCartes(): array
    {
        return [
            'total chargé du jour' => ['loadedWeightDayTons'],
            'total chargé du mois' => ['loadedWeightMonthTons'],
        ];
    }

    /**
     * La borne reste juste : elle borne toujours la bonne journée.
     *
     * Changer de format ne sert à rien si le moteur n'y reconnaît plus la même
     * date. Ce test-ci le vérifie sur le moteur local, en comptant les mêmes
     * lignes avec les deux écritures.
     */
    public function test_la_borne_iso_designe_bien_le_meme_instant(): void
    {
        $jour = date('Y-m-d');

        $avecEspace = DB::table('chargements')
            ->where('created_at', '>=', $jour . ' 00:00:00')
            ->where('created_at', '<=', $jour . ' 23:59:59')
            ->count();

        $avecT = DB::table('chargements')
            ->where('created_at', '>=', $jour . 'T00:00:00')
            ->where('created_at', '<=', $jour . 'T23:59:59')
            ->count();

        $this->assertSame(
            $avecEspace,
            $avecT,
            "Le moteur ne comprend pas « {$jour}T00:00:00 » comme « {$jour} 00:00:00 » : "
            . "la correction changerait les chiffres affichés au lieu de seulement les "
            . "rendre calculables."
        );
    }
}
