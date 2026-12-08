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

/**
 * Le second code, envoyé au numéro Mobile Money, s'AJOUTE à celui du producteur.
 *
 * La règle à ne jamais casser : le code du numéro Mobile Money ne suffit pas seul.
 * Sinon un délégué saisirait son propre numéro et détournerait le paiement.
 */
class MobileMoneyOtpDoubleCodeTest extends TestCase
{
    use DatabaseTransactions;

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
            'otp.require_mobile_money_code' => true,
        ]);

        $this->farmer = Farmer::factory()->create(['phone' => '0500000000']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function appeler(string $action, array $extra = [], ?Farmer $farmer = null): TestResponse
    {
        Passport::actingAs(User::factory()->create(['type' => 'DELEGUE']));

        return $this->postJson("/api/v1/mobile-money/otp/$action", array_merge([
            'phone' => ($farmer ?? $this->farmer)->phone,
            'mobile_money_phone' => self::MOMO,
        ], $extra));
    }

    /** Envoie les deux codes et les rend : [code du producteur, code Mobile Money]. */
    private function demanderLesDeuxCodes(): array
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('send-mobile-money')->assertOk();

        return [$code, $this->sms->lastCode()];
    }

    /** Un code bien formé, mais différent de celui-ci. */
    private function autreQue(string $code): string
    {
        return $code === '12345' ? '54321' : '12345';
    }

    private function assertNumeroNonEnregistre(): void
    {
        $this->assertSame(0, FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)->count());
    }

    // ------------------------------------------------------------------------
    // ENVOI
    // ------------------------------------------------------------------------

    public function test_le_second_code_part_au_numero_mobile_money_et_reste_secret(): void
    {
        $this->appeler('send')->assertOk();
        $response = $this->appeler('send-mobile-money')
            ->assertOk()
            ->assertJsonStructure(['success', 'message', 'data' => ['expires_at', 'attempts_left']]);

        $this->assertSame(['0500000000', self::MOMO], $this->sms->recipients());
        $this->assertStringNotContainsString($this->sms->lastCode(), $response->getContent());
        $this->assertStringNotContainsString('0500000000', $this->sms->lastMessage());

        $otp = OtpVerification::where('farmer_id', $this->farmer->id)->first();
        $this->assertNotSame($this->sms->lastCode(), $otp->mobile_money_code_hash);
    }

    public function test_sans_code_producteur_en_cours_aucun_sms_ne_part(): void
    {
        $this->appeler('send-mobile-money')
            ->assertStatus(404)
            ->assertJson(['error_code' => 'OTP_NOT_FOUND']);

        $this->appeler('send')->assertOk();
        Carbon::setTestNow(Carbon::now()->addMinutes(16));

        $this->appeler('send-mobile-money')->assertStatus(404);
        $this->assertSame(['0500000000'], $this->sms->recipients());
    }

    public function test_meme_numero_que_le_producteur_un_seul_code_suffit(): void
    {
        $momo = ['mobile_money_phone' => '0500000000'];

        $this->appeler('send', $momo)->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('send-mobile-money', $momo)
            ->assertStatus(409)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_NEEDED']);

        $this->appeler('verify', $momo + ['code' => $code])->assertOk();
        $this->assertCount(1, $this->sms->sent);
    }

    public function test_un_numero_ne_peut_pas_etre_harcele_via_plusieurs_producteurs(): void
    {
        $this->demanderLesDeuxCodes();

        $autre = Farmer::factory()->create(['phone' => '0500000009']);
        $this->appeler('send', [], $autre)->assertOk();

        $this->appeler('send-mobile-money', [], $autre)
            ->assertStatus(429)
            ->assertJson(['error_code' => 'RESEND_THROTTLED'])
            ->assertJsonStructure(['retry_after']);

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money', [], $autre)->assertOk();
    }

    public function test_un_numero_deja_pris_est_refuse_sans_second_sms(): void
    {
        $this->appeler('send')->assertOk();
        FarmerMobileMoneyNumber::create([
            'farmer_id' => Farmer::factory()->create(['phone' => '0500000009'])->id,
            'phone' => self::MOMO,
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
        ]);

        $this->appeler('send-mobile-money')
            ->assertStatus(409)
            ->assertJson(['error_code' => 'MOBILE_MONEY_PHONE_TAKEN']);
        $this->assertCount(1, $this->sms->sent);
    }

    public function test_une_panne_sms_est_annoncee_et_n_enregistre_rien(): void
    {
        $this->appeler('send')->assertOk();
        $this->sms->shouldFail = true;

        $this->appeler('send-mobile-money')
            ->assertStatus(502)
            ->assertJson(['error_code' => 'SMS_SEND_FAILED']);

        $this->assertNull(OtpVerification::where('farmer_id', $this->farmer->id)->first()->mobile_money_code_hash);
    }

    public function test_un_appel_non_authentifie_est_refuse(): void
    {
        $this->postJson('/api/v1/mobile-money/otp/send-mobile-money', [
            'phone' => $this->farmer->phone,
            'mobile_money_phone' => self::MOMO,
        ])->assertUnauthorized();
    }

    // ------------------------------------------------------------------------
    // VÉRIFICATION
    // ------------------------------------------------------------------------

    public function test_les_deux_bons_codes_enregistrent_le_numero(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode])->assertOk();

        $this->assertSame(self::MOMO, $this->farmer->fresh()->activeMobileMoneyNumber->phone);
    }

    /** LE test de sécurité : détenir la SIM Mobile Money ne remplace pas l'accord du producteur. */
    public function test_le_code_mobile_money_seul_ne_suffit_pas(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        $this->appeler('verify', ['code' => $this->autreQue($code), 'mobile_money_code' => $momoCode])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'OTP_INVALID', 'attempts_left' => 2]);

        $this->assertNumeroNonEnregistre();
    }

    public function test_un_mauvais_code_mobile_money_decompte_un_essai_jusqu_au_blocage(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();
        $faux = ['code' => $code, 'mobile_money_code' => $this->autreQue($momoCode)];

        foreach ([2, 1, 0] as $reste) {
            $this->appeler('verify', $faux)
                ->assertStatus(422)
                ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => $reste]);
        }

        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode])
            ->assertStatus(429)
            ->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
        $this->assertNumeroNonEnregistre();
    }

    public function test_renvoyer_le_second_code_ne_redonne_pas_d_essais(): void
    {
        [$code, $ancien] = $this->demanderLesDeuxCodes();
        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $this->autreQue($ancien)]);

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 2);

        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $this->sms->lastCode()])->assertOk();
    }

    public function test_second_code_exige_mais_absent_aucun_essai_consomme(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('verify', ['code' => $code])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_SENT', 'attempts_left' => 3]);

        $this->appeler('send-mobile-money')->assertOk();

        $this->appeler('verify', ['code' => $code])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_REQUIRED', 'attempts_left' => 3]);

        $this->assertNumeroNonEnregistre();
    }

    // ------------------------------------------------------------------------
    // TRANSITION : exigence désactivée
    // ------------------------------------------------------------------------

    public function test_exigence_desactivee_l_ancienne_application_fonctionne_encore(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        $this->appeler('send')->assertOk();
        $this->appeler('verify', ['code' => $this->sms->lastCode()])->assertOk();
    }

    public function test_exigence_desactivee_un_second_code_envoye_reste_exige(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        [$code] = $this->demanderLesDeuxCodes();

        $this->appeler('verify', ['code' => $code])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_REQUIRED']);
        $this->assertNumeroNonEnregistre();
    }

    // ------------------------------------------------------------------------
    // RECETTE QA : cycle de vie des deux codes
    // ------------------------------------------------------------------------

    public function test_renvoyer_le_second_code_ne_prolonge_pas_l_expiration(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        [$code] = $this->demanderLesDeuxCodes();
        $expiration = OtpVerification::where('farmer_id', $this->farmer->id)->first()->expires_at;

        Carbon::setTestNow(Carbon::now()->addMinutes(14));
        $this->appeler('send-mobile-money')
            ->assertOk()
            ->assertJsonPath('data.expires_at', $expiration->toIso8601String());
        $momoCode = $this->sms->lastCode();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->assertNumeroNonEnregistre();
    }

    public function test_renvoyer_le_second_code_annule_le_precedent(): void
    {
        [$code, $ancien] = $this->demanderLesDeuxCodes();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertOk();

        if ($this->sms->lastCode() === $ancien) {
            $this->markTestSkipped('Tirage identique (1 chance sur 90 000).');
        }

        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $ancien])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => 2]);
    }

    public function test_renvoyer_le_code_producteur_annule_les_deux_codes(): void
    {
        [$ancien, $ancienMomo] = $this->demanderLesDeuxCodes();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send')->assertOk();
        $nouveau = $this->sms->lastCode();

        foreach ([$ancien, $nouveau] as $code) {
            $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $ancienMomo])
                ->assertStatus(422)
                ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_SENT', 'attempts_left' => 3]);
        }
        $this->assertNumeroNonEnregistre();

        $this->appeler('send-mobile-money')->assertOk();
        $this->appeler('verify', ['code' => $nouveau, 'mobile_money_code' => $this->sms->lastCode()])->assertOk();
    }

    public function test_une_panne_au_renvoi_laisse_le_second_code_precedent_valable(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->sms->shouldFail = true;
        $this->appeler('send-mobile-money')->assertStatus(502);

        // Un échec ne bloque pas la nouvelle tentative 60 s, mais 10 s (OtpSmsQuota).
        Carbon::setTestNow(Carbon::now()->addSeconds(11));
        $this->appeler('send-mobile-money')->assertStatus(502);

        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode])->assertOk();
    }

    public function test_aucun_second_code_apres_confirmation_ou_essais_epuises(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();
        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode])->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);

        $this->appeler('send')->assertOk();
        OtpVerification::where('farmer_id', $this->farmer->id)->update(['attempts' => 3]);

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertCount(3, $this->sms->sent);
    }

    public function test_les_essais_sont_communs_et_le_troisieme_peut_reussir(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();
        $faux = $this->autreQue($code);
        $fauxMomo = $this->autreQue($momoCode);

        // Les deux faux : un seul essai décompté, et c'est le code producteur qui est signalé.
        $this->appeler('verify', ['code' => $faux, 'mobile_money_code' => $fauxMomo])
            ->assertJson(['error_code' => 'OTP_INVALID', 'attempts_left' => 2]);
        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $fauxMomo])
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => 1]);
        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode])->assertOk();
    }

    public function test_les_codes_ne_sont_pas_interchangeables_ni_valables_pour_un_autre_producteur(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        if ($code === $momoCode) {
            $this->markTestSkipped('Tirage identique (1 chance sur 90 000).');
        }

        $this->appeler('verify', ['code' => $momoCode, 'mobile_money_code' => $code])
            ->assertStatus(422)->assertJson(['error_code' => 'OTP_INVALID']);

        $autre = Farmer::factory()->create(['phone' => '0500000009']);
        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode], $autre)
            ->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertNumeroNonEnregistre();
    }

    public function test_le_delai_de_renvoi_est_respecte_a_la_seconde(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        $this->demanderLesDeuxCodes();

        Carbon::setTestNow(Carbon::now()->addSeconds(59));
        $this->appeler('send-mobile-money')->assertStatus(429)->assertJson(['retry_after' => 1]);

        // 61 s et non 60 : le cache « array » des tests garde une clé jusqu'à la seconde
        // d'expiration INCLUSE (currentTime() > expiresAt), pas le cache « file » (>=).
        Carbon::setTestNow(Carbon::now()->addSeconds(2));
        $this->appeler('send-mobile-money')->assertOk();
    }

    // ------------------------------------------------------------------------
    // RECETTE QA : saisies et exposition
    // ------------------------------------------------------------------------

    /** @dataProvider secondsCodesMalFormes */
    public function test_un_second_code_mal_forme_est_refuse_sans_consommer_d_essai($saisie): void
    {
        [$code] = $this->demanderLesDeuxCodes();

        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $saisie])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'VALIDATION_ERROR']);

        $this->assertSame(0, OtpVerification::where('farmer_id', $this->farmer->id)->first()->attempts);
        $this->assertNumeroNonEnregistre();
    }

    public function secondsCodesMalFormes(): array
    {
        return [
            'trop court' => ['1234'],
            'trop long' => ['123456'],
            'lettres' => ['12a45'],
            'tableau' => [['12345']],
            'booléen' => [true],
        ];
    }

    public function test_un_second_code_vide_vaut_absent(): void
    {
        [$code] = $this->demanderLesDeuxCodes();

        foreach (['', '   ', null] as $vide) {
            $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $vide])
                ->assertStatus(422)
                ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_REQUIRED', 'attempts_left' => 3]);
        }
    }

    public function test_les_numeros_avec_indicatif_et_codes_numeriques_sont_acceptes(): void
    {
        $numeros = ['phone' => '+225 05 00 00 00 00', 'mobile_money_phone' => '00225 07-00-00-00-01'];

        $this->appeler('send', $numeros)->assertOk();
        $code = (int) $this->sms->lastCode();
        $this->appeler('send-mobile-money', $numeros)->assertOk();
        $this->assertSame(self::MOMO, $this->sms->recipients()[1]);

        $this->appeler('verify', $numeros + ['code' => $code, 'mobile_money_code' => (int) $this->sms->lastCode()])
            ->assertOk();
    }

    public function test_envoi_refuse_pour_un_producteur_inconnu_ou_un_numero_mal_forme(): void
    {
        $this->appeler('send-mobile-money', ['phone' => '0599999999'])
            ->assertStatus(404)->assertJson(['error_code' => 'FARMER_NOT_FOUND']);
        $this->appeler('send-mobile-money', ['mobile_money_phone' => '07000'])
            ->assertStatus(422)->assertJson(['error_code' => 'INVALID_PHONE']);
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_le_second_code_n_est_jamais_expose_en_production(): void
    {
        config(['otp.expose_code' => true]);
        $this->appeler('send')->assertOk();
        $this->app['env'] = 'production';

        $reponse = $this->appeler('send-mobile-money')->assertOk();

        $this->assertArrayNotHasKey('otp_code', $reponse->json('data'));
    }

    public function test_numero_pris_entre_envoi_et_verification_rien_n_est_enregistre(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();
        FarmerMobileMoneyNumber::create([
            'farmer_id' => Farmer::factory()->create(['phone' => '0500000009'])->id,
            'phone' => self::MOMO,
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
        ]);

        $this->appeler('verify', ['code' => $code, 'mobile_money_code' => $momoCode])
            ->assertStatus(409)->assertJson(['error_code' => 'MOBILE_MONEY_PHONE_TAKEN']);
        $this->assertNumeroNonEnregistre();
    }

    /** Comportement actuel : refusé, mais sans perdre d'essai. L'application doit omettre le champ. */
    public function test_meme_numero_un_second_code_joint_est_refuse_sans_consommer_d_essai(): void
    {
        $momo = ['mobile_money_phone' => '0500000000'];
        $this->appeler('send', $momo)->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('verify', $momo + ['code' => $code, 'mobile_money_code' => $code])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_SENT', 'attempts_left' => 3]);
        $this->appeler('verify', $momo + ['code' => $code])->assertOk();
    }
}
