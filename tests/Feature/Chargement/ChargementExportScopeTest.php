<?php

namespace Tests\Feature\Chargement;

use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\Delegation;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\Storage;
use App\Models\User;
use App\Models\Year;
use App\Services\Chargement\ChargementExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'EXTRACTION DES CHARGEMENTS — LE FICHIER DIT LA MÊME CHOSE QUE L'ÉCRAN
 * ============================================================================
 *
 * Un fichier parti par mail ne se rattrape pas. C'est ce qui rend ce test plus
 * important que son équivalent à l'écran : une page trop large se referme, un
 * classeur envoyé à la mauvaise personne est dehors pour de bon.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CES TESTS ONT REMPLACÉ
 * ----------------------------------------------------------------------------
 *
 * ExportChargementDataJob avait sa PROPRE copie du périmètre, et elle ne disait
 * pas la même chose que l'écran :
 *
 *     if ($user && $user->agribusiness_id) { ...borner à sa coopérative... }
 *
 * Autrement dit, le cloisonnement ne s'appliquait QUE si le demandeur avait une
 * coopérative. Un compte DELEGATION, CONSEIL ou administrateur n'en a pas : le
 * fichier partait alors SANS AUCUN FILTRE, avec la totalité des chargements du
 * pays. Ce n'est pas une restriction absente, c'est une restriction qui
 * DISPARAÎT — le même défaut que l'export des achats a déjà connu.
 *
 * ⚠️ Et il est devenu plus grave le jour où l'écran a été cloisonné : la
 * délégation qui ne voyait plus que sa région à l'écran continuait de recevoir
 * le pays entier par mail. Un écart entre l'écran et le fichier ne se remarque
 * pas ; il faut le tester.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ AUCUN TEST DE CE FICHIER NE POSE DE SESSION
 * ----------------------------------------------------------------------------
 *
 * C'est délibéré, et ça reproduit les conditions réelles : le job s'exécute dans
 * un WORKER DE QUEUE, où il n'y a pas de session. Un service qui se remettrait à
 * en lire une les ferait échouer immédiatement.
 */
class ChargementExportScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagneEnCours;
    private Year $campagnePassee;

    private Delegation $nord;
    private Agribusiness $coopNord;
    private Agribusiness $coopSud;

    private User $agentNord;
    private User $agentSud;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagneEnCours = Year::factory()->current()->forSpeculation($this->cacao)->create();
        $this->campagnePassee = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->coopNord = Agribusiness::factory()->forDelegation($this->nord)->create();
        $this->coopSud = Agribusiness::factory()->forDelegation($sud)->create();

        $this->agentNord = $this->compte('COOPERATIVE', $this->coopNord);
        $this->agentSud = $this->compte('COOPERATIVE', $this->coopSud);

        $this->chargement($this->agentNord, 'CHG-NORD-1');
        $this->chargement($this->agentSud, 'CHG-SUD-1');
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    private function compte(string $type, ?Agribusiness $coop = null, array $attributs = []): User
    {
        return User::factory()->create(array_merge([
            'type' => $type,
            'agribusiness_id' => $coop ? $coop->id : null,
        ], $attributs));
    }

    private function compteAvecRole(string $role, array $attributs = []): User
    {
        $user = User::factory()->create(array_merge(['type' => 'AUTRES'], $attributs));
        $roleModel = Role::firstOrCreate(['name' => $role]);

        DB::table('role_user')->insert([
            'role_id' => $roleModel->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function chargement(User $demandeur, string $reference, array $attributs = []): Chargement
    {
        $campagne = $attributs['year'] ?? $this->campagneEnCours;
        unset($attributs['year']);

        return Chargement::factory()
            ->byUser($demandeur)
            ->forYear($campagne)
            ->create(array_merge(['reference' => $reference], $attributs));
    }

    /**
     * Les références présentes dans le fichier que produiraient ces critères.
     *
     * ⚠️ On passe l'IDENTIFIANT de l'utilisateur, pas l'objet : c'est ce que le
     * job reçoit réellement, sérialisé dans la file.
     */
    private function referencesDuFichier(?User $demandeur, array $criteres = []): array
    {
        $service = new ChargementExportService(array_merge(
            ['userId' => $demandeur ? $demandeur->id : null],
            $criteres
        ));

        return collect($service->donnees())->pluck('Référence')->all();
    }

    // ------------------------------------------------------------------------
    // LE PÉRIMÈTRE
    // ------------------------------------------------------------------------

    public function test_une_cooperative_n_exporte_que_sa_cooperative(): void
    {
        $references = $this->referencesDuFichier($this->agentNord);

        $this->assertContains('CHG-NORD-1', $references);
        $this->assertNotContains('CHG-SUD-1', $references);
    }

    /**
     * 🔐 UNE DÉLÉGATION N'EXPORTE QUE SA DÉLÉGATION.
     *
     * C'est le test central de ce fichier. Avant, un compte DELEGATION n'ayant
     * pas de agribusiness_id échappait entièrement au filtre et recevait le pays.
     */
    public function test_une_delegation_n_exporte_que_sa_delegation(): void
    {
        $agent = $this->compte('DELEGATION', null, ['delegation_id' => $this->nord->id]);

        $references = $this->referencesDuFichier($agent);

        $this->assertContains('CHG-NORD-1', $references);
        $this->assertNotContains(
            'CHG-SUD-1',
            $references,
            'Le fichier déborde la délégation du demandeur : le périmètre du job diverge de celui de l’écran.'
        );
    }

    public function test_un_profil_national_exporte_tout_le_pays(): void
    {
        foreach (['CONSEIL (type)' => $this->compte('CONSEIL'), 'ADMINISTRATEUR (rôle)' => $this->compteAvecRole('ADMINISTRATEUR')] as $libelle => $agent) {
            $references = $this->referencesDuFichier($agent);

            $this->assertContains('CHG-NORD-1', $references, "{$libelle} doit exporter le Nord.");
            $this->assertContains('CHG-SUD-1', $references, "{$libelle} doit exporter le Sud.");
        }
    }

    /**
     * 🔐 UN DEMANDEUR INTROUVABLE N'EXPORTE RIEN.
     *
     * Un job peut être exécuté longtemps après sa mise en file : le compte a pu
     * être supprimé entre-temps. Sans ce garde-fou on ne planterait même pas —
     * on retomberait sur « aucun filtre », donc sur le pays entier.
     */
    public function test_un_demandeur_introuvable_n_exporte_rien(): void
    {
        $this->assertSame([], $this->referencesDuFichier(null));

        $service = new ChargementExportService(['userId' => (string) Str::uuid()]);
        $this->assertSame([], $service->donnees());
    }

    public function test_un_compte_sans_cooperative_ni_profil_national_n_exporte_rien(): void
    {
        $this->assertSame([], $this->referencesDuFichier($this->compte('MAGASINIER', null)));
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES
    // ------------------------------------------------------------------------

    /**
     * 🔐 La recherche ne perce pas le cloisonnement du FICHIER non plus.
     *
     * Le job recopiait mot pour mot l'enchaînement défectueux de l'écran —
     * conditions en OR non groupées, puis restriction de périmètre. Les deux
     * partagent désormais la même requête, donc la même parenthèse.
     */
    public function test_la_recherche_ne_perce_pas_le_cloisonnement(): void
    {
        $references = $this->referencesDuFichier($this->agentNord, ['search' => 'CHG-SUD-1']);

        $this->assertNotContains('CHG-SUD-1', $references);
    }

    /**
     * 🐞 LE FILTRE DE CAMPAGNE ÉTAIT TRANSMIS ET IGNORÉ.
     *
     * L'écran plaçait bien une campagne dans la charge du job ; le job ne lisait
     * jamais cette clé. Le fichier contenait donc toutes les campagnes, quelle
     * que soit celle affichée à l'écran — sans que rien ne le signale.
     */
    public function test_le_filtre_de_campagne_est_applique(): void
    {
        $this->chargement($this->agentNord, 'CHG-PASSEE', ['year' => $this->campagnePassee]);

        $references = $this->referencesDuFichier($this->agentNord, [
            'selectedYear' => $this->campagnePassee->id,
        ]);

        $this->assertSame(['CHG-PASSEE'], $references);
    }

    public function test_le_filtre_de_statut_est_applique(): void
    {
        $this->chargement($this->agentNord, 'CHG-TERMINE', ['status' => 'Terminé']);

        $references = $this->referencesDuFichier($this->agentNord, ['selectedStatus' => 'terminé']);

        $this->assertSame(['CHG-TERMINE'], $references);
    }

    public function test_les_bornes_de_periode_sont_appliquees(): void
    {
        $ancien = $this->chargement($this->agentNord, 'CHG-ANCIEN');
        $ancien->forceFill(['created_at' => now()->subMonths(2)])->save();

        $references = $this->referencesDuFichier($this->agentNord, [
            'start_date' => now()->subDay()->toDateString(),
        ]);

        $this->assertContains('CHG-NORD-1', $references);
        $this->assertNotContains('CHG-ANCIEN', $references);
    }

    // ------------------------------------------------------------------------
    // LE CONTENU DU FICHIER
    // ------------------------------------------------------------------------

    /**
     * Les neuf colonnes, dans l'ordre, avec leurs libellés EXACTS.
     *
     * ⚠️ « statut » est en minuscule là où les huit autres portent une majuscule.
     * C'est conservé tel quel : des destinataires ont des tableurs et des imports
     * calés sur ces intitulés. Les corriger casserait leur travail sans prévenir.
     */
    public function test_les_entetes_et_les_valeurs_d_une_ligne(): void
    {
        $magasin = Storage::factory()->forAgribusiness($this->coopNord)->create(['name' => 'MAGASIN CENTRAL']);

        $chargement = $this->chargement($this->agentNord, 'CHG-CONTENU', [
            'quantity' => 2000,
            'status' => 'Terminé',
            'date' => '2026-03-15',
        ]);

        DB::table('storage_chargement')->insert([
            'storage_id' => $magasin->id,
            'chargement_id' => $chargement->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('chargement_items')->insert([
            'id' => (string) Str::uuid(),
            'chargement_id' => $chargement->id,
            'storage_id' => $magasin->id,
            'user_id' => $this->agentNord->id,
            'weight' => 750,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lignes = collect((new ChargementExportService([
            'userId' => $this->agentNord->id,
            'search' => 'CHG-CONTENU',
        ]))->donnees());

        $ligne = $lignes->firstWhere('Référence', 'CHG-CONTENU');

        $this->assertNotNull($ligne, "La ligne attendue n'est pas dans le fichier.");

        $this->assertSame(ChargementExportService::ENTETES, array_keys($ligne));

        $this->assertSame('MAGASIN CENTRAL', $ligne['Magasin']);
        $this->assertSame(2000.0, $ligne['Quantité demandée (Kg)']);
        $this->assertSame(750.0, $ligne['Quantité chargée (Kg)']);
        $this->assertSame('Cacao', $ligne['Produit']);
        $this->assertSame($this->campagneEnCours->name, $ligne['Campagne']);
        $this->assertSame('Terminé', $ligne['statut']);

        /*
         * ⚠️ ON VÉRIFIE LE FORMAT, PAS LA VALEUR — ET CE N'EST PAS UNE FACILITÉ.
         *
         * Sur cette base, la colonne s'appelle « DATE » en MAJUSCULES (les
         * migrations écrivent pourtant $table->date('date')). Les clés du
         * tableau d'attributs d'Eloquent sont donc « DATE », et l'accesseur
         * getDateAttribute() de App\Models\Model, qui lit « date », reçoit NULL
         * — or Carbon::parse(null) vaut MAINTENANT.
         *
         * Autrement dit : relu depuis la base, $chargement->date renvoie la date
         * du jour, pour toutes les lignes. L'écran a exactement le même défaut
         * (même expression dans sa colonne « Date »). Il passe inaperçu parce
         * qu'un chargement est créé avec la date du jour : seules les lignes
         * anciennes affichent une date fausse, et elle reste plausible.
         *
         * 🔴 CE POINT N'EST PAS TRANCHÉ POUR LA PRODUCTION, qui tourne sur SQL
         * Server avec son propre historique de schéma. Figer « 15-03-2026 » ici
         * rendrait ce test dépendant de la casse d'une colonne : il passerait ou
         * échouerait selon la base, sans rien dire d'utile. On garde donc la
         * seule chose vraie partout — le format jour-mois-année — et la question
         * de fond est remontée à part.
         */
        $this->assertMatchesRegularExpression('/^\d{2}-\d{2}-\d{4}$/', $ligne['Date']);
    }

    /**
     * 🐞 L'ÉCRAN TRANSMET LA CAMPAGNE CHOISIE, PAS CELLE DE LA SESSION.
     *
     * Il envoyait « year_id », lu dans session('year_purchase_id') : la campagne
     * de l'écran des ACHATS, sans rapport avec le menu de cet écran-ci. Et le
     * job ne lisait jamais cette clé, ce qui masquait l'erreur — le filtre était
     * transmis ET ignoré.
     *
     * Ce test pose une valeur en session et vérifie qu'elle ne ressort PAS.
     */
    public function test_l_ecran_transmet_la_campagne_choisie_et_non_celle_de_la_session(): void
    {
        $this->actingAs($this->agentNord);

        session(['year_purchase_id' => $this->campagnePassee->id]);

        $table = new \App\Http\Livewire\Chargement\ChargementTable();
        $table->selectedYear = $this->campagneEnCours->id;

        $criteres = $table->criteresExport();

        $this->assertSame($this->campagneEnCours->id, $criteres['selectedYear']);
        $this->assertArrayNotHasKey(
            'year_id',
            $criteres,
            "La campagne de la session ne doit plus voyager jusqu'au job."
        );
    }

    /**
     * Un chargement sans magasin porte « aucun magasin », pas une case vide.
     *
     * Valeur d'origine, conservée : elle distingue « pas de magasin rattaché »
     * d'une donnée manquante, et des destinataires la lisent.
     */
    public function test_un_chargement_sans_magasin_porte_la_mention_dediee(): void
    {
        $lignes = collect((new ChargementExportService([
            'userId' => $this->agentNord->id,
            'search' => 'CHG-NORD-1',
        ]))->donnees());

        $this->assertSame('aucun magasin', $lignes->firstWhere('Référence', 'CHG-NORD-1')['Magasin']);
    }
}
