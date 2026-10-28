<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Purchase\PurchaseExcel;
use App\Http\Livewire\Purchase\PurchaseUserExcel;
use App\Http\Livewire\Year\PurchaseExcel as YearPurchaseExcel;
use App\Jobs\PurchaseExportDataJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ADRESSE QUI REÇOIT UNE EXTRACTION D'ACHATS EST VÉRIFIÉE AVANT LE JOB
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  L'INCIDENT
 * ----------------------------------------------------------------------------
 *
 * PROD, 28/10/2026 : une utilisatrice saisit « banysalimata1@gmail.;com ». Les
 * trois fenêtres d'export des achats ne refusaient que le champ VIDE ; le job est
 * donc parti, a écrit son classeur, puis Swiftmailer a rejeté l'adresse à l'envoi
 * (Swift_RfcComplianceException). Le mail d'échec de failed(), adressé au même
 * endroit, a échoué lui aussi : l'utilisatrice n'a jamais rien reçu.
 *
 * ⚠️ Le « type="email" » du champ ne protégeait pas : le navigateur ne le
 * contrôle qu'à la soumission d'un <form>, et le bouton passe par « wire:click ».
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE TEST GARDE
 * ----------------------------------------------------------------------------
 *
 * 1. Une adresse mal formée n'est JAMAIS mise en file, dans aucune des trois
 *    fenêtres, et un message s'affiche.
 * 2. Les espaces d'un copier-coller sont retirés, et c'est l'adresse NETTOYÉE
 *    qui part dans le job (sinon le même échec reviendrait par un autre chemin).
 */
class PurchaseExportEmailValidationTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagne;
    private User $delegue;
    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        session(['speculation_id' => $this->cacao->id]);
    }

    /**
     * Les trois fenêtres d'export des achats.
     *
     * ⚠️ Toutes les trois mettent en file le MÊME job : une seule qui laisserait
     * passer une adresse fautive suffirait à reproduire l'incident.
     */
    public function fenetres(): array
    {
        return [
            'historique des achats' => [PurchaseExcel::class],
            'achats d\'un utilisateur' => [PurchaseUserExcel::class],
            'achats d\'une campagne' => [YearPurchaseExcel::class],
        ];
    }

    /**
     * Les deux fenêtres dont l'envoi peut réellement ABOUTIR.
     *
     * ⚠️ PurchaseUserExcel en est exclue : elle appelle closeModal() sans être une
     * modale (elle hérite de Component, pas de ModalComponent), donc son chemin de
     * succès lève « Method closeModal does not exist ». Défaut préexistant, sans
     * conséquence aujourd'hui : aucune vue ne l'ouvre, c'est du code mort.
     */
    public function fenetresModales(): array
    {
        return [
            'historique des achats' => [PurchaseExcel::class],
            'achats d\'une campagne' => [YearPurchaseExcel::class],
        ];
    }

    /**
     * Des adresses que Swiftmailer refuserait à l'envoi.
     *
     * La première est celle de l'incident, à l'identique.
     */
    public function adressesInvalides(): array
    {
        return [
            'point-virgule (incident PROD)' => ['banysalimata1@gmail.;com'],
            'sans arobase' => ['banysalimata1.gmail.com'],
            'deux adresses à la suite' => ['a@example.com;b@example.com'],
            'espace au milieu' => ['bany salimata@gmail.com'],
            'domaine absent' => ['banysalimata1@'],
        ];
    }

    /** Toutes les combinaisons fenêtre × adresse invalide. */
    public function fenetresEtAdressesInvalides(): array
    {
        $cas = [];

        foreach ($this->fenetres() as $nomFenetre => [$classe]) {
            foreach ($this->adressesInvalides() as $nomAdresse => [$adresse]) {
                $cas["{$nomFenetre} — {$nomAdresse}"] = [$classe, $adresse];
            }
        }

        return $cas;
    }

    /** La fenêtre, montée avec une période valide pour ne tester QUE l'adresse. */
    private function fenetre(string $classe, string $email)
    {
        return Livewire::actingAs($this->conseil)
            ->test($classe, [
                'queryPurchase' => [
                    'userId' => $this->conseil->id,
                    'speculation_id' => $this->cacao->id,
                ],
            ])
            ->set('email', $email)
            ->set('startDate', '2026-01-01')
            ->set('endDate', '2026-01-31');
    }

    /** Un achat dans la période, pour que la fenêtre aille jusqu'au bout. */
    private function achatDansLaPeriode(): void
    {
        Purchase::factory()
            ->byUser($this->delegue)
            ->forYear($this->campagne)
            ->create(['created_at' => '2026-01-15 10:00:00']);
    }

    /**
     * @dataProvider fenetresEtAdressesInvalides
     */
    public function test_une_adresse_mal_formee_n_est_jamais_mise_en_file(string $classe, string $adresse): void
    {
        Queue::fake();

        // Sans achat, la fenêtre s'arrêterait sur « aucun achat » et le test
        // passerait pour une mauvaise raison.
        $this->achatDansLaPeriode();

        $composant = $this->fenetre($classe, $adresse)->call('exportSelected');

        Queue::assertNotPushed(PurchaseExportDataJob::class);
        $this->assertNotEmpty(
            $composant->get('emailError'),
            "L'adresse « {$adresse} » est refusée sans que l'utilisateur en soit informé."
        );
    }

    /**
     * ⚠️ LES ESPACES SONT RETIRÉS, ET C'EST L'ADRESSE NETTOYÉE QUI PART.
     *
     * Valider l'adresse nettoyée mais transmettre la brute ferait revenir
     * l'incident par la porte de derrière : Swiftmailer refuse aussi les espaces.
     *
     * @dataProvider fenetresModales
     */
    public function test_les_espaces_autour_de_l_adresse_sont_retires_avant_l_envoi(string $classe): void
    {
        Queue::fake();

        $this->achatDansLaPeriode();

        $this->fenetre($classe, '  destinataire@example.com  ')->call('exportSelected');

        Queue::assertPushed(PurchaseExportDataJob::class, function ($job) {
            return $job->email === 'destinataire@example.com';
        });
    }
}
