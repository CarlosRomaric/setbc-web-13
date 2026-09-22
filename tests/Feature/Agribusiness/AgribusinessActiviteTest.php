<?php

namespace Tests\Feature\Agribusiness;

use App\Http\Livewire\Agribusiness\AgribusinessTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Agribusiness\AgribusinessExportService;
use App\Services\Agribusiness\AgribusinessListService;
use App\Support\CampagnePeriode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE MENU COOPÉRATIVES, ORIENTÉ ACTIVITÉ
 * ============================================================================
 *
 * L'écran ne liste plus des fiches avec une quantité en marge : c'est une vue
 * d'exploitation. Cinq critères — campagne, période, activité, agrément,
 * délégation régionale — et trois chiffres qui doivent TOUS suivre le périmètre
 * choisi.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS PROTÈGENT EN PRIORITÉ
 * ----------------------------------------------------------------------------
 *
 * 1. **Qu'un filtre change vraiment les CHIFFRES, et pas seulement la LISTE.**
 *    C'est l'écart le plus insidieux : une liste correctement filtrée dont les
 *    colonnes continuent d'afficher les totaux de toute la campagne. Rien ne le
 *    signale, et le chiffre reste plausible.
 *
 * 2. **Que « Active » soit un FAIT et non un statut de compte.** Lire
 *    `agribusinesses.status` serait plus simple et faux : cette colonne dit si
 *    le compte est ouvert, pas si la coopérative a acheté.
 *
 * 3. **Que l'agrément se pose par CAMPAGNE.** Présente dans SETBC ≠ agréée.
 *
 * 4. **Que le fichier contienne exactement ce que l'écran montrait.**
 */
class AgribusinessActiviteTest extends TestCase
{
    use DatabaseTransactions;

    private Year $campagne;

    private Year $campagnePrecedente;

    private Delegation $nord;

    private Delegation $sud;

    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        $cacao = Speculation::factory()->cacao()->create();

        $this->campagne = Year::factory()->current()->forSpeculation($cacao)->create([
            'name' => 'Campagne principale 2025-2026',
            'year_start_at' => '2025-10-01',
            'year_end_at' => '2026-03-31',
            'ccc_id' => 25,
        ]);

        $this->campagnePrecedente = Year::factory()->past()->forSpeculation($cacao)->create([
            'name' => 'Campagne principale 2024-2025',
            'year_start_at' => '2024-10-01',
            'year_end_at' => '2025-03-31',
            'ccc_id' => 24,
        ]);

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD', 'identifier' => '01']);
        $this->sud = Delegation::factory()->create(['delegation_name' => 'SUD', 'identifier' => '02']);

        // ⚠️ Le Conseil est un profil NATIONAL : aucune coopérative, aucune
        // délégation rattachée. C'est le profil pour lequel cet écran est refait.
        $this->conseil = User::factory()->create([
            'type' => 'CONSEIL',
            'agribusiness_id' => null,
            'delegation_id' => null,
        ]);
    }

    // ------------------------------------------------------------------------
    // LE JEU D'ESSAI
    // ------------------------------------------------------------------------

    private function cooperative(string $reference, ?Delegation $delegation = null): Agribusiness
    {
        return Agribusiness::factory()->create([
            'reference' => $reference,
            'delegation_id' => ($delegation ?? $this->nord)->id,
        ]);
    }

    /**
     * Un achat de la coopérative, avec ses sacs.
     *
     * ⚠️ Les sacs sont insérés en SQL DIRECT, jamais via PurchaseItem::create() :
     * l'observer du modèle programme un register_shutdown_function qui s'exécute
     * APRÈS le rollback de DatabaseTransactions, d'où une erreur fatale masquée
     * (EXIT 255 alors que la suite s'annonce verte). Piège connu du dépôt.
     */
    private function achat(Agribusiness $coop, int $poids, string $date, ?Year $campagne = null, ?Farmer $producteur = null): void
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $coop->id]);

        $purchase = Purchase::factory()
            ->forFarmer($producteur ?? Farmer::factory()->create())
            ->byUser($delegue)
            ->forYear($campagne ?? $this->campagne)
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

    /** Un chargement de la coopérative, avec ses sacs chargés. */
    private function chargement(Agribusiness $coop, int $poids, string $date, ?Year $campagne = null): void
    {
        $adg = User::factory()->create(['type' => 'ADG', 'agribusiness_id' => $coop->id]);

        $chargementId = (string) Str::uuid();

        DB::table('chargements')->insert([
            'id' => $chargementId,
            'reference' => 'CHG' . strtoupper(Str::random(6)),
            'user_id' => $adg->id,
            'year_id' => ($campagne ?? $this->campagne)->id,
            'quantity' => $poids,
            /**
             * ⚠️ VOLONTAIREMENT LAISSÉE À ZÉRO. `load_quantity` n'est tenue à jour
             * que par le chemin mobile ; le back-office l'initialise à zéro et ne
             * la met jamais à jour. Un calcul qui s'appuierait dessus afficherait
             * donc zéro pour toute coopérative saisie depuis le site — et ce test
             * le prouverait.
             */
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

    /** Un agrément du Conseil pour la campagne donnée. */
    private function agrement(Agribusiness $coop, int $camCode, bool $accorde = true): void
    {
        DB::table('ccc_agrement_states')->insert([
            'agrement_id' => substr((string) Str::uuid(), 0, 22),
            'code_op' => $coop->reference,
            'cam_code' => $camCode,
            'etat' => 'vue',
            'date_agrement' => $accorde ? '2025-09-15 10:00:00' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Les lignes de l'écran, indexées par référence. */
    private function lignes(array $filtres = [])
    {
        $composant = Livewire::actingAs($this->conseil)->test(AgribusinessTable::class);

        // ⚠️ Les criteres passent par « advancedFilters », plus par « filters » :
        // ils ont quitte le menu deroulant du tableau pour le panneau de
        // recherche. Les CLES n'ont pas change, et ecrire dans « filters » ne
        // leverait AUCUNE erreur — les criteres seraient simplement ignores, et
        // le test passerait au vert en ne mesurant plus rien.
        if ($filtres !== []) {
            $composant->set('advancedFilters', $filtres);
        }

        return $composant->instance()->query()->get()->keyBy('reference');
    }

    // ------------------------------------------------------------------------
    // LES CHIFFRES
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST CENTRAL : un filtre de période change les CHIFFRES, pas
     * seulement la liste.
     *
     * @test
     */
    public function les_trois_chiffres_suivent_la_periode_choisie(): void
    {
        $coop = $this->cooperative('SCACTIVE');

        $producteur = Farmer::factory()->create();

        $this->achat($coop, 100, '2025-11-05 08:00:00', null, $producteur);
        $this->achat($coop, 50, '2025-11-20 08:00:00', null, $producteur);   // même producteur
        $this->achat($coop, 900, '2026-02-01 08:00:00');                      // hors période

        $this->chargement($coop, 70, '2025-11-10 08:00:00');
        $this->chargement($coop, 800, '2026-02-02 08:00:00');                 // hors période

        $novembre = $this->lignes([
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ])['SCACTIVE'];

        $this->assertSame(150, (int) $novembre->purchased_weight);
        $this->assertSame(70, (int) $novembre->loaded_weight);

        // ⚠️ UN producteur, pas deux : il a vendu deux fois.
        $this->assertSame(1, (int) $novembre->active_farmers);

        // Sur la campagne entière, tout compte.
        $campagne = $this->lignes()['SCACTIVE'];

        $this->assertSame(1050, (int) $campagne->purchased_weight);
        $this->assertSame(870, (int) $campagne->loaded_weight);
        $this->assertSame(2, (int) $campagne->active_farmers);
    }

    /**
     * ⚠️ LA QUANTITÉ CHARGÉE NE DOIT PAS LIRE `chargements.load_quantity`.
     *
     * Cette colonne dénormalisée reste à zéro pour tout chargement saisi depuis
     * le back-office : seul le chemin mobile la met à jour. S'en servir ferait
     * apparaître à zéro des coopératives qui ont bel et bien chargé — sans la
     * moindre erreur visible.
     *
     * @test
     */
    public function la_quantite_chargee_ne_depend_pas_de_la_colonne_denormalisee(): void
    {
        $coop = $this->cooperative('SCCHARGE');

        // Le helper pose volontairement load_quantity = 0.
        $this->chargement($coop, 250, '2025-11-10 08:00:00');

        $this->assertSame(0, (int) DB::table('chargements')->value('load_quantity'));
        $this->assertSame(250, (int) $this->lignes()['SCCHARGE']->loaded_weight);
    }

    /** Une campagne différente ne doit rien laisser passer de l'autre. */
    public function test_les_chiffres_sont_bornes_a_la_campagne_choisie(): void
    {
        $coop = $this->cooperative('SCCAMP');

        $this->achat($coop, 100, '2025-11-05 08:00:00', $this->campagne);
        $this->achat($coop, 700, '2024-11-05 08:00:00', $this->campagnePrecedente);

        $this->assertSame(100, (int) $this->lignes()['SCCAMP']->purchased_weight);

        $precedente = $this->lignes(['year_id' => (string) $this->campagnePrecedente->id])['SCCAMP'];
        $this->assertSame(700, (int) $precedente->purchased_weight);
    }

    // ------------------------------------------------------------------------
    // LES FILTRES
    // ------------------------------------------------------------------------

    /**
     * ⚠️ « Active » = a acheté sur le périmètre, PAS « compte ouvert ».
     *
     * La coopérative inactive de ce test a un compte parfaitement ouvert
     * (status = 1) : seul son absence d'achat doit la faire basculer.
     *
     * @test
     */
    public function le_filtre_actif_se_fonde_sur_les_achats_et_non_sur_le_statut_du_compte(): void
    {
        $active = $this->cooperative('SCOUI');
        $inactive = $this->cooperative('SCNON');

        $inactive->forceFill(['status' => 1])->save();

        $this->achat($active, 100, '2025-11-05 08:00:00');

        $actives = $this->lignes(['activity_status' => AgribusinessListService::ACTIVE]);
        $this->assertTrue($actives->has('SCOUI'));
        $this->assertFalse($actives->has('SCNON'));

        $inactives = $this->lignes(['activity_status' => AgribusinessListService::INACTIVE]);
        $this->assertTrue($inactives->has('SCNON'));
        $this->assertFalse($inactives->has('SCOUI'));
    }

    /**
     * Une coopérative active sur la campagne mais pas sur la période demandée
     * est INACTIVE sur cette période. Le statut suit le périmètre, comme les
     * chiffres.
     *
     * @test
     */
    public function le_statut_actif_suit_la_periode_et_pas_seulement_la_campagne(): void
    {
        $coop = $this->cooperative('SCPERIODE');

        $this->achat($coop, 100, '2026-02-01 08:00:00');

        $enNovembre = $this->lignes([
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
            'activity_status' => AgribusinessListService::INACTIVE,
        ]);

        $this->assertTrue($enNovembre->has('SCPERIODE'));
    }

    /**
     * ⚠️ PRÉSENTE DANS SETBC ≠ AGRÉÉE. Une coopérative agréée l'an dernier et
     * pas cette année doit ressortir « non agréée » sur la campagne en cours.
     *
     * @test
     */
    public function l_agrement_se_pose_par_campagne(): void
    {
        $toujours = $this->cooperative('SCAGREEE');
        $plus = $this->cooperative('SCEXAGREEE');

        $this->agrement($toujours, 2025);
        $this->agrement($toujours, 2024);
        // Agréée en 2024-2025 seulement.
        $this->agrement($plus, 2024);

        // ⚠️ UN ACHAT SUR LA CAMPAGNE PRÉCÉDENTE, POUR CHACUNE. Depuis que
        // choisir une campagne implique « a acheté sur cette campagne » (voir
        // AgribusinessListService::appliquerAchatImpliqueParLaCampagne), deux
        // coopératives sans le moindre achat sortiraient de la liste dès qu'on
        // pose un year_id — et ce test parlerait alors d'activité, pas
        // d'agrément. L'achat les y maintient pour que le test continue de
        // vérifier CE QU'IL ANNONCE : que l'agrément se lit campagne par campagne.
        $this->achat($toujours, 10, '2024-11-05 08:00:00', $this->campagnePrecedente);
        $this->achat($plus, 10, '2024-11-05 08:00:00', $this->campagnePrecedente);

        $agreees = $this->lignes(['agrement_status' => AgribusinessListService::AGREEE]);
        $this->assertTrue($agreees->has('SCAGREEE'));
        $this->assertFalse($agreees->has('SCEXAGREEE'));

        $nonAgreees = $this->lignes(['agrement_status' => AgribusinessListService::NON_AGREEE]);
        $this->assertTrue($nonAgreees->has('SCEXAGREEE'));
        $this->assertFalse($nonAgreees->has('SCAGREEE'));

        // Sur la campagne PRÉCÉDENTE, les deux sont agréées.
        $surPrecedente = $this->lignes([
            'year_id' => (string) $this->campagnePrecedente->id,
            'agrement_status' => AgribusinessListService::AGREEE,
        ]);

        $this->assertTrue($surPrecedente->has('SCAGREEE'));
        $this->assertTrue($surPrecedente->has('SCEXAGREEE'));
    }

    /**
     * ⚠️ **UN MIROIR VIDE N'EST PAS « PERSONNE N'EST AGRÉÉ ».**
     *
     * Sans aucune ligne d'agrément pour la campagne — l'import n'a pas tourné —
     * le filtre ne doit RIEN restreindre, et l'écran ne doit même pas le
     * proposer. Sans cette porte, une panne d'import ferait basculer d'un coup
     * toutes les coopératives du pays du côté « non agréées », et l'écran
     * l'affirmerait sans le moindre avertissement.
     *
     * @test
     */
    public function un_miroir_d_agrements_vide_ne_filtre_rien(): void
    {
        $coop = $this->cooperative('SCINCONNUE');

        // Aucun agrément inséré : le miroir ne sait rien de cette campagne.
        $service = new AgribusinessListService(
            $this->conseil,
            null,
            null,
            null,
            CampagnePeriode::pour($this->campagne->id)
        );

        $this->assertFalse($service->agrementConnu());

        $lignes = $this->lignes(['agrement_status' => AgribusinessListService::NON_AGREEE]);

        $this->assertTrue(
            $lignes->has('SCINCONNUE'),
            'Un miroir vide ne doit pas déclarer les coopératives non agréées.'
        );
    }

    /** @test */
    public function le_filtre_delegation_regionale_borne_la_liste(): void
    {
        $this->cooperative('SCNORD', $this->nord);
        $this->cooperative('SCSUD', $this->sud);

        $lignes = $this->lignes(['delegation_filter' => (string) $this->nord->id]);

        $this->assertTrue($lignes->has('SCNORD'));
        $this->assertFalse($lignes->has('SCSUD'));
    }

    // ------------------------------------------------------------------------
    // LE TRI
    // ------------------------------------------------------------------------

    /**
     * Quantité achetée DÉCROISSANTE, et les coopératives à zéro APRÈS les
     * actives.
     *
     * @test
     */
    public function le_tri_par_defaut_classe_par_quantite_achetee_decroissante(): void
    {
        $petite = $this->cooperative('SCPETITE');
        $grosse = $this->cooperative('SCGROSSE');
        $moyenne = $this->cooperative('SCMOYENNE');
        $this->cooperative('SCZERO');

        $this->achat($petite, 10, '2025-11-05 08:00:00');
        $this->achat($grosse, 900, '2025-11-05 08:00:00');
        $this->achat($moyenne, 100, '2025-11-05 08:00:00');

        $ordre = $this->lignes()->keys()->all();

        $this->assertSame(['SCGROSSE', 'SCMOYENNE', 'SCPETITE', 'SCZERO'], $ordre);
    }

    // ------------------------------------------------------------------------
    // L'EXTRACTION
    // ------------------------------------------------------------------------

    /**
     * ⚠️ **LE TEST QUI EMPÊCHE LE FICHIER DE DIVERGER DE L'ÉCRAN.**
     *
     * Le fichier doit contenir exactement les coopératives de l'écran filtré,
     * avec les mêmes chiffres. Un écran faux se voit ; un fichier faux part par
     * courriel et se retraite.
     *
     * @test
     */
    public function l_export_reprend_exactement_les_filtres_de_l_ecran(): void
    {
        $active = $this->cooperative('SCEXPORT', $this->nord);
        $this->cooperative('SCAILLEURS', $this->sud);
        $inactive = $this->cooperative('SCRIEN', $this->nord);

        $this->achat($active, 100, '2025-11-05 08:00:00');
        $this->achat($inactive, 100, '2026-02-01 08:00:00');
        $this->chargement($active, 40, '2025-11-06 08:00:00');

        $criteres = [
            'delegation_filter' => (string) $this->nord->id,
            'activity_status' => AgribusinessListService::ACTIVE,
        ];

        $periode = CampagnePeriode::pour($this->campagne->id, '2025-11-01', '2025-11-30');

        $lignes = collect(
            (new AgribusinessExportService($this->conseil, null, null, $periode, $criteres))->rows()
        )->keyBy('Identifiant');

        $this->assertSame(['SCEXPORT'], $lignes->keys()->all());
        $this->assertSame('100', trim($lignes['SCEXPORT']['Qté achetée (Kg)']));
        $this->assertSame('40', $lignes['SCEXPORT']['Qté chargée (Kg)']);
        $this->assertSame('1', $lignes['SCEXPORT']['Producteurs actifs']);
    }

    /**
     * ⚠️ « Non renseigné » n'est PAS « Non agréée ». Sans miroir, le fichier doit
     * le dire — l'écrire « Non agréée » serait une affirmation fausse sur chaque
     * ligne, dans un document que des gens retraitent.
     *
     * @test
     */
    public function l_export_dit_non_renseigne_quand_le_miroir_est_vide(): void
    {
        $coop = $this->cooperative('SCSANSMIROIR');
        $this->achat($coop, 100, '2025-11-05 08:00:00');

        $lignes = collect(
            (new AgribusinessExportService(
                $this->conseil,
                null,
                null,
                CampagnePeriode::pour($this->campagne->id)
            ))->rows()
        )->keyBy('Identifiant');

        $this->assertSame('Non renseigné', $lignes['SCSANSMIROIR']['Agrément']);
    }
}
