<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\FarmerTable;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Services\Cooperative\CooperativeNonAgreee;
use App\Services\Farmer\FarmerExportService;
use App\Support\CampagnePeriode;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES CHIFFRES DE LA LISTE DES PRODUCTEURS — VALEURS ET COÛT
 * ============================================================================
 *
 * Trois colonnes de cet écran affichent des totaux : la quantité vendue sur la
 * campagne en cours, le montant réglé, et sa répartition PUSH / espèces.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS PROTÈGENT
 * ----------------------------------------------------------------------------
 *
 * Ces totaux étaient calculés **en PHP, ligne par ligne**, et chaque appel
 * relançait des requêtes :
 *
 *     totalAmountQuery($id)     -> Farmer::find($id), puis TOUS ses achats,
 *                                  puis les sacs de chacun
 *     totalPushAmountQuery($id) -> re-Farmer::find($id), et re-tous ses achats
 *     colonne « Quantité »      -> encore une requête sur les achats
 *
 * Soit, pour UNE ligne, un nombre de requêtes proportionnel au nombre d'achats
 * du producteur — et la page en affiche vingt-cinq. Ce que la base fait ici ne
 * dépend pas du million de producteurs en production, mais du contenu de la page ;
 * c'est pourtant ce qui la rendait lourde à chaque ouverture.
 *
 * Les totaux sont désormais calculés **par la base, en une seule requête**, dans
 * la requête de la liste. Deux exigences en découlent, et ce fichier tient les
 * deux :
 *
 *   1. **Les chiffres doivent être identiques** à ceux d'avant. On ne déplace pas
 *      un calcul d'argent sans le prouver.
 *   2. **Lire ces chiffres ne doit déclencher AUCUNE requête supplémentaire.**
 *      C'est la définition même du problème qu'on corrige ; sans ce test, un
 *      futur « petit ajout » dans une colonne réintroduirait le N+1 sans que rien
 *      ne le signale.
 */
class FarmerTableAggregatesTest extends TestCase
{
    use DatabaseTransactions;

    private Year $campagne;
    private User $admin;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ GetSelectedYear cherche la campagne EN COURS de la spéculation
        // « Cacao ». Sans elle, la colonne « Quantité vendue » n'a pas de campagne
        // de référence — et c'est un « property id on null » que l'on récolte.
        $cacao = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->campagne = Year::factory()->current()->forSpeculation($cacao)->create();

        $agribusiness = Agribusiness::factory()->create();

        $this->admin = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $agribusiness->id,
        ]);

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
        ]);

        // ⚠️ ON PAIE ICI, HORS MESURE, UN COÛT CONSTANT — SINON LE TEST MENT.
        //
        // Depuis que le back-office peut se replier sur la campagne précédente
        // (App\Support\CampagneVisible), toute résolution de campagne demande
        // « la coopérative de cet utilisateur est-elle fermée faute d'agrément ? ».
        // La réponse coûte UNE requête, UNE seule fois par requête HTTP : elle
        // est ensuite mémorisée sur le modèle et dans le service.
        //
        // Les deux mesures ci-dessous partagent le même processus et le même
        // objet $admin. Sans ce préchauffage, la PREMIÈRE mesure porterait ce
        // coût constant et la seconde non : le test conclurait à une variation
        // du coût avec le nombre de lignes là où il n'y en a aucune — l'exact
        // contraire de ce qu'il surveille.
        app(CooperativeNonAgreee::class)->pourUtilisateur($this->admin);
    }

    /**
     * Un achat, avec ses sacs.
     *
     * ⚠️ Les sacs sont insérés en SQL DIRECT, jamais via PurchaseItem::create().
     * L'observer du modèle programme un register_shutdown_function qui s'exécute
     * APRÈS le rollback de DatabaseTransactions : on récolte une erreur fatale
     * masquée (« ExceptionHandler is not instantiable », EXIT 255 alors que la
     * suite s'annonce verte). Piège connu, documenté dans la fiche de reprise.
     */
    private function achat(Farmer $farmer, int $amountPush, array $sacs, ?Year $year = null): Purchase
    {
        $purchase = Purchase::factory()
            ->forFarmer($farmer)
            ->byUser($this->delegue)
            ->forYear($year ?? $this->campagne)
            ->create(['amount_push' => $amountPush]);

        foreach ($sacs as [$weight, $amount]) {
            DB::table('purchase_items')->insert([
                'id' => (string) Str::uuid(),
                'purchase_id' => $purchase->id,
                'weight' => $weight,
                'amount' => $amount,
                'code' => 'SAC' . strtoupper(Str::random(6)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $purchase;
    }

    /** Les lignes telles que le tableau les produit, pour l'utilisateur connecté. */
    private function rows()
    {
        return Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->instance()
            ->query()
            ->get();
    }

    // ------------------------------------------------------------------------
    // LES VALEURS
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  🐞 LE MONTANT RÉGLÉ EST BORNÉ À LA CAMPAGNE — CE N'ÉTAIT PAS LE CAS
     * ============================================================================
     *
     * Il sommait TOUS les achats du producteur, campagnes confondues, quand la
     * colonne « Quantité vendue » d'à côté ne comptait que la campagne en cours.
     * Sur la même ligne, ces deux valeurs ne parlaient donc pas de la même
     * période — et aucune ne suivait le filtre de l'écran.
     *
     * Le périmètre a été aligné : c'est une décision métier, prise et assumée
     * (« toutes les valeurs agrégées doivent être calculées sur la campagne
     * et/ou la période sélectionnée »), pas un effet de bord d'optimisation.
     * L'historique complet reste accessible par « Toutes les campagnes ».
     */
    public function test_le_montant_regle_ne_compte_que_la_campagne_retenue(): void
    {
        $ancienne = Year::factory()->past()->create();
        $farmer = Farmer::factory()->create();

        $this->achat($farmer, 0, [[10, 1000], [5, 500]]);              // campagne en cours
        $this->achat($farmer, 0, [[20, 2000]], $ancienne);             // campagne passée

        $row = $this->rows()->firstWhere('id', $farmer->id);

        $this->assertSame(1500, (int) $row->paid_amount);
    }

    /**
     * Et l'historique complet reste atteignable : « Toutes les campagnes » retire
     * toute borne, sur la liste comme sur les totaux.
     */
    public function test_toutes_les_campagnes_somment_l_historique_complet(): void
    {
        $ancienne = Year::factory()->past()->create();
        $farmer = Farmer::factory()->create();

        $this->achat($farmer, 0, [[10, 1000], [5, 500]]);
        $this->achat($farmer, 0, [[20, 2000]], $ancienne);

        $row = Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->set('advancedFilters', ['year_id' => FarmerTable::TOUTES_CAMPAGNES])
            ->instance()
            ->query()
            ->get()
            ->firstWhere('id', $farmer->id);

        $this->assertSame(3500, (int) $row->paid_amount);
        $this->assertSame(35, (int) $row->sold_weight);
    }

    /**
     * La quantité vendue, elle, ne compte QUE la campagne en cours — c'est ce que
     * faisait la colonne, en filtrant sur year_id.
     */
    public function test_la_quantite_vendue_ne_compte_que_la_campagne_en_cours(): void
    {
        $ancienne = Year::factory()->past()->create();
        $farmer = Farmer::factory()->create();

        $this->achat($farmer, 0, [[10, 1000], [5, 500]]);
        $this->achat($farmer, 0, [[20, 2000]], $ancienne);

        $row = $this->rows()->firstWhere('id', $farmer->id);

        $this->assertSame(15, (int) $row->sold_weight);
    }

    /** Le montant PUSH = la somme de purchases.amount_push, toutes campagnes. */
    public function test_le_montant_push_somme_la_colonne_des_achats(): void
    {
        $farmer = Farmer::factory()->create();

        $this->achat($farmer, 700, [[10, 1000]]);
        $this->achat($farmer, 300, [[5, 500]]);

        $row = $this->rows()->firstWhere('id', $farmer->id);

        $this->assertSame(1000, (int) $row->push_amount);
        // La part espèces affichée est la différence : 1500 réglés − 1000 en PUSH.
        $this->assertSame(500, (int) $row->paid_amount - (int) $row->push_amount);
    }

    /** Un producteur sans aucun achat affiche 0, et non NULL ni une erreur. */
    public function test_un_producteur_sans_achat_affiche_zero_partout(): void
    {
        // Il faut au moins un achat pour être visible de la coopérative, mais un
        // achat SANS sac : c'est le cas d'un terminal qui n'a pas encore synchronisé.
        $farmer = Farmer::factory()->create();
        $this->achat($farmer, 0, []);

        $row = $this->rows()->firstWhere('id', $farmer->id);

        $this->assertSame(0, (int) $row->sold_weight);
        $this->assertSame(0, (int) $row->paid_amount);
        $this->assertSame(0, (int) $row->push_amount);
    }

    /**
     * Les totaux d'un producteur ne comptent QUE ses propres achats. Une somme qui
     * déborde sur le voisin est le genre d'erreur qu'une jointure mal fermée
     * produit, et que personne ne remarque avant une réclamation.
     */
    public function test_les_totaux_ne_debordent_pas_d_un_producteur_a_l_autre(): void
    {
        $a = Farmer::factory()->create();
        $b = Farmer::factory()->create();

        $this->achat($a, 100, [[10, 1000]]);
        $this->achat($b, 900, [[70, 7000]]);

        $rows = $this->rows();

        $this->assertSame(1000, (int) $rows->firstWhere('id', $a->id)->paid_amount);
        $this->assertSame(100, (int) $rows->firstWhere('id', $a->id)->push_amount);
        $this->assertSame(7000, (int) $rows->firstWhere('id', $b->id)->paid_amount);
        $this->assertSame(900, (int) $rows->firstWhere('id', $b->id)->push_amount);
    }

    // ------------------------------------------------------------------------
    // LE COÛT
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI EMPÊCHE LE N+1 DE REVENIR.
     *
     * Une fois les lignes chargées, lire les trois totaux ne doit provoquer AUCUNE
     * requête. Si quelqu'un remet un appel de modèle dans une colonne (« juste
     * pour cette petite valeur »), ce test devient rouge — et c'est exactement son
     * rôle, parce que rien d'autre ne le signalerait avant la production.
     */
    public function test_lire_les_totaux_ne_declenche_aucune_requete_supplementaire(): void
    {
        foreach (range(1, 5) as $i) {
            $farmer = Farmer::factory()->create();
            $this->achat($farmer, 100 * $i, [[10, 1000], [5, 500]]);
        }

        $rows = $this->rows();
        $this->assertCount(5, $rows);

        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach ($rows as $row) {
            $row->sold_weight;
            $row->paid_amount;
            $row->push_amount;
        }

        $requetes = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(
            0,
            $requetes,
            "Lire les totaux a déclenché " . count($requetes) . " requête(s) : le N+1 est de retour."
        );
    }

    /**
     * Le nombre de requêtes ne doit pas dépendre du nombre de producteurs affichés.
     *
     * C'est la formulation la plus honnête du problème : ce n'est pas « c'est
     * lent », c'est « le coût grandit avec la page ». On compare donc une page
     * d'un producteur à une page de six.
     */
    public function test_le_nombre_de_requetes_ne_depend_pas_du_nombre_de_lignes(): void
    {
        $premier = Farmer::factory()->create();
        $this->achat($premier, 100, [[10, 1000]]);

        $avec1 = $this->compterRequetesDuTableau();

        foreach (range(1, 5) as $i) {
            $farmer = Farmer::factory()->create();
            $this->achat($farmer, 100, [[10, 1000], [5, 500]]);
        }

        $avec6 = $this->compterRequetesDuTableau();

        $this->assertSame(
            $avec1,
            $avec6,
            "Le nombre de requêtes passe de {$avec1} à {$avec6} quand la page grandit : le coût suit encore les lignes."
        );
    }

    // ------------------------------------------------------------------------
    // L'EXPORT EXCEL
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI EMPÊCHE L'EXPORT DE REDEVENIR INEXPLOITABLE.
     *
     * L'export n'est PAS paginé : il traverse tout le périmètre de l'utilisateur.
     * Une seule requête de trop par ligne y devient donc une requête par
     * producteur exporté — des millions, pour un administrateur en production.
     *
     * Le piège est que cursor() **n'applique pas** le préchargement des relations
     * (Eloquent ne peut pas précharger ce qu'il ne tient jamais en entier). Un
     * « $row->agribusiness->delegation » dans la boucle repart donc en base à
     * chaque tour, sans que rien ne le signale — et sur SQL Server, interroger la
     * base pendant qu'un curseur est ouvert échoue carrément.
     *
     * On compare donc un export d'un producteur à un export de six : le nombre de
     * requêtes doit être IDENTIQUE.
     */
    public function test_l_export_ne_declenche_pas_de_requete_par_ligne(): void
    {
        $premier = Farmer::factory()->create();
        $this->achat($premier, 100, [[10, 1000]]);

        $avec1 = $this->compterRequetesDeLExport();

        foreach (range(1, 5) as $i) {
            $farmer = Farmer::factory()->create();
            $this->achat($farmer, 100, [[10, 1000], [5, 500]]);
        }

        $avec6 = $this->compterRequetesDeLExport();

        $this->assertSame(
            $avec1,
            $avec6,
            "L'export passe de {$avec1} à {$avec6} requêtes quand on ajoute 5 producteurs : "
                . "le coût suit les lignes, l'export ne finira pas en production."
        );
    }

    /**
     * Les deux valeurs que l'export est seul à afficher — la délégation et le
     * quota — doivent rester justes après leur passage en sous-requêtes.
     *
     * Déplacer un calcul sans vérifier ce qu'il produit, c'est déplacer un bug.
     */
    public function test_l_export_reprend_la_delegation_et_le_quota(): void
    {
        $delegation = \App\Models\Delegation::factory()->create(['delegation_name' => 'DELEGATION NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();

        $farmer = Farmer::factory()->forAgribusiness($coop)->create();
        $this->achat($farmer, 0, [[10, 1000]]);

        DB::table('quota_farmers')->insert([
            'id' => (string) Str::uuid(),
            'farmer_id' => $farmer->id,
            'year_id' => $this->campagne->id,
            'quota' => 42,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lignes = $this->lignesExport();

        $ligne = collect($lignes)->firstWhere('Matricule', $farmer->identifier);

        $this->assertNotNull($ligne, "Le producteur n'apparaît pas dans l'export.");
        $this->assertSame('DELEGATION NORD', $ligne['Département/Délégation']);
        $this->assertSame('10 / 42', $ligne['Qte vendue /Quota']);
    }

    /** Un producteur sans quota saisi affiche 0, comme le faisait getQuotaFarmers(). */
    public function test_l_export_affiche_zero_quand_aucun_quota_n_est_saisi(): void
    {
        $farmer = Farmer::factory()->create();
        $this->achat($farmer, 0, [[10, 1000]]);

        $lignes = $this->lignesExport();

        $ligne = collect($lignes)->firstWhere('Matricule', $farmer->identifier);

        $this->assertSame('10 / 0', $ligne['Qte vendue /Quota']);
        // Sans coopérative rattachée, la cellule affiche un tiret, pas « vide ».
        $this->assertSame('-', $ligne['Département/Délégation']);
    }

    /**
     * Les lignes du fichier, produites par le MÊME service que l'export réel.
     *
     * ⚠️ On ne passe plus par le composant Livewire : l'export ne vit plus dans
     * l'écran. C'est tout l'objet du déplacement — le fichier et l'écran partent
     * désormais de la même requête (FarmerListService), ce qui rend impossible
     * l'écart qu'ils avaient. Voir FarmerExportService.
     */
    private function lignesExport(): array
    {
        return (new FarmerExportService($this->admin, CampagnePeriode::pour($this->campagne->id)))->rows();
    }

    /** Compte les requêtes nécessaires pour produire l'export complet. */
    private function compterRequetesDeLExport(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->lignesExport();

        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    /** Compte les requêtes nécessaires pour produire les lignes ET lire leurs totaux. */
    private function compterRequetesDuTableau(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach ($this->rows() as $row) {
            $row->sold_weight;
            $row->paid_amount;
            $row->push_amount;
        }

        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }
}
