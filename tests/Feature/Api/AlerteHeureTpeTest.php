<?php

namespace Tests\Feature\Api;

use App\Mail\HeureTpeNonSynchroniseeMail;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;
use Tests\Support\FakePush;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ALERTE « DATE ET HEURE DU TPE NON SYNCHRONISÉES »
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  L'INCIDENT
 * ----------------------------------------------------------------------------
 *
 * Production, novembre 2026 : environ 95 % des mails envoyés par SNT étaient
 * cette alerte (290 sur les 300 derniers, ~48 000 en deux jours). À CHAQUE
 * demande de solde d'un TPE dont l'horloge dérive de plus de 25 minutes, le
 * serveur envoyait un mail à l'équipe Push — sans limite. Le service d'envoi
 * d'Amazon (SES) saturait (« 454 Throttling failure ») et refusait les AUTRES
 * mails, dont les extractions Excel des utilisateurs.
 *
 * Et comme le mail partait pendant la requête du TPE, un refus de SES faisait
 * échouer la demande de solde elle-même.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE TEST GARDE
 * ----------------------------------------------------------------------------
 *
 * 1. Une seule alerte par utilisateur (donc par TPE) et par jour, quel que soit
 *    le nombre de demandes de solde.
 * 2. L'alerte part en FILE D'ATTENTE, jamais pendant la requête du TPE.
 * 3. Le solde répond toujours, même si l'alerte ne peut pas partir, même si
 *    l'heure envoyée par le TPE est illisible.
 * 4. Le mail se rend SANS utilisateur connecté : dans la file d'attente, il
 *    n'y en a pas (l'ancien gabarit lisait auth()->user() et y aurait planté).
 */
class AlerteHeureTpeTest extends TestCase
{
    use DatabaseTransactions;

    private User $delegue;
    private User $autreDelegue;

    protected function setUp(): void
    {
        parent::setUp();

        // Panelys remplacé : la demande de solde ne doit jamais partir vers la
        // vraie passerelle.
        $this->app->instance('push', new FakePush());

        Mail::fake();

        $coop = Agribusiness::factory()
            ->forDelegation(Delegation::factory()->create())
            ->create(['name' => 'COOPÉRATIVE AGRICOLE DE DALOA']);

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
            'username' => '0707070707',
        ]);

        $this->autreDelegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-11-04 14:30:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Une demande de solde, avec l'heure que le TPE croit être. */
    private function demanderLeSolde(User $user, ?string $heureDuTpe)
    {
        Passport::actingAs($user);

        $entetes = $heureDuTpe === null ? [] : ['device-time' => $heureDuTpe];

        return $this->getJson('/api/v1/balance', $entetes);
    }

    /** Une heure de TPE en retard de 1 h 25 : bien au-delà du seuil de 25 min. */
    private function heureDecalee(): string
    {
        return now()->subMinutes(85)->format('Y-m-d H:i:s');
    }

    public function test_cinquante_demandes_d_un_tpe_decale_ne_donnent_qu_une_alerte(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->demanderLeSolde($this->delegue, $this->heureDecalee())->assertOk();
        }

        Mail::assertQueued(HeureTpeNonSynchroniseeMail::class, 1);
    }

    public function test_deux_tpe_decales_donnent_chacun_leur_alerte(): void
    {
        $this->demanderLeSolde($this->delegue, $this->heureDecalee());
        $this->demanderLeSolde($this->autreDelegue, $this->heureDecalee());
        $this->demanderLeSolde($this->delegue, $this->heureDecalee());

        Mail::assertQueued(HeureTpeNonSynchroniseeMail::class, 2);
    }

    /** Le lendemain, un TPE toujours déréglé redonne une alerte. */
    public function test_le_lendemain_une_nouvelle_alerte_part(): void
    {
        $this->demanderLeSolde($this->delegue, $this->heureDecalee());

        Carbon::setTestNow(Carbon::parse('2026-11-05 08:00:00'));
        $this->demanderLeSolde($this->delegue, $this->heureDecalee());

        Mail::assertQueued(HeureTpeNonSynchroniseeMail::class, 2);
    }

    public function test_un_tpe_a_l_heure_ne_declenche_aucune_alerte(): void
    {
        // Dix minutes d'écart : sous le seuil de 25 minutes.
        $this->demanderLeSolde($this->delegue, now()->subMinutes(10)->format('Y-m-d H:i:s'))->assertOk();
        // Pas d'heure envoyée du tout.
        $this->demanderLeSolde($this->delegue, null)->assertOk();

        Mail::assertNothingQueued();
        Mail::assertNothingSent();
    }

    /** ⚠️ L'alerte n'est JAMAIS envoyée pendant la requête du TPE. */
    public function test_l_alerte_part_en_file_d_attente(): void
    {
        $this->demanderLeSolde($this->delegue, $this->heureDecalee());

        Mail::assertNothingSent();
        Mail::assertQueued(HeureTpeNonSynchroniseeMail::class, function ($mail) {
            return $mail instanceof ShouldQueue
                && $mail->hasTo('i.fleifel@push-ci.com');
        });
    }

    /** ⚠️ Si l'alerte ne peut pas partir, le TPE reçoit quand même son solde. */
    public function test_le_solde_repond_meme_si_l_alerte_echoue(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('454 Throttling failure'));

        $this->demanderLeSolde($this->delegue, $this->heureDecalee())
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    /** Une heure illisible ne fait pas planter la demande de solde. */
    public function test_une_heure_illisible_ne_fait_pas_planter_le_solde(): void
    {
        $this->demanderLeSolde($this->delegue, 'pas-une-date')
            ->assertOk()
            ->assertJsonPath('success', true);

        Mail::assertNothingQueued();
    }

    /**
     * ⚠️ LE MAIL SE REND SANS UTILISATEUR CONNECTÉ.
     *
     * Dans la file d'attente, auth() est vide. Le mail porte donc lui-même le
     * numéro et la coopérative, résolus au moment de la demande de solde.
     */
    public function test_le_mail_se_rend_sans_utilisateur_connecte(): void
    {
        $mail = new HeureTpeNonSynchroniseeMail(
            $this->delegue,
            Carbon::parse('2026-11-04 13:05:00'),
            Carbon::parse('2026-11-04 14:30:00')
        );

        // Personne n'est connecté à ce moment-là : c'est la situation du worker.
        $this->assertNull(auth()->user());

        // On rend la vue avec les données que le mail lui transmet. ($mail->render()
        // passerait par le faux facteur de Mail::fake(), qui ne sait pas rendre.)
        $mail->build();
        $html = view($mail->view, $mail->buildViewData())->render();

        $this->assertStringContainsString('0707070707', $html);
        $this->assertStringContainsString('COOPÉRATIVE AGRICOLE DE DALOA', $html);
        $this->assertStringContainsString('04/11/2026 13:05:00', $html);
        $this->assertStringContainsString('04/11/2026 14:30:00', $html);
    }
}
