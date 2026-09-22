<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\FarmerTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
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
 *  LA RECHERCHE DE PRODUCTEURS (FarmerTable)
 * ============================================================================
 *
 * Cet écran liste des producteurs — **plus d'un million en production**, sur SQL
 * Server. Deux exigences, et la première prime sur la seconde :
 *
 *   1. 🔐 **LE CLOISONNEMENT NE DOIT JAMAIS SAUTER.** Une coopérative ne voit que
 *      SES producteurs, une délégation que ceux de sa délégation. Y compris — et
 *      surtout — pendant une recherche.
 *   2. La recherche doit rester tenable à cette volumétrie.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE FICHIER DOCUMENTE UNE FUITE DE DONNÉES RÉELLE
 * ----------------------------------------------------------------------------
 *
 * L'ancienne recherche écrivait, à la suite du cloisonnement :
 *
 *     ->when($search, function ($query, $search) {
 *         $query->where('identifier', 'like', ...)
 *               ->orWhere('phone', 'like', ...)      // ⚠️ PAS dans un groupe
 *               ->orWhere(function ($q) { ... });
 *     })
 *
 * Ces `orWhere` ne sont **pas enfermés dans une parenthèse**. En SQL, `AND` lie
 * plus fort que `OR`, si bien que :
 *
 *     WHERE EXISTS(cloisonnement) AND identifier LIKE ? OR phone LIKE ? OR (...)
 *
 * se lit en réalité :
 *
 *     WHERE (EXISTS(cloisonnement) AND identifier LIKE ?)
 *        OR (phone LIKE ?)
 *        OR (...)
 *
 * Autrement dit : **dès qu'on tape un numéro ou un nom, le cloisonnement est
 * contourné** et l'utilisateur voit des producteurs d'autres coopératives. Aucune
 * erreur, aucun message — juste des lignes en trop, que personne ne remarque tant
 * qu'on ne les cherche pas.
 *
 * Les tests de cette classe **échouaient** sur l'ancien code. Ils ne figent donc
 * pas le comportement existant : ils figent le comportement ATTENDU, et c'est
 * volontaire — on ne caractérise pas une fuite de données, on la corrige.
 */
class FarmerTableSearchTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * ⚠️ UNE SEULE CAMPAGNE EN COURS, ET TOUS LES ACHATS DEDANS.
     *
     * L'écran filtre désormais sur L'ACTIVITÉ d'une campagne : sans campagne
     * commune, chaque `Purchase::factory()` en fabriquerait une nouvelle (voir
     * PurchaseFactory), toutes « en cours » et toutes nommées « Cacao ». La
     * campagne retenue par défaut serait alors l'une d'elles au hasard, et les
     * producteurs rattachés aux autres disparaîtraient de la liste — un test qui
     * échoue une fois sur deux sans que rien n'ait changé.
     *
     * En figeant la campagne ici, ces tests éprouvent bien le chemin NOMINAL de
     * l'écran (la jointure sur l'activité), cloisonnement compris.
     */
    private Year $campagne;

    protected function setUp(): void
    {
        parent::setUp();

        $this->campagne = Year::factory()
            ->current()
            ->forSpeculation(Speculation::factory()->cacao()->create())
            ->create(['year_start_at' => '2025-10-01', 'year_end_at' => '2026-03-31']);
    }

    /** Une coopérative, avec son administrateur et son délégué. */
    private function cooperative(string $name): array
    {
        $agribusiness = Agribusiness::factory()->create(['name' => $name]);

        $admin = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $agribusiness->id,
        ]);

        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
        ]);

        return [$agribusiness, $admin, $delegue];
    }

    /**
     * Rend un producteur visible d'une coopérative : c'est l'ACHAT qui crée le
     * lien, pas une colonne sur le producteur (voir FarmerTable::query()).
     */
    private function farmerOf(User $delegue, array $attributes = []): Farmer
    {
        $farmer = Farmer::factory()->create($attributes);

        Purchase::factory()
            ->forFarmer($farmer)
            ->byUser($delegue)
            ->forYear($this->campagne)
            ->create();

        return $farmer;
    }

    /**
     * Les matricules affichés par le tableau pour cet utilisateur.
     *
     * ⚠️ Le terme de recherche vit dans `filters.search`, PAS dans une propriété
     * `search` : c'est le socle DataTableComponent qui le range là
     * (`WithFilters::getFilter()`). Le poser au mauvais endroit donne un test qui
     * passe sans rien filtrer — donc un test qui ne prouve rien.
     */
    private function visibleIdentifiers(User $user, array $set = []): array
    {
        $component = Livewire::actingAs($user)->test(FarmerTable::class);

        foreach ($set as $key => $value) {
            $component->set($key === 'search' ? 'filters.search' : $key, $value);
        }

        return $component->instance()->query()->pluck('identifier')->all();
    }

    // ------------------------------------------------------------------------
    // 🔐 LE CLOISONNEMENT — LA PARTIE QUI COMPTE
    // ------------------------------------------------------------------------

    /** Sans recherche, une coopérative ne voit que ses producteurs. */
    public function test_une_cooperative_ne_voit_que_ses_producteurs(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');
        [, , $autreDelegue] = $this->cooperative('COOP B');

        $mien = $this->farmerOf($delegue, ['lastname' => 'KOUASSI']);
        $autre = $this->farmerOf($autreDelegue, ['lastname' => 'KOUAME']);

        $visibles = $this->visibleIdentifiers($admin);

        $this->assertContains($mien->identifier, $visibles);
        $this->assertNotContains($autre->identifier, $visibles);
    }

    /**
     * ⚠️ LE TEST QUI PORTE TOUTE LA SÉCURITÉ DE CET ÉCRAN.
     *
     * Rechercher un NUMÉRO ne doit pas faire apparaître le producteur d'une autre
     * coopérative. C'est exactement ce que faisait l'ancien code : le `orWhere`
     * non groupé sortait du cloisonnement (voir l'en-tête de classe).
     *
     * Si ce test tombe un jour parce que quelqu'un a « simplifié » la recherche en
     * enlevant la parenthèse, ce n'est pas le test qu'il faut ajuster.
     */
    public function test_la_recherche_par_telephone_ne_fait_pas_fuiter_une_autre_cooperative(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');
        [, , $autreDelegue] = $this->cooperative('COOP B');

        $this->farmerOf($delegue, ['phone' => '0700000001']);
        $espion = $this->farmerOf($autreDelegue, ['phone' => '0700000002']);

        // On cherche le préfixe commun aux deux numéros.
        $visibles = $this->visibleIdentifiers($admin, ['search' => '07000000']);

        $this->assertNotContains(
            $espion->identifier,
            $visibles,
            "FUITE : la recherche par téléphone laisse voir un producteur d'une autre coopérative."
        );
    }

    /** Même exigence sur le nom : le cloisonnement prime sur le critère. */
    public function test_la_recherche_par_nom_ne_fait_pas_fuiter_une_autre_cooperative(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');
        [, , $autreDelegue] = $this->cooperative('COOP B');

        $this->farmerOf($delegue, ['lastname' => 'TRAORE']);
        $espion = $this->farmerOf($autreDelegue, ['lastname' => 'TRAORE']);

        $visibles = $this->visibleIdentifiers($admin, ['search' => 'TRAORE']);

        $this->assertNotContains(
            $espion->identifier,
            $visibles,
            "FUITE : la recherche par nom laisse voir un producteur d'une autre coopérative."
        );
    }

    /** Et sur le matricule. */
    public function test_la_recherche_par_matricule_ne_fait_pas_fuiter_une_autre_cooperative(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');
        [, , $autreDelegue] = $this->cooperative('COOP B');

        $this->farmerOf($delegue, ['identifier' => 'FRMAA00001']);
        $espion = $this->farmerOf($autreDelegue, ['identifier' => 'FRMAA00002']);

        $visibles = $this->visibleIdentifiers($admin, ['search' => 'FRMAA']);

        $this->assertNotContains(
            $espion->identifier,
            $visibles,
            "FUITE : la recherche par matricule laisse voir un producteur d'une autre coopérative."
        );
    }

    /** Une délégation reste bornée à sa délégation, recherche comprise. */
    public function test_une_delegation_ne_voit_que_sa_delegation_meme_en_recherchant(): void
    {
        $maDelegation = Delegation::factory()->create();
        $autreDelegation = Delegation::factory()->create();

        $maCoop = Agribusiness::factory()->create(['delegation_id' => $maDelegation->id]);
        $autreCoop = Agribusiness::factory()->create(['delegation_id' => $autreDelegation->id]);

        $monDelegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $maCoop->id]);
        $autreDelegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $autreCoop->id]);

        $agent = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $maDelegation->id,
        ]);

        $mien = $this->farmerOf($monDelegue, ['lastname' => 'BAMBA']);
        $espion = $this->farmerOf($autreDelegue, ['lastname' => 'BAMBA']);

        $visibles = $this->visibleIdentifiers($agent, ['search' => 'BAMBA']);

        $this->assertContains($mien->identifier, $visibles);
        $this->assertNotContains(
            $espion->identifier,
            $visibles,
            "FUITE : la recherche laisse voir un producteur d'une autre délégation."
        );
    }

    /**
     * L'ADMINISTRATEUR voit les producteurs ayant acheté auprès d'un DÉLÉGUÉ — et
     * eux seuls. Un producteur dont le seul achat vient d'un autre profil (agent
     * de délégation, compte de service…) ne lui apparaît pas.
     *
     * Cette branche du cloisonnement n'était couverte par aucun test. Elle l'est
     * maintenant, parce que la requête qui la porte a été réécrite : sans ce
     * filet, on ne saurait pas si la réécriture change QUI voit QUOI — la seule
     * chose qu'une optimisation n'a pas le droit de changer.
     */
    public function test_un_administrateur_ne_voit_que_les_producteurs_passes_par_un_delegue(): void
    {
        [$agribusiness, , $delegue] = $this->cooperative('COOP A');

        // Un compte de la même coopérative, mais qui n'est PAS délégué.
        $nonDelegue = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $agribusiness->id,
        ]);

        $viaDelegue = $this->farmerOf($delegue, ['lastname' => 'TOURE']);
        $viaAutre = $this->farmerOf($nonDelegue, ['lastname' => 'TOURE']);

        $visibles = $this->visibleIdentifiers($this->userWithRole('ADMINISTRATEUR'));

        $this->assertContains($viaDelegue->identifier, $visibles);
        $this->assertNotContains($viaAutre->identifier, $visibles);
    }

    /**
     * ============================================================================
     *  L'ÉCRAN EST UNE LISTE D'ACTIVITÉ — Y COMPRIS POUR LE DÉVELOPPEUR
     * ============================================================================
     *
     * ⚠️ C'EST UN CHANGEMENT DE SENS, ET IL EST VOLONTAIRE. Cet écran ne montre
     * plus « toutes les fiches enregistrées » mais « les producteurs qui ont
     * transacté ». Sur une campagne, un producteur sans achat n'y a donc pas sa
     * place, quel que soit le profil qui regarde.
     *
     * Le développeur garde malgré tout son accès de diagnostic : « Toutes les
     * campagnes » lève la condition d'existence pour LUI SEUL. C'est ce que ce
     * test vérifie dans ses deux moitiés — la seconde est la porte à ne pas
     * refermer, sans quoi une fiche créée par erreur deviendrait introuvable
     * depuis le back-office.
     */
    public function test_un_developpeur_retrouve_un_producteur_sans_achat_via_toutes_les_campagnes(): void
    {
        [, , $delegue] = $this->cooperative('COOP A');

        $avecAchat = $this->farmerOf($delegue, ['lastname' => 'YAO']);
        $sansAchat = Farmer::factory()->create(['lastname' => 'YAO']);

        $developpeur = $this->userWithRole('DEVELOPER');

        // Sur une campagne : seuls les producteurs actifs.
        $surLaCampagne = $this->visibleIdentifiers($developpeur);

        $this->assertContains($avecAchat->identifier, $surLaCampagne);
        $this->assertNotContains($sansAchat->identifier, $surLaCampagne);

        // Toutes campagnes : le développeur voit aussi la fiche sans achat.
        $toutes = $this->visibleIdentifiers($developpeur, [
            'advancedFilters' => ['year_id' => FarmerTable::TOUTES_CAMPAGNES],
        ]);

        $this->assertContains($avecAchat->identifier, $toutes);
        $this->assertContains($sansAchat->identifier, $toutes);
    }

    /**
     * Les autres profils, eux, ne retrouvent PAS une fiche sans achat, même en
     * « toutes campagnes » : pour eux, la condition d'existence est aussi le
     * cloisonnement. La lever ouvrirait la liste entière.
     */
    public function test_les_autres_profils_ne_voient_jamais_un_producteur_sans_achat(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $avecAchat = $this->farmerOf($delegue, ['lastname' => 'YAO']);
        $sansAchat = Farmer::factory()->create(['lastname' => 'YAO']);

        $toutes = $this->visibleIdentifiers($admin, [
            'advancedFilters' => ['year_id' => FarmerTable::TOUTES_CAMPAGNES],
        ]);

        $this->assertContains($avecAchat->identifier, $toutes);
        $this->assertNotContains($sansAchat->identifier, $toutes);
    }

    /**
     * Un utilisateur porteur d'un rôle donné.
     *
     * ⚠️ Le rôle passe par le pivot « role_user », pas par une colonne de users :
     * isAdmin() / isDeveloper() interrogent hasRole(). Poser « type » ne suffirait
     * pas, et le test tomberait dans la mauvaise branche du cloisonnement sans
     * qu'on s'en aperçoive.
     */
    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $role = \App\Models\Role::firstOrCreate(['name' => $roleName]);

        \Illuminate\Support\Facades\DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    // ------------------------------------------------------------------------
    // LA RECHERCHE ELLE-MÊME
    // ------------------------------------------------------------------------

    public function test_la_recherche_trouve_par_matricule_nom_prenom_et_telephone(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $cible = $this->farmerOf($delegue, [
            'identifier' => 'FRMZZ99999',
            'lastname' => 'YEBOUA',
            'firstname' => 'Adjoua',
            'phone' => '0511223344',
        ]);
        $this->farmerOf($delegue, [
            'identifier' => 'FRMQQ11111',
            'lastname' => 'DIABATE',
            'firstname' => 'Moussa',
            'phone' => '0799887766',
        ]);

        foreach (['FRMZZ', 'YEBOUA', 'Adjoua', '0511'] as $terme) {
            $this->assertSame(
                [$cible->identifier],
                $this->visibleIdentifiers($admin, ['search' => $terme]),
                "La recherche « {$terme} » n'a pas trouvé le bon producteur, et lui seul."
            );
        }
    }

    /**
     * ⚠️ CHANGEMENT DE COMPORTEMENT ASSUMÉ — recherche par PRÉFIXE.
     *
     * L'ancienne recherche utilisait `LIKE '%terme%'`. Un joker en tête de motif
     * **interdit à la base d'utiliser un index** : sur plus d'un million de
     * producteurs, chaque frappe déclenchait un balayage complet de la table.
     *
     * On cherche donc désormais par PRÉFIXE (`terme%`), comme le fait déjà
     * PurchaseTable. Conséquence à connaître : chercher « BOUA » ne trouve plus
     * « YEBOUA ». C'est le prix d'une recherche qui répond, et le compromis retenu
     * — les utilisateurs tapent un début de nom ou de matricule, pas un milieu.
     */
    public function test_la_recherche_porte_sur_le_debut_du_terme_et_non_le_milieu(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $farmer = $this->farmerOf($delegue, ['lastname' => 'YEBOUA']);

        $this->assertContains($farmer->identifier, $this->visibleIdentifiers($admin, ['search' => 'YEB']));
        $this->assertNotContains($farmer->identifier, $this->visibleIdentifiers($admin, ['search' => 'BOUA']));
    }

    /** Un numéro saisi avec des espaces ou un indicatif reste trouvable. */
    public function test_le_telephone_se_cherche_quel_que_soit_le_formatage_saisi(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $farmer = $this->farmerOf($delegue, ['phone' => '0700000001']);

        foreach (['07 00 00', '07-00-00'] as $saisie) {
            $this->assertContains(
                $farmer->identifier,
                $this->visibleIdentifiers($admin, ['search' => $saisie]),
                "Le numéro saisi « {$saisie} » n'a pas été retrouvé."
            );
        }
    }

    // ------------------------------------------------------------------------
    // LES FILTRES AVANCÉS
    // ------------------------------------------------------------------------

    public function test_les_filtres_avances_ciblent_un_champ_precis(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $cible = $this->farmerOf($delegue, [
            'identifier' => 'FRMAB12345',
            'lastname' => 'KONE',
            'firstname' => 'Awa',
            'phone' => '0102030405',
        ]);
        $this->farmerOf($delegue, [
            'identifier' => 'FRMCD67890',
            'lastname' => 'SANGARE',
            'firstname' => 'Bakary',
            'phone' => '0506070809',
        ]);

        $cas = [
            ['matricule' => 'FRMAB'],
            ['nom' => 'KONE'],
            ['prenom' => 'Awa'],
            ['telephone' => '01 02 03'],
        ];

        // Le département vit sur le producteur, il n'est donc pas posé par les
        // attributs communs ci-dessus : on le renseigne à part.
        //
        // ⚠️ LA VALEUR EST ENTIÈRE, ET NON UN PRÉFIXE. Le département est devenu
        // une liste déroulante alimentée par le référentiel « departements » : il
        // reçoit désormais un nom exact et se compare à l'identique. Voir
        // FarmerFiltreDepartementDelegationTest.
        $cible->update(['departement' => 'DIVO']);
        $cas[] = ['departement' => 'DIVO'];

        foreach ($cas as $filtre) {
            $this->assertSame(
                [$cible->identifier],
                $this->visibleIdentifiers($admin, ['advancedFilters' => $filtre]),
                'Le filtre ' . key($filtre) . " n'a pas isolé le bon producteur."
            );
        }
    }

    /** Un filtre avancé ne contourne pas le cloisonnement non plus. */
    public function test_un_filtre_avance_ne_fait_pas_fuiter_une_autre_cooperative(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');
        [, , $autreDelegue] = $this->cooperative('COOP B');

        $this->farmerOf($delegue, ['lastname' => 'OUATTARA']);
        $espion = $this->farmerOf($autreDelegue, ['lastname' => 'OUATTARA']);

        $visibles = $this->visibleIdentifiers($admin, ['advancedFilters' => ['nom' => 'OUATTARA']]);

        $this->assertNotContains($espion->identifier, $visibles);
    }

    /**
     * ⚠️ LE DÉPARTEMENT DU PRODUCTEUR, PAS LA DÉLÉGATION DE SA COOPÉRATIVE.
     *
     * Ces deux notions se ressemblent et cohabitent sur le même écran, ce qui rend
     * la confusion facile :
     *
     *   - `farmers.departement` — où se trouve LE PRODUCTEUR. C'est ce que filtre
     *     ce critère.
     *   - la colonne intitulée « Département/Délégation » — qui, malgré son nom,
     *     n'affiche QUE la délégation de la coopérative
     *     (voir backend/farmer/department.blade.php).
     *
     * Ce test fige le bon champ. Sans lui, quelqu'un qui voit la colonne pourrait
     * « corriger » le filtre pour le faire porter sur la délégation, et personne ne
     * s'en apercevrait avant qu'un utilisateur ne signale des résultats incohérents.
     */
    public function test_le_filtre_departement_porte_sur_le_departement_du_producteur(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $aDivo = $this->farmerOf($delegue, ['departement' => 'DIVO']);
        $aGagnoa = $this->farmerOf($delegue, ['departement' => 'GAGNOA']);
        $sansDepartement = $this->farmerOf($delegue, ['departement' => null]);

        $visibles = $this->visibleIdentifiers($admin, ['advancedFilters' => ['departement' => 'DIVO']]);

        $this->assertContains($aDivo->identifier, $visibles);
        $this->assertNotContains($aGagnoa->identifier, $visibles);
        // Un producteur sans département n'apparaît pas non plus : il n'est pas
        // « de tous les départements », il n'est d'aucun.
        $this->assertNotContains($sansDepartement->identifier, $visibles);
    }

    /**
     * ⚠️ LE DÉPARTEMENT SE COMPARE À L'IDENTIQUE — CE TEST A CHANGÉ DE SENS.
     *
     * Il vérifiait la recherche par PRÉFIXE, qui avait un sens tant que le
     * critère se saisissait au clavier. C'est maintenant une liste déroulante
     * alimentée par le référentiel : la valeur reçue est un nom exact.
     *
     * Garder le préfixe serait devenu dangereux plutôt qu'utile — choisir
     * « BUYO » dans la liste ramènerait aussi « BUYOKRO », un département voisin
     * que personne n'a demandé et que rien à l'écran ne signalerait.
     *
     * L'égalité stricte n'est pas un renoncement à l'index : elle s'en sert
     * mieux qu'un « like ».
     */
    public function test_le_filtre_departement_se_compare_a_l_identique(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $cible = $this->farmerOf($delegue, ['departement' => 'SAKASSOU']);

        $this->assertContains(
            $cible->identifier,
            $this->visibleIdentifiers($admin, ['advancedFilters' => ['departement' => 'SAKASSOU']]),
            'Le nom exact du département doit trouver le producteur.'
        );

        foreach (['SAKA', 'KASSOU'] as $partiel) {
            $this->assertNotContains(
                $cible->identifier,
                $this->visibleIdentifiers($admin, ['advancedFilters' => ['departement' => $partiel]]),
                "Une valeur partielle (« {$partiel} ») ne doit plus rien trouver."
            );
        }
    }

    /** Le département ne contourne pas le cloisonnement, comme les autres critères. */
    public function test_le_filtre_departement_ne_fait_pas_fuiter_une_autre_cooperative(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');
        [, , $autreDelegue] = $this->cooperative('COOP B');

        $mien = $this->farmerOf($delegue, ['departement' => 'MAN']);
        $espion = $this->farmerOf($autreDelegue, ['departement' => 'MAN']);

        $visibles = $this->visibleIdentifiers($admin, ['advancedFilters' => ['departement' => 'MAN']]);

        $this->assertContains($mien->identifier, $visibles);
        $this->assertNotContains(
            $espion->identifier,
            $visibles,
            "FUITE : le filtre département laisse voir un producteur d'une autre coopérative."
        );
    }

    /** Un filtre vide ne restreint rien (sinon la liste se viderait sans raison). */
    public function test_un_filtre_vide_est_ignore(): void
    {
        [, $admin, $delegue] = $this->cooperative('COOP A');

        $farmer = $this->farmerOf($delegue);

        $visibles = $this->visibleIdentifiers($admin, [
            'advancedFilters' => ['nom' => '', 'telephone' => ''],
        ]);

        $this->assertContains($farmer->identifier, $visibles);
    }
}
