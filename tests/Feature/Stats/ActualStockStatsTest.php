<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Purchase;
use App\Models\Sealed;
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
 *  - total_stock_loading : somme des poids chargés de la coopérative en chargements
 *    « Terminé », restreinte aux SACS ACHETÉS SUR LA CAMPAGNE EN COURS ;
 *  - calculateActualStock : (poids acheté − poids chargé) / 1000, borné à 0,
 *    poids acheté = somme des purchase_items des achats des délégués (type 'delegue')
 *    de la coopérative sur la campagne en cours ; restitué formaté à 3 décimales.
 *
 * La campagne se lit sur l'ACHAT des deux côtés. Le chemin sac chargé → achat est
 * celui du module chargement : chargement_items.sealed_id → sealeds.code →
 * purchase_items.code. Lire la campagne sur le chargement était faux : le premier
 * camion d'une campagne emporte le reliquat de la précédente, et ce reliquat venait
 * se retrancher d'achats qui ne le contenaient pas — stock à 0, magasin plein.
 *
 * Le filtre de statut est l'autre point sensible : un chargement encore « Démarré »,
 * « En attente » ou « En pause » n'est pas parti, sa marchandise est toujours au
 * magasin et doit donc rester dans le stock. Le fixture ci-dessous mélange
 * volontairement les deux cas pour que toute régression sur ce filtre casse le test.
 */
class ActualStockStatsTest extends TestCase
{
    use DatabaseTransactions;

    private User $delegue;

    private Year $campagne;

    private Speculation $cacao;

    /** Coopérative + délégué + 5000 chargés « Terminé » (+3000 ignorés) + 20000 achetés. */
    private function seedAndActAs(): void
    {
        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $coop = Agribusiness::factory()->create();
        $this->delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achat par le délégué sur la campagne en cours : trois sacs, 20000 g en tout.
        $achat = $this->achat($this->campagne);
        $sacs = [
            $this->sac($achat, 5000),
            $this->sac($achat, 3000),
            $this->sac($achat, 12000),
        ];

        // Deux chargements, dont un seul « Terminé » : seuls ses 5000 comptent,
        // les 3000 « En attente » restent en stock.
        foreach (['Terminé' => $sacs[0], 'En attente' => $sacs[1]] as $statut => $sac) {
            $chargement = $this->chargement($this->campagne, $statut);
            $this->charge($chargement, $sac);
        }

        $this->actingAs($this->delegue);
    }

    private function achat(Year $campagne): Purchase
    {
        return Purchase::factory()->byUser($this->delegue)->forYear($campagne)->create();
    }

    /**
     * Un sac (purchase_item) de cet achat, avec son scellé. Retourne le scellé, qui
     * est ce que le chargement référence.
     *
     * Insertion directe (DB::table) plutôt que PurchaseItem::create : l'observer
     * PurchaseItemObserver diffère une mise à jour via register_shutdown_function,
     * incompatible avec le cycle de vie des tests (le callback s'exécuterait après
     * le rollback de la transaction). Les requêtes de stats lisent purchase_items
     * directement : l'état pertinent est identique.
     */
    private function sac(Purchase $achat, int $poids): Sealed
    {
        $scelle = Sealed::factory()->used()->create();

        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => $scelle->code,
            'weight' => $poids,
            'amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $scelle;
    }

    private function chargement(Year $campagne, string $statut): Chargement
    {
        return Chargement::factory()
            ->byUser($this->delegue)
            ->forYear($campagne)
            ->withStatus($statut)
            ->create();
    }

    /** Le sac part dans ce chargement, au poids constaté au chargement. */
    private function charge(Chargement $chargement, Sealed $scelle, ?float $poids = null): void
    {
        $poids = $poids ?? DB::table('purchase_items')->where('code', $scelle->code)->value('weight');

        ChargementItem::create([
            'chargement_id' => $chargement->id,
            'sealed_id' => $scelle->id,
            'weight' => $poids,
        ]);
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

        $vieuxSac = $this->sac($this->achat($passee), 800000);
        $this->charge($this->chargement($passee, 'Terminé'), $vieuxSac, 900000);

        $data = (new StatsController())->calculateActualStock()->getData(true);

        // Inchangé : (20000 - 5000) / 1000 = 15.000 tonnes.
        $this->assertSame('15.000', $data['result']);
    }

    /**
     * Le reliquat de la campagne précédente, chargé sur un camion de la campagne
     * en cours, ne se retranche pas des achats de la campagne en cours.
     *
     * Cas réel (SC080983, septembre 2026) : 26,7 T achetées en 2025-2026 sont
     * parties le 11/09/2026 dans un chargement rattaché à 2026-2027. Lues sur la
     * campagne du chargement, elles rendaient le stock négatif, donc 0 à l'écran,
     * alors que le magasin contenait bien les achats de la nouvelle campagne.
     */
    public function test_le_reliquat_de_la_campagne_passee_charge_cette_campagne_n_est_pas_retranche(): void
    {
        $this->seedAndActAs();

        $passee = Year::factory()->past()->forSpeculation($this->cacao)->create();
        $reliquat = $this->sac($this->achat($passee), 900000);

        // Camion de la campagne EN COURS, chargé du reliquat.
        $this->charge($this->chargement($this->campagne, 'Terminé'), $reliquat);

        $this->assertEquals(5000, (new StatsController())->total_stock_loading());

        $data = (new StatsController())->calculateActualStock()->getData(true);

        // Toujours (20000 - 5000) / 1000, et non max(0, 20000 - 905000) = 0.
        $this->assertSame('15.000', $data['result']);
    }

    /**
     * Le poids retranché est celui constaté au chargement, pas celui de l'achat :
     * c'est ce qui est réellement parti du magasin.
     */
    public function test_le_poids_retranche_est_celui_constate_au_chargement(): void
    {
        $this->seedAndActAs();

        // Le sac de 12000 part, pesé 12100 au camion.
        $sac = Sealed::whereIn('code', DB::table('purchase_items')->where('weight', 12000)->pluck('code'))->first();
        $this->charge($this->chargement($this->campagne, 'Terminé'), $sac, 12100);

        $this->assertEquals(17100, (new StatsController())->total_stock_loading());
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
