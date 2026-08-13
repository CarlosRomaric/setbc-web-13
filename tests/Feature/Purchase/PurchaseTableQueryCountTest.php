<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Purchase\PurchaseTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  COMBIEN DE REQUÊTES POUR AFFICHER UNE PAGE D'ACHATS ?
 * ============================================================================
 *
 * Un écran qui pose une requête PAR LIGNE AFFICHÉE ne se voit pas en
 * développement — quelques millisecondes de plus, sur une table vide — et devient
 * insupportable en production. C'est le défaut le plus courant de ce dépôt, et le
 * plus discret : rien ne casse, la page se contente de ralentir.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CE TEST A ATTRAPÉ
 * ----------------------------------------------------------------------------
 *
 * La colonne « Date d'échéance » testait « $row->depotventes » — donc la relation
 * était DÉJÀ CHARGÉE — puis allait quand même rechercher la même ligne en base :
 *
 *     Depotvente::where('purchase_id', $row->id)->first();
 *
 * Mesuré sur une page de vingt-cinq achats ayant chacun un dépôt-vente :
 *
 *      avant : 34 requêtes        après : 9 requêtes
 *
 * Vingt-cinq requêtes exactement, soit une par ligne. La relation préchargée
 * répond sans toucher à la base.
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
 * requêtes se transpose, PAS leur durée : voir le rapport de refactorisation.
 */
class PurchaseTableQueryCountTest extends TestCase
{
    use DatabaseTransactions;

    /** Une page pleine, telle que l'écran l'affiche par défaut. */
    private const LIGNES_PAR_PAGE = 25;

    /**
     * Le plafond toléré.
     *
     * Le compte réel est de 9 : la pagination (comptage + page), les six
     * relations préchargées, et la résolution de la campagne. On laisse une marge
     * étroite — assez pour qu'une évolution légitime ne fasse pas rougir la suite,
     * trop faible pour qu'une requête par ligne passe inaperçue.
     */
    private const PLAFOND = 14;

    /**
     * ⚠️ LE NOMBRE DE REQUÊTES NE DOIT PAS DÉPENDRE DU NOMBRE DE LIGNES.
     *
     * On rend la colonne « Date d'échéance » pour chaque ligne de la page, comme
     * le fait le navigateur. Si ce test tombe avec un compte proche de 34, c'est
     * qu'une requête par ligne est revenue.
     */
    public function test_une_page_d_achats_ne_pose_pas_une_requete_par_ligne(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $campagne = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $delegue = User::factory()->create(['type' => 'delegue', 'agribusiness_id' => $coop->id]);

        // ⚠️ CHAQUE achat porte un dépôt-vente ET un sac : c'est la seule façon de
        // faire entrer la colonne dans sa branche coûteuse. Sans dépôt-vente, elle
        // sortait tout de suite et le défaut restait invisible.
        for ($i = 0; $i < self::LIGNES_PAR_PAGE; $i++) {
            $achat = Purchase::factory()
                ->byUser($delegue)
                ->forYear($campagne)
                ->forFarmer(Farmer::factory()->create())
                ->create(['reference' => 'CNT-' . $i]);

            DB::table('purchase_items')->insert([
                'id' => (string) Str::uuid(),
                'purchase_id' => $achat->id,
                'code' => 'SAC-' . $i,
                'weight' => 10,
                'amount' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('depotventes')->insert([
                'id' => (string) Str::uuid(),
                'agribusiness_id' => $coop->id,
                'farmer_id' => $achat->farmer_id,
                'purchase_id' => $achat->id,
                'due_date' => '2026-06-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $conseil = User::factory()->create(['type' => 'CONSEIL']);
        $this->actingAs($conseil);
        session(['speculation_id' => $cacao->id]);

        $table = new PurchaseTable();
        $colonne = $this->colonne($table, "Date d'échéance");

        DB::enableQueryLog();
        DB::flushQueryLog();

        $page = $table->query()->paginate(self::LIGNES_PAR_PAGE);

        foreach ($page as $achat) {
            $colonne->formatted($achat, $colonne);
        }

        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(self::LIGNES_PAR_PAGE, $page->items(), 'La page attendue n\'a pas été construite.');

        $this->assertLessThanOrEqual(
            self::PLAFOND,
            $requetes,
            sprintf(
                "Afficher %d achats a demandé %d requêtes : une requête par ligne est "
                    . 'probablement revenue dans une colonne.',
                self::LIGNES_PAR_PAGE,
                $requetes
            )
        );
    }

    /** La colonne portant ce libellé. */
    private function colonne(PurchaseTable $table, string $libelle)
    {
        foreach ($table->columns() as $colonne) {
            if ($colonne->text() === $libelle) {
                return $colonne;
            }
        }

        $this->fail("La colonne « {$libelle} » n'existe plus : ce test ne garde plus rien.");
    }
}
