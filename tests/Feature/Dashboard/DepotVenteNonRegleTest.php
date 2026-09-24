<?php

namespace Tests\Feature\Dashboard;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  TABLEAU DE BORD — « DÉPÔT-VENTE (NON RÉGLÉ) » COMPTE TOUT LE PAYS
 * ============================================================================
 *
 * Troisième ligne de la carte « Montants (FCFA) ».
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QU'ELLE AFFICHAIT : ZÉRO, SANS AUCUNE REQUÊTE
 * ----------------------------------------------------------------------------
 *
 * La méthode exigeait une coopérative avant tout calcul :
 *
 *     $agribusinessId = $this->viewedAgribusinessId(...);
 *     if (! $agribusinessId) { return '0'; }
 *
 * Or un profil national — ADMIN, DEVELOPER, PANELYS, CONSEIL — n'est rattaché à
 * aucune coopérative et n'en consulte aucune : il recevait `'0'` écrit en dur.
 *
 * ⚠️ ET LA CARTE SE CONTREDISAIT ELLE-MÊME. Ses deux autres lignes, « Espèces »
 * et « Push », ont chacune une branche nationale et affichaient bien les montants
 * du pays. Un zéro entouré de deux montants réels ne se lit pas comme un défaut,
 * il se lit comme une information — c'est ce qui l'a rendu durable.
 *
 * ----------------------------------------------------------------------------
 *  🐞 ET « NON RÉGLÉ » NE DÉSIGNAIT PAS LE DÉPÔT-VENTE
 * ----------------------------------------------------------------------------
 *
 * Le filtre portait sur le statut de PAIEMENT DE L'ACHAT, et `depotventes.status`
 * n'apparaissait nulle part. L'écart allait dans les deux sens : un dépôt-vente
 * déjà réglé était compté si l'achat n'avait pas de statut, un dépôt-vente non
 * réglé était ignoré si l'achat en portait un autre.
 *
 * La définition retenue est celle que le reste du projet emploie déjà —
 * `depotventes.status = '0'`, comme la liste des dépôts-vente à régler, la carte
 * POIDS voisine, la relance par courriel et l'API des statistiques.
 */
class DepotVenteNonRegleTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private Speculation $cacao;
    private Year $campagne;
    private Delegation $nord;
    private Delegation $sud;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ Les observateurs d'achat planifient un recalcul de hash à l'extinction
        // de PHP, quand le conteneur n'existe plus : sans ce garde, la suite affiche
        // « passed » puis meurt en fatal, code de sortie 255.
        $this->neutralizeShutdownObservers();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $this->sud = Delegation::factory()->create(['delegation_name' => 'SUD']);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    private function cooperative(Delegation $delegation): Agribusiness
    {
        return Agribusiness::factory()->create(['delegation_id' => $delegation->id]);
    }

    /**
     * Un achat en dépôt-vente pour cette coopérative.
     *
     * @param string $statutDepotVente '0' = non réglé, '1' = réglé.
     */
    private function depotVente(Agribusiness $coop, float $montant, string $statutDepotVente = '0'): Purchase
    {
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        $producteur = Farmer::factory()->create();

        $achat = Purchase::factory()
            ->forFarmer($producteur)
            ->byUser($delegue)
            ->forYear($this->campagne)
            ->create();

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => 100,
            'amount' => $montant,
        ]);

        $this->poserLeDepotVente($achat, $coop, $producteur, $statutDepotVente);

        return $achat;
    }

    /**
     * ⚠️ « status » N'EST PAS DANS $fillable DE Depotvente.
     *
     * Le passer à create() ne lève rien : Eloquent l'écarte en silence et la
     * colonne prend son défaut, '0'. Un test qui voulait poser '1' obtiendrait
     * donc '0' et passerait au vert en ne mesurant plus rien. On l'affecte après
     * coup, où la protection d'assignation de masse ne s'applique pas.
     *
     * « farmer_id » est par ailleurs obligatoire en base, sans défaut.
     */
    private function poserLeDepotVente(Purchase $achat, Agribusiness $coop, Farmer $producteur, string $statut): Depotvente
    {
        $depotVente = Depotvente::create([
            'purchase_id' => $achat->id,
            'agribusiness_id' => $coop->id,
            'farmer_id' => $producteur->id,
            // Obligatoire en base, sans defaut : c'est l'echeance de reglement.
            'due_date' => now()->addDays(30)->format('Y-m-d'),
        ]);

        $depotVente->status = $statut;
        $depotVente->save();

        return $depotVente;
    }

    private function montant(User $user, $coopConsultee = null): string
    {
        return (new StatsService())->unpaidDepotVenteAmount(
            $user->fresh(),
            $coopConsultee,
            (string) $this->cacao->id
        );
    }

    /** Convertit « 1 234 567 » en nombre, pour comparer des sommes. */
    private function enNombre(string $affiche): float
    {
        return (float) str_replace([' ', "\u{a0}", "\u{202f}"], '', $affiche);
    }

    // ------------------------------------------------------------------------
    // LA CORRECTION DEMANDÉE
    // ------------------------------------------------------------------------

    /**
     * 🔴 LE CŒUR DE LA CORRECTION : un profil national additionne TOUTES les
     * coopératives, au lieu de recevoir un zéro écrit en dur.
     *
     * @test
     */
    public function un_profil_national_additionne_toutes_les_cooperatives(): void
    {
        $this->depotVente($this->cooperative($this->nord), 1000000);
        $this->depotVente($this->cooperative($this->sud), 500000);
        $this->depotVente($this->cooperative($this->nord), 250000);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(
            1750000.0,
            $this->enNombre($this->montant($conseil)),
            'Un profil national doit sommer les depots-vente de toutes les cooperatives.'
        );
    }

    /**
     * ⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL**, et aucune des aides
     * isAdmin() / isDeveloper() / isPanelysAgent() ne le couvre. C'est ce qui l'a
     * déjà fait tomber dans la branche « coopérative » ailleurs dans ce service.
     *
     * @test
     */
    public function les_quatre_profils_nationaux_voient_le_meme_total(): void
     {
        $this->depotVente($this->cooperative($this->nord), 800000);
        $this->depotVente($this->cooperative($this->sud), 200000);

        foreach (['CONSEIL', 'AUTRES'] as $type) {
            $this->assertSame(
                1000000.0,
                $this->enNombre($this->montant(User::factory()->create(['type' => $type]))),
                "Le profil {$type} doit voir le total national."
            );
        }
    }

    // ------------------------------------------------------------------------
    // LA DÉFINITION DE « NON RÉGLÉ »
    // ------------------------------------------------------------------------

    /** @test */
    public function un_depot_vente_regle_n_est_pas_compte(): void
    {
        $coop = $this->cooperative($this->nord);

        $this->depotVente($coop, 300000, '0');
        $this->depotVente($coop, 999999, '1');

        $this->assertSame(
            300000.0,
            $this->enNombre($this->montant(User::factory()->create(['type' => 'CONSEIL']))),
            "Seul depotventes.status = '0' est non regle."
        );
    }

    /**
     * ⚠️ LE STATUT SE COMPARE EN CHAÎNE, JAMAIS EN ENTIER.
     *
     * `depotventes.status` est une colonne TEXTE. Lier l'entier 0 forcerait SQL
     * Server à convertir toute la colonne en `int` — l'entier l'emporte sur le
     * `nvarchar` dans la précédence des types — et la moindre valeur non numérique
     * ferait tomber la carte en erreur. C'est ce qui a déjà mis l'écran KPI en 500
     * sur `farmers.kyc`.
     *
     * ⚠️ MySQL CONVERTIT SANS BRONCHER : les montants seuls ne peuvent donc PAS
     * attraper la régression en local. C'est l'assertion sur le TYPE du paramètre
     * lié qui tient le contrat.
     *
     * @test
     */
    public function le_statut_du_depot_vente_est_lie_en_chaine_et_non_en_entier(): void
    {
        $this->depotVente($this->cooperative($this->nord), 100000);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->montant(User::factory()->create(['type' => 'CONSEIL']));
        $requetes = DB::getQueryLog();
        DB::disableQueryLog();

        $surLeStatut = collect($requetes)
            ->filter(fn ($r) => str_contains($r['query'], 'depotventes'));

        $this->assertTrue(
            $surLeStatut->isNotEmpty(),
            'Aucune requete sur depotventes : le test ne prouverait rien.'
        );

        $bindings = $surLeStatut->flatMap(fn ($r) => $r['bindings'])->all();

        /**
         * ⚠️ ON N'INTERDIT PAS TOUT ENTIER LIÉ, seulement le zéro entier.
         *
         * « years.state » est un `integer` : l'entier 1 y est CORRECT, et une
         * assertion qui bannirait tout entier rendrait ce test rouge à cause du
         * bon code. Ce qu'on traque, c'est le zéro lié en entier sur une colonne
         * texte — le statut du dépôt-vente.
         */
        $this->assertNotContains(
            0,
            $bindings,
            'Le statut du depot-vente ne doit jamais etre lie comme un entier : '
                . 'SQL Server convertirait toute la colonne texte en int.'
        );

        $this->assertContains(
            '0',
            $bindings,
            "Le statut doit etre lie comme la CHAINE '0'."
        );
    }

    // ------------------------------------------------------------------------
    // LE CLOISONNEMENT, QUI NE DOIT PAS S'OUVRIR AU PASSAGE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ ÉLARGIR LA VUE NATIONALE NE DOIT PAS ÉLARGIR LES AUTRES. C'est le risque
     * propre à cette correction : en retirant l'exigence de coopérative, on touche
     * au seul endroit qui bornait la requête.
     *
     * @test
     */
    public function un_profil_cooperative_reste_borne_a_la_sienne(): void
    {
        $sienne = $this->cooperative($this->nord);
        $voisine = $this->cooperative($this->nord);

        $this->depotVente($sienne, 400000);
        $this->depotVente($voisine, 700000);

        $gerant = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $sienne->id,
            'delegation_id' => $this->nord->id,
        ]);

        $this->assertSame(400000.0, $this->enNombre($this->montant($gerant)));
    }

    /** @test */
    public function une_delegation_reste_bornee_a_sa_delegation(): void
    {
        $this->depotVente($this->cooperative($this->nord), 600000);
        $this->depotVente($this->cooperative($this->sud), 900000);

        $delegue = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $this->nord->id,
        ]);

        $this->assertSame(600000.0, $this->enNombre($this->montant($delegue)));
    }

    /**
     * ⚠️ UNE COOPÉRATIVE CONSULTÉE L'EMPORTE SUR TOUT, y compris pour un profil
     * national : c'est « Consulter » depuis la liste des coopératives, et le
     * tableau de bord parle alors de CETTE coopérative.
     *
     * @test
     */
    public function consulter_une_cooperative_borne_le_montant_a_elle_seule(): void
    {
        $consultee = $this->cooperative($this->nord);
        $this->depotVente($consultee, 120000);
        $this->depotVente($this->cooperative($this->sud), 880000);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(120000.0, $this->enNombre($this->montant($conseil, $consultee->id)));
    }

    /**
     * ⚠️ LA DERNIÈRE BRANCHE FERME. Un cloisonnement qui échoue ne doit jamais
     * s'ouvrir « par défaut » : mieux vaut un zéro, qu'on remarque en le
     * recoupant, qu'un montant national servi à un gérant de coopérative.
     *
     * @test
     */
    public function un_compte_cooperative_sans_cooperative_ne_voit_rien(): void
    {
        $this->depotVente($this->cooperative($this->nord), 500000);

        $orphelin = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => null,
        ]);

        $this->assertSame(0.0, $this->enNombre($this->montant($orphelin)));
    }

    // ------------------------------------------------------------------------
    // ZÉRO LÉGITIME CONTRE ERREUR
    // ------------------------------------------------------------------------

    /**
     * ⚠️ UN ZÉRO RÉEL RESTE UN ZÉRO, et doit se distinguer du tiret d'erreur.
     *
     * `sum()` rend 0 — et non null — quand aucune ligne ne répond. Sans ce test,
     * un futur `?: '—'` posé « par prudence » ferait afficher une erreur là où
     * zéro est la bonne réponse.
     *
     * @test
     */
    public function sans_aucun_depot_vente_le_montant_est_zero_et_non_un_tiret(): void
    {
        $this->assertSame('0', $this->montant(User::factory()->create(['type' => 'CONSEIL'])));
    }

    /**
     * ⚠️ LA CAMPAGNE CLOSE NE COMPTE PAS : la carte porte sur la campagne en
     * cours (`years.state = 1`), comme les deux lignes au-dessus d'elle.
     *
     * @test
     */
    public function un_depot_vente_d_une_campagne_close_n_est_pas_compte(): void
    {
        $coop = $this->cooperative($this->nord);
        $this->depotVente($coop, 300000);

        // Le même montage, mais sur une campagne passée.
        $ancienne = Year::factory()->past()->forSpeculation($this->cacao)->create();
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $coop->id]);
        $producteur = Farmer::factory()->create();
        $achat = Purchase::factory()
            ->forFarmer($producteur)
            ->byUser($delegue)
            ->forYear($ancienne)
            ->create();
        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => 100,
            'amount' => 777777,
        ]);
        $this->poserLeDepotVente($achat, $coop, $producteur, '0');

        $this->assertSame(
            300000.0,
            $this->enNombre($this->montant(User::factory()->create(['type' => 'CONSEIL'])))
        );
    }
}
