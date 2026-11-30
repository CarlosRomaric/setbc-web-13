<?php

namespace Tests\Feature;

use App\Jobs\CheckFarmerPayoutStatus;
use App\Jobs\SendSmsJob;
use App\Models\FarmerPayout;
use App\Models\User;
use App\Services\PanelysPushClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FarmerPayoutPollingTest extends TestCase
{
    // MySQL setbc_testing, isolé par transaction — même stratégie que toute la suite.
    // Voir l'explication en tête de FarmerPayoutApiTest.
    use DatabaseTransactions;

    /** @var User */
    protected $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        // Hôte fixé ici, pas lu dans le .env du poste : voir l'explication dans
        // FarmerPayoutApiTest::setUp (PANELYS_PUSH_HOST vide = URL sans hôte).
        config(['panelys-push.host' => 'https://push.test']);
        \Illuminate\Support\Facades\Cache::forget(PanelysPushClient::TOKEN_CACHE_KEY);

        $this->delegue = User::factory()->create(['phone' => '0505050505']);
    }

    private function pendingPayout(array $overrides = []): FarmerPayout
    {
        return FarmerPayout::factory()->create(array_merge([
            'delegue_id' => $this->delegue->id,
            'state' => FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            'deposit_reference' => 'P.DEP1',
            'payout_reference' => 'P.PAY1',
            'sent_at' => now(),
        ], $overrides));
    }

    private function signinResponse()
    {
        return Http::response(['access_token' => 'jwt-test', 'expires_in' => 3600], 200);
    }

    private function checkStatusResponse(string $status, bool $retryable, string $message = 'ok')
    {
        return Http::response([
            'status' => true,
            'code' => '00',
            'response' => $message,
            'object' => ['status' => $status, 'message' => $message, 'retryable' => $retryable],
        ], 200);
    }

    private function runJob(FarmerPayout $payout): void
    {
        (new CheckFarmerPayoutStatus($payout))->handle(app(PanelysPushClient::class));
    }

    public function test_le_job_passe_a_paid_sur_success()
    {
        $payout = $this->pendingPayout();

        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/momo-payout/check-status/*' => $this->checkStatusResponse('SUCCESS', false, 'Transfert réglé'),
        ]);

        $this->runJob($payout);

        $fresh = $payout->fresh();
        $this->assertEquals(FarmerPayout::STATE_PAID, $fresh->state);
        $this->assertNotNull($fresh->settled_at);
        $this->assertNotNull($fresh->last_checked_at);
    }

    public function test_le_job_passe_a_payout_failed_et_notifie_le_delegue_si_relancable()
    {
        Queue::fake();

        $payout = $this->pendingPayout();

        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/momo-payout/check-status/*' => $this->checkStatusResponse('FAILED', true, 'Échec opérateur'),
        ]);

        $this->runJob($payout);

        $fresh = $payout->fresh();
        $this->assertEquals(FarmerPayout::STATE_PAYOUT_FAILED, $fresh->state);
        $this->assertTrue($fresh->payout_retryable);

        Queue::assertPushedOn('sms', SendSmsJob::class);
    }

    public function test_le_job_conserve_l_etat_sur_pending()
    {
        $payout = $this->pendingPayout();

        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/momo-payout/check-status/*' => $this->checkStatusResponse('PENDING', false, 'En cours'),
        ]);

        $this->runJob($payout);

        $fresh = $payout->fresh();
        $this->assertEquals(FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT, $fresh->state);
        $this->assertNotNull($fresh->last_checked_at);
        $this->assertNull($fresh->settled_at);
    }

    public function test_le_job_ignore_les_operations_deja_finales()
    {
        Http::fake();

        $payout = $this->pendingPayout(['state' => FarmerPayout::STATE_PAID, 'settled_at' => now()]);

        $this->runJob($payout);

        Http::assertNothingSent();
        $this->assertEquals(FarmerPayout::STATE_PAID, $payout->fresh()->state);
    }

    public function test_la_commande_applique_le_backoff_et_marque_stale()
    {
        Queue::fake();
        Mail::fake();

        // Fenêtre rapide (< 1 h) : vérification toutes les 2 min
        $dueRapide = $this->pendingPayout([
            'sent_at' => now()->subMinutes(10),
            'last_checked_at' => now()->subMinutes(5),
        ]);
        $pasDuRapide = $this->pendingPayout([
            'sent_at' => now()->subMinutes(10),
            'last_checked_at' => now()->subMinutes(1),
        ]);

        // Fenêtre lente (1 h → 49 h) : vérification toutes les 30 min
        $dueLent = $this->pendingPayout([
            'sent_at' => now()->subHours(3),
            'last_checked_at' => now()->subMinutes(31),
        ]);
        $pasDuLent = $this->pendingPayout([
            'sent_at' => now()->subHours(3),
            'last_checked_at' => now()->subMinutes(10),
        ]);

        // Au-delà de la fenêtre de polling : STALE + alerte
        $perime = $this->pendingPayout([
            'sent_at' => now()->subHours(50),
            'last_checked_at' => now()->subHours(1),
        ]);

        // Jamais vérifié : dû immédiatement
        $jamaisVerifie = $this->pendingPayout([
            'sent_at' => now()->subMinutes(3),
            'last_checked_at' => null,
        ]);

        $this->artisan('farmer-payouts:check-status')->assertExitCode(0);

        Queue::assertPushed(CheckFarmerPayoutStatus::class, 3);
        Queue::assertPushedOn('farmer-payouts', CheckFarmerPayoutStatus::class);

        Queue::assertPushed(CheckFarmerPayoutStatus::class, function ($job) use ($dueRapide) {
            return $job->payout->id === $dueRapide->id;
        });
        Queue::assertPushed(CheckFarmerPayoutStatus::class, function ($job) use ($dueLent) {
            return $job->payout->id === $dueLent->id;
        });
        Queue::assertPushed(CheckFarmerPayoutStatus::class, function ($job) use ($jamaisVerifie) {
            return $job->payout->id === $jamaisVerifie->id;
        });

        $this->assertEquals(FarmerPayout::STATE_STALE, $perime->fresh()->state);
        $this->assertEquals(FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT, $pasDuRapide->fresh()->state);
        $this->assertEquals(FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT, $pasDuLent->fresh()->state);
    }
}
