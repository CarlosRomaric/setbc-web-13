<?php

namespace Tests\Feature\Api;

use App\Models\Farmer;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;
use Tests\Support\FakeSmsGateway;
use Tests\TestCase;

/**
 * ============================================================================
 *  VÉRIFICATION DU CODE — CE QUE L'API RÉPOND, ET POURQUOI ÇA COMPTE
 * ============================================================================
 *
 * Le producteur a reçu un code par SMS et l'a dicté au délégué, qui le saisit.
 * Cet endpoint dit si c'est le bon.
 *
 * OtpServiceTest vérifie déjà la LOGIQUE (le code expire, il se consomme, il est
 * haché). Ce fichier-ci vérifie le CONTRAT HTTP : les codes d'erreur et les
 * statuts sur lesquels l'application mobile va brancher.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CHAQUE MOTIF A SON PROPRE CODE
 * ----------------------------------------------------------------------------
 *
 * Parce que le mobile doit dire au délégué quoi faire, et ce n'est pas la même
 * chose selon le cas :
 *
 *   OTP_INVALID      -> « il vous reste 2 essais » : le producteur redicte
 *   OTP_EXPIRED      -> « demandez un nouveau code » : retaper ne sert à rien
 *   OTP_MAX_ATTEMPTS -> « demandez un nouveau code » : retaper est même bloqué
 *
 * Avec un simple booléen, le mobile afficherait « code incorrect » dans les trois
 * cas, et le producteur redicterait indéfiniment un code périmé sans comprendre —
 * pendant que le délégué attend à côté de lui.
 *
 * Ces error_code sont un CONTRAT : le mobile branche dessus. On peut réécrire un
 * message pour un humain sans rien casser ; changer un error_code casse le mobile.
 */
class MobileMoneyOtpVerifyTest extends TestCase
{
    use DatabaseTransactions;

    private FakeSmsGateway $sms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsGateway();
        $this->app->instance(SmsGateway::class, $this->sms);

        // On fige les réglages : un test ne doit pas dépendre du .env de la machine
        // qui l'exécute.
        config(['otp.length' => 5, 'otp.ttl_minutes' => 15, 'otp.max_attempts' => 3]);
    }

    private function delegue(): User
    {
        return User::factory()->create(['type' => 'DELEGUE']);
    }

    /** Fait le parcours complet jusqu'au code : envoi, puis lecture du SMS. */
    private function demanderUnCode(Farmer $farmer, string $phone = '0700000001'): string
    {
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => $phone,
        ])->assertOk();

        // Le test ne PEUT pas connaître le code autrement : il est tiré au hasard,
        // haché en base, et absent de la réponse HTTP. On le lit là où le
        // producteur le lit — dans le SMS.
        return $this->sms->lastCode();
    }

    // ------------------------------------------------------------------------
    // LE CAS QUI AUTORISE LE PAIEMENT
    // ------------------------------------------------------------------------

    public function test_le_bon_code_confirme_le_numero(): void
    {
        $farmer = Farmer::factory()->create();
        $code = $this->demanderUnCode($farmer);

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
            'code' => $code,
        ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $otp = OtpVerification::query()->where('farmer_id', $farmer->id)->first();
        $this->assertNotNull($otp->verified_at, "La confirmation n'a pas été enregistrée.");
    }

    // ------------------------------------------------------------------------
    // LES REFUS
    // ------------------------------------------------------------------------

    public function test_un_mauvais_code_est_refuse_et_annonce_les_essais_restants(): void
    {
        $farmer = Farmer::factory()->create();
        $this->demanderUnCode($farmer);

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
            'code' => '00000',
        ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'OTP_INVALID',
                'attempts_left' => 2,
            ]);
    }

    /**
     * ⚠️ Le défaut n°1 de phone_codes, verrouillé au niveau HTTP.
     *
     * Là-bas, verify() ne regarde jamais la date : un code de l'an dernier passe
     * encore. Ici, non seulement il est refusé, mais il l'est avec un code d'erreur
     * DISTINCT — pour que le mobile dise « demandez un nouveau code » plutôt que de
     * laisser retaper dans le vide.
     */
    public function test_un_code_expire_est_refuse_avec_son_propre_code_d_erreur(): void
    {
        $farmer = Farmer::factory()->create();
        $code = $this->demanderUnCode($farmer);

        OtpVerification::query()
            ->where('farmer_id', $farmer->id)
            ->update(['expires_at' => Carbon::now()->subMinute()]);

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
            'code' => $code,
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'error_code' => 'OTP_EXPIRED']);
    }

    /**
     * Après 3 essais ratés, le bon code lui-même ne passe plus.
     *
     * C'est ce compteur — et lui seul — qui rend 5 chiffres acceptables : 3 chances
     * sur 90 000, soit 0,003 %. Sans lui, 90 000 essais suffiraient à confirmer
     * n'importe quel numéro Mobile Money.
     */
    public function test_apres_trois_essais_le_bon_code_est_refuse(): void
    {
        $farmer = Farmer::factory()->create();
        $bonCode = $this->demanderUnCode($farmer);

        foreach (['00001', '00002', '00003'] as $mauvais) {
            $this->postJson('/api/v1/mobile-money/otp/verify', [
                'phone' => $farmer->phone,
                'mobile_money_phone' => '0700000001',
                'code' => $mauvais,
            ]);
        }

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
            'code' => $bonCode,
        ])
            ->assertStatus(429)
            ->assertJson(['success' => false, 'error_code' => 'OTP_MAX_ATTEMPTS']);
    }

    public function test_verifier_sans_demande_en_cours_renvoie_not_found(): void
    {
        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
            'code' => '12345',
        ])
            ->assertStatus(404)
            ->assertJson(['success' => false, 'error_code' => 'OTP_NOT_FOUND']);
    }

    // ------------------------------------------------------------------------
    // LES GARDES
    // ------------------------------------------------------------------------

    public function test_un_appel_non_authentifie_est_refuse(): void
    {
        $farmer = Farmer::factory()->create();

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
            'code' => '12345',
        ])->assertUnauthorized();
    }

    /**
     * Un numéro mal formé est refusé AVANT toute recherche.
     *
     * Et il l'est avec « INVALID_PHONE » plutôt que le format d'erreur par défaut
     * de Laravel : le mobile n'a ainsi qu'UNE seule forme d'erreur à gérer, pas deux.
     */
    public function test_un_numero_mal_forme_est_refuse(): void
    {
        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '070',
            'code' => '12345',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'error_code' => 'INVALID_PHONE']);
    }

    /**
     * L'indicatif +225 est accepté et normalisé.
     *
     * Le mobile peut envoyer « +2250700000001 » ou « 0700000001 » : c'est le même
     * numéro. Refuser le premier afficherait à l'agent un « numéro invalide »
     * incompréhensible, sur un numéro parfaitement correct.
     *
     * Ce test vérifie aussi, au passage, qu'un code demandé SANS indicatif se
     * vérifie AVEC : sans normalisation, ce seraient deux numéros distincts, et le
     * code « disparaîtrait » entre l'envoi et la vérification.
     *
     * Les DEUX numéros sont envoyés avec indicatif, car tous deux en ont besoin —
     * et pour des raisons différentes. Pour « mobile_money_phone », il s'agit de
     * retrouver l'OTP. Pour « phone », il s'agit de retrouver le PRODUCTEUR :
     * farmers.phone stocke des numéros à 10 chiffres, donc un « +225… » non
     * normalisé ne correspondrait à aucune ligne et renverrait FARMER_NOT_FOUND.
     */
    public function test_l_indicatif_est_normalise_a_l_envoi_comme_a_la_verification(): void
    {
        $farmer = Farmer::factory()->create();
        $code = $this->demanderUnCode($farmer, '0700000001');

        $this->postJson('/api/v1/mobile-money/otp/verify', [
            'phone' => '+225' . $farmer->phone,
            'mobile_money_phone' => '+2250700000001',
            'code' => $code,
        ])
            ->assertOk()
            ->assertJson(['success' => true]);
    }
}
