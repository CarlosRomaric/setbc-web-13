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

    private function verifier(string $code): TestResponse
    {
        return $this->appeler('verify', ['code' => $code]);
    }

    private function verifierMomo(string $code): TestResponse
    {
        return $this->appeler('verify-mobile-money', ['code' => $code]);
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
        foreach (['send-mobile-money', 'verify-mobile-money'] as $action) {
            $this->postJson("/api/v1/mobile-money/otp/$action", [
                'phone' => $this->farmer->phone,
                'mobile_money_phone' => self::MOMO,
                'code' => '12345',
            ])->assertUnauthorized();
        }
    }

    // ------------------------------------------------------------------------
    // VÉRIFICATION
    // ------------------------------------------------------------------------

    public function test_les_deux_bons_codes_enregistrent_le_numero(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertNumeroNonEnregistre();
        $this->assertNull(OtpVerification::where('farmer_id', $this->farmer->id)->first()->verified_at);

        $this->verifierMomo($momoCode)
            ->assertOk()
            ->assertJsonPath('data.confirmed', true)
            ->assertJsonPath('data.mobile_money_phone', self::MOMO);
        $this->assertSame(self::MOMO, $this->farmer->fresh()->activeMobileMoneyNumber->phone);
        $this->assertNotNull(OtpVerification::where('farmer_id', $this->farmer->id)->first()->verified_at);
    }

    public function test_l_ordre_des_deux_verifications_est_libre(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', true);

        $this->assertSame(self::MOMO, $this->farmer->fresh()->activeMobileMoneyNumber->phone);
    }

    /** Réponse perdue : rejouer le même appel redonne la même réponse, sans doublon. */
    public function test_rejouer_une_verification_est_sans_effet(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', true);
        $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', true);

        $this->assertSame(1, FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)->count());
    }

    /** LE test de sécurité : détenir la SIM Mobile Money ne remplace pas l'accord du producteur. */
    public function test_le_code_mobile_money_seul_ne_suffit_pas(): void
    {
        foreach ([true, false] as $exige) {
            config(['otp.require_mobile_money_code' => $exige]);
            Carbon::setTestNow(Carbon::now()->addSeconds(61));
            [$code, $momoCode] = $this->demanderLesDeuxCodes();

            $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', false);
            $this->verifier($this->autreQue($code))
                ->assertStatus(422)
                ->assertJson(['error_code' => 'OTP_INVALID', 'attempts_left' => 2]);

            $this->assertNumeroNonEnregistre();
        }
    }

    public function test_un_mauvais_code_mobile_money_decompte_un_essai_jusqu_au_blocage(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        foreach ([2, 1, 0] as $reste) {
            $this->verifierMomo($this->autreQue($momoCode))
                ->assertStatus(422)
                ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => $reste]);
        }

        // La demande ne peut plus aboutir : les deux vérifications le disent.
        $this->verifierMomo($momoCode)->assertStatus(429)->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
        $this->verifier($code)->assertStatus(429)->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
        $this->assertNumeroNonEnregistre();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
    }

    public function test_essais_du_producteur_epuises_le_code_mobile_money_est_refuse(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        for ($i = 0; $i < 3; $i++) {
            $this->verifier($this->autreQue($code))->assertStatus(422);
        }

        $this->verifierMomo($momoCode)->assertStatus(429)->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);
    }

    public function test_renvoyer_le_second_code_ne_redonne_pas_d_essais(): void
    {
        [$code, $ancien] = $this->demanderLesDeuxCodes();
        $this->verifier($code)->assertOk();
        $this->verifierMomo($this->autreQue($ancien))->assertStatus(422);

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 2);

        // Le code du producteur reste acquis : seul le second est à ressaisir.
        $this->verifierMomo($this->sms->lastCode())->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_renvoyer_le_second_code_annule_sa_verification(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();
        $this->verifierMomo($momoCode)->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertOk();

        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertNumeroNonEnregistre();
    }

    /** Le parcours normal : le second SMS ne part qu'après l'accord du producteur. */
    public function test_parcours_sequentiel_le_second_code_part_apres_la_verification_du_premier(): void
    {
        $this->appeler('send')->assertOk();
        $this->verifier($this->sms->lastCode())
            ->assertOk()
            ->assertJsonPath('message', 'Code du producteur correct. Saisissez maintenant le code reçu sur le numéro Mobile Money.')
            ->assertJsonPath('data.confirmed', false);
        $this->assertNumeroNonEnregistre();
        $this->assertSame(['0500000000'], $this->sms->recipients());

        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);
        $this->assertNumeroNonEnregistre();

        $this->verifierMomo($this->sms->lastCode())->assertOk()->assertJsonPath('data.confirmed', true);
        $this->assertSame(self::MOMO, $this->farmer->fresh()->activeMobileMoneyNumber->phone);
    }

    public function test_parcours_sequentiel_code_producteur_bon_au_troisieme_essai(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();

        foreach ([2, 1] as $reste) {
            $this->verifier($this->autreQue($code))
                ->assertStatus(422)
                ->assertJson(['error_code' => 'OTP_INVALID', 'attempts_left' => $reste]);
        }
        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);

        $this->appeler('send-mobile-money')->assertOk();
        $this->verifierMomo($this->sms->lastCode())->assertOk()->assertJsonPath('data.confirmed', true);
    }

    /** Rejouer le code du producteur, seul, ne doit jamais enregistrer le numéro. */
    public function test_parcours_sequentiel_code_producteur_seul_ne_suffit_pas(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();

        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);

        $this->assertNumeroNonEnregistre();
    }

    /** Les 15 minutes partent du premier SMS et couvrent les deux codes. */
    public function test_parcours_sequentiel_la_verification_ne_prolonge_pas_l_expiration(): void
    {
        $this->appeler('send')->assertOk();
        $this->verifier($this->sms->lastCode())->assertOk();

        Carbon::setTestNow(Carbon::now()->addMinutes(16));

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertNumeroNonEnregistre();
    }

    public function test_second_code_jamais_envoye_aucun_essai_consomme(): void
    {
        $this->appeler('send')->assertOk();

        $this->verifierMomo($this->sms->lastCode())
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_SENT', 'attempts_left' => 3]);

        $this->assertNumeroNonEnregistre();
    }

    public function test_sans_demande_en_cours_la_verification_est_refusee(): void
    {
        $this->verifierMomo('12345')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
    }

    // ------------------------------------------------------------------------
    // TRANSITION : exigence désactivée
    // ------------------------------------------------------------------------

    public function test_exigence_desactivee_l_ancienne_application_fonctionne_encore(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        $this->appeler('send')->assertOk();
        $this->appeler('verify', ['code' => $this->sms->lastCode()])->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_exigence_desactivee_un_second_code_envoye_reste_exige(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertNumeroNonEnregistre();
        $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', true);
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
        $this->verifier($code)->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->verifierMomo($momoCode)->assertStatus(422)->assertJson(['error_code' => 'OTP_EXPIRED']);
        $this->assertNumeroNonEnregistre();
    }

    public function test_renvoyer_le_second_code_annule_le_precedent(): void
    {
        [, $ancien] = $this->demanderLesDeuxCodes();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertOk();

        if ($this->sms->lastCode() === $ancien) {
            $this->markTestSkipped('Tirage identique (1 chance sur 90 000).');
        }

        $this->verifierMomo($ancien)
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => 2]);
    }

    public function test_renvoyer_le_code_producteur_annule_les_deux_codes(): void
    {
        [$ancien, $ancienMomo] = $this->demanderLesDeuxCodes();
        $this->verifier($ancien)->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send')->assertOk();
        $nouveau = $this->sms->lastCode();

        $this->verifierMomo($ancienMomo)
            ->assertStatus(422)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_SENT', 'attempts_left' => 3]);

        // L'accord donné sur l'ancienne demande ne vaut pas pour la nouvelle.
        $this->appeler('send-mobile-money')->assertOk();
        $this->verifierMomo($this->sms->lastCode())->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertNumeroNonEnregistre();

        $this->verifier($nouveau)->assertOk()->assertJsonPath('data.confirmed', true);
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

        $this->verifier($code)->assertOk();
        $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_aucun_second_code_apres_confirmation_ou_essais_epuises(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();
        $this->verifier($code)->assertOk();
        $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', true);

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);

        $this->appeler('send')->assertOk();
        OtpVerification::where('farmer_id', $this->farmer->id)->update(['attempts' => 3]);

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertCount(3, $this->sms->sent);
    }

    /** Le bug corrigé : un second code raté ne redemande pas l'accord du producteur. */
    public function test_second_code_epuise_apres_accord_du_producteur_seul_le_second_est_relance(): void
    {
        [$code, $ancien] = $this->demanderLesDeuxCodes();
        $this->verifier($code)->assertOk()->assertJsonPath('data.confirmed', false);

        for ($i = 0; $i < 3; $i++) {
            $this->verifierMomo($this->autreQue($ancien))->assertStatus(422);
        }
        $this->verifierMomo($ancien)->assertStatus(429)->assertJson(['error_code' => 'OTP_MAX_ATTEMPTS']);

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);

        // Aucun nouveau SMS au producteur : seul le numéro Mobile Money a reçu un code.
        $this->assertSame(['0500000000', self::MOMO, self::MOMO], $this->sms->recipients());
        $this->assertSame(1, OtpVerification::where('farmer_id', $this->farmer->id)->count());

        $nouveau = $this->sms->lastCode();
        if ($nouveau !== $ancien) {
            $this->verifierMomo($ancien)->assertStatus(422)->assertJson(['attempts_left' => 2]);
        }

        $this->verifierMomo($nouveau)
            ->assertOk()
            ->assertJsonPath('data.confirmed', true);
        $this->assertSame(self::MOMO, $this->farmer->fresh()->activeMobileMoneyNumber->phone);
    }

    public function test_second_code_relance_reste_borne_par_l_expiration_de_la_demande(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();
        $this->verifier($code)->assertOk();
        OtpVerification::where('farmer_id', $this->farmer->id)->update(['mobile_money_attempts' => 3]);

        Carbon::setTestNow(Carbon::now()->addMinutes(16));

        $this->appeler('send-mobile-money')->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->assertCount(2, $this->sms->sent);
    }

    /** L'accord du producteur vaut pour UN numéro : un numéro corrigé repart de zéro. */
    public function test_numero_mobile_money_corrige_exige_un_nouvel_accord_du_producteur(): void
    {
        [$code] = $this->demanderLesDeuxCodes();
        $this->verifier($code)->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->appeler('send-mobile-money', ['mobile_money_phone' => '0700000002'])
            ->assertStatus(404)
            ->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->appeler('verify-mobile-money', ['mobile_money_phone' => '0700000002', 'code' => $code])
            ->assertStatus(404);

        $this->assertCount(2, $this->sms->sent);
        $this->assertNumeroNonEnregistre();
    }

    public function test_chaque_code_a_ses_essais_et_le_troisieme_peut_reussir(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        foreach ([2, 1] as $reste) {
            $this->verifier($this->autreQue($code))
                ->assertJson(['error_code' => 'OTP_INVALID', 'attempts_left' => $reste]);
        }
        $this->verifier($code)->assertOk();

        foreach ([2, 1] as $reste) {
            $this->verifierMomo($this->autreQue($momoCode))
                ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID', 'attempts_left' => $reste]);
        }
        $this->verifierMomo($momoCode)->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_les_codes_ne_sont_pas_interchangeables_ni_valables_pour_un_autre_producteur(): void
    {
        [$code, $momoCode] = $this->demanderLesDeuxCodes();

        if ($code === $momoCode) {
            $this->markTestSkipped('Tirage identique (1 chance sur 90 000).');
        }

        $this->verifier($momoCode)->assertStatus(422)->assertJson(['error_code' => 'OTP_INVALID']);
        $this->verifierMomo($code)->assertStatus(422)->assertJson(['error_code' => 'MOBILE_MONEY_OTP_INVALID']);

        $autre = Farmer::factory()->create(['phone' => '0500000009']);
        $this->appeler('verify', ['code' => $code], $autre)
            ->assertStatus(404)->assertJson(['error_code' => 'OTP_NOT_FOUND']);
        $this->appeler('verify-mobile-money', ['code' => $momoCode], $autre)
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

    /** @dataProvider codesMalFormes */
    public function test_un_code_mal_forme_est_refuse_sans_consommer_d_essai($saisie): void
    {
        $this->demanderLesDeuxCodes();

        foreach (['verify', 'verify-mobile-money'] as $action) {
            $this->appeler($action, ['code' => $saisie])
                ->assertStatus(422)
                ->assertJson(['error_code' => 'VALIDATION_ERROR']);
        }

        $otp = OtpVerification::where('farmer_id', $this->farmer->id)->first();
        $this->assertSame([0, 0], [$otp->attempts, $otp->mobile_money_attempts]);
    }

    public function codesMalFormes(): array
    {
        return [
            'trop court' => ['1234'],
            'trop long' => ['123456'],
            'lettres' => ['12a45'],
            'tableau' => [['12345']],
            'booléen' => [true],
            'vide' => [''],
            'absent' => [null],
        ];
    }

    public function test_les_numeros_avec_indicatif_et_codes_numeriques_sont_acceptes(): void
    {
        $numeros = ['phone' => '+225 05 00 00 00 00', 'mobile_money_phone' => '00225 07-00-00-00-01'];

        $this->appeler('send', $numeros)->assertOk();
        $code = (int) $this->sms->lastCode();
        $this->appeler('send-mobile-money', $numeros)->assertOk();
        $this->assertSame(self::MOMO, $this->sms->recipients()[1]);

        $this->appeler('verify', $numeros + ['code' => $code])->assertOk();
        $this->appeler('verify-mobile-money', $numeros + ['code' => (int) $this->sms->lastCode()])
            ->assertOk()
            ->assertJsonPath('data.confirmed', true);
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
        $this->verifier($code)->assertOk();
        FarmerMobileMoneyNumber::create([
            'farmer_id' => Farmer::factory()->create(['phone' => '0500000009'])->id,
            'phone' => self::MOMO,
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
        ]);

        $this->verifierMomo($momoCode)
            ->assertStatus(409)->assertJson(['error_code' => 'MOBILE_MONEY_PHONE_TAKEN']);
        $this->assertNumeroNonEnregistre();
    }

    public function test_meme_numero_la_seconde_verification_est_inutile(): void
    {
        $momo = ['mobile_money_phone' => '0500000000'];
        $this->appeler('send', $momo)->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('verify-mobile-money', $momo + ['code' => $code])
            ->assertStatus(409)
            ->assertJson(['error_code' => 'MOBILE_MONEY_OTP_NOT_NEEDED']);
        $this->appeler('verify', $momo + ['code' => $code])->assertOk()->assertJsonPath('data.confirmed', true);
    }
}
