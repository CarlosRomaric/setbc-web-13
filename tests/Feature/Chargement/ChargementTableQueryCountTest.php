<?php

namespace Tests\Feature\Chargement;

use App\Http\Livewire\Chargement\ChargementTable;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\Speculation;
use App\Models\Storage;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  COMBIEN DE REQUÊTES POUR AFFICHER UNE PAGE DE CHARGEMENTS ?
 * ============================================================================
 *
 * Un écran qui pose une requête PAR LIGNE AFFICHÉE ne se voit pas en
 * développement — quelques millisecondes de plus, sur une table presque vide —
 * et devient insupportable en production. Rien ne casse : la page ralentit.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE TEST GARDE
 * ----------------------------------------------------------------------------
 *
 * TROIS colonnes de cet écran lisent « chargementItems » pour en sommer les
 * poids : « Quantité chargée », « Statut » et « Actions ». La relation n'était
 * PAS préchargée : la première colonne rendue déclenchait donc une requête, pour
 * chaque ligne de la page.
 *
 * Le préchargement a été ajouté dans ChargementListService::RELATIONS. Ce test
 * empêche qu'on l'en retire — et il empêche surtout d'y remplacer un jour la
 * somme en mémoire par un « ->sum('weight') » sur la relation, qui repartirait
 * en base à chaque appel et rétablirait le défaut en donnant exactement le même
 * résultat à l'écran.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI ON COMPTE, PLUTÔT QUE DE CHRONOMÉTRER
 * ----------------------------------------------------------------------------
 *
 * Un temps d'exécution dépend de la machine, de la base et du moment ; il rendrait
 * ce test instable sans rien garantir. Le NOMBRE de requêtes, lui, est une
 * propriété du code : il ne bouge que si quelqu'un le fait bouger.
 *
 * ⚠️ La production tourne sur SQL Server, ce test sur MySQL. Le compte de
 * requêtes se transpose, PAS leur durée.
 */
class ChargementTableQueryCountTest extends TestCase
{
    use DatabaseTransactions;

    /** Une page pleine, telle que le socle la construit par défaut. */
    private const LIGNES_PAR_PAGE = 10;

    /**
     * Le plafond accepté.
     *
     * La page coûte : 1 requête de comptage, 1 requête de pagination, puis 1
     * requête par relation préchargée (spéculation, magasins, campagne, lignes
     * de chargement). Soit six, et surtout un nombre qui NE DÉPEND PAS du nombre
     * de lignes. On laisse deux de marge pour ne pas rendre le test cassant.
     */
    private const PLAFOND = 8;

    public function test_l_affichage_ne_declenche_pas_de_requete_par_ligne(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $campagne = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $agent = User::factory()->create(['type' => 'COOPERATIVE', 'agribusiness_id' => $coop->id]);
        $magasin = Storage::factory()->forAgribusiness($coop)->create();

        /*
         * ⚠️ CHAQUE CHARGEMENT DOIT PORTER UNE LIGNE DE CHARGEMENT ET UN MAGASIN.
         *
         * Sans ligne, la relation vide se lit sans requête supplémentaire et le
         * défaut reste invisible : le test passerait pour la mauvaise raison.
         * C'est le piège classique du décor trop pauvre.
         */
        for ($i = 0; $i < self::LIGNES_PAR_PAGE; $i++) {
            $chargement = Chargement::factory()
                ->byUser($agent)
                ->forYear($campagne)
                ->create(['reference' => 'CHG-' . $i]);

            DB::table('chargement_items')->insert([
                'id' => (string) Str::uuid(),
                'chargement_id' => $chargement->id,
                'storage_id' => $magasin->id,
                'user_id' => $agent->id,
                'weight' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('storage_chargement')->insert([
                'storage_id' => $magasin->id,
                'chargement_id' => $chargement->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($agent);

        $table = new ChargementTable();
        $quantiteChargee = $this->colonne($table, 'Quantité chargée (Kg)');

        DB::enableQueryLog();
        DB::flushQueryLog();

        $page = $table->query()->paginate(self::LIGNES_PAR_PAGE);

        foreach ($page as $chargement) {
            $quantiteChargee->formatted($chargement, $quantiteChargee);
        }

        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(self::LIGNES_PAR_PAGE, $page->items(), "La page attendue n'a pas été construite.");

        $this->assertLessThanOrEqual(
            self::PLAFOND,
            $requetes,
            sprintf(
                'Afficher %d chargements a demandé %d requêtes : une requête par ligne est '
                    . 'probablement revenue dans une colonne.',
                self::LIGNES_PAR_PAGE,
                $requetes
            )
        );
    }

    /** La colonne portant ce libellé. */
    private function colonne(ChargementTable $table, string $libelle)
    {
        foreach ($table->columns() as $colonne) {
            if ($colonne->text() === $libelle) {
                return $colonne;
            }
        }

        $this->fail("La colonne « {$libelle} » n'existe plus : ce test ne garde plus rien.");
    }
}
