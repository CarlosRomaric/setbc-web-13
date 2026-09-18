<?php

namespace Tests\Feature\Agribusiness;

use App\Http\Livewire\Agribusiness\AdvancedAgribusinessFilter;
use App\Http\Livewire\Agribusiness\AgribusinessTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE PANNEAU DE RECHERCHE DES COOPÉRATIVES
 * ============================================================================
 *
 * Les six filtres du menu déroulant du tableau et la recherche générale ont été
 * remplacés par un panneau de critères nommés, calqué sur celui des producteurs.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS GARDENT — ET POURQUOI AUCUNE ERREUR NE LES REMPLACERAIT
 * ----------------------------------------------------------------------------
 *
 *  1. LA TRADUCTION DES CLÉS. L'écran parle de « delegation », « activite »,
 *     « agrement », « campagne » ; le tableau, le service et l'export attendent
 *     delegation_filter, activity_status, agrement_status, year_id. En renommer
 *     une d'un seul côté ne lève RIEN : le critère est ignoré en silence, et la
 *     liste montre un périmètre plus large que celui demandé.
 *
 *  2. LES DEUX CRITÈRES CONDITIONNELS. « Délégation régionale » n'est proposée
 *     qu'aux profils nationaux, « Agrément » que si le miroir CCC répond. Un
 *     miroir vide veut dire « l'import n'a pas tourné », jamais « personne n'est
 *     agréé » : proposer le filtre donnerait une liste « Non agréées » contenant
 *     toutes les coopératives du pays.
 *
 *  3. LE TABLEAU NE REDÉCLARE AUCUN FILTRE. Le socle réaffiche son menu dès que
 *     filters() rend une seule entrée, et la double saisie reviendrait avec.
 */
class AgribusinessFilterPanelTest extends TestCase
{
    use DatabaseTransactions;

    private function utilisateur(string $type = 'AUTRES'): User
    {
        return User::factory()->create(['type' => $type]);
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

    private function panneau(User $user, $delegationPreselectionnee = null)
    {
        return Livewire::actingAs($user)->test(
            AdvancedAgribusinessFilter::class,
            ['delegationPreselectionnee' => $delegationPreselectionnee]
        );
    }

    // ------------------------------------------------------------------------
    // LE TABLEAU N'A PLUS DE FILTRE PROPRE
    // ------------------------------------------------------------------------

    /** @test */
    public function le_tableau_ne_propose_plus_aucun_filtre_de_socle(): void
    {
        $table = new AgribusinessTable();

        $this->assertSame(
            [],
            $table->filters(),
            'Une seule entree ici et le menu deroulant « Filtres » revient dans le tableau.'
        );
    }

    /**
     * La case de recherche du socle est masquée : le panneau la remplace, comme
     * sur l'écran des producteurs.
     *
     * @test
     */
    public function la_recherche_generale_du_socle_est_masquee(): void
    {
        $this->assertFalse((new AgribusinessTable())->showSearch);
    }

    // ------------------------------------------------------------------------
    // LA TRADUCTION DES CLÉS
    // ------------------------------------------------------------------------

    /** @test */
    public function le_panneau_traduit_ses_criteres_vers_les_cles_du_tableau(): void
    {
        $delegation = Delegation::factory()->create();

        $this->panneau($this->utilisateur('CONSEIL'))
            ->call('addFilter', 'delegation')
            ->call('addFilter', 'activite')
            ->set('filterValues.delegation', (string) $delegation->id)
            ->set('filterValues.activite', 'active')
            ->call('applyFilters')
            ->assertEmitted('applyAdvancedFilters', [
                'delegation_filter' => (string) $delegation->id,
                'activity_status' => 'active',
            ]);
    }

    /**
     * Les quatre critères texte remplacent la recherche générale. Ils partent
     * sous leur propre nom : c'est le service qui les reconnaît.
     *
     * @test
     */
    public function les_criteres_texte_partent_sous_leur_propre_nom(): void
    {
        $this->panneau($this->utilisateur())
            ->call('addFilter', 'matricule')
            ->call('addFilter', 'nom')
            ->set('filterValues.matricule', '000123')
            ->set('filterValues.nom', 'SOCOOP')
            ->call('applyFilters')
            ->assertEmitted('applyAdvancedFilters', [
                'matricule' => '000123',
                'nom' => 'SOCOOP',
            ]);
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES CONDITIONNELS
    // ------------------------------------------------------------------------

    /**
     * ⚠️ Le Conseil est un profil NATIONAL. Il avait déjà été privé de ce filtre
     * une fois, la condition ne citant qu'administrateur, développeur et agent
     * Panelys — et c'est par ce filtre que « Consulter les coopératives » depuis
     * une délégation régionale arrive préréglé.
     *
     * @test
     */
    public function un_profil_national_se_voit_proposer_la_delegation(): void
    {
        $this->assertArrayHasKey(
            'delegation',
            $this->panneau($this->utilisateur('CONSEIL'))->instance()->criteresProposes()
        );
    }

    /**
     * Un profil borné à UNE délégation ne l'a pas : le filtre ne lui proposerait
     * que la sienne.
     *
     * @test
     */
    public function un_profil_regional_ne_se_voit_pas_proposer_la_delegation(): void
    {
        $criteres = $this->panneau($this->utilisateur('DELEGATION'))->instance()->criteresProposes();

        $this->assertArrayNotHasKey('delegation', $criteres);

        // ⚠️ Et le refus vaut aussi pour une requête forgée : le menu n'est que
        // la moitié visible de la règle.
        $this->panneau($this->utilisateur('DELEGATION'))
            ->call('addFilter', 'delegation')
            ->assertSet('activeFilters', []);
    }

    /**
     * ⚠️ MIROIR CCC VIDE = IMPORT NON PASSÉ, jamais « personne n'est agréé ».
     * Proposer le critère rendrait une liste « Non agréées » contenant toutes les
     * coopératives du pays — une réponse fausse que rien ne signalerait.
     *
     * @test
     */
    public function le_critere_agrement_disparait_si_le_miroir_ne_repond_pas(): void
    {
        $panneau = $this->panneau($this->utilisateur());

        $this->assertSame(
            $panneau->instance()->agrementConnu(),
            array_key_exists('agrement', $panneau->instance()->criteresProposes()),
            "Le critere « Agrement » doit suivre EXACTEMENT l'etat du miroir."
        );
    }

    // ------------------------------------------------------------------------
    // LA PÉRIODE ET LA CAMPAGNE
    // ------------------------------------------------------------------------

    /**
     * Même règle que sur les producteurs : « du 01/01 au 01/06 » ne désigne pas
     * les mêmes achats selon la campagne.
     *
     * @test
     */
    public function la_periode_est_refusee_tant_que_la_campagne_n_est_pas_choisie(): void
    {
        $panneau = $this->panneau($this->utilisateur())->call('addFilter', 'periode');

        $this->assertSame([], $panneau->get('activeFilters'));

        $panneau->call('addFilter', 'campagne')->call('addFilter', 'periode');

        $this->assertSame(['campagne', 'periode'], $panneau->get('activeFilters'));
    }

    /** @test */
    public function retirer_la_campagne_retire_aussi_la_periode(): void
    {
        $panneau = $this->panneau($this->utilisateur())
            ->call('addFilter', 'campagne')
            ->call('addFilter', 'periode')
            ->call('addFilter', 'nom')
            ->call('removeFilter', 'campagne');

        $this->assertSame(['nom'], $panneau->get('activeFilters'));
        $this->assertArrayNotHasKey('periode', $panneau->get('filterValues'));
    }

    /**
     * ⚠️ PAS D'OPTION « TOUTES LES CAMPAGNES » ICI, contrairement aux
     * producteurs. Les colonnes de cet écran — quantité achetée, quantité
     * chargée, producteurs actifs — n'ont aucun sens hors d'une campagne : les
     * cumuler depuis 2022 produirait un classement que personne ne sait
     * interpreter.
     *
     * @test
     */
    public function la_liste_des_campagnes_ne_propose_pas_tout_l_historique(): void
    {
        $options = $this->panneau($this->utilisateur())->instance()->optionsCampagnes();

        $this->assertArrayHasKey('', $options);
        $this->assertArrayNotHasKey('toutes', $options);
        $this->assertNotContains('Toutes les campagnes', $options);
    }

    // ------------------------------------------------------------------------
    // LA DÉLÉGATION PRÉSÉLECTIONNÉE
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  « CONSULTER LES COOPÉRATIVES » DEPUIS UNE DÉLÉGATION RÉGIONALE
     * ============================================================================
     *
     * ⚠️ ELLE DOIT ÊTRE UN CRITÈRE VISIBLE, PAS UN FILTRE CACHÉ. Posée dans le
     * tableau, elle serait réappliquée à chaque requête et deviendrait
     * inamovible, sans que rien à l'écran n'explique pourquoi la liste reste
     * bornée. C'est le défaut qu'avait l'ancienne délégation « de session ».
     *
     * @test
     */
    public function la_delegation_preselectionnee_devient_un_critere_retirable(): void
    {
        $delegation = Delegation::factory()->create();

        $panneau = $this->panneau($this->utilisateur('CONSEIL'), (string) $delegation->id);

        $panneau->assertSet('activeFilters', ['delegation']);

        /**
         * ⚠️ LE PANNEAU N'ÉMET PAS AU MONTAGE, ET CE N'EST PAS UN OUBLI.
         *
         * 🐞 Il le faisait, et la liste partait complète avant de se réduire :
         * mesuré à 714 coopératives puis 57. Un événement émis au montage
         * n'atteint le tableau qu'APRÈS le premier rendu.
         *
         * Le tableau sème donc le même critère depuis le même paramètre d'URL
         * (test suivant), et le panneau se contente d'afficher la carte.
         */
        $this->assertSame([], $panneau->payload['effects']['emits'] ?? []);

        /**
         * ⚠️ ET LA LISTE DOIT L'AFFICHER COMME CHOISIE.
         *
         * 🐞 Elle ne le faisait pas : le critère était bien posé et la liste bien
         * filtrée, mais le menu montrait « Toutes les délégations ». wire:model
         * lie la valeur, il n'écrit PAS l'attribut « selected » dans le HTML rendu
         * par le serveur — et c'est ce HTML que l'utilisateur voit.
         *
         * L'écran annonçait donc un périmètre et en montrait un autre, sans la
         * moindre erreur. Rien d'autre que cette assertion ne l'attraperait : le
         * filtre, lui, fonctionne.
         */
        $html = $panneau->payload['effects']['html'] ?? '';

        $this->assertMatchesRegularExpression(
            '/<option\s+value="' . preg_quote((string) $delegation->id, '/') . '"\s+selected/',
            $html,
            "La delegation preselectionnee doit apparaitre CHOISIE dans la liste deroulante."
        );

        // Et elle se retire comme n'importe quel autre critère.
        $panneau->call('removeFilter', 'delegation')->assertSet('activeFilters', []);
    }

    /**
     * ============================================================================
     *  ⚠️ LE PREMIER RENDU DOIT DÉJÀ ÊTRE FILTRÉ
     * ============================================================================
     *
     * 🐞 Mesuré avant correction : 714 coopératives au premier rendu, puis 57.
     * Le panneau émettait son critère depuis mount(), et un événement Livewire
     * émis au montage n'atteint le tableau qu'APRÈS le premier rendu. L'utilisateur
     * voyait la liste nationale entière avant qu'elle ne se réduise — et, si le
     * JavaScript tarde ou échoue, il restait dessus.
     *
     * ⚠️ RIEN N'AURAIT SIGNALÉ CE DÉFAUT : le filtre finissait par s'appliquer,
     * tous les tests d'émission passaient, et seul un comptage à deux instants
     * différents le rend visible. C'est ce comptage que ce test fige.
     *
     * @test
     */
    public function le_premier_rendu_est_deja_borne_a_la_delegation(): void
    {
        $delegation = Delegation::factory()->create();
        $autre = Delegation::factory()->create();

        $dedans = Agribusiness::factory()->create([
            'reference' => 'SC910001',
            'delegation_id' => $delegation->id,
        ]);

        $dehors = Agribusiness::factory()->create([
            'reference' => 'SC910002',
            'delegation_id' => $autre->id,
        ]);

        // Le tableau tel que la page le construit : aucun echange Livewire n'a
        // encore eu lieu, il ne connait que son parametre d'URL.
        $references = Livewire::actingAs($this->administrateur())
            ->test(AgribusinessTable::class, [
                'delegationPreselectionnee' => (string) $delegation->id,
            ])
            ->instance()->query()->pluck('reference')->all();

        $this->assertContains($dedans->reference, $references);
        $this->assertNotContains(
            $dehors->reference,
            $references,
            'Le premier rendu doit deja etre borne : sinon la liste nationale apparait avant de se reduire.'
        );
    }

    // ------------------------------------------------------------------------
    // LE BOUT EN BOUT
    // ------------------------------------------------------------------------

    /**
     * Les critères du panneau atteignent REELLEMENT la requête du tableau.
     *
     * ⚠️ Tout le reste de ce fichier vérifie ce que le panneau ÉMET. Ce test
     * ferme la boucle : sans lui, une clé mal reconnue par le service passerait
     * inapercue, toutes les emissions etant pourtant correctes.
     *
     * @test
     */
    public function un_critere_nomme_filtre_reellement_la_liste(): void
    {
        $admin = $this->administrateur();

        /**
         * ⚠️ LA RÉFÉRENCE DOIT COMMENCER PAR « SC ». La requête de base ne retient
         * que ce préfixe (requeteDeBase), et AgribusinessFactory génère des
         * références du type « AGBLE244 » : une coopérative fabriquée sans le
         * préciser n'apparaît JAMAIS dans la liste, et le test échoue en accusant
         * le filtre alors qu'il fonctionne.
         */
        $cherchee = Agribusiness::factory()->create([
            'name' => 'PANNEAUTEST COOPERATIVE',
            'reference' => 'SC900001',
        ]);

        $autre = Agribusiness::factory()->create([
            'name' => 'AUTRECHOSE COOPERATIVE',
            'reference' => 'SC900002',
        ]);

        $composant = Livewire::actingAs($admin)->test(AgribusinessTable::class)
            ->set('advancedFilters', ['nom' => 'PANNEAUTEST']);

        $references = $composant->instance()->query()->pluck('name')->all();

        $this->assertContains($cherchee->name, $references);
        $this->assertNotContains($autre->name, $references);
    }
}
