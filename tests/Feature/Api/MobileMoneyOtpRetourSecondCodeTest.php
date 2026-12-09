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
 * Recette du retour des routes du second code (send-mobile-money / verify-mobile-money).
 *
 * Référence : docs/mobile/Guide_API_Parcours_Mobile_Money.pdf, sections 4 à 6.
 * Les messages, codes HTTP, error_code, attempts_left et confirmed sont comparés
 * au guide. Deux réglages sont couverts :
 *   - otp.require_mobile_money_code = true  : aucune confirmation sans le second code ;
 *   - otp.require_mobile_money_code = false : le parcours à un seul code (app 1.30.0)
 *     reste inchangé.
 */
class MobileMoneyOtpRetourSecondCodeTest extends TestCase
{
    use DatabaseTransactions;

    private const FARMER_PHONE = '0500000000';

    private const MOMO = '0700000001';

    private const MSG_CONFIRME = 'Numéro Mobile Money confirmé et enregistré pour ce producteur. '
        . 'Le paiement peut se poursuivre.';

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
            'otp.require_mobile_money_code' => true,
            'otp.expose_code' => false,
        ]);

        $this->farmer = Farmer::factory()->create(['phone' => self::FARMER_PHONE]);
        $this->delegue = User::factory()->create(['type' => 'DELEGUE']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------------

    private function appeler(string $action, array $extra = [], ?User $delegue = null, ?Farmer $farmer = null): TestResponse
    {
        Passport::actingAs($delegue ?? $this->delegue);

        return $this->postJson("/api/v1/mobile-money/otp/$action", array_merge([
            'phone' => ($farmer ?? $this->farmer)->phone,
            'mobile_money_phone' => self::MOMO,
        ], $extra));
    }

    private function avancer(int $secondes): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($secondes));
    }

    private function autreQue(string $code): string
    {
        return $code === '12345' ? '54321' : '12345';
    }

    private function nombreNumerosEnregistres(): int
    {
        return FarmerMobileMoneyNumber::where('farmer_id', $this->farmer->id)->count();
    }

    private function numeroActif(): ?string
    {
        return optional($this->farmer->fresh()->activeMobileMoneyNumber)->phone;
    }

    // ------------------------------------------------------------------------
    // 1. require = true : aucune confirmation sans le second code
    // ------------------------------------------------------------------------

    public function test_exigence_activee_le_code_producteur_seul_ne_confirme_rien(): void
    {
        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('verify', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.mobile_money_phone', self::MOMO)
            ->assertJsonPath('data.confirmed', false);

        $this->assertSame(0, $this->nombreNumerosEnregistres());
        $this->assertNull(OtpVerification::where('farmer_id', $this->farmer->id)->first()->verified_at);
    }

    public function test_exigence_activee_verify_mobile_money_sans_second_envoi_renvoie_not_sent_sans_consommer(): void
    {
        $this->appeler('send')->assertOk();

        $this->appeler('verify-mobile-money', ['code' => '12345'])
            ->assertStatus(422)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'MOBILE_MONEY_OTP_NOT_SENT',
                'message' => "Aucun code n'a été envoyé au numéro Mobile Money. Envoyez-en un d'abord.",
                'attempts_left' => 3,
            ]);

        $this->assertSame(0, OtpVerification::where('farmer_id', $this->farmer->id)->first()->mobile_money_attempts);
    }

    public function test_exigence_activee_parcours_complet_messages_et_confirmed_conformes_au_guide(): void
    {
        $this->appeler('send')
            ->assertOk()
            ->assertJsonPath('message', 'Un code à 5 chiffres a été envoyé au 0500000000 (téléphone du producteur). Demandez-le-lui.')
            ->assertJsonPath('data.attempts_left', 3)
            ->assertJsonPath('data.otp_code', null);
        $codeProducteur = $this->sms->lastCode();
        $expiresAt = OtpVerification::where('farmer_id', $this->farmer->id)->first()->expires_at->toIso8601String();

        $this->appeler('send-mobile-money')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Un code à 5 chiffres a été envoyé au 0700000001 (numéro Mobile Money).',
                'data' => ['expires_at' => $expiresAt, 'attempts_left' => 3],
            ]);
        $codeMomo = $this->sms->lastCode();

        $this->assertSame([self::FARMER_PHONE, self::MOMO], $this->sms->recipients());

        $this->appeler('verify-mobile-money', ['code' => $codeMomo])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Code du numéro Mobile Money correct. Saisissez maintenant le code reçu par le producteur.',
                'data' => ['mobile_money_phone' => self::MOMO, 'confirmed' => false],
            ]);
        $this->assertSame(0, $this->nombreNumerosEnregistres());

        $this->appeler('verify', ['code' => $codeProducteur])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => self::MSG_CONFIRME,
                'data' => ['mobile_money_phone' => self::MOMO, 'confirmed' => true],
            ]);

        $this->assertSame(self::MOMO, $this->numeroActif());
    }

    /**
     * Guide, section 6 : « Code du producteur correct. Saisissez maintenant le code
     * reçu sur le numéro Mobile Money. » quand verify passe en premier.
     */
    public function test_message_de_verify_en_premier_conforme_au_guide(): void
    {
        $this->appeler('send')->assertOk();
        $codeProducteur = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();

        $this->appeler('verify', ['code' => $codeProducteur])
            ->assertOk()
            ->assertJsonPath('data.confirmed', false)
            ->assertJsonPath(
                'message',
                'Code du producteur correct. Saisissez maintenant le code reçu sur le numéro Mobile Money.'
            );
    }

    public function test_exigence_activee_numero_du_producteur_verify_suffit(): void
    {
        $momo = ['mobile_money_phone' => self::FARMER_PHONE];

        $this->appeler('send', $momo)->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('verify', ['code' => $code] + $momo)
            ->assertOk()
            ->assertJsonPath('data.confirmed', true)
            ->assertJsonPath('message', self::MSG_CONFIRME);

        $this->assertSame(self::FARMER_PHONE, $this->numeroActif());
        $this->assertCount(1, $this->sms->recipients());
    }

    // ------------------------------------------------------------------------
    // 2. require = false : le parcours à un seul code reste inchangé (app 1.30.0)
    // ------------------------------------------------------------------------

    public function test_exigence_desactivee_parcours_un_seul_code_send_puis_verify(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        $this->appeler('send')
            ->assertOk()
            ->assertJsonStructure(['success', 'message', 'data' => ['expires_at', 'attempts_left']])
            ->assertJsonPath('data.attempts_left', 3);
        $code = $this->sms->lastCode();

        $this->appeler('verify', ['code' => $code])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => self::MSG_CONFIRME,
                'data' => ['mobile_money_phone' => self::MOMO, 'confirmed' => true],
            ]);

        $this->assertSame(self::MOMO, $this->numeroActif());
        $this->assertSame([self::FARMER_PHONE], $this->sms->recipients());
        $this->assertNotNull(OtpVerification::where('farmer_id', $this->farmer->id)->first()->verified_at);
    }

    public function test_exigence_desactivee_erreurs_du_parcours_un_seul_code_inchangees(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $faux = $this->autreQue($code);

        $this->appeler('verify', ['code' => $faux])
            ->assertStatus(422)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'OTP_INVALID',
                'message' => 'Le code saisi est incorrect. Il vous reste 2 essai(s).',
                'attempts_left' => 2,
            ]);
        $this->appeler('verify', ['code' => $faux])->assertStatus(422)->assertJsonPath('attempts_left', 1);
        $this->appeler('verify', ['code' => $faux])->assertStatus(422)->assertJsonPath('attempts_left', 0);

        $this->appeler('verify', ['code' => $code])
            ->assertStatus(429)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'OTP_MAX_ATTEMPTS',
                'message' => "Trop d'essais incorrects. Demandez un nouveau code.",
            ]);

        $this->assertSame(0, $this->nombreNumerosEnregistres());
    }

    public function test_exigence_desactivee_un_code_expire_est_refuse(): void
    {
        config(['otp.require_mobile_money_code' => false]);

        $this->appeler('send')->assertOk();
        $code = $this->sms->lastCode();
        $this->avancer(16 * 60);

        $this->appeler('verify', ['code' => $code])
            ->assertStatus(422)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'OTP_EXPIRED',
                'message' => 'Ce code a expiré. Demandez un nouveau code au producteur.',
            ]);
        $this->assertSame(0, $this->nombreNumerosEnregistres());
    }

    // ------------------------------------------------------------------------
    // 3. Le second envoi compte dans les plafonds
    // ------------------------------------------------------------------------

    public function test_le_second_envoi_compte_dans_le_plafond_du_delegue(): void
    {
        config(['otp.max_sms_per_delegate_per_hour' => 1]);

        $this->appeler('send')->assertOk();

        $this->appeler('send-mobile-money')
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'RESEND_THROTTLED')
            ->assertJsonPath('message', 'Vous avez envoyé trop de codes. Réessayez plus tard.')
            ->assertJsonStructure(['retry_after']);

        $this->assertSame([self::FARMER_PHONE], $this->sms->recipients());
        $this->assertNull(OtpVerification::where('farmer_id', $this->farmer->id)->first()->mobile_money_code_hash);

        // Un autre délégué n'est pas bloqué par ce plafond.
        $autre = User::factory()->create(['type' => 'DELEGUE']);
        $this->appeler('send-mobile-money', [], $autre)->assertOk();
        $this->assertSame([self::FARMER_PHONE, self::MOMO], $this->sms->recipients());
    }

    public function test_le_second_envoi_compte_dans_le_plafond_du_numero_destinataire(): void
    {
        config([
            'otp.max_sms_per_number_per_day' => 1,
            'otp.resend_delay_seconds' => 0,
        ]);

        // Le numéro MOMO est aussi le téléphone d'un autre producteur : il reçoit
        // d'abord un code « producteur ».
        $autreProducteur = Farmer::factory()->create(['phone' => self::MOMO]);
        $this->appeler('send', ['mobile_money_phone' => '0700000099'], null, $autreProducteur)->assertOk();

        // Puis on lui demande un code « Mobile Money » : le plafond des deux sortes
        // de code est commun.
        $this->appeler('send')->assertOk();
        $this->appeler('send-mobile-money')
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'RESEND_THROTTLED')
            ->assertJsonPath('message', 'Ce numéro a reçu trop de codes en 24 heures. Réessayez plus tard.');

        $this->assertSame([self::MOMO, self::FARMER_PHONE], $this->sms->recipients());
    }

    public function test_un_second_envoi_a_un_numero_plafonne_n_envoie_rien_et_un_autre_numero_reste_possible(): void
    {
        config([
            'otp.max_sms_per_number_per_day' => 1,
            'otp.resend_delay_seconds' => 0,
        ]);

        $this->appeler('send')->assertOk();
        $this->appeler('send-mobile-money')->assertOk();

        // Renvoi du second code au même numéro : plafond atteint.
        $this->appeler('send-mobile-money')->assertStatus(429)->assertJsonPath('error_code', 'RESEND_THROTTLED');
        $this->assertSame([self::FARMER_PHONE, self::MOMO], $this->sms->recipients());
    }

    public function test_le_delai_de_renvoi_du_second_code_renvoie_retry_after(): void
    {
        // Horloge figée à la seconde pile : mobile_money_code_sent_at est stocké à la seconde.
        Carbon::setTestNow(Carbon::now()->startOfSecond());

        $this->appeler('send')->assertOk();
        $this->appeler('send-mobile-money')->assertOk();

        $this->avancer(20);

        $this->appeler('send-mobile-money')
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'RESEND_THROTTLED')
            ->assertJsonPath('retry_after', 40)
            ->assertJsonPath('message', 'Un code a déjà été envoyé. Réessayez dans 40 secondes.');

        $this->assertCount(2, $this->sms->recipients());
    }

    // ------------------------------------------------------------------------
    // 4. send-mobile-money sans send préalable
    // ------------------------------------------------------------------------

    public function test_send_mobile_money_sans_send_prealable_renvoie_404_otp_not_found(): void
    {
        $this->appeler('send-mobile-money')
            ->assertStatus(404)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'OTP_NOT_FOUND',
                'message' => "Aucune demande en cours pour ce numéro. Envoyez d'abord le code au producteur.",
            ]);

        $this->assertSame([], $this->sms->recipients());
    }

    public function test_send_mobile_money_pour_un_autre_numero_que_celui_du_send_renvoie_404(): void
    {
        $this->appeler('send')->assertOk();

        $this->appeler('send-mobile-money', ['mobile_money_phone' => '0700000002'])
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'OTP_NOT_FOUND');

        $this->assertSame([self::FARMER_PHONE], $this->sms->recipients());
    }

    public function test_send_mobile_money_producteur_inconnu_renvoie_farmer_not_found(): void
    {
        $this->appeler('send-mobile-money', ['phone' => '0599999999'])
            ->assertStatus(404)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'FARMER_NOT_FOUND',
                'message' => 'Ce producteur est introuvable.',
            ]);
    }

    public function test_send_mobile_money_numero_mal_forme_renvoie_invalid_phone(): void
    {
        $this->appeler('send-mobile-money', ['mobile_money_phone' => '07000'])
            ->assertStatus(422)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'INVALID_PHONE',
                'message' => 'Le numéro Mobile Money doit comporter 10 chiffres.',
            ]);
    }

    // ------------------------------------------------------------------------
    // 5. MOBILE_MONEY_OTP_NOT_NEEDED
    // ------------------------------------------------------------------------

    public function test_not_needed_quand_le_numero_mobile_money_est_le_telephone_du_producteur(): void
    {
        $momo = ['mobile_money_phone' => self::FARMER_PHONE];
        $attendu = [
            'success' => false,
            'error_code' => 'MOBILE_MONEY_OTP_NOT_NEEDED',
            'message' => 'Le numéro Mobile Money est celui du producteur : un seul code suffit.',
        ];

        $this->appeler('send', $momo)->assertOk();
        $code = $this->sms->lastCode();

        $this->appeler('send-mobile-money', $momo)->assertStatus(409)->assertExactJson($attendu);
        $this->appeler('verify-mobile-money', ['code' => $code] + $momo)->assertStatus(409)->assertExactJson($attendu);

        $this->assertSame([self::FARMER_PHONE], $this->sms->recipients());
        $this->assertSame(0, OtpVerification::where('farmer_id', $this->farmer->id)->first()->mobile_money_attempts);

        // verify seul reste possible et confirme.
        $this->appeler('verify', ['code' => $code] + $momo)->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_not_needed_avec_indicatif_pays_dans_la_saisie(): void
    {
        $this->appeler('send', ['mobile_money_phone' => self::FARMER_PHONE])->assertOk();

        $this->appeler('send-mobile-money', ['mobile_money_phone' => '+225 05 00 00 00 00'])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'MOBILE_MONEY_OTP_NOT_NEEDED');
    }

    // ------------------------------------------------------------------------
    // 6. Ancien second code refusé après renvoi
    // ------------------------------------------------------------------------

    public function test_ancien_second_code_refuse_apres_renvoi_du_second_code(): void
    {
        $this->appeler('send')->assertOk();
        $codeProducteur = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();
        $ancien = $this->sms->lastCode();

        $this->avancer(61);
        $this->appeler('send-mobile-money')->assertOk()->assertJsonPath('data.attempts_left', 3);
        $nouveau = $this->sms->lastCode();

        if ($ancien === $nouveau) {
            $this->markTestIncomplete('Tirage identique des deux codes (1 chance sur 90 000) : relancer.');
        }

        // Guide : « un code remplacé par un renvoi est traité comme faux et consomme un essai ».
        $this->appeler('verify-mobile-money', ['code' => $ancien])
            ->assertStatus(422)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'MOBILE_MONEY_OTP_INVALID',
                'message' => 'Le code reçu sur le numéro Mobile Money est incorrect. Il vous reste 2 essai(s).',
                'attempts_left' => 2,
            ]);

        $this->appeler('verify', ['code' => $codeProducteur])->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertSame(0, $this->nombreNumerosEnregistres());

        $this->appeler('verify-mobile-money', ['code' => $nouveau])
            ->assertOk()
            ->assertJsonPath('data.confirmed', true);
        $this->assertSame(self::MOMO, $this->numeroActif());
    }

    public function test_ancien_second_code_refuse_apres_renvoi_du_code_producteur(): void
    {
        $this->appeler('send')->assertOk();
        $ancienProducteur = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();
        $ancienMomo = $this->sms->lastCode();

        // L'ancien second code est même vérifié avant le renvoi.
        $this->appeler('verify-mobile-money', ['code' => $ancienMomo])->assertOk()->assertJsonPath('data.confirmed', false);

        $this->avancer(61);
        $this->appeler('send')->assertOk();
        $nouveauProducteur = $this->sms->lastCode();

        // Le renvoi du code producteur annule les deux codes : le second est à renvoyer.
        $this->appeler('verify-mobile-money', ['code' => $ancienMomo])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'MOBILE_MONEY_OTP_NOT_SENT')
            ->assertJsonPath('attempts_left', 3);

        // Même avec le nouveau code producteur bon, rien n'est confirmé.
        $this->appeler('verify', ['code' => $nouveauProducteur])->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertSame(0, $this->nombreNumerosEnregistres());

        $this->appeler('send-mobile-money')->assertOk();
        $nouveauMomo = $this->sms->lastCode();

        if ($nouveauMomo === $ancienMomo || $nouveauProducteur === $ancienProducteur) {
            $this->markTestIncomplete('Tirage identique de deux codes (1 chance sur 90 000) : relancer.');
        }

        $this->appeler('verify-mobile-money', ['code' => $ancienMomo])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'MOBILE_MONEY_OTP_INVALID')
            ->assertJsonPath('attempts_left', 2);
        $this->assertSame(0, $this->nombreNumerosEnregistres());

        $this->appeler('verify-mobile-money', ['code' => $nouveauMomo])->assertOk()->assertJsonPath('data.confirmed', true);
        $this->assertSame(self::MOMO, $this->numeroActif());
    }

    // ------------------------------------------------------------------------
    // 7. Essais, blocage, expiration (sections 5 et 6)
    // ------------------------------------------------------------------------

    public function test_le_renvoi_du_second_code_annonce_les_essais_restants_et_ne_prolonge_pas(): void
    {
        $this->appeler('send')->assertOk();
        $this->appeler('send-mobile-money')->assertOk();
        $code = $this->sms->lastCode();
        $expiresAt = OtpVerification::where('farmer_id', $this->farmer->id)->first()->expires_at->toIso8601String();

        $this->appeler('verify-mobile-money', ['code' => $this->autreQue($code)])->assertStatus(422);

        $this->avancer(61);
        $this->appeler('send-mobile-money')
            ->assertOk()
            ->assertJsonPath('data.attempts_left', 2)
            ->assertJsonPath('data.expires_at', $expiresAt);
    }

    public function test_essais_du_second_code_epuises_les_deux_api_repondent_max_attempts_et_le_renvoi_404(): void
    {
        $this->appeler('send')->assertOk();
        $codeProducteur = $this->sms->lastCode();
        $this->appeler('send-mobile-money')->assertOk();
        $faux = $this->autreQue($this->sms->lastCode());

        $this->appeler('verify-mobile-money', ['code' => $faux])->assertJsonPath('attempts_left', 2);
        $this->appeler('verify-mobile-money', ['code' => $faux])->assertJsonPath('attempts_left', 1);
        $this->appeler('verify-mobile-money', ['code' => $faux])->assertJsonPath('attempts_left', 0);

        $this->appeler('verify', ['code' => $codeProducteur])
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'OTP_MAX_ATTEMPTS')
            ->assertJsonPath('attempts_left', null);

        $this->avancer(61);
        $this->appeler('send-mobile-money')->assertStatus(404)->assertJsonPath('error_code', 'OTP_NOT_FOUND');
        $this->assertSame(0, $this->nombreNumerosEnregistres());
    }

    public function test_second_code_expire_renvoie_otp_expired(): void
    {
        $this->appeler('send')->assertOk();
        $this->appeler('send-mobile-money')->assertOk();
        $code = $this->sms->lastCode();

        $this->avancer(16 * 60);

        $this->appeler('verify-mobile-money', ['code' => $code])
            ->assertStatus(422)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'OTP_EXPIRED',
                'message' => 'Ce code a expiré. Demandez un nouveau code au producteur.',
            ]);
    }

    public function test_verify_mobile_money_sans_aucune_demande_renvoie_otp_not_found(): void
    {
        $this->appeler('verify-mobile-money', ['code' => '12345'])
            ->assertStatus(404)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'OTP_NOT_FOUND',
                'message' => "Aucun code n'est en cours pour ce numéro. Envoyez-en un d'abord.",
            ]);
    }

    public function test_numero_pris_par_un_autre_producteur_le_second_envoi_est_refuse_en_409(): void
    {
        $this->appeler('send')->assertOk();

        $autre = Farmer::factory()->create(['phone' => '0500000077']);
        FarmerMobileMoneyNumber::create([
            'farmer_id' => $autre->id,
            'phone' => self::MOMO,
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
            'created_by' => $this->delegue->id,
        ]);

        $this->appeler('send-mobile-money')
            ->assertStatus(409)
            ->assertExactJson([
                'success' => false,
                'error_code' => 'MOBILE_MONEY_PHONE_TAKEN',
                'message' => 'Ce numéro Mobile Money est déjà utilisé par un autre producteur.',
            ]);
        $this->assertSame([self::FARMER_PHONE], $this->sms->recipients());
    }
}
