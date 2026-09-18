<?php

namespace Tests\Feature\Agribusiness;

use App\Http\Livewire\Agribusiness\AgribusinessTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA LISTE DES COOPÉRATIVES (AgribusinessTable) — CARACTÉRISATION
 * ============================================================================
 *
 * Ce fichier est un FILET, pas une spécification. Il est écrit AVANT la
 * refactorisation de l'écran et fige ce que le code fait aujourd'hui, pour qu'on
 * puisse ensuite le réécrire en sachant, à chaque étape, si on a changé quelque
 * chose sans le vouloir.
 *
 * ----------------------------------------------------------------------------
 *  LES QUATRE COMPORTEMENTS QU'ON FIGE
 * ----------------------------------------------------------------------------
 *
 *  1. **Le préfixe « SC ».** La liste ne montre QUE les coopératives dont la
 *     référence commence par « SC ». Ce n'est pas un détail cosmétique : c'est ce
 *     qui distingue une coopérative d'un acheteur (« Buyer »), qui vit dans la
 *     même table avec une autre référence.
 *
 *  2. 🔐 **Le cloisonnement par délégation.** Un administrateur voit tout ; tout
 *     autre profil est borné à SA délégation.
 *
 *     ⚠️ Bien lire : le profil coopérative voit **toutes les coopératives de sa
 *     délégation**, pas seulement la sienne. C'est le comportement actuel, et on
 *     le fige tel quel — le changer serait une décision métier, pas un effet de
 *     bord de refactorisation.
 *
 *  3. **La recherche**, sur la référence, le sigle, le nom, la ville, le
 *     département et le nom de la délégation.
 *
 *  4. **La quantité achetée**, seule vraie valeur calculée de l'écran.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI LA QUANTITÉ EST LUE PAR LA COLONNE ET NON PAR LE MODÈLE
 * ----------------------------------------------------------------------------
 *
 * On aurait pu appeler « Agribusiness::agribusinessBuyQuery() » directement. On
 * ne le fait pas : c'est précisément ce que la refactorisation va cesser
 * d'utiliser (un appel par ligne affichée). Un test qui interroge le modèle
 * resterait vert alors même que l'écran, lui, aurait changé de chiffre.
 *
 * On passe donc par la CELLULE — ce que l'utilisateur lit vraiment. Le test
 * survit ainsi au déplacement du calcul, et c'est tout son intérêt.
 */
class AgribusinessTableTest extends TestCase
{
    use DatabaseTransactions;

    private Year $campagne;

    /**
     * ⚠️ LA SPÉCULATION EST GARDÉE, ET IL FAUT S'EN SERVIR PARTOUT.
     *
     * agribusinessBuyQuery() résout la campagne de référence ainsi :
     *
     *     Speculation::where('speculation_name', 'Cacao')->value('id')
     *
     * « value() » prend la PREMIÈRE ligne venue. Tant qu'il n'existe qu'un seul
     * Cacao — le cas en production — c'est sans ambiguïté. Mais toute campagne
     * créée sans « forSpeculation() » en fabrique un SECOND (c'est le défaut de
     * SpeculationFactory), et la résolution peut alors tomber sur celui-là : plus
     * aucune campagne en cours ne correspond, et toutes les quantités affichent 0.
     *
     * Rencontré en écrivant ce fichier. Toute campagne créée ici passe donc par
     * cette même spéculation.
     */
    private Speculation $cacao;

    /** Délégation par défaut des coopératives de test — voir cooperative(). */
    private Delegation $delegationParDefaut;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ Sans campagne EN COURS de la spéculation « Cacao », la quantité
        // achetée vaut 0 pour tout le monde : agribusinessBuyQuery() cherche
        // exactement cette campagne quand la session ne dit rien (le cas ici).
        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $this->delegationParDefaut = Delegation::factory()->create(['delegation_name' => 'DELEGATION TEST']);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /**
     * Une coopérative listable.
     *
     * ⚠️ DEUX PRÉCAUTIONS, ET AUCUNE N'EST DÉCORATIVE.
     *
     * 1. **La référence commence par « SC »** : c'est la condition d'apparition
     *    dans cet écran (voir le point 1 de l'en-tête). La factory produit
     *    « AGB… » par défaut, ce qui rendrait la coopérative INVISIBLE — et le
     *    test vert pour la mauvaise raison.
     *
     * 2. **Une délégation est toujours rattachée.** La colonne « Délégation
     *    régionale » lit « $row->delegation->delegation_name » SANS garde : une
     *    coopérative sans délégation fait planter le rendu de la page entière
     *    (« Attempt to read property on null »). C'est un vrai défaut de l'écran,
     *    et « agribusinesses.delegation_id » est bien nullable en base.
     *
     *    Ce filet-ci fige le comportement EXISTANT, il ne peut donc pas partir en
     *    erreur ; le cas nul est couvert par son propre test dans le commit qui
     *    pose la garde.
     */
    private function cooperative(array $attributs = [], ?Delegation $delegation = null): Agribusiness
    {
        return Agribusiness::factory()->create(array_merge([
            'reference' => 'SC' . strtoupper(Str::random(6)),
            'delegation_id' => ($delegation ?? $this->delegationParDefaut)->id,
        ], $attributs));
    }

    /**
     * Un utilisateur porteur d'un rôle.
     *
     * ⚠️ Le rôle passe par le pivot maison « role_user », pas par la colonne
     * « type » de users : isAdmin() interroge hasRole(). Poser « type » ne
     * suffirait pas et l'utilisateur tomberait dans la mauvaise branche du
     * cloisonnement, sans la moindre erreur.
     */
    private function utilisateurAvecRole(string $role, array $attributs = []): User
    {
        $user = User::factory()->create($attributs);
        $roleModel = Role::firstOrCreate(['name' => $role]);

        DB::table('role_user')->insert([
            'role_id' => $roleModel->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Un administrateur : le seul profil qui voit toutes les délégations. */
    private function administrateur(): User
    {
        return $this->utilisateurAvecRole('ADMINISTRATEUR');
    }

    /**
     * Un achat de la coopérative, avec ses sacs.
     *
     * Le lien coopérative → achat passe par l'UTILISATEUR : agribusinessBuyQuery()
     * joint agribusinesses → users → purchases → purchase_items. Un achat n'est
     * donc compté que s'il a été saisi par un utilisateur rattaché à la coop.
     *
     * ⚠️ Les sacs sont insérés en SQL DIRECT, jamais via PurchaseItem::create().
     * L'observer du modèle programme un register_shutdown_function qui s'exécute
     * APRÈS le rollback de DatabaseTransactions : on récolte une erreur fatale
     * masquée (« ExceptionHandler is not instantiable »), avec un EXIT 255 alors
     * que la suite s'annonce verte. Piège connu, déjà rencontré sur les stats.
     */
    private function achat(Agribusiness $coop, array $poidsDesSacs, ?Year $campagne = null, ?string $date = null): Purchase
    {
        $acheteur = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        $purchase = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($acheteur)
            ->forYear($campagne ?? $this->campagne)
            ->create($date ? ['created_at' => $date] : []);

        foreach ($poidsDesSacs as $poids) {
            DB::table('purchase_items')->insert([
                'id' => (string) Str::uuid(),
                'purchase_id' => $purchase->id,
                'weight' => $poids,
                'amount' => $poids * 10,
                'code' => 'SAC' . strtoupper(Str::random(6)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $purchase;
    }

    /**
     * Les références affichées par le tableau pour cet utilisateur.
     *
     * ⚠️ DEUX PIÈGES, TOUS DEUX RENCONTRÉS EN ÉCRIVANT CE FICHIER.
     *
     * 1. **Les critères vivent dans « advancedFilters », PAS dans « filters ».**
     *    Les six filtres et la recherche générale ont quitté le menu déroulant du
     *    tableau pour le panneau de recherche
     *    (Agribusiness\AdvancedAgribusinessFilter) ; les CLÉS, elles, n'ont pas
     *    changé. Écrire dans « filters » ne lèverait aucune erreur : les critères
     *    seraient ignorés, et le test passerait au vert en ne mesurant plus rien.
     *
     * 2. **Les valeurs sont converties en chaîne**, et ce n'est pas cosmétique.
     *    Un « $delegation->id » n'est pas une chaîne : c'est un objet
     *    Ramsey\Uuid\Lazy\LazyUuidFromString. Livewire ne sait pas sérialiser un
     *    objet quelconque dans une propriété publique et **abandonne la valeur en
     *    silence** — le filtre reste vide, la liste n'est pas filtrée, et le test
     *    échoue en accusant le code de production alors qu'il fonctionne.
     */
    private function referencesVisibles(User $user, array $filtres = []): array
    {
        $composant = Livewire::actingAs($user)->test(AgribusinessTable::class);

        if ($filtres !== []) {
            $composant->set('advancedFilters', array_map(
                fn ($valeur) => (string) $valeur,
                $filtres
            ));
        }

        return $composant->instance()->query()->pluck('reference')->all();
    }

    /**
     * La cellule « Qté achetée (Kg) » telle que l'écran la rend, débarrassée de
     * son habillage HTML. C'est ce que l'utilisateur lit.
     */
    private function celluleQuantiteAchetee(User $user, Agribusiness $coop): string
    {
        $table = Livewire::actingAs($user)->test(AgribusinessTable::class)->instance();

        $ligne = $table->query()->get()->firstWhere('id', $coop->id);
        $this->assertNotNull($ligne, "La coopérative n'apparaît pas dans la liste.");

        $colonne = collect($table->columns())
            ->first(fn ($c) => $c->text === 'Qté achetée (Kg)');

        return trim(strip_tags((string) $colonne->formatted($ligne, $colonne)));
    }

    // ------------------------------------------------------------------------
    // 1. LE PRÉFIXE « SC »
    // ------------------------------------------------------------------------

    /**
     * La table « agribusinesses » héberge deux populations : les coopératives
     * (référence « SC… ») et les acheteurs, listés par un autre écran. Retirer ce
     * filtre ferait apparaître les seconds ici, sans erreur visible.
     */
    public function test_seules_les_references_commencant_par_SC_sont_listees(): void
    {
        $this->cooperative(['reference' => 'SC000001']);
        $this->cooperative(['reference' => 'BUY000001']);

        $visibles = $this->referencesVisibles($this->administrateur());

        $this->assertContains('SC000001', $visibles);
        $this->assertNotContains('BUY000001', $visibles);
    }

    // ------------------------------------------------------------------------
    // 2. 🔐 LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /** Un administrateur voit les coopératives de toutes les délégations. */
    public function test_un_administrateur_voit_toutes_les_delegations(): void
    {
        $nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->cooperative(['reference' => 'SCNORD1'], $nord);
        $this->cooperative(['reference' => 'SCSUD1'], $sud);

        $visibles = $this->referencesVisibles($this->administrateur());

        $this->assertContains('SCNORD1', $visibles);
        $this->assertContains('SCSUD1', $visibles);
    }

    /**
     * 🔐 Tout profil non administrateur est borné à SA délégation.
     *
     * ⚠️ Y COMPRIS un profil coopérative : il voit toutes les coopératives de sa
     * délégation, pas seulement la sienne. C'est le comportement actuel. On le
     * fige sans le juger — mais il mérite d'être connu de qui relira cet écran.
     */
    public function test_un_profil_non_administrateur_ne_voit_que_sa_delegation(): void
    {
        $nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->cooperative(['reference' => 'SCNORD1'], $nord);
        $this->cooperative(['reference' => 'SCNORD2'], $nord);
        $this->cooperative(['reference' => 'SCSUD1'], $sud);

        // Le rattachement se fait par users.delegation_id, que la relation
        // User::delegation() résout vers delegations.id (un UUID).
        $agent = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $nord->id,
        ]);

        $visibles = $this->referencesVisibles($agent);

        $this->assertContains('SCNORD1', $visibles);
        $this->assertContains('SCNORD2', $visibles);
        $this->assertNotContains('SCSUD1', $visibles);
    }

    /**
     * Le filtre « Délégation », proposé aux seuls administrateurs, borne la liste
     * à la délégation choisie.
     */
    public function test_le_filtre_delegation_borne_la_liste(): void
    {
        $nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->cooperative(['reference' => 'SCNORD1'], $nord);
        $this->cooperative(['reference' => 'SCSUD1'], $sud);

        $visibles = $this->referencesVisibles(
            $this->administrateur(),
            ['delegation_filter' => $nord->id]
        );

        $this->assertContains('SCNORD1', $visibles);
        $this->assertNotContains('SCSUD1', $visibles);
    }

    // ------------------------------------------------------------------------
    // 3. LA RECHERCHE
    // ------------------------------------------------------------------------

    /**
     * La référence se cherche telle qu'elle s'affiche — l'utilisateur lit
     * « SC000123 » à l'écran et tape « SC000123 ».
     */
    public function test_la_recherche_trouve_par_reference_complete(): void
    {
        $this->cooperative(['reference' => 'SC000123']);
        $this->cooperative(['reference' => 'SC000999']);

        $visibles = $this->referencesVisibles($this->administrateur(), ['search' => 'SC000123']);

        $this->assertSame(['SC000123'], $visibles);
    }

    /**
     * Elle se cherche AUSSI sans son préfixe : l'écran recolle le « SC » devant
     * ce qui est tapé. Les deux formes doivent continuer à fonctionner.
     */
    public function test_la_recherche_trouve_par_reference_sans_le_prefixe(): void
    {
        $this->cooperative(['reference' => 'SC000123']);
        $this->cooperative(['reference' => 'SC000999']);

        $visibles = $this->referencesVisibles($this->administrateur(), ['search' => '000123']);

        $this->assertSame(['SC000123'], $visibles);
    }

    /** Le sigle, le nom et la ville sont cherchables. */
    public function test_la_recherche_trouve_par_sigle_nom_et_ville(): void
    {
        $this->cooperative([
            'reference' => 'SCTROUVE',
            'sigle' => 'COOPAB',
            'name' => 'COOPERATIVE AGRICOLE DE BOUAKE',
            'city' => 'BOUAKE',
        ]);
        $this->cooperative(['reference' => 'SCAUTRE', 'sigle' => 'ZZZ', 'name' => 'AUTRE', 'city' => 'ABIDJAN']);

        $admin = $this->administrateur();

        $this->assertSame(['SCTROUVE'], $this->referencesVisibles($admin, ['search' => 'COOPAB']));
        $this->assertSame(['SCTROUVE'], $this->referencesVisibles($admin, ['search' => 'COOPERATIVE AGRICOLE']));
        $this->assertSame(['SCTROUVE'], $this->referencesVisibles($admin, ['search' => 'BOUAKE']));
    }

    /** Le nom de la délégation est cherchable, alors qu'il vit dans une autre table. */
    public function test_la_recherche_trouve_par_nom_de_delegation(): void
    {
        $nord = Delegation::factory()->create(['delegation_name' => 'DELEGATION DU NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'DELEGATION DU SUD']);

        $this->cooperative(['reference' => 'SCNORD1'], $nord);
        $this->cooperative(['reference' => 'SCSUD1'], $sud);

        $visibles = $this->referencesVisibles($this->administrateur(), ['search' => 'DELEGATION DU NORD']);

        $this->assertSame(['SCNORD1'], $visibles);
    }

    /**
     * 🔐 LE TEST QUI PORTE LA SÉCURITÉ DE CET ÉCRAN.
     *
     * Rechercher ne doit JAMAIS faire sortir du cloisonnement. C'est l'erreur
     * classique : un « orWhere » posé à plat, hors du groupe, et le AND du
     * cloisonnement ne s'applique plus qu'à la première condition — la liste se
     * met alors à montrer les coopératives des autres délégations, sans erreur.
     *
     * Le même défaut a réellement fuité sur l'écran des producteurs (voir
     * FarmerTableSearchTest). Ce test garde la porte de ce côté-ci.
     */
    public function test_la_recherche_ne_fait_pas_sortir_du_cloisonnement(): void
    {
        $nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->cooperative(['reference' => 'SCNORD1', 'sigle' => 'COOPX'], $nord);
        $this->cooperative(['reference' => 'SCSUD1', 'sigle' => 'COOPX'], $sud);

        $agent = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $nord->id,
        ]);

        // Le sigle est le MÊME des deux côtés : si le cloisonnement saute, la
        // coopérative du Sud apparaît.
        $visibles = $this->referencesVisibles($agent, ['search' => 'COOPX']);

        $this->assertContains('SCNORD1', $visibles);
        $this->assertNotContains('SCSUD1', $visibles);
    }

    /**
     * ============================================================================
     *  🐞 LES DEUX FILTRES DE DATE BORNAIENT SUR LA DATE DE CRÉATION
     * ============================================================================
     *
     * ⚠️ C'EST UN CHANGEMENT DE SENS ASSUMÉ, PAS UNE RÉGRESSION. « Date de
     * début » / « Date de fin » portaient sur `agribusinesses.created_at`,
     * c'est-à-dire la date d'ENREGISTREMENT de la coopérative dans SETBC.
     *
     * Les deux questions n'ont rien à voir : une coopérative de 2019 qui achète
     * tous les jours était ABSENTE d'un écran filtré « du 1er au 15 septembre »,
     * tandis qu'une coopérative créée le 2 septembre et qui n'a jamais rien
     * acheté y figurait. C'est la seconde que l'écran montrait, et la première
     * que le Conseil demande.
     *
     * Les filtres s'appellent désormais « Activité — du / au » et portent sur les
     * achats. Le libellé a changé en même temps que le sens : laisser l'ancien
     * aurait garanti la confusion.
     *
     * ⚠️ Ce test échouait AUSSI pour une autre raison, sans rapport : à partir de
     * PHP 8.2, `DateTime::getLastErrors()` rend `false` quand il n'y a aucune
     * erreur, et le `array_sum()` du socle rappasoft lève alors une TypeError sur
     * une date VALIDE. Voir Http\Livewire\Tables\FiltresDeDate.
     */
    public function test_les_filtres_de_date_bornent_sur_l_activite(): void
    {
        $inactive = $this->cooperative(['reference' => 'SCVIEILLE']);
        $active = $this->cooperative(['reference' => 'SCRECENTE']);

        // Les deux sont enregistrées de longue date : la date de création ne doit
        // plus jouer aucun rôle.
        $inactive->forceFill(['created_at' => '2024-01-15 10:00:00'])->save();
        $active->forceFill(['created_at' => '2024-01-15 10:00:00'])->save();

        $this->achat($inactive, [100], null, '2025-10-05 08:00:00');
        $this->achat($active, [100], null, '2025-11-15 08:00:00');

        $admin = $this->administrateur();

        $enNovembre = $this->quantitesVisibles($admin, [
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ]);

        $this->assertSame(100, (int) $enNovembre['SCRECENTE']);
        $this->assertSame(0, (int) $enNovembre['SCVIEILLE'], 'Un achat d\'octobre ne doit pas compter en novembre.');

        $enOctobre = $this->quantitesVisibles($admin, [
            'activity_start' => '2025-10-01',
            'activity_end' => '2025-10-31',
        ]);

        $this->assertSame(100, (int) $enOctobre['SCVIEILLE']);
        $this->assertSame(0, (int) $enOctobre['SCRECENTE']);
    }

    /**
     * Les quantités achetées, indexées par référence, pour les filtres donnés.
     *
     * ⚠️ On regarde la QUANTITÉ et non la simple présence : avec le filtre
     * d'activité, une coopérative sans achat sur la période reste dans la liste
     * (à zéro) — c'est ce qui permet au filtre « Inactives » d'exister et au tri
     * de placer les zéros en fin.
     */
    private function quantitesVisibles(User $user, array $filtres): array
    {
        $composant = Livewire::actingAs($user)->test(AgribusinessTable::class);

        // ⚠️ Les criteres passent par « advancedFilters », plus par « filters » :
        // ils ont quitte le menu deroulant du tableau pour le panneau de
        // recherche. Les CLES n'ont pas change, et ecrire dans « filters » ne
        // leverait AUCUNE erreur — les criteres seraient simplement ignores, et
        // le test passerait au vert en ne mesurant plus rien.
        if ($filtres !== []) {
            $composant->set('advancedFilters', $filtres);
        }

        return $composant->instance()->query()->get()
            ->pluck('purchased_weight', 'reference')
            ->all();
    }

    // ------------------------------------------------------------------------
    // 4. LA QUANTITÉ ACHETÉE
    // ------------------------------------------------------------------------

    /**
     * La quantité achetée = la somme du poids des sacs de tous les achats saisis
     * par les utilisateurs de la coopérative, sur la campagne en cours.
     */
    public function test_la_quantite_achetee_somme_les_sacs_de_la_cooperative(): void
    {
        $coop = $this->cooperative(['reference' => 'SCQTE1']);

        $this->achat($coop, [100, 50]);
        $this->achat($coop, [25]);

        $this->assertSame('175', $this->celluleQuantiteAchetee($this->administrateur(), $coop));
    }

    /** Elle ne compte QUE la campagne en cours, pas les campagnes passées. */
    public function test_la_quantite_achetee_ignore_les_campagnes_passees(): void
    {
        $ancienne = Year::factory()->past()->forSpeculation($this->cacao)->create();
        $coop = $this->cooperative(['reference' => 'SCQTE2']);

        $this->achat($coop, [100]);
        $this->achat($coop, [900], $ancienne);

        $this->assertSame('100', $this->celluleQuantiteAchetee($this->administrateur(), $coop));
    }

    /**
     * Elle ne déborde pas d'une coopérative à l'autre. Une somme qui déborde est
     * exactement ce qu'une jointure mal fermée produit, et personne ne le
     * remarque avant une réclamation.
     */
    public function test_la_quantite_achetee_ne_deborde_pas_d_une_cooperative_a_l_autre(): void
    {
        $a = $this->cooperative(['reference' => 'SCQTEA']);
        $b = $this->cooperative(['reference' => 'SCQTEB']);

        $this->achat($a, [100]);
        $this->achat($b, [700]);

        $admin = $this->administrateur();

        $this->assertSame('100', $this->celluleQuantiteAchetee($admin, $a));
        $this->assertSame('700', $this->celluleQuantiteAchetee($admin, $b));
    }

    /** Une coopérative sans achat affiche 0, pas une cellule vide ni une erreur. */
    public function test_une_cooperative_sans_achat_affiche_zero(): void
    {
        $coop = $this->cooperative(['reference' => 'SCQTE0']);

        $this->assertSame('0', $this->celluleQuantiteAchetee($this->administrateur(), $coop));
    }

    // ------------------------------------------------------------------------
    // 5. LE COÛT — LE TEST QUI EMPÊCHE LE N+1 DE REVENIR
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE NOMBRE DE REQUÊTES NE DOIT PAS DÉPENDRE DU NOMBRE DE LIGNES AFFICHÉES.
     *
     * C'est la formulation honnête du problème corrigé : ce n'était pas « l'écran
     * est lent », c'était « le coût grandit avec la page ». Chaque ligne appelait
     * Agribusiness::agribusinessBuyQuery(), qui enchaînait une requête pour
     * retrouver la campagne puis un SUM sur une jointure de quatre tables dont
     * purchase_items — l'une des plus grosses de l'application.
     *
     * On compare donc une page d'une coopérative à une page de six. Si quelqu'un
     * remet un appel de modèle dans une colonne (« juste pour cette petite
     * valeur »), ce test devient rouge — et c'est exactement son rôle, parce que
     * rien d'autre ne le signalerait avant la production.
     */
    public function test_le_nombre_de_requetes_ne_depend_pas_du_nombre_de_lignes(): void
    {
        $premiere = $this->cooperative(['reference' => 'SCCOUT1']);
        $this->achat($premiere, [100]);

        $avec1 = $this->compterRequetesDuTableau();

        foreach (range(2, 6) as $i) {
            $coop = $this->cooperative(['reference' => 'SCCOUT' . $i]);
            $this->achat($coop, [100, 50]);
        }

        $avec6 = $this->compterRequetesDuTableau();

        $this->assertSame(
            $avec1,
            $avec6,
            "Le nombre de requêtes passe de {$avec1} à {$avec6} quand la page grandit : "
                . "le coût suit encore les lignes, le N+1 est de retour."
        );
    }

    /** Compte les requêtes nécessaires pour produire les lignes ET lire leurs valeurs. */
    private function compterRequetesDuTableau(): int
    {
        $admin = $this->administrateur();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $table = Livewire::actingAs($admin)->test(AgribusinessTable::class)->instance();

        foreach ($table->query()->get() as $ligne) {
            $ligne->purchased_weight;
            $ligne->delegation_name;
        }

        $nombre = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $nombre;
    }

    // ------------------------------------------------------------------------
    // 6. LES TROIS DÉFAUTS CORRIGÉS
    // ------------------------------------------------------------------------

    /**
     * 🐞 LE TRI NE FAISAIT RIEN. Pas d'erreur, pas de message : les lignes ne
     * bougeaient simplement pas.
     *
     * La requête posait « orderByDesc(created_at) » et le socle AJOUTAIT le tri
     * demandé APRÈS, ce qui donne « ORDER BY created_at DESC, sigle ASC ». Le
     * second critère ne départage que les ex æquo du premier — et « created_at »
     * est presque unique, donc il n'y en a jamais.
     *
     * ⚠️ LES DATES DE CRÉATION SONT POSÉES EXPLICITEMENT, ET C'EST INDISPENSABLE.
     *
     * Sans cela, les trois coopératives naissent dans la MÊME SECONDE : elles sont
     * ex æquo sur « created_at », le tri secondaire les départage vraiment, et le
     * test passe sur le code DÉFECTUEUX — vérifié, il passait.
     *
     * C'est le piège même que décrit le correctif : « created_at » est presque
     * unique EN PRODUCTION, ce qui est justement la condition dans laquelle le tri
     * secondaire n'a plus rien à départager. Un test qui crée toutes ses lignes
     * d'un coup reproduit l'exception, pas la règle.
     *
     * Les dates vont donc à l'inverse du tri attendu : l'ordre par défaut (le plus
     * récent d'abord) donne ZZZ, MMM, AAA — soit exactement le contraire du
     * résultat demandé.
     */
    public function test_le_tri_par_sigle_prend_effet(): void
    {
        $this->cooperative(['reference' => 'SCTRI1', 'sigle' => 'AAA', 'created_at' => '2026-01-01 10:00:00']);
        $this->cooperative(['reference' => 'SCTRI2', 'sigle' => 'MMM', 'created_at' => '2026-01-02 10:00:00']);
        $this->cooperative(['reference' => 'SCTRI3', 'sigle' => 'ZZZ', 'created_at' => '2026-01-03 10:00:00']);

        $croissant = $this->referencesTriees('Sigle', 'asc');
        $this->assertSame(['SCTRI1', 'SCTRI2', 'SCTRI3'], $croissant);

        $decroissant = $this->referencesTriees('Sigle', 'desc');
        $this->assertSame(['SCTRI3', 'SCTRI2', 'SCTRI1'], $decroissant);
    }

    /**
     * 🐞 CLIQUER « DÉLÉGATION RÉGIONALE » PRODUISAIT UNE ERREUR SQL.
     *
     * La colonne était déclarée sans nom de champ ; le socle le déduisait du
     * libellé par Str::snake() et obtenait « délégation_régionale », une colonne
     * qui n'existe pas. Le tri porte désormais sur la valeur remontée par la
     * requête.
     *
     * ⚠️ C'est pour CE test que referencesTriees() part du LIBELLÉ de la colonne
     * et va lire le champ qu'elle déclare, au lieu de l'écrire en dur. Écrire
     * « delegation_name » à la main donnerait un test qui, sur l'ancien code, ne
     * correspond à aucune colonne : le socle l'ignorerait en silence, aucune
     * erreur SQL ne serait déclenchée, et le test passerait sans avoir emprunté
     * le chemin défectueux. En partant du libellé, on demande exactement ce que
     * l'en-tête demande — donc « délégation_régionale » sur l'ancien code.
     */
    public function test_le_tri_par_delegation_fonctionne_au_lieu_de_planter(): void
    {
        $alpha = Delegation::factory()->create(['delegation_name' => 'AAA DELEGATION']);
        $omega = Delegation::factory()->create(['delegation_name' => 'ZZZ DELEGATION']);

        // Dates opposées au tri attendu : sans elles, les deux coopératives
        // naissent dans la même seconde et l'ordre par défaut départage au hasard
        // — un test qui réussit une fois sur deux ne prouve rien.
        $this->cooperative(['reference' => 'SCALPHA', 'created_at' => '2026-01-01 10:00:00'], $alpha);
        $this->cooperative(['reference' => 'SCOMEGA', 'created_at' => '2026-01-02 10:00:00'], $omega);

        $triees = $this->referencesTriees('Délégation régionale', 'asc');

        $this->assertSame(['SCALPHA', 'SCOMEGA'], $triees);
    }

    /**
     * 🐞 UNE SEULE COOPÉRATIVE SANS DÉLÉGATION FAISAIT PLANTER TOUTE LA PAGE.
     *
     * La cellule lisait « $row->delegation->delegation_name » sans garde, alors
     * que « agribusinesses.delegation_id » est nullable en base : le rendu du
     * tableau entier échouait sur « Attempt to read property on null ».
     *
     * ⚠️ Ce test échouait AVANT la correction. Il ne fige donc pas l'existant : il
     * fige le comportement attendu, et c'est volontaire — on ne caractérise pas
     * une page qui plante, on la répare.
     */
    public function test_une_cooperative_sans_delegation_ne_fait_plus_planter_la_page(): void
    {
        $this->cooperative(['reference' => 'SCSANSDEL', 'delegation_id' => null]);

        $composant = Livewire::actingAs($this->administrateur())->test(AgribusinessTable::class);

        // Le rendu ne lève plus : la coopérative est là, avec une délégation vide.
        $composant->assertSee('SCSANSDEL');

        $ligne = $composant->instance()->query()->get()->firstWhere('reference', 'SCSANSDEL');

        $this->assertNotNull($ligne);
        $this->assertNull($ligne->delegation_name);
    }

    /**
     * Les références dans l'ordre produit en cliquant l'en-tête d'une colonne.
     *
     * ⚠️ DEUX PRÉCAUTIONS, CHACUNE APPRISE EN VOYANT UN TEST MENTIR.
     *
     * 1. **On part du LIBELLÉ affiché, et on demande à la colonne quel champ elle
     *    déclare.** C'est exactement ce que fait l'en-tête du tableau. Écrire le
     *    nom du champ en dur testerait un chemin que l'écran n'emprunte pas : sur
     *    l'ancien code, un champ inconnu du socle est ignoré EN SILENCE, donc le
     *    test passerait sans jamais déclencher le défaut qu'il prétend garder.
     *
     * 2. **On passe par rowsQuery(), pas par query().** C'est rowsQuery() qui
     *    applique le tri (elle appelle applySorting sur le résultat de query()).
     *    Interroger query() seule renverrait l'ordre par défaut.
     */
    private function referencesTriees(string $libelleColonne, string $direction): array
    {
        $composant = Livewire::actingAs($this->administrateur())->test(AgribusinessTable::class);

        $colonne = collect($composant->instance()->columns())
            ->first(fn ($c) => $c->text === $libelleColonne);

        $this->assertNotNull($colonne, "Aucune colonne intitulée « {$libelleColonne} ».");

        $composant->set('sorts', [$colonne->column() => $direction]);

        return $composant->instance()->rowsQuery()->pluck('reference')->all();
    }
}
