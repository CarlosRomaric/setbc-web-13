<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::total_stock_loading() et
 * calculateActualStock().
 *
 * Règles figées :
 *  - total_stock_loading : somme des poids chargés de la coopérative sur la CAMPAGNE
 *    EN COURS, restreinte aux chargements « Terminé » ;
 *  - calculateActualStock : (poids acheté − poids chargé) / 1000, borné à 0,
 *    poids acheté = somme des purchase_items des achats des délégués (type 'delegue')
 *    de la coopérative ; restitué formaté à 3 décimales.
 *
 * Les deux termes portent sur la campagne en cours : la carte doit repartir de zéro
 * à l'ouverture d'une nouvelle campagne, pas cumuler l'historique. Ils doivent surtout
 * rester filtrés à l'identique — une campagne comptée d'un seul côté produirait une
 * soustraction entre deux périmètres différents.
 *
 * Le filtre de statut est le point sensible : un chargement encore « Démarré »,
 * « En attente » ou « En pause » n'est pas parti, sa marchandise est toujours au
 * magasin et doit donc rester dans le stock. Le fixture ci-dessous mélange
 * volontairement les deux cas pour que toute régression sur ce filtre casse le test.
 */
class ActualStockStatsTest extends TestCase
{
    use DatabaseTransactions;

    private User $delegue;

    /** Coopérative + délégué + 5000 chargés « Terminé » (+3000 ignorés) + 20000 achetés. */
    private function seedAndActAs(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $this->delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Deux chargements, dont un seul « Terminé » : seuls ses 5000 comptent,
        // les 3000 « En attente » restent en stock.
        foreach ([5000, 3000] as $i => $weight) {
            $chargement = Chargement::create([
                'user_id' => $this->delegue->id,
                'year_id' => $year->id,
                'speculation_id' => $cacao->id,
                'status' => $i === 0 ? 'Terminé' : 'En attente',
            ]);
            ChargementItem::create(['chargement_id' => $chargement->id, 'weight' => $weight]);
        }

        // Achat par le délégué : purchase_item de 20000 g.
        // Insertion directe (DB::table) plutôt que PurchaseItem::create : l'observer
        // PurchaseItemObserver diffère une mise à jour via register_shutdown_function,
        // incompatible avec le cycle de vie des tests (le callback s'exécuterait après
        // le rollback de la transaction). Les requêtes de stats lisent purchase_items
        // directement : l'état pertinent est identique.
        $purchase = Purchase::factory()->byUser($this->delegue)->forYear($year)->create();
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchase->id,
            'weight' => 20000,
            'amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->delegue);
    }

    public function test_total_stock_loading_ne_somme_que_les_chargements_termines(): void
    {
        $this->seedAndActAs();

        $total = (new StatsController())->total_stock_loading();

        // 5000 « Terminé » ; les 3000 « En attente » sont exclus.
        $this->assertEquals(5000, $total);
    }

    /**
     * Une campagne clôturée ne doit peser sur aucun des deux termes.
     *
     * On lui donne des volumes volontairement énormes : s'ils fuyaient côté achats
     * le stock exploserait, s'ils fuyaient côté chargements il tomberait à 0 par le
     * `max(0, ...)`. Dans les deux cas l'assertion casse.
     */
    public function test_une_campagne_passee_n_entre_dans_aucun_des_deux_termes(): void
    {
        $this->seedAndActAs();

        $passee = Year::factory()->past()->forSpeculation(
            Speculation::factory()->cacao()->create()
        )->create();

        $vieuxChargement = Chargement::create([
            'user_id' => $this->delegue->id,
            'year_id' => $passee->id,
            'speculation_id' => $passee->speculation_id,
            'status' => 'Terminé',
        ]);
        ChargementItem::create(['chargement_id' => $vieuxChargement->id, 'weight' => 900000]);

        $vieilAchat = Purchase::factory()->byUser($this->delegue)->forYear($passee)->create();
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $vieilAchat->id,
            'weight' => 800000,
            'amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $data = (new StatsController())->calculateActualStock()->getData(true);

        // Inchangé : (20000 - 5000) / 1000 = 15.000 tonnes.
        $this->assertSame('15.000', $data['result']);
    }

    public function test_actual_stock_est_achats_moins_chargements_en_tonnes(): void
    {
        $this->seedAndActAs();

        $data = (new StatsController())->calculateActualStock()->getData(true);

        // (20000 - 5000) / 1000 = 15.000 tonnes : le chargement « En attente »
        // n'est pas déduit, sa marchandise n'a pas quitté le magasin.
        $this->assertSame('15.000', $data['result']);
    }
}
