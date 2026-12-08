<?php

namespace Tests\Feature\Api;

use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\Support\FakeSmsGateway;
use Tests\TestCase;

/** Plafonds de SMS, rejeu d'un ancien code et essais simultanés. */
class MobileMoneyOtpProtectionsTest extends TestCase
{
    use DatabaseTransactions;

    private const A = '0700000001';

    private const B = '0700000002';

    private const C = '0700000003';

    private FakeSmsGateway $sms;

    private Farmer $farmer;

    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsGateway();
        $this->app->instance(SmsGateway::class, $this->sms);

        config([
            'otp.length' => 5,
            'otp.ttl_minutes' => 15,
            'otp.max_attempts' => 3,
            'otp.resend_delay_seconds' => 60,
            'otp.max_sms_per_number_per_day' => 10,
            'otp.max_sms_per_delegate_per_hour' => 60,
        ]);

        $this->farmer = Farmer::factory()->create(['phone' => '0500000000']);
        $this->delegue = User::factory()->create(['type' => 'DELEGUE']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function envoyer(string $momo, ?User $delegue = null): TestResponse
    {
        Passport::actingAs($delegue ?? $this->delegue);

        return $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $this->farmer->phone,
            'mobile_money_phone' => $momo,
        ]);
    }

    private function demander(string $momo): string
    {
        $this->envoyer($momo)->assertOk();

        return $this->sms->lastCode();
    }

    private function verifier(string $momo, string $code): TestResponse
    {
        Passport::actingAs($this->delegue);

        return $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $this->farmer->phone,
            'mobile_money_phone' => $momo,
            'code' => $code,
        ]);
    }

    private function actif(): ?string
    {
        return optional($this->farmer->fresh()->activeMobileMoneyNumber)->phone;
    }

    private function avancer(int $secondes): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($secondes));
    }

    // ---- Plafonds de SMS ----

    public function test_un_producteur_est_plafonne_meme_en_variant_numero_et_delegue(): void
    {
        config(['otp.max_sms_per_number_per_day' => 2]);

        $this->envoyer(self::A)->assertOk();
        $this->envoyer(self::B)->assertOk();

        $response = $this->envoyer(self::C, User::factory()->create(['type' => 'DELEGUE']))
            ->assertStatus(429)
            ->assertJson([
                'error_code' => 'RESEND_THROTTLED',
                'message' => 'Ce numéro a reçu trop de codes en 24 heures. Réessayez plus tard.',
            ]);
        $this->assertGreaterThan(3600, $response->json('retry_after'));
        $this->assertCount(2, $this->sms->sent);

        $this->avancer(86401);
        $this->envoyer(self::C)->assertOk();
    }

    public function test_un_delegue_est_plafonne_par_heure_sans_bloquer_les_autres(): void
    {
        config(['otp.max_sms_per_delegate_per_hour' => 2]);

        $this->envoyer(self::A)->assertOk();
        $this->envoyer(self::B)->assertOk();
        $this->envoyer(self::C)
            ->assertStatus(429)
            ->assertJson([
                'error_code' => 'RESEND_THROTTLED',
                'message' => 'Vous avez envoyé trop de codes. Réessayez plus tard.',
            ])
            ->assertJsonStructure(['retry_after']);

        $this->envoyer(self::C, User::factory()->create(['type' => 'DELEGUE']))->assertOk();

        $this->avancer(3601);
        $this->envoyer(self::A)->assertOk();
    }

    public function test_une_panne_sms_n_use_pas_le_plafond_du_producteur(): void
    {
        config(['otp.max_sms_per_number_per_day' => 1]);

        $this->sms->shouldFail = true;
        $this->envoyer(self::A)->assertStatus(502);
        $this->envoyer(self::A)->assertStatus(502);

        $this->sms->shouldFail = false;
        $this->envoyer(self::A)->assertOk();
    }

    // ---- Le dernier numéro confirmé prime ----

    /** LE test du détournement : A remplacé par B ne revient pas avec son ancien code. */
    public function test_rejouer_un_ancien_code_ne_remplace_pas_le_nouveau_numero(): void
    {
        $codeA = $this->demander(self::A);
        $this->verifier(self::A, $codeA)->assertOk();
        $codeB = $this->demander(self::B);
        $this->verifier(self::B, $codeB)->assertOk();

        $this->verifier(self::A, $codeA)->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->assertSame(self::B, $this->actif());
    }

    public function test_un_code_dicte_mais_saisi_apres_la_confirmation_d_un_autre_numero_est_perime(): void
    {
        $codeA = $this->demander(self::A);
        $codeB = $this->demander(self::B);
        $this->verifier(self::B, $codeB)->assertOk();

        $this->verifier(self::A, $codeA)->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->assertSame(self::B, $this->actif());
    }

    public function test_rejouer_un_code_ne_reactive_pas_un_numero_desactive(): void
    {
        $code = $this->demander(self::A);
        $this->verifier(self::A, $code)->assertOk();
        FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)
            ->update(['status' => FarmerMobileMoneyNumber::STATUS_INACTIVE]);

        $this->verifier(self::A, $code)->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->assertNull($this->actif());
    }

    /** Réponse perdue : le même appel redonne 200, sans doublon. */
    public function test_rejouer_le_code_du_numero_actif_redonne_un_succes(): void
    {
        $code = $this->demander(self::A);
        $this->verifier(self::A, $code)->assertOk();
        $this->verifier(self::A, $code)->assertOk()->assertJsonPath('data.mobile_money_phone', self::A);

        $this->assertSame(1, FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)->count());
    }

    public function test_revenir_a_un_ancien_numero_reste_possible_avec_un_nouveau_code(): void
    {
        foreach ([self::A, self::B, self::A] as $momo) {
            $this->verifier($momo, $this->demander($momo))->assertOk();
            $this->assertSame($momo, $this->actif());
            $this->avancer(61);
        }
    }

    // ---- Essais simultanés ----

    /**
     * La course, rejouée sans threads : d'autres requêtes épuisent les essais entre
     * la lecture de la demande et le décompte. Le bon code doit être refusé.
     */
    public function test_des_verifications_simultanees_ne_depassent_pas_le_maximum(): void
    {
        $code = $this->demander(self::A);

        $fait = false;
        OtpVerification::retrieved(function (OtpVerification $otp) use (&$fait) {
            if (! $fait) {
                $fait = true;
                OtpVerification::query()->whereKey($otp->getKey())->update(['attempts' => 3]);
            }
        });

        $this->verifier(self::A, $code)->assertStatus(429)->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
        $this->assertTrue($fait);
        $this->assertNull($this->actif());
        $this->assertSame(3, OtpVerification::where('farmer_id', $this->farmer->id)->value('attempts'));
    }
}
