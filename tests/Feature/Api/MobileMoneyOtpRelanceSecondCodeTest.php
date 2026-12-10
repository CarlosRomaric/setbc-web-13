<?php

namespace Tests\Feature\Api;

use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\MobileMoney\OtpNotPendingException;
use App\Services\MobileMoney\OtpService;
use App\Services\MobileMoney\OtpThrottledException;
use App\Services\Sms\SmsGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\Support\FakeSmsGateway;
use Tests\TestCase;

/**
 * Recette QA du correctif « relancer seul le second code » (commit a2ab4340).
 *
 * Règle : producteur validé + essais du second code épuisés -> send-mobile-money
 * renvoie un code Mobile Money neuf avec tous ses essais, sans SMS au producteur.
 * Restent inchangés : expiration commune, délai de 60 s, plafonds SMS, retour à
 * send si le producteur n'a pas validé, nouvel accord pour un numéro corrigé.
 */
class MobileMoneyOtpRelanceSecondCodeTest extends TestCase
{
    use DatabaseTransactions;

    private const PRODUCTEUR = '0500000000';

    private const MOMO = '0700000001';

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
            'otp.max_sms_per_number_per_day' => 50,
            'otp.max_sms_per_delegate_per_hour' => 60,
            'otp.require_mobile_money_code' => true,
        ]);

        Carbon::setTestNow(Carbon::now()->startOfSecond());

        $this->farmer = Farmer::factory()->create(['phone' => self::PRODUCTEUR]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function appeler(string $action, array $extra = []): TestResponse
    {
        Passport::actingAs(User::factory()->create(['type' => 'DELEGUE']));

        return $this->postJson("/api/v1/mobile-money/otp/$action", array_merge([
            'phone' => self::PRODUCTEUR,
            'mobile_money_phone' => self::MOMO,
        ], $extra));
    }

    private function autreQue(string $code): string
    {
        return $code === '12345' ? '54321' : '12345';
    }

    private function otp(): OtpVerification
    {
        return OtpVerification::where('farmer_id', $this->farmer->id)->orderByDesc('created_at')->firstOrFail();
    }

    private function avancer(int $secondes): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($secondes));
    }

    /** Envoie les deux codes, valide le producteur : retourne [code producteur, code Mobile Money]. */
    private function accordProducteurPuisSecondCode(): array
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $this->appeler('verify', ['code' => $code])->assertOk()->assertJsonPath('data.confirmed', false);

        $this->appeler('send-mobile-money')->assertOk();

        return [$code, $this->sms->lastCode()];
    }

    private function epuiserLeSecondCode(string $momoCode): void
    {
        foreach ([2, 1, 0] as $reste) {
            $this->appeler('verify-mobile-money', ['code' => $this->autreQue($momoCode)])
                ->assertStatus(422)
                ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => $reste]);
        }
        $this->appeler('verify-mobile-money', ['code' => $momoCode])
            ->assertStatus(429)
            ->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
    }

    private function assertNumeroNonEnregistre(): void
    {
        $this->assertSame(0, FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)->count());
    }

    // ------------------------------------------------------------------------
    // RELANCES MULTIPLES
    // ------------------------------------------------------------------------

    public function test_deux_relances_successives_chacune_redonne_trois_essais(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();

        foreach ([1, 2] as $relance) {
            $this->epuiserLeSecondCode($momo);
            $this->avancer(61);
            $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);
            $momo = $this->sms->lastCode();
            $this->assertSame(0, $this->otp()->mobile_money_attempts, "relance $relance");
        }

        $this->appeler('verify-mobile-money', ['code' => $momo])->assertOk()->assertJsonPath('data.confirmed', true);
        // 1 SMS producteur + 3 SMS Mobile Money, une seule demande.
        $this->assertSame([self::PRODUCTEUR, self::MOMO, self::MOMO, self::MOMO], $this->sms->recipients());
        $this->assertSame(1, OtpVerification::where('farmer_id', $this->farmer->id)->count());
        $this->assertSame(self::MOMO, $this->farmer->fresh()->activeMobileMoneyNumber->phone);
    }

    public function test_producteur_valide_au_troisieme_essai_la_relance_fonctionne_quand_meme(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $this->appeler('verify', ['code' => $this->autreQue($code)])->assertStatus(422);
        $this->appeler('verify', ['code' => $this->autreQue($code)])->assertStatus(422);
        $this->appeler('verify', ['code' => $code])->assertOk();
        $this->appeler('send-mobile-money')->assertOk();

        $this->epuiserLeSecondCode($this->sms->lastCode());
        $this->avancer(61);

        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);
        $this->assertSame(3, $this->otp()->attempts, 'les essais du producteur ne sont pas remis à zéro');
        $this->appeler('verify-mobile-money', ['code' => $this->sms->lastCode()])
            ->assertOk()->assertJsonPath('data.confirmed', true);
    }

    // ------------------------------------------------------------------------
    // CODES ANCIENS NON REJOUABLES
    // ------------------------------------------------------------------------

    public function test_apres_relance_l_ancien_second_code_et_le_code_producteur_sont_refuses(): void
    {
        [$code, $ancien] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($ancien);
        $this->avancer(61);
        $this->appeler('send-mobile-money')->assertOk();
        $nouveau = $this->sms->lastCode();

        if (in_array($nouveau, [$ancien, $code], true)) {
            $this->markTestSkipped('Tirage identique (1 chance sur 45 000).');
        }

        $this->appeler('verify-mobile-money', ['code' => $ancien])
            ->assertStatus(422)->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => 2]);
        $this->appeler('verify-mobile-money', ['code' => $code])
            ->assertStatus(422)->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => 1]);
        $this->assertNumeroNonEnregistre();

        $this->appeler('verify-mobile-money', ['code' => $nouveau])->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_apres_confirmation_aucune_relance_n_est_possible(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);
        $this->appeler('send-mobile-money')->assertOk();
        $this->appeler('verify-mobile-money', ['code' => $this->sms->lastCode()])->assertOk();

        $this->avancer(61);
        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertCount(3, $this->sms->sent);
    }

    // ------------------------------------------------------------------------
    // GARDE-FOUS INCHANGÉS : DÉLAI, EXPIRATION, PLAFONDS, PANNE
    // ------------------------------------------------------------------------

    public function test_relance_avant_60_secondes_refusee_et_essais_non_rendus(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);

        $this->appeler('send-mobile-money')
            ->assertStatus(429)
            ->assertJson(['error_code' => 'RESEND_THROTTLED'])
            ->assertJsonStructure(['retry_after']);

        $this->assertSame(3, $this->otp()->mobile_money_attempts);
        $this->appeler('verify-mobile-money', ['code' => $momo])->assertStatus(429);
        $this->assertCount(2, $this->sms->sent);
    }

    public function test_relance_tardive_ne_prolonge_pas_l_expiration(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $expiration = $this->otp()->expires_at;
        $this->epuiserLeSecondCode($momo);

        Carbon::setTestNow($expiration->copy()->subSeconds(30));
        $this->appeler('send-mobile-money')
            ->assertOk()
            ->assertJsonPath('data.expires_at', $expiration->toIso8601String());
        $nouveau = $this->sms->lastCode();

        Carbon::setTestNow($expiration->copy()->addSecond());
        $this->appeler('verify-mobile-money', ['code' => $nouveau])
            ->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->assertNumeroNonEnregistre();
    }

    public function test_panne_sms_a_la_relance_les_essais_restent_epuises(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);

        $this->sms->shouldFail = true;
        $this->appeler('send-mobile-money')->assertStatus(502)->assertJson(['error_code' => 'SMS_SEND_FAILED']);

        $otp = $this->otp();
        $this->assertSame(3, $otp->mobile_money_attempts);
        $this->assertTrue(\Hash::check($momo, $otp->mobile_money_code_hash), 'le code précédent reste en base');

        // La passerelle revient : la relance passe au bout de 10 s.
        $this->sms->shouldFail = false;
        $this->avancer(11);
        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);
    }

    public function test_plafond_sms_du_numero_atteint_la_relance_est_refusee_sans_rendre_d_essais(): void
    {
        config(['otp.max_sms_per_number_per_day' => 1]);
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);

        $this->appeler('send-mobile-money')->assertStatus(429);

        $this->assertSame(3, $this->otp()->mobile_money_attempts);
        $this->assertCount(2, $this->sms->sent);
    }

    // ------------------------------------------------------------------------
    // CONFIGURATION require_mobile_money_code
    // ------------------------------------------------------------------------

    public function test_exigence_desactivee_la_relance_fonctionne_et_le_second_code_reste_exige(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();
        $momo = $this->sms->lastCode();
        $this->appeler('verify', ['code' => $code])->assertOk()->assertJsonPath('data.confirmed', false);

        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);
        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);

        // Rejouer le code producteur ne contourne pas le second code relancé.
        $this->appeler('verify', ['code' => $code])->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertNumeroNonEnregistre();

        $this->appeler('verify-mobile-money', ['code' => $this->sms->lastCode()])
            ->assertOk()->assertJsonPath('data.confirmed', true);
    }

    // ------------------------------------------------------------------------
    // NON-RÉGRESSION : CE QUI DOIT RESTER REFUSÉ
    // ------------------------------------------------------------------------

    public function test_second_code_epuise_sans_accord_du_producteur_retour_obligatoire_a_send(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();
        $this->epuiserLeSecondCode($this->sms->lastCode());
        $this->avancer(61);

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertSame(3, $this->otp()->mobile_money_attempts);
        $this->appeler('verify', ['code' => $code])->assertStatus(429)->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
        $this->assertCount(2, $this->sms->sent);
    }

    /** Second code validé au dernier essai, producteur pas encore : un renvoi serait invérifiable. */
    public function test_second_code_valide_au_dernier_essai_sans_accord_le_renvoi_reste_refuse(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();
        $momo = $this->sms->lastCode();
        $this->appeler('verify-mobile-money', ['code' => $this->autreQue($momo)])->assertStatus(422);
        $this->appeler('verify-mobile-money', ['code' => $this->autreQue($momo)])->assertStatus(422);
        $this->appeler('verify-mobile-money', ['code' => $momo])->assertOk()->assertJsonPath('data.confirmed', false);
        $this->avancer(61);

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertSame(3, $this->otp()->mobile_money_attempts);

        // La demande reste finalisable par le code du producteur.
        $this->appeler('verify', ['code' => $code])->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_essais_du_producteur_epuises_aucune_relance_du_second_code(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();
        for ($i = 0; $i < 3; $i++) {
            $this->appeler('verify', ['code' => $this->autreQue($code)])->assertStatus(422);
        }
        OtpVerification::whereKey($this->otp()->id)->update(['mobile_money_attempts' => 3]);
        $this->avancer(61);

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertCount(2, $this->sms->sent);
    }

    /** Numéro corrigé puis retour au numéro d'origine : l'accord donné pour celui-ci reste valable. */
    public function test_retour_au_numero_d_origine_apres_correction_l_accord_reste_lie_au_numero(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);

        // Le délégué ouvre une demande pour un autre numéro (SMS au producteur citant B)...
        $this->appeler('send', ['mobile_money_phone' => '0700000002'])->assertOk();
        $codeB = $this->sms->lastCode();

        // ...puis revient au numéro d'origine : l'accord donné pour CE numéro vaut encore.
        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);
        $this->appeler('verify-mobile-money', ['code' => $this->sms->lastCode()])
            ->assertOk()->assertJsonPath('data.confirmed', true);
        $this->assertSame(self::MOMO, $this->farmer->fresh()->activeMobileMoneyNumber->phone);

        // La confirmation de A périme la demande B (expires_at = maintenant) : une
        // seconde plus tard, son code ne vaut plus rien.
        $this->avancer(1);
        $this->appeler('verify', ['code' => $codeB, 'mobile_money_phone' => '0700000002'])
            ->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
    }

    // ------------------------------------------------------------------------
    // CONCURRENCE (état modifié pendant l'envoi du SMS de relance)
    // ------------------------------------------------------------------------

    private function passerelleQuiExecutePendantLEnvoi(callable $pendant): void
    {
        $sms = new class($pendant) extends FakeSmsGateway {
            private $pendant;

            public function __construct(callable $pendant)
            {
                $this->pendant = $pendant;
            }

            public function send(string $phone, string $message): void
            {
                parent::send($phone, $message);
                if ($this->pendant !== null) {
                    $pendant = $this->pendant;
                    $this->pendant = null;
                    $pendant();
                }
            }
        };
        $sms->sent = $this->sms->sent;
        $this->sms = $sms;
        $this->app->instance(SmsGateway::class, $sms);
        $this->app->forgetInstance(OtpService::class);
    }

    public function test_concurrence_nouvelle_demande_producteur_pendant_la_relance(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);
        $id = $this->otp()->id;

        // Pendant le SMS de relance, la demande est périmée (nouvel envoi au producteur).
        $this->passerelleQuiExecutePendantLEnvoi(function () use ($id) {
            OtpVerification::whereKey($id)->update(['expires_at' => Carbon::now()]);
        });

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertSame(3, OtpVerification::find($id)->mobile_money_attempts, 'aucun essai rendu sur une demande périmée');
    }

    public function test_concurrence_accord_producteur_retire_pendant_la_relance(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);
        $id = $this->otp()->id;

        $this->passerelleQuiExecutePendantLEnvoi(function () use ($id) {
            OtpVerification::whereKey($id)->update(['farmer_code_verified_at' => null]);
        });

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertSame(3, OtpVerification::find($id)->mobile_money_attempts);
    }

    public function test_concurrence_deux_relances_simultanees_un_seul_sms_part(): void
    {
        [, $momo] = $this->accordProducteurPuisSecondCode();
        $this->epuiserLeSecondCode($momo);
        $this->avancer(61);
        $delegue = User::factory()->create(['type' => 'DELEGUE']);
        $farmer = $this->farmer;
        $secondAppel = null;

        $this->passerelleQuiExecutePendantLEnvoi(function () use ($farmer, $delegue, &$secondAppel) {
            try {
                app(OtpService::class)->sendToMobileMoney($farmer, self::MOMO, $delegue);
                $secondAppel = 'envoyé';
            } catch (OtpThrottledException $e) {
                $secondAppel = 'throttled';
            } catch (OtpNotPendingException $e) {
                $secondAppel = 'not_pending';
            }
        });

        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);

        $this->assertSame('throttled', $secondAppel);
        $this->assertSame([self::PRODUCTEUR, self::MOMO, self::MOMO], $this->sms->recipients());
        $this->appeler('verify-mobile-money', ['code' => $this->sms->lastCode()])
            ->assertOk()->assertJsonPath('data.confirmed', true);
    }
}
