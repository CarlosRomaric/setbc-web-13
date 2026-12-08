<?php

namespace Tests\Feature\Console;

use App\Jobs\SendSmsJob;
use App\Models\Farmer;
use App\Models\FarmerPayout;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * push:reconcile-unknown-payments : les paiements au sort inconnu sont relus
 * chez Push et, sur sa seule parole, confirmés (achat PAYE) ou libérés (relance
 * possible). Deux populations : paiement_failed « en vérification » et
 * farmer_payouts restés SENT.
 */
class ReconcileUnknownPaymentsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
    }

    // ------------------------------------------------------------------ fixtures

    /** @return array{Purchase, PaiementFailed} */
    private function paiementEnVerification(string $reference, int $ageMinutes, array $overrides = []): array
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'phone' => '0505050505']);
        $farmer = Farmer::factory()->create(['phone' => '07'.substr(md5($reference), 0, 8)]);
        $year = Year::factory()->create();

        $purchase = Purchase::forceCreate([
            'reference' => $reference,
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'IMPAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'amount_push' => 10000,
            'cash_amount' => 0,
            'total_weight' => 2,
        ]);

        $ligne = PaiementFailed::forceCreate(array_merge([
            'reference' => $reference,
            'pos_id' => '1143',
            'sender' => '2250752970757',
            'receiver' => $farmer->phone,
            'amount' => 10000,
            'type' => 'ONLINE',
            'reason' => PaiementFailed::MOTIF_VERIFICATION,
            'user_id' => $delegue->id,
            'status' => 'IMPAYE',
            'pending_verification' => true,
            'created_at' => now()->subMinutes($ageMinutes),
            'updated_at' => now()->subMinutes($ageMinutes),
        ], $overrides));

        return [$purchase, $ligne];
    }

    private function versementEnvoye(string $referenceAchat, int $ageMinutes, array $overrides = []): FarmerPayout
    {
        return FarmerPayout::factory()->create(array_merge([
            'state' => FarmerPayout::STATE_SENT,
            'sent_at' => now()->subMinutes($ageMinutes),
            'transaction_reason' => 'Achat '.$referenceAchat,
            'deposit_reference' => null,
            'payout_reference' => null,
        ], $overrides));
    }

    private function signin()
    {
        return Http::response(['access_token' => 'jwt-test', 'expires_in' => 3600], 200);
    }

    private function transaction(string $libelle, string $transactionId, string $reference = 'REF'): array
    {
        return [
            'status' => true,
            'code' => '00',
            'response' => 'SUCCESS',
            'object' => ['transactionId' => $transactionId, 'reference' => $reference, 'status' => $libelle, 'amount' => 10000],
        ];
    }

    private function introuvable(string $reference): array
    {
        return ['status' => false, 'code' => '91150', 'response' => "Transaction ({$reference}) not found", 'object' => null];
    }

    private function fake(array $checkStatus, ?array $transactions = null): void
    {
        $routes = [
            '*/api/users/signin' => $this->signin(),
            '*/api/setbc-transactions/check-status/*' => Http::response($checkStatus, 200),
        ];

        if ($transactions !== null) {
            $routes['*/api/transactions/*'] = Http::response($transactions, 200);
        }

        Http::fake($routes);
    }

    private function aRelu(string $fragment): bool
    {
        return Http::recorded(function (Request $request) use ($fragment) {
            return str_contains($request->url(), $fragment);
        })->isNotEmpty();
    }

    // ------------------------------------------------------------------ paiement_failed

    public function test_un_depot_confirme_par_push_solde_l_achat_et_envoie_le_recu(): void
    {
        [$purchase, $ligne] = $this->paiementEnVerification('P-RECON-001', 5);
        $this->fake($this->transaction('TRANSACTION SUCCESS', 'TR.PUSH-1', 'P-RECON-001'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $frais = $purchase->fresh();
        $this->assertSame('PAYE', $frais->status);
        $this->assertSame('TR.PUSH-1', $frais->reference);
        $this->assertNotNull($frais->date_paiement);
        $this->assertNull(PaiementFailed::find($ligne->id), 'La ligne d\'echec est soldee.');
        Queue::assertPushed(SendSmsJob::class, 1);
    }

    public function test_un_depot_refuse_par_push_libere_la_relance_et_previent(): void
    {
        [$purchase, $ligne] = $this->paiementEnVerification('P-RECON-002', 5);
        $this->fake($this->transaction('TRANSACTION FAILED', 'TR.PUSH-2', 'P-RECON-002'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $frais = $ligne->fresh();
        $this->assertNotNull($frais);
        $this->assertFalse($frais->isPendingVerification(), 'Push a refuse : le delegue peut relancer.');
        $this->assertSame(1, (int) $frais->verification_attempts);
        $this->assertNotNull($frais->verification_checked_at);
        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        Queue::assertPushed(SendSmsJob::class, 1);
    }

    public function test_introuvable_chez_push_trop_recent_reste_en_verification(): void
    {
        [, $ligne] = $this->paiementEnVerification('P-RECON-003', 3);
        $this->fake($this->introuvable('P-RECON-003'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $frais = $ligne->fresh();
        $this->assertTrue($frais->isPendingVerification(), 'La ligne a pu ne pas etre encore ecrite chez Push : on attend.');
        $this->assertSame(1, (int) $frais->verification_attempts);
    }

    public function test_introuvable_chez_push_apres_le_delai_de_grace_vaut_jamais_verse(): void
    {
        [, $ligne] = $this->paiementEnVerification('P-RECON-004', 15);
        $this->fake($this->introuvable('P-RECON-004'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $this->assertFalse($ligne->fresh()->isPendingVerification());
    }

    public function test_push_indecis_la_ligne_reste_en_verification(): void
    {
        [$purchase, $ligne] = $this->paiementEnVerification('P-RECON-005', 20);
        $this->fake($this->transaction('TRANSACTION INIT', 'TR.PUSH-5', 'P-RECON-005'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $this->assertTrue($ligne->fresh()->isPendingVerification());
        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function test_le_backoff_evite_de_relire_trop_souvent(): void
    {
        // Fenêtre rapide : relue il y a 1 min → pas due ; relue il y a 3 min → due.
        [, $pasDue] = $this->paiementEnVerification('P-RECON-006', 10, ['verification_checked_at' => now()->subMinute()]);
        [, $due] = $this->paiementEnVerification('P-RECON-007', 10, ['verification_checked_at' => now()->subMinutes(3)]);
        // Fenêtre lente (> 1 h) : relue il y a 10 min → pas due.
        [, $pasDueLente] = $this->paiementEnVerification('P-RECON-008', 180, ['verification_checked_at' => now()->subMinutes(10)]);

        $this->fake($this->transaction('TRANSACTION INIT', 'TR.X'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $this->assertSame(0, (int) $pasDue->fresh()->verification_attempts);
        $this->assertSame(1, (int) $due->fresh()->verification_attempts);
        $this->assertSame(0, (int) $pasDueLente->fresh()->verification_attempts);
        Http::assertNotSent(function (Request $request) {
            return str_contains($request->url(), 'check-status/P-RECON-006')
                || str_contains($request->url(), 'check-status/P-RECON-008');
        });
    }

    public function test_apres_48_h_la_ligne_est_signalee_et_n_est_plus_relue(): void
    {
        [, $ligne] = $this->paiementEnVerification('P-RECON-009', 50 * 60);
        $this->fake($this->transaction('TRANSACTION SUCCESS', 'TR.X'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $frais = $ligne->fresh();
        $this->assertNotNull($frais->verification_alerted_at);
        $this->assertSame(PaiementFailed::MOTIF_VERIFICATION_MANUELLE, $frais->reason);
        $this->assertTrue($frais->isPendingVerification(), 'Toujours bloquee : un humain doit trancher.');
        $this->assertFalse($this->aRelu('check-status'), 'Au-dela de la fenetre, on ne relit plus.');

        // Second passage : la ligne signalee est ignoree.
        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);
        $this->assertSame(0, (int) $frais->fresh()->verification_attempts);
    }

    public function test_dry_run_relit_sans_rien_ecrire(): void
    {
        [$purchase, $ligne] = $this->paiementEnVerification('P-RECON-010', 5);
        $this->fake($this->transaction('TRANSACTION SUCCESS', 'TR.PUSH-10', 'P-RECON-010'));

        $this->artisan('push:reconcile-unknown-payments', ['--dry-run' => true])->assertExitCode(0);

        $this->assertTrue($this->aRelu('check-status/P-RECON-010'));
        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        $this->assertTrue($ligne->fresh()->isPendingVerification());
        $this->assertSame(0, (int) $ligne->fresh()->verification_attempts);
        Queue::assertNotPushed(SendSmsJob::class);
    }

    // ------------------------------------------------------------------ farmer_payouts SENT

    public function test_un_versement_sent_dont_le_depot_est_passe_rejoint_le_suivi_du_reglement(): void
    {
        [$purchase, $ligne] = $this->paiementEnVerification('P-MM-001', 5);
        $payout = $this->versementEnvoye('P-MM-001', 5);
        $this->fake(
            $this->transaction('TRANSACTION SUCCESS', 'TR.DEP-1', $payout->partner_reference),
            $this->transaction('TRANSACTION PENDING', '2612345678TRS0088', $payout->partner_reference.'_MM')
        );

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $frais = $payout->fresh();
        $this->assertSame(FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT, $frais->state);
        $this->assertSame('TR.DEP-1', $frais->deposit_reference);
        $this->assertSame('2612345678TRS0088', $frais->payout_reference, 'La reference de versement permet a farmer-payouts:check-status de finir le travail.');
        $this->assertTrue($this->aRelu('/api/transactions/'.$payout->partner_reference.'_MM'));

        // L'achat est paye des que le depot est confirme.
        $this->assertSame('PAYE', $purchase->fresh()->status);
        $this->assertNull(PaiementFailed::find($ligne->id));
    }

    public function test_un_versement_sent_dont_la_jambe_mobile_money_n_existe_pas_est_relancable(): void
    {
        $payout = $this->versementEnvoye('P-MM-002', 5);
        $this->fake(
            $this->transaction('TRANSACTION SUCCESS', 'TR.DEP-2', $payout->partner_reference),
            $this->introuvable($payout->partner_reference.'_MM')
        );

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $frais = $payout->fresh();
        $this->assertSame(FarmerPayout::STATE_PAYOUT_FAILED, $frais->state);
        $this->assertTrue((bool) $frais->payout_retryable);
        $this->assertSame('TR.DEP-2', $frais->deposit_reference);
    }

    public function test_un_versement_sent_deja_regle_passe_a_paid(): void
    {
        $payout = $this->versementEnvoye('P-MM-003', 5);
        $this->fake(
            $this->transaction('TRANSACTION SUCCESS', 'TR.DEP-3', $payout->partner_reference),
            $this->transaction('TRANSACTION SUCCESS', '2612345678TRS0089', $payout->partner_reference.'_MM')
        );

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $frais = $payout->fresh();
        $this->assertSame(FarmerPayout::STATE_PAID, $frais->state);
        $this->assertNotNull($frais->settled_at);
    }

    public function test_un_versement_sent_dont_le_depot_a_echoue_libere_la_relance(): void
    {
        [$purchase, $ligne] = $this->paiementEnVerification('P-MM-004', 5);
        $payout = $this->versementEnvoye('P-MM-004', 5);
        $this->fake($this->transaction('TRANSACTION FAILED', 'TR.DEP-4', $payout->partner_reference));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $this->assertSame(FarmerPayout::STATE_DEPOSIT_FAILED, $payout->fresh()->state);
        $this->assertFalse($ligne->fresh()->isPendingVerification(), 'Rien n\'a ete verse : la relance redevient possible.');
        $this->assertSame('IMPAYE', $purchase->fresh()->status);
    }

    public function test_un_envoi_trop_recent_n_est_pas_relu(): void
    {
        $payout = $this->versementEnvoye('P-MM-005', 1);
        $this->fake($this->transaction('TRANSACTION SUCCESS', 'TR.DEP-5'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $this->assertSame(FarmerPayout::STATE_SENT, $payout->fresh()->state);
        $this->assertFalse($this->aRelu('check-status'));
    }

    public function test_un_versement_sent_depuis_plus_de_48_h_devient_stale(): void
    {
        $payout = $this->versementEnvoye('P-MM-006', 50 * 60);
        $this->fake($this->transaction('TRANSACTION SUCCESS', 'TR.DEP-6'));

        $this->artisan('push:reconcile-unknown-payments')->assertExitCode(0);

        $this->assertSame(FarmerPayout::STATE_STALE, $payout->fresh()->state);
        $this->assertFalse($this->aRelu('check-status'));
    }
}
