<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Farmer\PurchaseExcel as FarmerPurchaseExcel;
use App\Http\Livewire\Purchase\PurchaseExcel;
use App\Http\Livewire\Purchase\PurchaseUserExcel;
use App\Http\Livewire\Year\PurchaseExcel as YearPurchaseExcel;
use App\Jobs\PurchaseExportDataJob;
use App\Jobs\PurchaseFarmerDataJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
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
 * fenêtres d'export des achats ne refusaient que le champ VIDE ; le job est donc
 * parti, a écrit son classeur, puis Swiftmailer a rejeté l'adresse à l'envoi
 * (Swift_RfcComplianceException). Le mail d'échec de failed(), adressé au même
 * endroit, a échoué lui aussi : l'utilisatrice n'a jamais rien reçu.
 *
 * ⚠️ Le « type="email" » du champ ne protégeait pas : le navigateur ne le
 * contrôle qu'à la soumission d'un <form>, et le bouton passe par « wire:click ».
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE : « email:rfc,filter »
 * ----------------------------------------------------------------------------
 *
 * « rfc » est exactement le contrôle de Swiftmailer (Egulias RFCValidation) : il
 * suffit à rejeter l'adresse de l'incident, et garantit qu'une adresse acceptée
 * ne sera pas refusée à l'envoi. « filter » (FILTER_VALIDATE_EMAIL) ajoute le
 * refus d'adresses que la norme tolère mais qu'on ne saisit pas volontairement,
 * comme « user@gmail » sans extension.
 *
 * ⚠️ LIMITE : la moitié « rfc » n'est pas isolable par un exemple. Sur 23 cas
 * limites comparés, aucune adresse acceptée par « filter » n'était refusée par
 * Swiftmailer. « rfc » est donc une garantie par construction, pas un
 * comportement que ce test peut faire échouer à lui seul.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE TEST GARDE
 * ----------------------------------------------------------------------------
 *
 * 1. Une adresse mal formée n'est JAMAIS mise en file, dans aucune des quatre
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
    private Farmer $producteur;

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

        // La fenêtre « achats d'un producteur » charge son producteur au montage :
        // sans lui, elle planterait avant même d'arriver à l'adresse.
        $this->producteur = Farmer::factory()->create();

        session(['speculation_id' => $this->cacao->id]);
    }

    /**
     * Les quatre fenêtres d'export des achats, avec le job que chacune lance.
     *
     * ⚠️ Une seule fenêtre qui laisserait passer une adresse fautive suffirait à
     * reproduire l'incident. La quatrième (achats d'un producteur) lance un AUTRE
     * job : c'est pour ça qu'elle avait échappé au premier correctif.
     */
    public function fenetres(): array
    {
        return [
            'historique des achats' => [PurchaseExcel::class, PurchaseExportDataJob::class],
            'achats d\'un utilisateur' => [PurchaseUserExcel::class, PurchaseExportDataJob::class],
            'achats d\'une campagne' => [YearPurchaseExcel::class, PurchaseExportDataJob::class],
            'achats d\'un producteur' => [FarmerPurchaseExcel::class, PurchaseFarmerDataJob::class],
        ];
    }

    /**
     * Les fenêtres dont l'envoi peut réellement ABOUTIR.
     *
     * ⚠️ PurchaseUserExcel en est exclue : elle appelle closeModal() sans être une
     * modale (elle hérite de Component, pas de ModalComponent), donc son chemin de
     * succès lève « Method closeModal does not exist ». Défaut préexistant, sans
     * conséquence aujourd'hui : aucune vue ne l'ouvre, c'est du code mort.
     */
    public function fenetresModales(): array
    {
        $fenetres = $this->fenetres();
        unset($fenetres['achats d\'un utilisateur']);

        return $fenetres;
    }

    /**
     * Des adresses à refuser.
     *
     * La première est celle de l'incident, à l'identique. La dernière passe le
     * contrôle de Swiftmailer : c'est « filter » qui la refuse.
     */
    public function adressesInvalides(): array
    {
        return [
            'point-virgule (incident PROD)' => ['banysalimata1@gmail.;com'],
            'sans arobase' => ['banysalimata1.gmail.com'],
            'deux adresses à la suite' => ['a@example.com;b@example.com'],
            'espace au milieu' => ['bany salimata@gmail.com'],
            'domaine absent' => ['banysalimata1@'],
            'sans extension (refusée par filter)' => ['banysalimata1@gmail'],
        ];
    }

    /** Toutes les combinaisons fenêtre × adresse invalide. */
    public function fenetresEtAdressesInvalides(): array
    {
        $cas = [];

        foreach ($this->fenetres() as $nomFenetre => [$classe, $job]) {
            foreach ($this->adressesInvalides() as $nomAdresse => [$adresse]) {
                $cas["{$nomFenetre} — {$nomAdresse}"] = [$classe, $job, $adresse];
            }
        }

        return $cas;
    }

    /** La fenêtre, montée avec une période valide pour ne tester QUE l'adresse. */
    private function fenetre(string $classe, string $email)
    {
        $criteres = [
            'userId' => $this->conseil->id,
            'speculation_id' => $this->cacao->id,
        ];

        // La fenêtre producteur reçoit d'autres clés : celles que lui transmet
        // réellement Farmer\PurchaseTable::exportSelected(). Son job lit
        // « user_id » dès sa construction.
        if ($classe === FarmerPurchaseExcel::class) {
            $criteres = [
                'farmer_id' => $this->producteur->id,
                'user_id' => $this->conseil->id,
                'agribusiness_id' => $this->conseil->agribusiness_id,
            ];
        }

        return Livewire::actingAs($this->conseil)
            ->test($classe, ['queryPurchase' => $criteres])
            ->set('email', $email)
            ->set('startDate', '2026-01-01')
            // Posée APRÈS la date de début : la fenêtre producteur recalcule
            // encore la date de fin quand la date de début change.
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
    public function test_une_adresse_mal_formee_n_est_jamais_mise_en_file(string $classe, string $job, string $adresse): void
    {
        Queue::fake();

        // Sans achat, la fenêtre s'arrêterait sur « aucun achat » et le test
        // passerait pour une mauvaise raison.
        $this->achatDansLaPeriode();

        $composant = $this->fenetre($classe, $adresse)->call('exportSelected');

        Queue::assertNotPushed($job);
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
    public function test_les_espaces_autour_de_l_adresse_sont_retires_avant_l_envoi(string $classe, string $job): void
    {
        Queue::fake();

        $this->achatDansLaPeriode();

        $this->fenetre($classe, '  destinataire@example.com  ')->call('exportSelected');

        Queue::assertPushed($job, function ($envoye) {
            return $envoye->email === 'destinataire@example.com';
        });
    }
}
