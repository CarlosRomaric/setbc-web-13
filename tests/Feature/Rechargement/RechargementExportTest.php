<?php

namespace Tests\Feature\Rechargement;

use App\Http\Livewire\Rechargement\RechargementExportExcel;
use App\Jobs\ExportRechargementDataJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Rechargement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'EXTRACTION DE L'HISTORIQUE DES RECHARGEMENTS
 * ============================================================================
 *
 * Trois défauts corrigés ensemble, un test pour chacun :
 *
 * 1. LA FENÊTRE CHANGEAIT D'IDENTITÉ À CHAQUE REQUÊTE.
 *    Son __construct() appelait parent::__construct() sans l'identifiant que
 *    Livewire lui donne. Conséquence visible dans les tests : impossible
 *    d'aller au bout du clic sur « Valider » (« Undefined array key »).
 *
 * 2. LA PÉRIODE SAISIE DANS LA FENÊTRE ÉTAIT IGNORÉE.
 *    Les dates y sont obligatoires, mais le job ne lisait que les filtres du
 *    tableau, le plus souvent vides : l'utilisateur recevait TOUT l'historique.
 *
 * 3. UNE ADRESSE REFUSÉE N'AFFICHAIT RIEN DANS LA FENÊTRE.
 *    Seule l'alerte SweetAlert prévenait — et elle ne s'affiche pas quand le
 *    CDN qui la sert est bloqué (réseau d'entreprise).
 *
 * ⚠️ LES HEURES SONT À LA MINUTE (secondes à :00), comme les données réelles
 * venues du mobile : une borne posée à la seconde serait percée en PROD.
 */
class RechargementExportTest extends TestCase
{
    use DatabaseTransactions;

    private User $responsable;
    private User $autreCoop;

    protected function setUp(): void
    {
        parent::setUp();

        $delegation = Delegation::factory()->create();

        $this->responsable = User::factory()
            ->coop(Agribusiness::factory()->forDelegation($delegation)->create())
            ->create();

        $this->autreCoop = User::factory()
            ->coop(Agribusiness::factory()->forDelegation($delegation)->create())
            ->create();
    }

    /** Ce que RechargementTable::exportSelected() transmet à la fenêtre. */
    private function criteresDuTableau(array $surcharges = []): array
    {
        return array_merge([
            'search' => null,
            'start_date' => null,
            'end_date' => null,
            'year_id' => null,
            'userId' => $this->responsable->id,
            'selectedStatus' => 'tout',
        ], $surcharges);
    }

    private function rechargement(User $auteur, string $creeLe, array $attributs = []): Rechargement
    {
        $rechargement = Rechargement::create(array_merge([
            'reference' => (string) random_int(1000000000, 9999999999),
            'user_id' => $auteur->id,
            'autor' => 'Moussa Coulibaly',
            'date' => substr($creeLe, 0, 10),
            'title' => 'Approvisionnement bancaire',
            'amount' => 4000000,
            'pj' => 'pj/justificatif.jpg',
            'status' => 'PENDING',
            'type' => 'BANQUE',
        ], $attributs));

        // created_at est posé APRÈS la création : Eloquent l'écraserait sinon.
        $rechargement->created_at = $creeLe;
        $rechargement->save();

        return $rechargement;
    }

    // ------------------------------------------------------------------------
    // 1. LA FENÊTRE VA AU BOUT
    // ------------------------------------------------------------------------

    public function test_la_fenetre_met_l_export_en_file_avec_l_adresse_et_la_periode(): void
    {
        Queue::fake();

        Livewire::actingAs($this->responsable)
            ->test(RechargementExportExcel::class, ['queryRechargement' => $this->criteresDuTableau()])
            ->set('email', '  responsable@setbc.ci ')
            ->set('startDate', '2026-03-01')
            ->set('endDate', '2026-03-31')
            ->call('exportSelected')
            ->assertSet('emailError', '')
            ->assertSet('dateError', '');

        Queue::assertPushed(ExportRechargementDataJob::class, function ($job) {
            return $job->email === 'responsable@setbc.ci'
                && $job->startDate === '2026-03-01'
                && $job->endDate === '2026-03-31';
        });
    }

    /** L'identifiant du composant reste le même d'une requête à l'autre. */
    public function test_la_fenetre_garde_son_identifiant_entre_deux_requetes(): void
    {
        $fenetre = Livewire::actingAs($this->responsable)
            ->test(RechargementExportExcel::class, ['queryRechargement' => $this->criteresDuTableau()]);

        $avant = $fenetre->id();
        $fenetre->set('email', 'responsable@setbc.ci');

        $this->assertSame($avant, $fenetre->id());
        // La valeur par défaut, autrefois posée par le constructeur, est là.
        $fenetre->assertSet('selectedStatus', 'tout');
    }

    // ------------------------------------------------------------------------
    // 2. LA PÉRIODE DE LA FENÊTRE EST APPLIQUÉE
    // ------------------------------------------------------------------------

    public function test_la_periode_de_la_fenetre_passe_avant_les_filtres_du_tableau(): void
    {
        $job = new ExportRechargementDataJob(
            $this->criteresDuTableau(['start_date' => '2025-01-01', 'end_date' => '2025-12-31']),
            'responsable@setbc.ci',
            'fichier',
            '2026-03-01',
            '2026-03-31'
        );

        $criteres = $job->criteres();

        $this->assertSame('2026-03-01', $criteres['start_date']);
        $this->assertSame('2026-03-31', $criteres['end_date']);
    }

    /** Un job mis en file AVANT le déploiement (sans période) garde son comportement. */
    public function test_sans_periode_les_filtres_du_tableau_servent_de_repli(): void
    {
        $job = new ExportRechargementDataJob(
            $this->criteresDuTableau(['start_date' => '2025-01-01', 'end_date' => '2025-12-31']),
            'responsable@setbc.ci',
            'fichier'
        );

        $this->assertSame('2025-01-01', $job->criteres()['start_date']);
        $this->assertSame('2025-12-31', $job->criteres()['end_date']);
    }

    /**
     * Ce que le fichier contiendra : seulement la période, bornes comprises,
     * et seulement la coopérative de l'utilisateur.
     */
    public function test_l_extraction_ne_contient_que_la_periode_et_la_cooperative(): void
    {
        $this->rechargement($this->responsable, '2026-02-28 23:59:00');
        $premierJour = $this->rechargement($this->responsable, '2026-03-01 00:00:00');
        $dernierJour = $this->rechargement($this->responsable, '2026-03-31 23:59:00');
        $this->rechargement($this->responsable, '2026-04-01 00:00:00');
        $this->rechargement($this->autreCoop, '2026-03-15 10:30:00');

        $job = new ExportRechargementDataJob(
            $this->criteresDuTableau(),
            'responsable@setbc.ci',
            'fichier',
            '2026-03-01',
            '2026-03-31'
        );

        $ids = $job->query($job->criteres())->pluck('id')->map(fn ($id) => (string) $id)->sort()->values()->all();
        $attendus = collect([$premierJour->id, $dernierJour->id])->map(fn ($id) => (string) $id)->sort()->values()->all();

        $this->assertSame($attendus, $ids, 'La période ou le périmètre de la coopérative n\'est pas respecté.');
    }

    // ------------------------------------------------------------------------
    // 3. LE REFUS D'ADRESSE EST VISIBLE DANS LA FENÊTRE
    // ------------------------------------------------------------------------

    public function test_une_adresse_refusee_est_affichee_dans_la_fenetre(): void
    {
        Queue::fake();

        Livewire::actingAs($this->responsable)
            ->test(RechargementExportExcel::class, ['queryRechargement' => $this->criteresDuTableau()])
            ->set('email', 'coopcagct')
            ->call('exportSelected')
            // Le message est dans le HTML de la fenêtre, pas seulement dans
            // l'alerte SweetAlert.
            ->assertSee('Veuillez renseigner une adresse email valide');

        Queue::assertNothingPushed();
    }
}
