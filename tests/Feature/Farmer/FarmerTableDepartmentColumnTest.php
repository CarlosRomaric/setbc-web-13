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
    private function producteurVisible(array $attributs = []): Farmer
    {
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

    /** Les lignes de l'export, pour l'utilisateur connecté. */
    private function lignesExport(): array
    {
        return Livewire::actingAs($this->admin)
            ->test(FarmerTable::class)
            ->instance()
            ->getDataForExcel();
    }
}
