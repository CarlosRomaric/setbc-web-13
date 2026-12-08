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

/** Recette QA de la vérification séparée : rejeux, changements de numéro, transition, courses. */
class MobileMoneyOtpRecetteTest extends TestCase
{
    use DatabaseTransactions;

    private const A = '0700000001';

    private const B = '0700000002';

    private FakeSmsGateway $sms;

    private Farmer $farmer;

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
            'otp.require_mobile_money_code' => true,
        ]);
        $this->farmer = Farmer::factory()->create(['phone' => '0500000000']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function appeler(string $action, string $momo = self::A, ?string $code = null): TestResponse
    {
        Passport::actingAs(User::factory()->create(['type' => 'DELEGUE']));

        return $this->postJson("/api/v1/mobile-money/otp/$action", array_filter([
            'phone' => '0500000000',
            'mobile_money_phone' => $momo,
            'code' => $code,
        ]));
    }

    /** @return string[] [code du producteur, code Mobile Money] */
    private function demander(string $momo = self::A): array
    {
        $this->appeler('send', $momo)->assertOk();
        $code = $this->sms->lastCode();
        $this->appeler('send-mobile-money', $momo)->assertOk();

        return [$code, $this->sms->lastCode()];
    }

    private function confirmer(string $momo = self::A): array
    {
        $codes = $this->demander($momo);
        $this->appeler('verify', $momo, $codes[0])->assertOk();
        $this->appeler('verify-mobile-money', $momo, $codes[1])->assertOk()->assertJsonPath('data.confirmed', true);

        return $codes;
    }

    private function autreQue(string $code): string
    {
        return $code === '12345' ? '54321' : '12345';
    }

    private function actif(): ?string
    {
        return optional($this->farmer->fresh()->activeMobileMoneyNumber)->phone;
    }

    private function avancer(int $secondes): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($secondes));
    }

    public function test_rejeu_au_dernier_essai_429_mais_le_numero_reste_confirme(): void
    {
        [$code, $momo] = $this->demander();
        $this->appeler('verify', self::A, $code)->assertOk();
        for ($i = 0; $i < 2; $i++) {
            $this->appeler('verify-mobile-money', self::A, $this->autreQue($momo))->assertStatus(422);
        }
        $this->appeler('verify-mobile-money', self::A, $momo)->assertOk()->assertJsonPath('data.confirmed', true);

        $this->appeler('verify-mobile-money', self::A, $momo)
            ->assertStatus(429)->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
        $this->assertSame(self::A, $this->actif());
    }

    public function test_code_producteur_bon_au_dernier_essai_l_autre_code_reste_verifiable(): void
    {
        [$code, $momo] = $this->demander();
        for ($i = 0; $i < 3; $i++) {
            $this->appeler('verify', self::A, $code)->assertOk();
        }
        $this->appeler('verify', self::A, $code)->assertStatus(429);

        $this->appeler('verify-mobile-money', self::A, $momo)->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_changer_de_numero_puis_revenir_par_une_nouvelle_demande(): void
    {
        $this->confirmer(self::A);
        $this->avancer(61);
        $this->confirmer(self::B);
        $this->assertSame(self::B, $this->actif());
        $this->avancer(61);
        $this->confirmer(self::A);

        $this->assertSame(self::A, $this->actif());
        $this->assertSame(1, FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)
            ->where('status', FarmerMobileMoneyNumber::STATUS_ACTIVE)->count());
    }

    public function test_les_codes_d_un_numero_ne_valent_pas_pour_un_autre(): void
    {
        [$codeA] = $this->demander(self::A);
        $this->appeler('verify', self::A, $codeA)->assertOk();
        [, $momoB] = $this->demander(self::B);

        $this->appeler('verify-mobile-money', self::B, $momoB)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertNull($this->actif());
    }

    public function test_exigence_activee_en_cours_de_demande(): void
    {
        config(['otp.require_mobile_money_code' => false]);
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        config(['otp.require_mobile_money_code' => true]);

        $this->appeler('verify', self::A, $code)
            ->assertStatus(422)->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_SENT', 'attempts_left' => 3]);
        $this->appeler('send-mobile-money')->assertOk();
        $this->appeler('verify-mobile-money', self::A, $this->sms->lastCode())->assertOk();
        $this->appeler('verify', self::A, $code)->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_exigence_desactivee_en_cours_de_demande(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        config(['otp.require_mobile_money_code' => false]);

        $this->appeler('verify', self::A, $code)->assertOk()->assertJsonPath('data.confirmed', true);

        // Second code déjà parti : il reste exigé.
        $this->avancer(61);
        config(['otp.require_mobile_money_code' => true]);
        [$code] = $this->demander(self::B);
        config(['otp.require_mobile_money_code' => false]);
        $this->appeler('verify', self::B, $code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertSame(self::A, $this->actif());
    }

    /** Avant la migration, un seul compteur : deux essais ratés, rien de vérifié. */
    public function test_une_demande_ouverte_avant_la_migration_peut_aboutir(): void
    {
        [$code, $momo] = $this->demander();
        OtpVerification::where('farmer_id', $this->farmer->id)->update(['attempts' => 2]);

        $this->appeler('verify', self::A, $code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->appeler('verify-mobile-money', self::A, $momo)->assertOk()->assertJsonPath('data.confirmed', true);
    }

    // ---- Anomalies de recette, corrigées ----

    /** Un appel ancien, rejoué, ne doit pas défaire le choix plus récent du producteur. */
    public function test_rejouer_un_ancien_code_mobile_money_ne_remplace_pas_le_nouveau_numero(): void
    {
        [, $momoA] = $this->confirmer(self::A);
        $this->confirmer(self::B);

        $this->appeler('verify-mobile-money', self::A, $momoA);

        $this->assertSame(self::B, $this->actif());
    }

    public function test_rejouer_un_ancien_code_producteur_ne_remplace_pas_le_nouveau_numero(): void
    {
        [$codeA] = $this->confirmer(self::A);
        $this->confirmer(self::B);

        $this->appeler('verify', self::A, $codeA);

        $this->assertSame(self::B, $this->actif());
    }

    /** Numéro désactivé au back-office : rejouer un code ne le remet pas en service. */
    public function test_rejouer_un_code_ne_reactive_pas_un_numero_desactive(): void
    {
        [$code, $momo] = $this->confirmer(self::A);
        FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)
            ->update(['status' => FarmerMobileMoneyNumber::STATUS_INACTIVE]);

        $this->appeler('verify', self::A, $code)->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->appeler('verify-mobile-money', self::A, $momo)
            ->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);

        $this->assertNull($this->actif());
    }

    /** Accord donné pour A, jamais terminé, puis B confirmé : le code de la SIM A seul ne suffit pas. */
    public function test_une_demande_laissee_a_moitie_ne_remplace_pas_un_numero_confirme_ensuite(): void
    {
        [$codeA, $momoA] = $this->demander(self::A);
        $this->appeler('verify', self::A, $codeA)->assertOk();
        $this->confirmer(self::B);

        $this->appeler('verify-mobile-money', self::A, $momoA)
            ->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);

        $this->assertSame(self::B, $this->actif());
    }

    /** Second code vérifié au 3e essai : le renvoyer ne doit pas livrer un code déjà mort. */
    public function test_renvoi_sans_essai_restant_n_envoie_pas_un_code_inutilisable(): void
    {
        [$code, $momo] = $this->demander();
        for ($i = 0; $i < 3; $i++) {
            $this->appeler('verify-mobile-money', self::A, $momo)->assertOk();
        }
        $this->avancer(61);

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertCount(2, $this->sms->sent);

        // La vérification déjà acquise n'est pas perdue.
        $this->appeler('verify', self::A, $code)->assertOk()->assertJsonPath('data.confirmed', true);
    }

    /** L'ancien code est vérifié pendant que le SMS du nouveau part : seul le nouveau compte. */
    public function test_verification_pendant_le_renvoi_est_annulee(): void
    {
        [$code, $momo] = $this->demander();
        $this->avancer(61);

        $pendantLEnvoi = function () use ($momo) {
            $this->appeler('verify-mobile-money', self::A, $momo)->assertOk();
        };
        $this->app->instance(SmsGateway::class, new class($pendantLEnvoi) implements SmsGateway {
            private $pendant;

            public function __construct(callable $pendant)
            {
                $this->pendant = $pendant;
            }

            public function send(string $phone, string $message): void
            {
                ($this->pendant)();
            }
        });
        $this->appeler('send-mobile-money')->assertOk();

        $this->appeler('verify', self::A, $code)->assertOk()->assertJsonPath('data.confirmed', false);
    }
}
