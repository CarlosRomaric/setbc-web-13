<?php

namespace Tests\Feature\Delegation;

use App\Http\Livewire\Agribusiness\AdvancedAgribusinessFilter;
use App\Http\Livewire\Agribusiness\AgribusinessTable;
use App\Http\Livewire\Delegation\DelegationTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Support\CampagnePeriode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE MENU DÉLÉGATIONS RÉGIONALES, REFAIT POUR LE CONSEIL
 * ============================================================================
 *
 * L'écran montrait le responsable, son prénom et son téléphone. Il montre
 * désormais quatre indicateurs métier, bornés à une campagne et à une période.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS PROTÈGENT
 * ----------------------------------------------------------------------------
 *
 * 1. **Que les quatre indicateurs suivent la période**, et pas seulement la
 *    liste. C'est l'écart le plus insidieux — des chiffres plausibles, calculés
 *    sur un autre périmètre que celui affiché.
 *
 * 2. **Que TOUTES les délégations s'affichent**, y compris celles sans la
 *    moindre activité. Une délégation qui disparaît d'une liste de treize se
 *    remarque beaucoup moins qu'une délégation à zéro.
 *
 * 3. **Que l'ordre soit la codification officielle**, et surtout pas le volume.
 *
 * 4. **Que « Consulter les coopératives » mène au menu Coopératives**, préréglé
 *    et non verrouillé. C'est l'exigence « une seule logique de liste des
 *    coopératives dans le système ».
 */
class DelegationActiviteTest extends TestCase
{
    use DatabaseTransactions;

    private Year $campagne;

    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        $cacao = Speculation::factory()->cacao()->create();

        $this->campagne = Year::factory()->current()->forSpeculation($cacao)->create([
            'name' => 'Campagne principale 2025-2026',
            'year_start_at' => '2025-10-01',
            'year_end_at' => '2026-03-31',
        ]);

        $this->conseil = User::factory()->create([
            'type' => 'CONSEIL',
            'agribusiness_id' => null,
            'delegation_id' => null,
        ]);
    }

    private function delegation(string $nom, string $code): Delegation
    {
        return Delegation::factory()->create([
            'delegation_name' => $nom,
            'identifier' => $code,
        ]);
    }

    private function cooperative(Delegation $delegation): Agribusiness
    {
        return Agribusiness::factory()->create([
            'reference' => 'SC' . strtoupper(Str::random(6)),
            'delegation_id' => $delegation->id,
        ]);
    }

    /**
     * Un achat, avec son sac.
     *
     * ⚠️ Les sacs sont insérés en SQL DIRECT, jamais via PurchaseItem::create() :
     * l'observer du modèle programme un register_shutdown_function qui s'exécute
     * APRÈS le rollback de DatabaseTransactions, d'où une erreur fatale masquée.
     */
    private function achat(Agribusiness $coop, int $poids, string $date, ?Farmer $producteur = null): void
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $coop->id]);

        $purchase = Purchase::factory()
            ->forFarmer($producteur ?? Farmer::factory()->create())
            ->byUser($delegue)
            ->forYear($this->campagne)
            ->create(['created_at' => $date]);

        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchase->id,
            'code' => 'SAC' . strtoupper(Str::random(6)),
            'weight' => $poids,
            'amount' => $poids * 10,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    private function chargement(Agribusiness $coop, int $poids, string $date): void
    {
        $adg = User::factory()->create(['type' => 'ADG', 'agribusiness_id' => $coop->id]);

        $chargementId = (string) Str::uuid();

        DB::table('chargements')->insert([
            'id' => $chargementId,
            'reference' => 'CHG' . strtoupper(Str::random(6)),
            'user_id' => $adg->id,
            'year_id' => $this->campagne->id,
            'quantity' => $poids,
            // Volontairement zéro : cette colonne n'est pas tenue à jour par le
            // back-office. Voir DelegationListService.
            'load_quantity' => 0,
            'status' => 'Terminé',
            'created_at' => $date,
            'updated_at' => $date,
        ]);

        DB::table('chargement_items')->insert([
            'id' => (string) Str::uuid(),
            'chargement_id' => $chargementId,
            'user_id' => $adg->id,
            'weight' => $poids,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    private function lignes(array $filtres = [])
    {
        $composant = Livewire::actingAs($this->conseil)->test(DelegationTable::class);

        foreach ($filtres as $cle => $valeur) {
            $composant->set('filters.' . $cle, $valeur);
        }

        return $composant->instance()->query()->get()->keyBy('delegation_name');
    }

    // ------------------------------------------------------------------------
    // LES INDICATEURS
    // ------------------------------------------------------------------------

    /** @test */
    public function les_quatre_indicateurs_suivent_la_periode_choisie(): void
    {
        $nord = $this->delegation('NORD', '01');

        $coopA = $this->cooperative($nord);
        $coopB = $this->cooperative($nord);

        $producteur = Farmer::factory()->create();

        $this->achat($coopA, 100, '2025-11-05 08:00:00', $producteur);
        $this->achat($coopA, 50, '2025-11-06 08:00:00', $producteur);  // même producteur
        $this->achat($coopB, 30, '2025-11-07 08:00:00');
        $this->achat($coopA, 900, '2026-02-01 08:00:00');              // hors période

        $this->chargement($coopA, 60, '2025-11-08 08:00:00');
        $this->chargement($coopA, 800, '2026-02-02 08:00:00');         // hors période

        $novembre = $this->lignes([
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ])['NORD'];

        $this->assertSame(180, (int) $novembre->purchased_weight);
        $this->assertSame(60, (int) $novembre->loaded_weight);

        // ⚠️ DEUX coopératives, pas trois achats.
        $this->assertSame(2, (int) $novembre->active_cooperatives);

        // ⚠️ DEUX producteurs, pas trois achats : le premier a vendu deux fois.
        $this->assertSame(2, (int) $novembre->active_farmers);
    }

    /**
     * ⚠️ TOUTES LES DÉLÉGATIONS S'AFFICHENT, y compris celles sans activité.
     *
     * @test
     */
    public function une_delegation_sans_activite_reste_affichee_a_zero(): void
    {
        $nord = $this->delegation('NORD', '01');
        $this->delegation('DESERT', '02');

        $this->achat($this->cooperative($nord), 100, '2025-11-05 08:00:00');

        $lignes = $this->lignes();

        $this->assertTrue($lignes->has('DESERT'));
        $this->assertSame(0, (int) $lignes['DESERT']->purchased_weight);
        $this->assertSame(0, (int) $lignes['DESERT']->active_cooperatives);
    }

    /**
     * ⚠️ L'ORDRE EST LA CODIFICATION OFFICIELLE, PAS LE VOLUME. C'est l'inverse
     * de l'écran des coopératives, et c'est explicitement demandé : le Conseil
     * lit cette liste comme un annuaire.
     *
     * @test
     */
    public function l_ordre_suit_la_codification_officielle_et_non_le_volume(): void
    {
        $premiere = $this->delegation('ABENGOUROU', '01');
        $deuxieme = $this->delegation('ABIDJAN', '02');
        $troisieme = $this->delegation('ABOISSO', '03');

        // La plus petite codification est aussi la PLUS PETITE acheteuse : si le
        // tri basculait sur le volume, l'ordre s'inverserait.
        $this->achat($this->cooperative($premiere), 10, '2025-11-05 08:00:00');
        $this->achat($this->cooperative($deuxieme), 500, '2025-11-05 08:00:00');
        $this->achat($this->cooperative($troisieme), 900, '2025-11-05 08:00:00');

        $this->assertSame(
            ['ABENGOUROU', 'ABIDJAN', 'ABOISSO'],
            $this->lignes()->keys()->all()
        );
    }

    /**
     * ⚠️ PAS DE PAGINATION. Treize délégations tiennent sur un écran ; les
     * découper obligerait à cliquer pour voir la dernière.
     *
     * @test
     */
    public function la_liste_n_est_pas_paginee(): void
    {
        foreach (range(1, 13) as $i) {
            $this->delegation('DR' . $i, sprintf('%02d', $i));
        }

        $composant = Livewire::actingAs($this->conseil)->test(DelegationTable::class);

        $this->assertFalse($composant->instance()->paginationEnabled);
        $this->assertCount(13, $composant->instance()->rows);
    }

    /**
     * Les coordonnées du responsable ne sont plus montrées à un profil sans
     * droit d'administration des coopératives.
     *
     * @test
     */
    public function les_coordonnees_du_responsable_ne_sont_pas_montrees_au_conseil(): void
    {
        $this->delegation('NORD', '01');

        $colonnes = collect(
            Livewire::actingAs($this->conseil)->test(DelegationTable::class)->instance()->columns()
        )->map(fn ($colonne) => $colonne->text())->all();

        $this->assertNotContains('Responsable', $colonnes);
        $this->assertNotContains('Contact', $colonnes);
        $this->assertContains('Qté achetée (Kg)', $colonnes);
        $this->assertContains('Coopératives actives', $colonnes);
        $this->assertContains('Producteurs actifs', $colonnes);
    }

    // ------------------------------------------------------------------------
    // LA NAVIGATION VERS LES COOPÉRATIVES
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️ LE TEST DE L'EXIGENCE « UNE SEULE LOGIQUE DE LISTE DES COOPÉRATIVES »
     * ============================================================================
     *
     * Depuis une délégation régionale, « Consulter les coopératives » doit mener
     * au MENU Coopératives — le vrai, avec tous ses filtres — et non à une vue
     * dupliquée. La délégation y arrive comme un FILTRE, que l'utilisateur peut
     * retirer.
     *
     * @test
     */
    public function consulter_les_cooperatives_preregle_le_filtre_sans_le_verrouiller(): void
    {
        $nord = $this->delegation('NORD', '01');
        $sud = $this->delegation('SUD', '02');

        $duNord = $this->cooperative($nord);
        $duSud = $this->cooperative($sud);

        /**
         * ⚠️ LA DÉLÉGATION EST DÉSORMAIS PORTÉE PAR LE PANNEAU DE RECHERCHE, pas
         * par le tableau. Le panneau la reçoit au montage, en fait un critère
         * VISIBLE et l'émet ; le tableau l'applique en la recevant.
         *
         * Les deux composants sont frères : en test, on relaie l'émission à la
         * main, ce que le navigateur fait tout seul. On éprouve donc bien la
         * chaîne réelle, et non une version raccourcie où le tableau se
         * filtrerait lui-même.
         */
        $panneau = Livewire::actingAs($this->conseil)->test(AdvancedAgribusinessFilter::class, [
            'delegationPreselectionnee' => (string) $nord->id,
        ]);

        $panneau->assertSet('activeFilters', ['delegation']);

        // ⚠️ LE TABLEAU SÈME LE MÊME CRITÈRE DEPUIS LE MÊME PARAMÈTRE D'URL, et
        // c'est ce qui rend le PREMIER rendu déjà borné. Le panneau n'émet rien
        // au montage : un événement émis là n'atteindrait le tableau qu'après le
        // premier rendu, et la liste nationale entière apparaîtrait avant de se
        // réduire.
        $composant = Livewire::actingAs($this->conseil)->test(AgribusinessTable::class, [
            'delegationPreselectionnee' => (string) $nord->id,
        ]);

        $references = $composant->instance()->query()->get()->pluck('reference')->all();

        $this->assertContains($duNord->reference, $references);
        $this->assertNotContains($duSud->reference, $references, 'Le filtre de délégation n\'a pas été appliqué.');

        // ⚠️ ET IL DOIT POUVOIR ÊTRE RETIRÉ. C'est ce que l'ancienne délégation
        // « de session » ne permettait pas : elle restait collée à l'utilisateur.
        // Retirer la carte dans le panneau, puis revalider, rend une liste
        // complète — c'est le geste que fait l'utilisateur.
        $panneau->call('removeFilter', 'delegation')->assertSet('activeFilters', []);

        $sansFiltre = $composant->call('applyAdvancedFilters', [])
            ->instance()->query()->get()->pluck('reference')->all();

        $this->assertContains($duNord->reference, $sansFiltre);
        $this->assertContains($duSud->reference, $sansFiltre);
    }

    /**
     * ============================================================================
     *  LE CHEMIN COMPLET : L'ADRESSE, LE CONTRÔLEUR, LA VUE
     * ============================================================================
     *
     * Le test précédent éprouve le composant ; celui-ci éprouve le CÂBLAGE —
     * l'adresse produite par le bouton, le contrôleur qui lit le paramètre, la
     * vue qui le transmet. C'est là qu'une redirection se casse sans que personne
     * ne s'en aperçoive : le composant continue de fonctionner, il ne reçoit
     * simplement plus rien.
     *
     * ⚠️ On vérifie AUSSI que la session ne garde pas la délégation. C'était le
     * défaut d'origine : posée en session, elle restait collée à l'utilisateur
     * sur tous ses écrans, sans moyen de s'en défaire.
     *
     * @test
     */
    public function l_adresse_de_consultation_transmet_la_delegation_sans_la_mettre_en_session(): void
    {
        $nord = $this->delegation('NORD', '01');

        $permission = \App\Models\Permission::firstOrCreate(
            ['name' => 'COOPERATIVE LISTE'],
            ['name' => 'COOPERATIVE LISTE']
        );

        // Le Gate est construit au démarrage depuis la table `permissions`, vidée
        // entre deux tests : on le repose ici, sinon l'autorisation échoue pour
        // une raison qui n'a rien à voir avec ce qu'on vérifie.
        \Illuminate\Support\Facades\Gate::define($permission->name, fn () => true);

        $reponse = $this->actingAs($this->conseil)
            // ⚠️ (string) obligatoire : « $nord->id » est un objet Uuid, et le
            // générateur d'URL écarte silencieusement les paramètres
            // supplémentaires non scalaires — la chaîne de requête disparaît, et
            // le test échoue sur une présélection absente sans dire pourquoi.
            ->get(route('backend.agribusinesses.index', ['delegation' => (string) $nord->id]));

        $reponse->assertOk();
        $reponse->assertViewHas('delegationPreselectionnee', (string) $nord->id);

        $this->assertNull(session('delegation_id'), 'La délégation ne doit pas rester en session.');
    }

    /**
     * ============================================================================
     *  ⚠️ LA PAGE RENDUE DOIT ÊTRE BORNÉE — PAS SEULEMENT LE COMPOSANT
     * ============================================================================
     *
     * 🐞 Constaté en test manuel, et manqué par tous les tests précédents : la
     * carte « Délégation régionale » s'affichait préremplie sur DALOA, et la
     * liste rendait les 714 coopératives du pays.
     *
     * La vue ne passait le paramètre QU'AU PANNEAU. Le tableau, lui, ne recevait
     * rien — et les tests qui l'éprouvaient lui passaient le paramètre À LA MAIN,
     * si bien qu'ils vérifiaient le composant sans jamais vérifier le câblage.
     *
     * ⚠️ C'EST DONC UN TEST DE PAGE, ET IL DOIT LE RESTER. Le refaire au niveau
     * du composant le rendrait vert en reproduisant exactement l'angle mort qui a
     * laissé passer le défaut.
     *
     * ⚠️ Les deux composants ont besoin du paramètre, pour deux raisons
     * différentes : le panneau pour AFFICHER la carte, le tableau pour BORNER sa
     * requête dès le premier rendu. En retirer un ne casse rien de visible — soit
     * la liste est juste sans que l'écran dise pourquoi, soit l'écran l'annonce
     * sans que la liste suive.
     *
     * @test
     */
    public function la_page_consultee_ne_rend_que_les_cooperatives_de_la_delegation(): void
    {
        $nord = $this->delegation('NORD', '01');
        $sud = $this->delegation('SUD', '02');

        $duNord = $this->cooperative($nord);
        $duSud = $this->cooperative($sud);

        $permission = \App\Models\Permission::firstOrCreate(
            ['name' => 'COOPERATIVE LISTE'],
            ['name' => 'COOPERATIVE LISTE']
        );
        \Illuminate\Support\Facades\Gate::define($permission->name, fn () => true);

        $html = $this->actingAs($this->conseil)
            ->get(route('backend.agribusinesses.index', ['delegation' => (string) $nord->id]))
            ->assertOk()
            ->getContent();

        // ⚠️ On regarde le CORPS du tableau, pas la page entière : les noms de
        // toutes les délégations figurent aussi dans les <option> du panneau, et
        // chercher dans l'ensemble rendrait ce test vert quoi qu'il arrive.
        $this->assertSame(1, preg_match('#<tbody.*?</tbody>#s', $html, $m));
        $corps = $m[0];

        $this->assertStringContainsString($duNord->reference, $corps);
        $this->assertStringNotContainsString(
            $duSud->reference,
            $corps,
            'La page rendue montre des cooperatives d\'une autre delegation que celle demandee.'
        );
    }

    /**
     * Le service rend bien la campagne et la période au job d'export : le
     * fichier doit partir du même périmètre que l'écran.
     *
     * @test
     */
    public function l_export_part_du_meme_perimetre_que_l_ecran(): void
    {
        $nord = $this->delegation('NORD', '01');
        $coop = $this->cooperative($nord);

        $this->achat($coop, 100, '2025-11-05 08:00:00');
        $this->achat($coop, 900, '2026-02-01 08:00:00');

        $job = new \App\Jobs\ExportDelegationDataJob([
            'userId' => $this->conseil->id,
            'search' => null,
            'campagne_activite' => (string) $this->campagne->id,
            'debut_activite' => '2025-11-01',
            'fin_activite' => '2025-11-30',
        ], 'test@example.com', 'export');

        $lignes = $job->query()->get()->keyBy('delegation_name');

        $this->assertSame(100, (int) $lignes['NORD']->purchased_weight);
    }

    /**
     * 🔐 Sans utilisateur, l'export ne rend RIEN. Un cloisonnement qui échoue
     * doit fermer, pas ouvrir.
     *
     * @test
     */
    public function l_export_ferme_quand_l_utilisateur_n_existe_plus(): void
    {
        $this->delegation('NORD', '01');

        $job = new \App\Jobs\ExportDelegationDataJob(
            ['userId' => '00000000-0000-0000-0000-000000000000'],
            'test@example.com',
            'export'
        );

        $this->assertCount(0, $job->query()->get());
    }

    /**
     * 🔐 Un profil borné à sa délégation n'en voit qu'une.
     *
     * @test
     */
    public function un_profil_delegation_ne_voit_que_sa_delegation(): void
    {
        $nord = $this->delegation('NORD', '01');
        $this->delegation('SUD', '02');

        $agent = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $nord->id,
        ]);

        $lignes = Livewire::actingAs($agent)->test(DelegationTable::class)
            ->instance()->query()->get()->pluck('delegation_name')->all();

        $this->assertSame(['NORD'], $lignes);
    }

    /** La campagne du filtre borne bien les indicateurs. */
    public function test_la_campagne_choisie_borne_les_indicateurs(): void
    {
        $autreCampagne = Year::factory()->past()->forSpeculation(
            Speculation::factory()->cacao()->create()
        )->create(['year_start_at' => '2024-10-01', 'year_end_at' => '2025-03-31']);

        $nord = $this->delegation('NORD', '01');
        $this->achat($this->cooperative($nord), 100, '2025-11-05 08:00:00');

        $surAutreCampagne = $this->lignes(['year_id' => (string) $autreCampagne->id]);

        $this->assertSame(0, (int) $surAutreCampagne['NORD']->purchased_weight);
        $this->assertNotNull(CampagnePeriode::pour($autreCampagne->id)->campagneId());
    }
}
