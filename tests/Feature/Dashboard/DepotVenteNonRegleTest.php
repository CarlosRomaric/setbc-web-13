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
 * ----------------------------------------------------------------------------
 *  LA DÉFINITION RETENUE : CELLE DE L'ÉCRAN DES ACHATS
 * ----------------------------------------------------------------------------
 *
 * Un achat est un dépôt-vente NON RÉGLÉ quand il porte une ligne dans
 * `depotventes` ET que son paiement n'a pas eu lieu — `purchases.status` à
 * « IMPAYE », NULL ou vide.
 *
 * C'est mot pour mot la règle de `backend/purchase/origin.blade.php` : sur
 * « IMPAYE » ou NULL avec un dépôt-vente, l'écran affiche « PAIEMENT NON
 * EFFECTUÉ » + « DEPOT VENTE » ; sur « PAYE », il affiche « PAIEMENT EFFECTUÉ ».
 * Le tableau de bord doit totaliser ce que cette liste montre.
 *
 * ⚠️ `depotventes.status` EXISTE, ET SERT AILLEURS — liste des dépôts-vente à
 * régler, carte POIDS voisine, relance par courriel. Les deux marqueurs sont
 * écrits ENSEMBLE au règlement, donc ils disent normalement la même chose ; mais
 * ce sont deux écritures séparées, sans transaction. Cette carte est une carte de
 * MONTANTS, à côté d'« Espèces » et « Push » : c'est le statut du PAIEMENT qui y
 * fait foi.
 *
 * ----------------------------------------------------------------------------
 *  🐞 ET LES MONTANTS ÉTAIENT MULTIPLIÉS
 * ----------------------------------------------------------------------------
 *
 * Un achat peut porter PLUSIEURS lignes dans `depotventes` — deux achats en
 * comptent 5 et 7 en base de développement. L'ancienne requête joignait la table,
 * donc multipliait chaque montant par ce nombre. Le zéro national l'a masqué, mais
 * les profils coopérative lisaient déjà un total gonflé.
 */
class DepotVenteNonRegleTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private Speculation $cacao;
    private Speculation $cafe;
    private Year $campagne;
    private Year $campagnePassee;
    private Year $campagneCafe;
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
        $this->cafe = Speculation::factory()->create(['speculation_name' => 'Cafe']);

        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();
        // ⚠️ Une campagne CLOSE : elle doit compter, désormais.
        $this->campagnePassee = Year::factory()->past()->forSpeculation($this->cacao)->create();
        $this->campagneCafe = Year::factory()->current()->forSpeculation($this->cafe)->create();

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
     * @param string|null $statutAchat      Le statut de PAIEMENT : null ou
     *                                      'IMPAYE' = non réglé, 'PAYE' = réglé.
     * @param int         $lignesDepotVente Combien de lignes dans `depotventes`.
     */
    private function depotVente(Agribusiness $coop, float $montant, $statutAchat = null, int $lignesDepotVente = 1): Purchase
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
            ->create(['status' => $statutAchat]);

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => 100,
            'amount' => $montant,
        ]);

        // ⚠️ Plusieurs lignes de dépôt-vente sur un même achat : c'est le cas qui
        // multipliait le montant quand la table était JOINTE.
        for ($i = 0; $i < $lignesDepotVente; $i++) {
            $this->poserLeDepotVente($achat, $coop, $producteur);
        }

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
    private function poserLeDepotVente(Purchase $achat, Agribusiness $coop, Farmer $producteur): Depotvente
    {
        return Depotvente::create([
            'purchase_id' => $achat->id,
            'agribusiness_id' => $coop->id,
            'farmer_id' => $producteur->id,
            // Obligatoire en base, sans defaut : c'est l'echeance de reglement.
            'due_date' => now()->addDays(30)->format('Y-m-d'),
        ]);
    }

    /** Le même achat, mais rattaché à une campagne précise. */
    private function depotVenteSurCampagne(Agribusiness $coop, float $montant, Year $campagne): Purchase
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $coop->id]);
        $producteur = Farmer::factory()->create();

        $achat = Purchase::factory()
            ->forFarmer($producteur)
            ->byUser($delegue)
            ->forYear($campagne)
            ->create(['status' => null]);

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => 100,
            'amount' => $montant,
        ]);

        $this->poserLeDepotVente($achat, $coop, $producteur);

        return $achat;
    }

    private function montant(User $user, $coopConsultee = null): string
    {
        return (new StatsService())->unpaidDepotVenteAmount(
            $user->fresh(),
            $coopConsultee,
            (string) $this->cacao->id
        );
    }

    /** Le sélecteur de produit sur « Tout ». */
    private function montantToutesSpeculations(User $user, $coopConsultee = null): string
    {
        return (new StatsService())->unpaidDepotVenteAmount($user->fresh(), $coopConsultee, 'tout');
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

    /**
     * ⚠️ LA RÈGLE EST CELLE DE L'ÉCRAN DES ACHATS : « IMPAYE » et NULL sont non
     * réglés, « PAYE » ne l'est pas. Voir origin.blade.php.
     *
     * @test
     */
    public function seuls_les_achats_non_payes_sont_comptes(): void
    {
        $coop = $this->cooperative($this->nord);

        $this->depotVente($coop, 300000, null);
        $this->depotVente($coop, 200000, 'IMPAYE');
        $this->depotVente($coop, 999999, 'PAYE');

        $this->assertSame(
            500000.0,
            $this->enNombre($this->montant(User::factory()->create(['type' => 'CONSEIL']))),
            "Un achat PAYE est regle : il ne doit pas etre compte."
        );
    }

    /**
     * 🔴 UN ACHAT N'EST COMPTÉ QU'UNE FOIS, MÊME AVEC PLUSIEURS DÉPÔTS-VENTE.
     *
     * L'ancienne requête JOIGNAIT `depotventes` : un achat portant sept lignes
     * voyait son montant compté sept fois. Deux achats sont dans ce cas en base de
     * développement, avec 5 et 7 lignes.
     *
     * @test
     */
    public function un_achat_a_plusieurs_depots_vente_n_est_compte_qu_une_fois(): void
    {
        $this->depotVente($this->cooperative($this->nord), 100000, null, 7);

        $this->assertSame(
            100000.0,
            $this->enNombre($this->montant(User::factory()->create(['type' => 'CONSEIL']))),
            'Sept lignes de depot-vente ne doivent pas multiplier le montant par sept.'
        );
    }

    /**
     * ⚠️ UN ACHAT SANS DÉPÔT-VENTE N'EST JAMAIS COMPTÉ, même impayé : la carte
     * parle des dépôts-vente, pas des impayés en général.
     *
     * @test
     */
    public function un_achat_impaye_sans_depot_vente_n_est_pas_compte(): void
    {
        $coop = $this->cooperative($this->nord);

        $this->depotVente($coop, 400000, 'IMPAYE');
        $this->depotVente($coop, 600000, 'IMPAYE', 0);

        $this->assertSame(
            400000.0,
            $this->enNombre($this->montant(User::factory()->create(['type' => 'CONSEIL'])))
        );
    }

    /**
     * 🔴 LE GROUPE DE « OU » NE DOIT PAS S'ÉCHAPPER DU CLOISONNEMENT.
     *
     * Les trois conditions de statut — IMPAYE, NULL, vide — sont reliées par OR.
     * Posées à plat, elles sortiraient du périmètre : en SQL, AND lie plus fort
     * que OR, et « coopérative = X AND statut = IMPAYE OR statut IS NULL »
     * rendrait les achats NULL de TOUTES les coopératives.
     *
     * ⚠️ CE TEST NE LIT PAS LA REQUÊTE, IL MET LA FUITE EN SCÈNE : une voisine
     * dont l'achat est à NULL, et un gérant borné à la sienne. Si le groupe
     * s'ouvrait, le montant de la voisine apparaîtrait.
     *
     * @test
     */
    public function le_groupe_de_statuts_ne_fait_pas_fuiter_une_autre_cooperative(): void
    {
        $sienne = $this->cooperative($this->nord);
        $voisine = $this->cooperative($this->nord);

        $this->depotVente($sienne, 100000, 'IMPAYE');
        $this->depotVente($voisine, 900000, null);

        $gerant = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $sienne->id,
            'delegation_id' => $this->nord->id,
        ]);

        $this->assertSame(
            100000.0,
            $this->enNombre($this->montant($gerant)),
            "Un achat NULL d'une autre cooperative ne doit jamais remonter."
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
     * 🔴 UNE CAMPAGNE CLOSE COMPTE AUSSI — C'EST LE SENS MÊME DE LA CARTE.
     *
     * Un dépôt-vente non réglé reste dû quand la campagne se ferme. Le borner à
     * `years.state = 1` faisait disparaître de l'écran une dette bien réelle, et
     * remettait le montant à zéro à chaque ouverture de campagne sans que rien
     * n'ait été payé.
     *
     * ⚠️ C'est la seule carte du tableau de bord dans ce cas, et c'est assumé :
     * les autres répondent à « combien sur cette campagne ? », celle-ci à
     * « combien reste-t-il dû ? ».
     *
     * @test
     */
    public function un_depot_vente_d_une_campagne_close_est_compte_aussi(): void
    {
        $coop = $this->cooperative($this->nord);

        $this->depotVente($coop, 300000);
        $this->depotVenteSurCampagne($coop, 700000, $this->campagnePassee);

        $this->assertSame(
            1000000.0,
            $this->enNombre($this->montant(User::factory()->create(['type' => 'CONSEIL']))),
            "Une dette d'une campagne close reste due : elle doit etre comptee."
        );
    }

    // ------------------------------------------------------------------------
    // LE SÉLECTEUR DE PRODUIT
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LA CARTE SUIT LE SÉLECTEUR DE PRODUIT, sur toutes les campagnes de la
     * spéculation choisie.
     *
     * @test
     */
    public function une_speculation_choisie_borne_a_ses_campagnes(): void
    {
        $coop = $this->cooperative($this->nord);

        $this->depotVente($coop, 300000);                                   // cacao, en cours
        $this->depotVenteSurCampagne($coop, 200000, $this->campagnePassee); // cacao, close
        $this->depotVenteSurCampagne($coop, 999999, $this->campagneCafe);   // café

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(
            500000.0,
            $this->enNombre($this->montant($conseil)),
            'Le cacao ne doit pas emporter les depots-vente du cafe.'
        );
    }

    /** @test */
    public function le_choix_tout_additionne_les_deux_speculations(): void
    {
        $coop = $this->cooperative($this->nord);

        $this->depotVente($coop, 300000);
        $this->depotVenteSurCampagne($coop, 200000, $this->campagneCafe);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $this->assertSame(
            500000.0,
            $this->enNombre($this->montantToutesSpeculations($conseil)),
            "« Tout » doit additionner le cacao ET le cafe."
        );
    }

    /**
     * ⚠️ SUR « TOUT », NI « years » NI « users » NE SONT JOINTES pour un profil
     * national : la requête porte sur tout l'historique, et chaque jointure
     * inutile y coûte un balayage de plus. Ce test lit la requête émise, seul
     * moyen de figer une propriété de performance.
     *
     * @test
     */
    public function la_requete_nationale_ne_joint_que_le_strict_necessaire(): void
    {
        $this->depotVente($this->cooperative($this->nord), 100000);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->montantToutesSpeculations(User::factory()->create(['type' => 'CONSEIL']));
        $requetes = DB::getQueryLog();
        DB::disableQueryLog();

        $somme = collect($requetes)->first(fn ($r) => str_contains($r['query'], 'depotventes'));

        $this->assertNotNull($somme, 'Aucune requete sur depotventes : le test ne prouverait rien.');

        foreach (['"users"', '`users`', ' users ', '"years"', '`years`', ' years '] as $jointure) {
            $this->assertStringNotContainsString(
                $jointure,
                $somme['query'],
                "La requete nationale « Tout » ne doit joindre ni users ni years."
            );
        }
    }
}
