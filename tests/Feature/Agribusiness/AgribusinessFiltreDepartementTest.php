<?php

namespace Tests\Feature\Agribusiness;

use App\Http\Livewire\Agribusiness\AdvancedAgribusinessFilter;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Role;
use App\Models\User;
use App\Services\Agribusiness\AgribusinessListService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE CRITÈRE « DÉPARTEMENT » EST UNE LISTE, PLUS UNE SAISIE LIBRE
 * ============================================================================
 *
 * Le critère était un champ de texte, comparé au DÉBUT de la valeur
 * (`LIKE 'saisie%'`). Il fallait donc connaître l'orthographe exacte, et une
 * faute de frappe rendait zéro ligne sans rien expliquer — le genre de réponse
 * qu'on prend pour une panne.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA LISTE VIENT DES DONNÉES, PAS DU RÉFÉRENTIEL
 * ----------------------------------------------------------------------------
 *
 * Il existe une table `departements`, et elle aurait fait une source évidente.
 * Elle est écartée volontairement : `agribusinesses.departement` est une colonne
 * de TEXTE, alimentée par des chemins de saisie différents selon l'époque, et
 * les deux peuvent diverger. Construire le menu sur le référentiel aurait deux
 * effets, tous deux silencieux :
 *
 *   - un département sans aucune coopérative serait proposé et ne rendrait
 *     jamais rien ;
 *   - une coopérative dont le département ne figure pas au référentiel
 *     deviendrait INTROUVABLE, alors que le champ texte la trouvait.
 *
 * Partir des données garantit l'inverse, et c'est ce que vérifient les tests
 * ci-dessous : chaque option rend au moins une ligne, aucune coopérative ne
 * sort du filtre.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ ET LA LISTE RESPECTE LE CLOISONNEMENT
 * ----------------------------------------------------------------------------
 *
 * Un menu est une fuite d'information aussi sûrement qu'une ligne de tableau :
 * proposer « BOUAKÉ » à un profil qui n'a pas le droit d'y voir de coopérative
 * lui apprend qu'il y en a. La règle de périmètre n'est donc pas recopiée ici —
 * elle est celle de la liste, extraite dans
 * AgribusinessListService::appliquerCloisonnement().
 */
class AgribusinessFiltreDepartementTest extends TestCase
{
    use DatabaseTransactions;

    private Delegation $nord;
    private Delegation $sud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $this->sud = Delegation::factory()->create(['delegation_name' => 'SUD']);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /**
     * Une coopérative d'une délégation, dans un département donné.
     *
     * ⚠️ La référence porte le préfixe « SC » : la liste des coopératives ne
     * montre que celles-là, donc le menu ne doit proposer que leurs
     * départements.
     */
    private function cooperative(Delegation $delegation, ?string $departement, string $reference = null): Agribusiness
    {
        return Agribusiness::factory()->forDelegation($delegation)->create([
            'departement' => $departement,
            'reference' => $reference ?? 'SC' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
        ]);
    }

    /**
     * Un administrateur, au sens du CLOISONNEMENT.
     *
     * ⚠️ isAdmin() interroge hasRole(), PAS la colonne « type ». Poser le type
     * seul ne suffit pas : l'utilisateur tombe dans la mauvaise branche du
     * cloisonnement et ne voit rien, sans la moindre erreur.
     */
    private function administrateur(): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);

        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function departementsPour(User $user, $delegationId = null): array
    {
        return (new AgribusinessListService($user, $delegationId, null, null))
            ->departementsDisponibles();
    }

    // ------------------------------------------------------------------------
    // CE QUE LA LISTE CONTIENT
    // ------------------------------------------------------------------------

    /** @test */
    public function la_liste_vient_des_departements_reellement_presents(): void
    {
        $this->cooperative($this->nord, 'KORHOGO');
        $this->cooperative($this->sud, 'SAN-PEDRO');

        $departements = $this->departementsPour($this->administrateur());

        $this->assertContains('KORHOGO', $departements);
        $this->assertContains('SAN-PEDRO', $departements);
    }

    /** @test */
    public function un_departement_vide_ou_absent_n_est_pas_propose(): void
    {
        // Ces deux coopératives existent, mais n'ont pas de département : rien
        // ne doit apparaître pour elles — surtout pas une option vide en double
        // de « Tous les départements ».
        $this->cooperative($this->nord, null);
        $this->cooperative($this->nord, '');
        $this->cooperative($this->nord, 'KORHOGO');

        $departements = $this->departementsPour($this->administrateur());

        $this->assertNotContains('', $departements);
        $this->assertNotContains(null, $departements);
        $this->assertContains('KORHOGO', $departements);
    }

    /** @test */
    public function chaque_departement_n_apparait_qu_une_fois(): void
    {
        // Trois coopératives dans le même département : le menu en propose un.
        $this->cooperative($this->nord, 'KORHOGO');
        $this->cooperative($this->nord, 'KORHOGO');
        $this->cooperative($this->sud, 'KORHOGO');

        $departements = $this->departementsPour($this->administrateur());
        $occurrences = array_count_values($departements)['KORHOGO'] ?? 0;

        $this->assertSame(1, $occurrences, 'Un departement repete doit apparaitre une seule fois.');
    }

    /** @test */
    public function la_liste_est_triee_alphabetiquement(): void
    {
        $this->cooperative($this->nord, 'ZUENOULA');
        $this->cooperative($this->nord, 'ABENGOUROU');
        $this->cooperative($this->nord, 'MAN');

        $departements = $this->departementsPour($this->administrateur());
        $attendu = $departements;
        sort($attendu, SORT_STRING);

        $this->assertSame($attendu, $departements, 'Une liste non triee est illisible passe dix entrees.');
    }

    /** @test */
    public function seules_les_cooperatives_prefixees_sc_alimentent_la_liste(): void
    {
        // Même porte d'entrée que la liste des coopératives : ce qui n'y figure
        // pas ne doit pas peupler son menu, sinon l'option rend zéro ligne.
        $this->cooperative($this->nord, 'KORHOGO', 'SC000042');
        $this->cooperative($this->nord, 'DEPARTEMENT-HORS-LISTE', 'XX000043');

        $departements = $this->departementsPour($this->administrateur());

        $this->assertContains('KORHOGO', $departements);
        $this->assertNotContains('DEPARTEMENT-HORS-LISTE', $departements);
    }

    // ------------------------------------------------------------------------
    // LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /** @test */
    public function un_profil_borne_a_sa_delegation_ne_voit_que_ses_departements(): void
    {
        $this->cooperative($this->nord, 'KORHOGO');
        $this->cooperative($this->sud, 'SAN-PEDRO');

        $regional = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $this->nord->id,
        ]);

        $departements = $this->departementsPour($regional->fresh());

        $this->assertContains('KORHOGO', $departements);
        $this->assertNotContains(
            'SAN-PEDRO',
            $departements,
            "Proposer le departement d'une autre delegation apprend a l'utilisateur qu'il y a des cooperatives."
        );
    }

    /** @test */
    public function choisir_une_delegation_restreint_la_liste(): void
    {
        // La cascade : le menu suit la délégation choisie, comme le formulaire
        // d'inscription où le département se charge selon la délégation.
        $this->cooperative($this->nord, 'KORHOGO');
        $this->cooperative($this->sud, 'SAN-PEDRO');

        $admin = $this->administrateur();

        $tous = $this->departementsPour($admin);
        $this->assertContains('KORHOGO', $tous);
        $this->assertContains('SAN-PEDRO', $tous);

        $duNord = $this->departementsPour($admin, $this->nord->id);
        $this->assertContains('KORHOGO', $duNord);
        $this->assertNotContains('SAN-PEDRO', $duNord);
    }

    // ------------------------------------------------------------------------
    // LE PANNEAU
    // ------------------------------------------------------------------------

    /** @test */
    public function le_menu_du_panneau_porte_une_option_par_departement(): void
    {
        $this->cooperative($this->nord, 'KORHOGO');

        $options = Livewire::actingAs($this->administrateur())
            ->test(AdvancedAgribusinessFilter::class)
            ->instance()
            ->optionsDepartements();

        // La première option laisse le critère ouvert ; sans elle, le critère
        // ajouté imposerait aussitôt un département.
        $this->assertArrayHasKey('', $options);
        $this->assertSame('Tous les départements', $options['']);

        // La clé vaut le libellé : la colonne filtrée contient le nom lui-même.
        $this->assertArrayHasKey('KORHOGO', $options);
        $this->assertSame('KORHOGO', $options['KORHOGO']);
    }

    /**
     * ⚠️ LE CŒUR DE LA CASCADE.
     *
     * Changer de délégation rétrécit la liste. Sans remise à zéro, le
     * département déjà choisi resterait dans filterValues tout en ayant disparu
     * du menu : l'écran afficherait « Tous les départements » et filtrerait
     * pourtant sur un département invisible. C'est exactement le défaut que ce
     * panneau a déjà connu avec l'attribut « selected » — un écran qui annonce
     * un périmètre et en montre un autre, sans la moindre erreur.
     *
     * @test
     */
    public function changer_de_delegation_efface_un_departement_devenu_impossible(): void
    {
        $this->cooperative($this->nord, 'KORHOGO');
        $this->cooperative($this->sud, 'SAN-PEDRO');

        Livewire::actingAs($this->administrateur())
            ->test(AdvancedAgribusinessFilter::class)
            ->call('addFilter', 'delegation')
            ->call('addFilter', 'departement')
            ->set('filterValues.delegation', (string) $this->nord->id)
            ->set('filterValues.departement', 'KORHOGO')
            ->assertSet('filterValues.departement', 'KORHOGO')
            // Le Sud n'a pas de KORHOGO : le choix devient impossible.
            ->set('filterValues.delegation', (string) $this->sud->id)
            ->assertSet('filterValues.departement', '');
    }

    /** @test */
    public function changer_de_delegation_conserve_un_departement_encore_valable(): void
    {
        // Le même département existe des deux côtés : effacer le choix serait
        // une perte gratuite pour l'utilisateur.
        $this->cooperative($this->nord, 'KORHOGO');
        $this->cooperative($this->sud, 'KORHOGO');

        Livewire::actingAs($this->administrateur())
            ->test(AdvancedAgribusinessFilter::class)
            ->call('addFilter', 'delegation')
            ->call('addFilter', 'departement')
            ->set('filterValues.delegation', (string) $this->nord->id)
            ->set('filterValues.departement', 'KORHOGO')
            ->set('filterValues.delegation', (string) $this->sud->id)
            ->assertSet('filterValues.departement', 'KORHOGO');
    }

    /**
     * Le critère continue de partir vers le tableau sous son propre nom : il
     * n'est pas traduit, contrairement à « delegation » ou « activite ».
     *
     * @test
     */
    public function le_departement_choisi_part_bien_vers_le_tableau(): void
    {
        $this->cooperative($this->nord, 'KORHOGO');

        Livewire::actingAs($this->administrateur())
            ->test(AdvancedAgribusinessFilter::class)
            ->call('addFilter', 'departement')
            ->set('filterValues.departement', 'KORHOGO')
            ->call('applyFilters')
            ->assertEmitted('applyAdvancedFilters', ['departement' => 'KORHOGO']);
    }
}
