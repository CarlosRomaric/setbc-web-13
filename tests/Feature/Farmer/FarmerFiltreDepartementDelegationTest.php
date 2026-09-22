<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\AdvancedFarmerFilter;
use App\Http\Livewire\Farmer\FarmerTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  PRODUCTEURS — DÉPARTEMENT EN LISTE, ET UNE DÉLÉGATION QUI LA COMMANDE
 * ============================================================================
 *
 * Sur la recherche multicritère des producteurs :
 *
 *   1. « Département » est une liste déroulante alimentée par le RÉFÉRENTIEL
 *      « departements », et non plus une case de texte libre ;
 *   2. un critère « Délégation régionale » s'y ajoute ;
 *   3. choisir la délégation d'abord RÉDUIT la liste des départements à ceux
 *      qui lui appartiennent.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE PIÈGE DE SCHÉMA QUI COMMANDE TOUT CE FICHIER
 * ----------------------------------------------------------------------------
 *
 * « departements.delegation_id » NE CONTIENT PAS la clé primaire de la
 * délégation. Il contient son « identifier » — un code court, « 07 » pour DIVO —
 * alors que la clé primaire est un UUID. La migration déclare pourtant une clé
 * étrangère vers « delegations.id ».
 *
 * Joindre sur « id » ne lève AUCUNE erreur : la jointure ne ramène rien, et
 * l'écran affiche une liste de départements vide qu'on prend pour une absence de
 * données. C'est ce que garde le premier test de la cascade.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI LE FILTRE NE PASSE PAS PAR « farmers.delegation »
 * ----------------------------------------------------------------------------
 *
 * La colonne existe, et elle est incomplète : 33 386 producteurs sur 248 034 à
 * NULL en base de développement. Pour la seule délégation de DIVO, filtrer
 * dessus rend 19 641 producteurs là où le référentiel en rattache 22 994 — plus
 * de trois mille producteurs, pourtant pourvus d'un département, absents d'une
 * liste censée montrer leur délégation.
 *
 * Le filtre passe donc par les DÉPARTEMENTS de la délégation, ce qui donne au
 * passage la même définition que la liste déroulante de l'écran. Deux
 * définitions concurrentes de « appartenir à une délégation » finiraient
 * immanquablement par diverger.
 */
class FarmerFiltreDepartementDelegationTest extends TestCase
{
    use DatabaseTransactions;

    private Delegation $divo;
    private Delegation $soubre;
    private Year $campagne;
    private User $conseil;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        $speculation = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($speculation)->create();

        // ⚠️ « identifier » est la valeur que porte departements.delegation_id.
        $this->divo = Delegation::factory()->create([
            'delegation_name' => 'DIVO',
            'identifier' => 'T07',
        ]);

        $this->soubre = Delegation::factory()->create([
            'delegation_name' => 'SOUBRE',
            'identifier' => 'T09',
        ]);

        $this->departement('LAKOTA', $this->divo);
        $this->departement('GUITRY', $this->divo);
        $this->departement('BUYO', $this->soubre);

        // CONSEIL : profil NATIONAL. Il voit toutes les délégations, et c'est à
        // lui que le critère est proposé.
        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        $coop = Agribusiness::factory()->create(['delegation_id' => $this->divo->id]);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        session()->put('year_id', $this->campagne->id);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    private function departement(string $nom, Delegation $delegation): Departement
    {
        return Departement::create([
            'name' => $nom,
            // ⚠️ L'« identifier », pas l'« id ». Voir l'en-tête de classe.
            'delegation_id' => $delegation->identifier,
        ]);
    }

    /**
     * Un producteur VISIBLE : le cloisonnement de cet écran passe par l'ACHAT,
     * pas par farmers.agribusiness_id. Créer le producteur ne suffit pas.
     */
    private function producteur(string $departement, $delegationNom = null): Farmer
    {
        $farmer = Farmer::factory()->create([
            'departement' => $departement,
            'delegation' => $delegationNom,
        ]);

        Purchase::factory()
            ->forFarmer($farmer)
            ->byUser($this->delegue)
            ->forYear($this->campagne)
            ->create();

        return $farmer;
    }

    /** Les départements des producteurs rendus par l'écran pour ces critères. */
    private function departementsAffiches(array $criteres, ?User $user = null): array
    {
        $composant = Livewire::actingAs($user ?: $this->conseil)->test(FarmerTable::class);

        if ($criteres !== []) {
            $composant->set('advancedFilters', $criteres);
        }

        return $composant->instance()->query()->get()->pluck('departement')->sort()->values()->all();
    }

    private function panneau(?User $user = null)
    {
        return Livewire::actingAs($user ?: $this->conseil)->test(AdvancedFarmerFilter::class);
    }

    // ------------------------------------------------------------------------
    // LA LISTE DÉROULANTE DES DÉPARTEMENTS
    // ------------------------------------------------------------------------

    /** @test */
    public function les_departements_proposes_viennent_du_referentiel(): void
    {
        $options = $this->panneau()->instance()->optionsDepartements();

        // Le référentiel, et non les valeurs présentes chez les producteurs :
        // aucun producteur n'a encore été créé ici.
        foreach (['LAKOTA', 'GUITRY', 'BUYO'] as $attendu) {
            $this->assertArrayHasKey($attendu, $options);
        }

        $this->assertArrayHasKey('', $options, "L'option vide doit exister pour relâcher le critère.");
    }

    /**
     * ⚠️ LA CLÉ DE L'OPTION EST LE NOM, pas l'identifiant de la ligne.
     *
     * « farmers.departement » recopie le libellé du département, il ne le
     * référence pas. Une option portant l'id ne filtrerait rien — et ne lèverait
     * aucune erreur : la liste reviendrait simplement vide.
     *
     * @test
     */
    public function la_valeur_de_l_option_est_le_nom_du_departement(): void
    {
        $options = $this->panneau()->instance()->optionsDepartements();

        $this->assertSame('LAKOTA', $options['LAKOTA']);
    }

    // ------------------------------------------------------------------------
    // LA CASCADE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI GARDE LE PIÈGE DE SCHÉMA. Si la jointure repassait un jour
     * sur « delegations.id », cette liste serait VIDE — sans erreur.
     *
     * @test
     */
    public function choisir_une_delegation_reduit_la_liste_des_departements(): void
    {
        $options = $this->panneau()
            ->call('addFilter', 'delegation')
            ->set('filterValues.delegation', $this->divo->id)
            ->instance()
            ->optionsDepartements();

        $this->assertArrayHasKey('LAKOTA', $options);
        $this->assertArrayHasKey('GUITRY', $options);
        $this->assertArrayNotHasKey(
            'BUYO',
            $options,
            "BUYO appartient a SOUBRE : il ne doit pas etre propose sous DIVO."
        );
    }

    /**
     * ⚠️ CHANGER DE DÉLÉGATION DOIT INVALIDER LE DÉPARTEMENT DÉJÀ CHOISI.
     *
     * Sans cela, la valeur disparaît de la liste déroulante mais RESTE dans
     * filterValues et part au filtrage : l'utilisateur lit « Tous les
     * départements » et reçoit les producteurs d'un seul, sans aucun signal.
     *
     * @test
     */
    public function changer_de_delegation_efface_un_departement_devenu_invalide(): void
    {
        $composant = $this->panneau()
            ->call('addFilter', 'delegation')
            ->call('addFilter', 'departement')
            ->set('filterValues.delegation', $this->divo->id)
            ->set('filterValues.departement', 'LAKOTA');

        $this->assertSame('LAKOTA', $composant->get('filterValues.departement'));

        $composant->set('filterValues.delegation', $this->soubre->id);

        $this->assertSame(
            '',
            $composant->get('filterValues.departement'),
            "LAKOTA n'appartient pas a SOUBRE : le departement doit etre relache."
        );
    }

    /** @test */
    public function un_departement_encore_valide_survit_au_changement(): void
    {
        $this->departement('LAKOTA-BIS', $this->soubre);

        $composant = $this->panneau()
            ->call('addFilter', 'delegation')
            ->call('addFilter', 'departement')
            ->set('filterValues.delegation', $this->soubre->id)
            ->set('filterValues.departement', 'BUYO')
            ->set('filterValues.delegation', $this->soubre->id);

        $this->assertSame('BUYO', $composant->get('filterValues.departement'));
    }

    // ------------------------------------------------------------------------
    // LE FILTRAGE
    // ------------------------------------------------------------------------

    /** @test */
    public function le_critere_de_delegation_retient_ses_departements(): void
    {
        $this->producteur('LAKOTA', 'DIVO');
        $this->producteur('BUYO', 'SOUBRE');

        $affiches = $this->departementsAffiches(['delegation' => $this->divo->id]);

        $this->assertSame(['LAKOTA'], $affiches);
    }

    /**
     * 🔴 LE CŒUR DU CHOIX D'IMPLÉMENTATION.
     *
     * Ce producteur a un département de DIVO mais sa colonne « delegation » est
     * vide — c'est le cas de 33 386 producteurs sur 248 034 en base de
     * développement. Un filtre écrit sur « farmers.delegation » le ferait
     * disparaître d'une liste qui doit le contenir.
     *
     * @test
     */
    public function un_producteur_sans_delegation_renseignee_est_quand_meme_retenu(): void
    {
        $this->producteur('GUITRY', null);

        $this->assertSame(
            ['GUITRY'],
            $this->departementsAffiches(['delegation' => $this->divo->id]),
            "Le filtre doit passer par le referentiel, pas par farmers.delegation."
        );
    }

    /**
     * ⚠️ LE DÉPARTEMENT SE COMPARE À L'IDENTIQUE, PAS EN « COMMENCE PAR ».
     *
     * Il était traité comme du texte libre, parce qu'il se saisissait au
     * clavier. Devenu une liste, il reçoit un nom exact — et un « like BUYO% »
     * ramènerait aussi BUYOKRO, un département voisin que personne n'a demandé.
     *
     * @test
     */
    public function le_departement_ne_ramene_pas_ses_homonymes_par_prefixe(): void
    {
        $this->departement('BUYOKRO', $this->soubre);

        $this->producteur('BUYO', 'SOUBRE');
        $this->producteur('BUYOKRO', 'SOUBRE');

        $this->assertSame(
            ['BUYO'],
            $this->departementsAffiches(['departement' => 'BUYO'])
        );
    }

    /** @test */
    public function delegation_et_departement_se_combinent_en_et(): void
    {
        $this->producteur('LAKOTA', 'DIVO');
        $this->producteur('GUITRY', 'DIVO');
        $this->producteur('BUYO', 'SOUBRE');

        $this->assertSame(
            ['LAKOTA'],
            $this->departementsAffiches([
                'delegation' => $this->divo->id,
                'departement' => 'LAKOTA',
            ])
        );
    }

    /**
     * ⚠️ UNE DÉLÉGATION INCONNUE NE DOIT PAS OUVRIR LA LISTE.
     *
     * Ignorer un critère qu'on ne sait pas résoudre afficherait la liste entière
     * sous un filtre que l'utilisateur croit appliqué. La branche ferme.
     *
     * @test
     */
    public function une_delegation_inconnue_ne_rend_aucun_producteur(): void
    {
        $this->producteur('LAKOTA', 'DIVO');

        $this->assertSame([], $this->departementsAffiches(['delegation' => 'inexistante']));
    }

    /** @test */
    public function sans_critere_la_liste_reste_complete(): void
    {
        $this->producteur('LAKOTA', 'DIVO');
        $this->producteur('BUYO', 'SOUBRE');

        $this->assertSame(['BUYO', 'LAKOTA'], $this->departementsAffiches([]));
    }

    // ------------------------------------------------------------------------
    // QUI VOIT LE CRITÈRE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ **LE CONSEIL DOIT AVOIR LE FILTRE DE DÉLÉGATION.** C'est un profil
     * NATIONAL, il voit toutes les délégations et se range avec l'administrateur,
     * le développeur et l'agent Panelys. Le profil borné à UNE délégation, c'est
     * DELEGATION. Les deux se ressemblent dans le code et n'ont pas le même
     * périmètre.
     *
     * @test
     */
    public function le_conseil_se_voit_proposer_la_delegation(): void
    {
        $this->assertArrayHasKey(
            'delegation',
            $this->panneau()->instance()->criteresProposes()
        );
    }

    /** @test */
    public function un_profil_borne_a_sa_delegation_ne_se_la_voit_pas_proposer(): void
    {
        $delegue = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $this->divo->id,
        ]);

        $criteres = $this->panneau($delegue)->instance()->criteresProposes();

        $this->assertArrayNotHasKey('delegation', $criteres);
        $this->assertArrayHasKey('departement', $criteres, 'Le departement, lui, reste propose.');
    }

    /**
     * ⚠️ ET SA LISTE DE DÉPARTEMENTS RESTE BORNÉE À SA DÉLÉGATION.
     *
     * Le critère ne lui est pas proposé, mais sa liste déroulante doit quand
     * même se limiter : lui proposer les 81 départements du pays reviendrait à
     * lui offrir 79 filtres qui ne rendront jamais rien.
     *
     * @test
     */
    public function un_profil_borne_ne_voit_que_les_departements_de_sa_delegation(): void
    {
        $delegue = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $this->divo->id,
        ]);

        $options = $this->panneau($delegue)->instance()->optionsDepartements();

        $this->assertArrayHasKey('LAKOTA', $options);
        $this->assertArrayNotHasKey('BUYO', $options);
    }

    // ------------------------------------------------------------------------
    // CE QUI VOYAGE JUSQU'AU TABLEAU
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LES CLÉS ÉMISES SONT CELLES QUE LE SERVICE LIT. Une clé renommée d'un
     * seul côté ne lève RIEN : le critère est ignoré, et l'écran montre un
     * périmètre plus large que celui demandé — sans le dire.
     *
     * @test
     */
    public function le_panneau_emet_les_cles_attendues(): void
    {
        $this->panneau()
            ->call('addFilter', 'delegation')
            ->call('addFilter', 'departement')
            ->set('filterValues.delegation', $this->divo->id)
            ->set('filterValues.departement', 'LAKOTA')
            ->call('applyFilters')
            ->assertEmitted('applyAdvancedFilters', [
                'delegation' => $this->divo->id,
                'departement' => 'LAKOTA',
            ]);
    }
}
