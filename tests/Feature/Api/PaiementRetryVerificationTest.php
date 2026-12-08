<?php

namespace Tests\Feature\Api;

use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePush;
use Tests\TestCase;

/**
 * ============================================================================
 *  UNE LIGNE « EN VÉRIFICATION » SE RELIT CHEZ PUSH AVANT TOUTE RELANCE
 * ============================================================================
 *
 * Le premier dépôt n'a pas eu de réponse exploitable. À la relance, on demande
 * d'abord à Push ce qu'il en est (GET /api/setbc-transactions/check-status) :
 *   SUCCESS      → l'achat est soldé, AUCUN nouveau dépôt n'est envoyé
 *   FAILED       → la relance reprend son cours normal
 *   introuvable  → idem, rien n'a jamais été versé
 *   indécis      → 409, on ne paie pas deux fois
 *
 * Et si la relance elle-même reste sans réponse, la ligne passe en vérification.
 */
class PaiementRetryVerificationTest extends TestCase
{
    use DatabaseTransactions;

    private const REF = 'P-VERIF-001';

    private FakePush $push;

    protected function setUp(): void
    {
        parent::setUp();

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        // SendSmsJob s'exécuterait sur place (QUEUE_CONNECTION=sync) et enverrait un vrai SMS.
        Queue::fake();
    }

    /** @return array{Purchase, PaiementFailed} */
    private function achatEnVerification(bool $enVerification = true): array
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'phone' => '0505050505']);
        $farmer = Farmer::factory()->create(['phone' => '0700000031', 'identifier' => 'MAT-VERIF-1']);
        $year = Year::factory()->create();

        $purchase = Purchase::forceCreate([
            'reference' => self::REF,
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

        $echec = PaiementFailed::forceCreate([
            'reference' => self::REF,
            'pos_id' => '1143',
            'sender' => '2250752970757',
            'receiver' => $farmer->phone,
            'amount' => 10000,
            'type' => 'ONLINE',
            'reason' => $enVerification ? PaiementFailed::MOTIF_VERIFICATION : 'Solde insuffisant',
            'user_id' => $delegue->id,
            'status' => 'IMPAYE',
            'pending_verification' => $enVerification,
        ]);

        $this->actingAs($delegue, 'api');

        return [$purchase, $echec];
    }

    private function fakePush(array $relecture, int $status = 200): void
    {
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jwt-test', 'expires_in' => 3600], 200),
            '*/api/setbc-transactions/check-status/*' => Http::response($relecture, $status),
        ]);
    }

    private function relecture(string $libelle, string $transactionId = 'TR.PUSH-1'): array
    {
        return [
            'status' => true,
            'code' => '00',
            'response' => 'SUCCESS',
            'object' => ['transactionId' => $transactionId, 'reference' => self::REF, 'status' => $libelle, 'amount' => 10000],
        ];
    }

    public function test_push_dit_success_l_achat_est_solde_sans_nouveau_depot(): void
    {
        [$purchase, $echec] = $this->achatEnVerification();
        $this->fakePush($this->relecture('TRANSACTION SUCCESS', 'TR.PUSH-1'));

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(0, $this->push->transfers, 'Un depot deja passe ne doit JAMAIS etre renvoye.');
        $frais = $purchase->fresh();
        $this->assertSame('PAYE', $frais->status);
        $this->assertSame('TR.PUSH-1', $frais->reference, 'La reference Push remplace la notre, comme a l\'achat.');
        $this->assertNull(PaiementFailed::find($echec->id), 'La ligne d\'echec doit etre soldee.');
    }

    public function test_push_indecis_la_relance_est_refusee_et_la_ligne_reste_en_verification(): void
    {
        [$purchase, $echec] = $this->achatEnVerification();
        $this->fakePush($this->relecture('TRANSACTION INIT'));

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])
            ->assertStatus(409)
            ->assertJson(['success' => false, 'pending_verification' => true]);

        $this->assertCount(0, $this->push->transfers);
        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        $this->assertTrue($echec->fresh()->isPendingVerification());
    }

    public function test_core_injoignable_la_relance_est_refusee(): void
    {
        [, $echec] = $this->achatEnVerification();
        $this->fakePush(['status' => false, 'code' => '91150', 'response' => 'Transaction (P-VERIF-001) not found on main core services']);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(409);

        $this->assertCount(0, $this->push->transfers);
        $this->assertTrue($echec->fresh()->isPendingVerification());
    }

    public function test_push_dit_failed_la_relance_reprend_et_aboutit(): void
    {
        [$purchase, $echec] = $this->achatEnVerification();
        $this->fakePush($this->relecture('TRANSACTION FAILED'));

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(1, $this->push->transfers, 'Push a refuse le premier depot : la relance doit repartir.');
        $this->assertSame(self::REF, $this->push->transfers[0]['reference'], 'La meme reference est rejouee.');
        $this->assertSame('PAYE', $purchase->fresh()->status);
        $this->assertNull(PaiementFailed::find($echec->id));
    }

    public function test_push_ne_connait_pas_la_reference_la_relance_reprend(): void
    {
        [$purchase, $echec] = $this->achatEnVerification();
        $this->fakePush(['status' => false, 'code' => '91150', 'response' => 'Transaction (P-VERIF-001) not found']);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(1, $this->push->transfers);
        $this->assertSame('PAYE', $purchase->fresh()->status);
    }

    public function test_une_relance_sans_reponse_place_la_ligne_en_verification(): void
    {
        [$purchase, $echec] = $this->achatEnVerification(false);
        $this->push->shouldBeUnknown = true;
        Http::fake(); // aucune relecture n'est attendue ici : la ligne n'etait pas en verification

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])
            ->assertStatus(409)
            ->assertJson(['success' => false, 'pending_verification' => true]);

        $this->assertCount(1, $this->push->transfers);
        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        $frais = $echec->fresh();
        $this->assertTrue($frais->isPendingVerification());
        $this->assertSame(PaiementFailed::MOTIF_VERIFICATION, $frais->reason);
        Http::assertNotSent(function (Request $request) {
            return str_contains($request->url(), 'check-status');
        });
    }

    public function test_une_ligne_ordinaire_n_est_pas_relue_avant_la_relance(): void
    {
        [$purchase, $echec] = $this->achatEnVerification(false);
        Http::fake();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        Http::assertNothingSent();
        $this->assertCount(1, $this->push->transfers);
        $this->assertSame('PAYE', $purchase->fresh()->status);
    }
}
