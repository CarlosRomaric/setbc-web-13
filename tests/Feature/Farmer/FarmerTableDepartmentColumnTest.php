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
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA COLONNE « DÉPARTEMENT / DÉLÉGATION » DE LA LISTE DES PRODUCTEURS
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS PROTÈGENT
 * ----------------------------------------------------------------------------
 *
 * Cette colonne affichait « N/A » sur TOUTES les lignes, et personne ne le voyait
 * comme un bug : la cellule s'affichait, elle disait juste « pas de valeur ».
 *
 * Elle lisait la délégation de la COOPÉRATIVE du producteur
 * ($row->agribusiness->delegation->delegation_name). Or farmers.agribusiness_id
 * n'est presque jamais renseigné — mesuré sur la base de développement,
 * 3 producteurs sur 248 034, soit 0,001 %. La relation valait donc null partout.
 *
 * Les colonnes propres au producteur, elles, sont remplies : farmers.departement
 * à 99,9 % et farmers.delegation à 86,5 %. Ce sont désormais elles qu'on affiche,
 * la coopérative servant de repli.
 *
 * ----------------------------------------------------------------------------
 *  LES TROIS PORTES QUE CE FICHIER GARDE
 * ----------------------------------------------------------------------------
 *
 * 1. **Les colonnes doivent rester dans le SELECT.** C'est le vrai piège : si
 *    quelqu'un retire `farmers.departement` de baseQuery() en « allégeant » la
 *    requête, la vue lit un attribut absent et reçoit null — SANS erreur, parce
 *    qu'un attribut inexistant sur un modèle Eloquent vaut simplement null. La
 *    colonne se reviderait exactement comme avant.
 *
 * 2. **Le tri ne doit pas planter.** Le libellé « Département/Délégation » sans
 *    champ explicite donnait, par Str::snake(), la colonne
 *    « département/_délégation » — inexistante. Cliquer l'en-tête produisait une
 *    erreur SQL. Le test clique réellement.
 *
 * 3. **L'écran et l'export doivent dire la même chose.** Ils lisent leur repli à
 *    deux endroits différents (relation préchargée d'un côté, sous-requête de
 *    l'autre, parce que cursor() ne précharge pas). C'est précisément le genre de
 *    duplication qui dérive en silence.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS ONT PROUVÉ, ET CE QU'ILS NE PROUVENT PAS
 * ----------------------------------------------------------------------------
 *
 * Exécutés sur le code d'AVANT (correctif remisé), 8 des 10 sont ROUGES. Les deux
 * autres passaient déjà, et il faut le dire :
 *
 *   - « affiche N/A quand aucune valeur n'est connue » : l'ancienne vue affichait
 *     N/A pour TOUT LE MONDE, donc y compris dans ce cas. Il était vert par
 *     accident. Il garde le cas limite maintenant que le reste a changé, mais il
 *     n'a jamais démontré quoi que ce soit sur le correctif.
 *   - « afficher la cellule ne déclenche aucune requête » : l'ancienne version ne
 *     coûtait rien non plus. C'est un garde-fou tourné vers l'avenir, pas une
 *     preuve.
 *
 * Les quatre tests de TRI ont été vérifiés séparément, en neutralisant la seule
 * méthode applySorting() : rouges tous les quatre, les onze autres restant verts.
 * Le cinquième (« un champ de tri inconnu… ») reste vert dans cette manipulation,
 * et c'est normal : il ne protège pas le correctif, il protège CONTRE lui — contre
 * le risque que le reorder() qu'il introduit laisse une requête sans ORDER BY.
 */
class FarmerTableDepartmentColumnTest extends TestCase
{
    use DatabaseTransactions;

    private Year $campagne;
    private User $admin;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ Le tableau résout la campagne en cours (GetSelectedYear) pour ses
        // totaux. Sans campagne « Cacao » en cours, c'est un « property id on
        // null » qu'on récolte, et le test échoue pour une raison sans rapport.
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
    }

    /**
     * Un producteur VISIBLE de l'utilisateur connecté.
     *
     * ⚠️ Le cloisonnement de cet écran passe par l'ACHAT, pas par
     * farmers.agribusiness_id : un producteur sans achat fait par un délégué de la
     * coopérative n'apparaît pas du tout. Créer le producteur ne suffit donc pas.
     */
    private function producteurVisible(array $attributs = [], $creeLe = null): Farmer
    {
        // La date de création n'est pas un détail dans les tests de tri : c'est le
        // critère par défaut de l'écran, donc le LEURRE contre lequel on veut
        // prouver que le tri demandé l'emporte. Voir les tests de tri plus bas.
        if ($creeLe !== null) {
            $attributs['created_at'] = $creeLe;
        }

        $farmer = Farmer::factory()->create($attributs);

        Purchase::factory()
            ->forFarmer($farmer)
            ->byUser($this->delegue)
            ->forYear($this->campagne)
            ->create();

        return $farmer;
    }

    /**
     * Le HTML rendu par le tableau, pour l'utilisateur connecté.
     *
     * ⚠️ On retire l'attribut `wire:initial-data`, qui contient l'état sérialisé du
     * composant en JSON. Sans ça, un test qui COMPTE les occurrences d'un mot
     * compterait aussi celles cachées dans cet état — et non ce que l'utilisateur
     * voit. C'est exactement ce que fait Livewire dans ses propres assertions.
     */
    private function html(): string
    {
        $dom = Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->lastRenderedDom;

        return preg_replace('/wire:initial-data="[^"]*"/', '', $dom);
    }

    // ------------------------------------------------------------------------
    // CE QUE LA CELLULE AFFICHE
    // ------------------------------------------------------------------------

    /** Le cas nominal : le département du producteur apparaît à l'écran. */
    public function test_la_cellule_affiche_le_departement_du_producteur(): void
    {
        $this->producteurVisible(['departement' => 'ABENGOUROU', 'delegation' => 'ABENGOUROU']);

        $this->assertStringContainsString('ABENGOUROU', $this->html());
    }

    /**
     * Quand la délégation diffère du département, les deux sont montrées : ce sont
     * deux informations distinctes, et c'est ce que le titre de la colonne annonce.
     */
    public function test_la_delegation_s_affiche_quand_elle_differe_du_departement(): void
    {
        $this->producteurVisible(['departement' => 'ODIENNE', 'delegation' => 'BOUNDIALI']);

        $html = $this->html();

        $this->assertStringContainsString('ODIENNE', $html);
        $this->assertStringContainsString('BOUNDIALI', $html);
    }

    /**
     * Département et délégation portent très souvent le même nom (« DIVO » /
     * « DIVO »). On ne l'écrit qu'une fois : répéter la valeur n'apprend rien et
     * alourdit une ligne déjà dense.
     */
    public function test_la_valeur_n_est_pas_repetee_quand_departement_et_delegation_sont_identiques(): void
    {
        $this->producteurVisible(['departement' => 'DIVO', 'delegation' => 'DIVO']);

        $this->assertSame(
            1,
            substr_count($this->html(), 'DIVO'),
            'Le même nom est affiché deux fois dans la cellule.'
        );
    }

    /**
     * Repli : sans délégation propre, on montre celle de la coopérative. C'était
     * l'ancienne (et unique) source ; elle reste utile pour les producteurs
     * rattachés à une coopérative mais dont la fiche est incomplète.
     */
    public function test_la_delegation_de_la_cooperative_sert_de_repli(): void
    {
        $delegation = Delegation::factory()->create(['delegation_name' => 'DELEGATION NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();

        $farmer = Farmer::factory()->forAgribusiness($coop)->create([
            'departement' => 'KORHOGO',
            'delegation' => null,
        ]);

        Purchase::factory()
            ->forFarmer($farmer)
            ->byUser($this->delegue)
            ->forYear($this->campagne)
            ->create();

        $html = $this->html();

        $this->assertStringContainsString('KORHOGO', $html);
        $this->assertStringContainsString('DELEGATION NORD', $html);
    }

    /** Aucune des deux valeurs : « N/A », pas une case vide. */
    public function test_la_cellule_affiche_n_a_quand_aucune_valeur_n_est_connue(): void
    {
        $this->producteurVisible(['departement' => null, 'delegation' => null]);

        $this->assertStringContainsString('N/A', $this->html());
    }

    // ------------------------------------------------------------------------
    // LA PORTE PRINCIPALE : LES COLONNES DOIVENT RESTER DANS LE SELECT
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI EMPÊCHE LA COLONNE DE SE REVIDER.
     *
     * baseQuery() liste explicitement les colonnes chargées. Retirer
     * farmers.departement ou farmers.delegation de cette liste ne provoque AUCUNE
     * erreur : la vue lit un attribut absent, PHP renvoie null, et la cellule
     * redevient « N/A » — le bug d'origine, à l'identique. Rien d'autre que ce
     * test ne le signalerait.
     */
    public function test_la_requete_charge_bien_le_departement_et_la_delegation(): void
    {
        $farmer = $this->producteurVisible(['departement' => 'SOUBRE', 'delegation' => 'SAN PEDRO']);

        $row = Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->instance()
            ->query()
            ->get()
            ->firstWhere('id', $farmer->id);

        $this->assertSame('SOUBRE', $row->departement);
        $this->assertSame('SAN PEDRO', $row->delegation);
    }

    /**
     * Afficher la cellule ne doit déclencher aucune requête : les deux valeurs
     * viennent de la ligne, et le repli passe par des relations préchargées.
     *
     * Sans ce garde-fou, un futur repli écrit « proprement » via la relation
     * (par exemple $row->delegationRegional) coûterait une requête PAR LIGNE
     * affichée, sans que rien ne change à l'écran.
     */
    public function test_afficher_la_cellule_ne_declenche_aucune_requete(): void
    {
        foreach (['DIVO', 'GAGNOA', 'SOUBRE'] as $departement) {
            $this->producteurVisible(['departement' => $departement, 'delegation' => null]);
        }

        $rows = Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->instance()
            ->query()
            ->get();

        $this->assertCount(3, $rows);

        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach ($rows as $row) {
            view('backend.farmer.department', compact('row'))->render();
        }

        $requetes = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(
            0,
            $requetes,
            'Le rendu de la cellule a déclenché ' . count($requetes) . ' requête(s) : un N+1 par ligne affichée.'
        );
    }

    // ------------------------------------------------------------------------
    // LE TRI
    // ------------------------------------------------------------------------

    /**
     * ⚠️ CE TRI PLANTAIT.
     *
     * Column::make('Département/Délégation') sans second argument laisse le socle
     * déduire le champ du libellé, par Str::snake() : « département/_délégation ».
     * Combiné à ->sortable(), cliquer l'en-tête produisait
     * `order by "département/_délégation"` — une erreur SQL sur une colonne qui
     * n'existe pas. Le champ est maintenant explicite.
     */
    public function test_trier_par_departement_ne_provoque_pas_d_erreur_sql(): void
    {
        $this->producteurVisible(['departement' => 'ABENGOUROU']);
        $this->producteurVisible(['departement' => 'ZUENOULA']);

        $composant = Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->call('sortBy', 'departement');

        $composant->assertOk();

        /**
         * ⚠️ C'est rowsQuery() qu'il faut exécuter, pas query().
         *
         * query() ne porte que le cloisonnement et les critères ; le tri choisi par
         * l'utilisateur n'est ajouté que par rowsQuery() (socle rappasoft). Un test
         * écrit sur query() serait vert sans jamais toucher au tri — et ne
         * prouverait rien.
         */
        $requete = $composant->instance()->rowsQuery();

        $this->assertStringContainsString(
            'departement',
            $requete->toSql(),
            'Le tri ne vise pas la colonne farmers.departement.'
        );

        $this->assertCount(2, $requete->get());
    }

    /**
     * ============================================================================
     *  ⚠️ CE TRI NE FAISAIT RIEN — SANS ERREUR, SANS MESSAGE
     * ============================================================================
     *
     * baseQuery() termine par orderByDesc('farmers.created_at') et le socle AJOUTE
     * le tri demandé après, ce qui donne :
     *
     *     ORDER BY farmers.created_at DESC, departement ASC
     *
     * Le second critère ne départage que les ex æquo du premier. En production
     * « created_at » est quasiment unique : il n'y a pratiquement jamais d'ex æquo,
     * et le tri demandé n'avait donc aucun effet visible.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ POURQUOI CE TEST FIXE LES DATES DE CRÉATION, ET POURQUOI C'EST ESSENTIEL
     * ----------------------------------------------------------------------------
     *
     * Première version de ce test : trois producteurs créés à la suite, sans date
     * explicite. Il passait AVANT le correctif — un faux vert. La raison est que
     * trois insertions dans la même seconde donnent le MÊME created_at : tout est
     * ex æquo, et le critère secondaire se met alors à trier pour de bon. Le test
     * reproduisait donc le seul cas où le défaut ne se voit pas.
     *
     * On donne ici des dates DISTINCTES, arrangées pour que l'ordre de création
     * soit exactement l'INVERSE de l'ordre alphabétique attendu. Les deux ordres ne
     * peuvent plus se confondre : sans le correctif, c'est created_at qui gagne et
     * le test est rouge.
     */
    public function test_le_tri_par_departement_classe_reellement_les_lignes(): void
    {
        // Le plus ancien porte le premier nom alphabétique : par created_at DESC on
        // obtiendrait ZUENOULA, SOUBRE, ABENGOUROU — l'exact contraire de l'attendu.
        $this->producteurVisible(['departement' => 'ABENGOUROU'], now()->subDays(3));
        $this->producteurVisible(['departement' => 'SOUBRE'], now()->subDays(2));
        $this->producteurVisible(['departement' => 'ZUENOULA'], now()->subDay());

        $this->assertSame(
            ['ABENGOUROU', 'SOUBRE', 'ZUENOULA'],
            $this->triePar('departement', 'departement')
        );
    }

    /**
     * Le second clic inverse le sens. Les dates sont arrangées à l'envers du test
     * précédent, pour que l'ordre de création reste un LEURRE ici aussi.
     */
    public function test_le_second_clic_inverse_le_sens_du_tri(): void
    {
        $this->producteurVisible(['departement' => 'ZUENOULA'], now()->subDays(3));
        $this->producteurVisible(['departement' => 'SOUBRE'], now()->subDays(2));
        $this->producteurVisible(['departement' => 'ABENGOUROU'], now()->subDay());

        $composant = Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->call('sortBy', 'departement')  // asc
            ->call('sortBy', 'departement'); // desc

        $this->assertSame(
            ['ZUENOULA', 'SOUBRE', 'ABENGOUROU'],
            $composant->instance()->rowsQuery()->get()->pluck('departement')->all()
        );
    }

    /**
     * Le défaut ne concernait pas que cette colonne : « Nom » était logée à la même
     * enseigne. Sans ce test, rien ne dirait que le correctif porte sur le tri de
     * l'écran et pas sur un cas particulier.
     */
    public function test_le_tri_par_nom_classe_aussi_reellement_les_lignes(): void
    {
        $this->producteurVisible(['lastname' => 'ADAMA'], now()->subDays(3));
        $this->producteurVisible(['lastname' => 'KOFFI'], now()->subDays(2));
        $this->producteurVisible(['lastname' => 'ZAMBLE'], now()->subDay());

        $this->assertSame(
            ['ADAMA', 'KOFFI', 'ZAMBLE'],
            $this->triePar('lastname', 'lastname')
        );
    }

    /**
     * ⚠️ LE GARDE-FOU LE PLUS IMPORTANT DE CE FICHIER.
     *
     * applySorting() efface le tri par défaut avant de reposer celui de
     * l'utilisateur. Si un champ de tri ne correspond à aucune colonne — le socle
     * l'ignore alors en silence — on se retrouverait avec une requête SANS AUCUN
     * ORDER BY. C'est le pire cas : la base devient libre de renvoyer les lignes
     * dans l'ordre qui l'arrange, et cet ordre peut changer d'une requête à
     * l'autre. Avec la pagination, un producteur apparaît alors deux fois pendant
     * qu'un autre n'apparaît jamais — invisible en local, garanti sur un million
     * de lignes en production.
     *
     * Le départage par created_at est donc reposé INCONDITIONNELLEMENT.
     */
    public function test_un_champ_de_tri_inconnu_ne_laisse_jamais_la_requete_sans_ordre(): void
    {
        $this->producteurVisible(['departement' => 'DIVO']);

        $composant = Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->call('sortBy', 'colonne_qui_n_existe_pas');

        $sql = $composant->instance()->rowsQuery()->toSql();

        $this->assertStringContainsString('order by', strtolower($sql), 'La requête part sans ORDER BY.');
        $this->assertStringNotContainsString(
            'colonne_qui_n_existe_pas',
            $sql,
            'Un champ de tri inconnu a été envoyé tel quel à la base.'
        );
    }

    /**
     * Trier par département crée des milliers d'ex æquo (88 valeurs distinctes pour
     * plus d'un million de producteurs). Sans départage, la pagination deviendrait
     * instable exactement là où l'on trie.
     */
    public function test_le_tri_conserve_un_departage_stable(): void
    {
        $this->producteurVisible(['departement' => 'DIVO']);

        $sql = strtolower(
            Livewire::actingAs($this->admin)
                ->test(FarmerTable::class)
                ->call('sortBy', 'departement')
                ->instance()
                ->rowsQuery()
                ->toSql()
        );

        $ordre = substr($sql, strrpos($sql, 'order by'));

        // ⚠️ Vérifier la PRÉSENCE des deux avant de comparer leurs positions.
        // strpos() renvoie false pour un terme absent, et false vaut 0 dans une
        // comparaison numérique : sans ces deux assertions, une clause de tri où
        // « departement » n'apparaît même pas passerait pour « bien placée ».
        // C'est le faux vert qu'a réellement produit la première version.
        $this->assertStringContainsString('departement', $ordre, 'Le tri demandé est absent du ORDER BY.');
        $this->assertStringContainsString('created_at', $ordre, 'Le départage par created_at a disparu.');

        $this->assertLessThan(
            strpos($ordre, 'created_at'),
            strpos($ordre, 'departement'),
            'created_at passe AVANT le tri demandé : le tri redevient sans effet.'
        );
    }

    /**
     * ============================================================================
     *  ⚠️ LE DÉPARTAGE DOIT SUIVRE LA DIRECTION DU TRI — C'EST UNE MESURE
     * ============================================================================
     *
     * La direction d'un départage semble arbitraire : il ne sert qu'à être
     * déterministe. Elle décide pourtant si la base peut utiliser son index.
     * L'index farmers_departement_created_at_index porte (departement, created_at)
     * dans le même sens : deux directions identiques se lisent d'un bout à l'autre
     * de l'index, des directions mixtes obligent à tout relire et trier en mémoire.
     *
     * Mesuré sur la base de développement, 248 034 producteurs :
     *
     *     departement ASC + created_at DESC -> 128 ms, « Using filesort », 245 633 lignes
     *     departement ASC + created_at ASC  -> 0,7 ms, 10 lignes
     *
     * Soit 180 fois plus lent, sur un écran qui dépasse le million de lignes en
     * production. Écrire « orderByDesc » ici paraîtrait plus simple et plus stable :
     * ce test est là pour que personne ne le fasse sans le savoir.
     */
    public function test_le_departage_suit_la_direction_du_tri_demande(): void
    {
        $this->producteurVisible(['departement' => 'DIVO']);

        foreach (['asc' => 1, 'desc' => 2] as $sens => $clics) {
            $composant = Livewire::actingAs($this->admin)->test(FarmerTable::class);

            for ($i = 0; $i < $clics; $i++) {
                $composant->call('sortBy', 'departement');
            }

            $sql = strtolower($composant->instance()->rowsQuery()->toSql());
            $ordre = substr($sql, strrpos($sql, 'order by'));

            // Les deux critères doivent porter le MÊME sens. On isole le fragment
            // qui suit « created_at » pour lire sa direction sans ambiguïté.
            $apresCreatedAt = substr($ordre, strpos($ordre, 'created_at'));

            $this->assertStringContainsString(
                $sens,
                $apresCreatedAt,
                "Tri « {$sens} » mais départage en sens inverse : la base ne peut plus utiliser "
                    . "l'index (mesuré : 128 ms au lieu de 0,7 ms sur 248 034 producteurs)."
            );
        }
    }

    /**
     * Les lignes après un clic sur l'en-tête $champ, réduites à la colonne
     * $colonne. Passe par rowsQuery(), seul chemin où le tri est appliqué.
     */
    private function triePar(string $champ, string $colonne): array
    {
        return Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->call('sortBy', $champ)
            ->instance()
            ->rowsQuery()
            ->get()
            ->pluck($colonne)
            ->all();
    }

    // ------------------------------------------------------------------------
    // L'EXPORT DOIT DIRE LA MÊME CHOSE QUE L'ÉCRAN
    // ------------------------------------------------------------------------

    /**
     * L'écran et l'export appliquent la même règle, mais lisent leur repli à deux
     * endroits différents : l'écran par la relation préchargée, l'export par une
     * sous-requête (cursor() ne préchargeant pas les relations). Deux
     * implémentations d'une même règle, c'est une dérive qui attend son heure.
     */
    public function test_l_export_reprend_le_departement_et_la_delegation_du_producteur(): void
    {
        $farmer = $this->producteurVisible(['departement' => 'ODIENNE', 'delegation' => 'BOUNDIALI']);

        $ligne = collect($this->lignesExport())->firstWhere('Matricule', $farmer->identifier);

        $this->assertNotNull($ligne, "Le producteur n'apparaît pas dans l'export.");
        $this->assertSame('ODIENNE / BOUNDIALI', $ligne['Département/Délégation']);
    }

    /** Même règle qu'à l'écran : une valeur identique n'est pas répétée. */
    public function test_l_export_ne_repete_pas_une_valeur_identique(): void
    {
        $farmer = $this->producteurVisible(['departement' => 'DIVO', 'delegation' => 'DIVO']);

        $ligne = collect($this->lignesExport())->firstWhere('Matricule', $farmer->identifier);

        $this->assertSame('DIVO', $ligne['Département/Délégation']);
    }

    /**
     * Les lignes de l'export, produites par le MÊME service que l'export réel.
     *
     * ⚠️ On ne passe plus par le composant Livewire : l'export ne vit plus dans
     * l'écran. Le fichier et l'écran partent désormais de la même requête
     * (FarmerListService), ce qui rend impossible l'écart qu'ils pouvaient avoir.
     */
    private function lignesExport(): array
    {
        return (new \App\Services\Farmer\FarmerExportService(
            $this->admin,
            \App\Support\CampagnePeriode::pour($this->campagne->id)
        ))->rows();
    }
}
