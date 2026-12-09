<?php

namespace Tests\Feature\Api;

use App\Models\Farmer;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\Support\FakeSmsGateway;
use Tests\TestCase;

/** Envois simultanés et plafonds de SMS : voir OtpSmsQuota. */
class MobileMoneyOtpQuotaTest extends TestCase
{
    use DatabaseTransactions;

    private const MOMO = '0700000001';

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

    private function appeler(string $action, string $momo = self::MOMO, ?User $delegue = null): TestResponse
    {
        Passport::actingAs($delegue ?? $this->delegue);

        return $this->postJson("/api/v1/mobile-money/otp/$action", [
            'phone' => $this->farmer->phone,
            'mobile_money_phone' => $momo,
        ]);
    }

    private function avancer(int $secondes): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($secondes));
    }

    /**
     * La course, rejouée sans threads : une seconde requête arrive PENDANT l'envoi
     * du premier SMS, donc avant toute écriture en base.
     */
    public function test_une_requete_simultanee_n_envoie_pas_de_second_sms(): void
    {
        $this->appeler('send')->assertOk();

        $passerelle = new class(fn () => $this->appeler('send-mobile-money')) extends FakeSmsGateway {
            public ?TestResponse $simultanee = null;

            private $autreRequete;

            public function __construct(callable $autreRequete)
            {
                $this->autreRequete = $autreRequete;
            }

            public function send(string $phone, string $message): void
            {
                parent::send($phone, $message);

                // Une seule fois, sinon une régression bouclerait à l'infini.
                if ($this->simultanee === null && count($this->sent) === 1) {
                    $this->simultanee = ($this->autreRequete)();
                }
            }
        };
        $this->app->instance(SmsGateway::class, $passerelle);

        $this->appeler('send-mobile-money')->assertOk();

        $passerelle->simultanee->assertStatus(429)->assertJson(['error_code' => 'RESEND_THROTTLED']);
        $this->assertSame([self::MOMO], $passerelle->recipients());
    }

    public function test_apres_une_panne_on_peut_reessayer_au_bout_de_dix_secondes(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        $this->appeler('send')->assertOk();

        $this->sms->shouldFail = true;
        $this->appeler('send-mobile-money')->assertStatus(502);
        $this->sms->shouldFail = false;

        $this->appeler('send-mobile-money')->assertStatus(429)->assertJson(['retry_after' => 10]);

        $this->avancer(11);
        $this->appeler('send-mobile-money')->assertOk();
    }

    public function test_un_numero_mobile_money_est_plafonne_par_jour(): void
    {
        config(['otp.max_sms_per_number_per_day' => 2]);

        // Le plafond vise le numéro Mobile Money : celui du producteur ne doit pas
        // être atteint avant, donc une seule demande, et trois seconds codes.
        $this->appeler('send')->assertOk();
        $this->appeler('send-mobile-money')->assertOk();
        $this->avancer(61);
        $this->appeler('send-mobile-money')->assertOk();
        $this->avancer(61);

        // Un autre délégué n'y change rien : c'est le numéro qu'on protège.
        $response = $this->appeler('send-mobile-money', self::MOMO, User::factory()->create(['type' => 'DELEGUE']))
            ->assertStatus(429)
            ->assertJson(['error_code' => 'RESEND_THROTTLED']);

        $this->assertGreaterThan(3600, $response->json('retry_after'));
        $this->assertCount(3, $this->sms->sent);
    }

    public function test_un_producteur_est_plafonne_meme_en_variant_le_numero_mobile_money(): void
    {
        config(['otp.max_sms_per_number_per_day' => 2]);

        $this->appeler('send', '0700000001')->assertOk();
        $this->appeler('send', '0700000002')->assertOk();
        $this->appeler('send', '0700000003')->assertStatus(429);
        $this->assertCount(2, $this->sms->sent);

        $this->avancer(86401);
        $this->appeler('send', '0700000003')->assertOk();
    }

    public function test_un_delegue_est_plafonne_par_heure_sans_bloquer_les_autres(): void
    {
        config(['otp.max_sms_per_delegate_per_hour' => 2]);

        // Les deux sortes de code comptent ensemble.
        $this->appeler('send')->assertOk();
        $this->appeler('send-mobile-money')->assertOk();
        $this->appeler('send', '0700000002')
            ->assertStatus(429)
            ->assertJson(['error_code' => 'RESEND_THROTTLED'])
            ->assertJsonStructure(['retry_after']);

        $autre = User::factory()->create(['type' => 'DELEGUE']);
        $this->appeler('send', '0700000002', $autre)->assertOk();

        // Le délégué bloqué n'occupe pas le créneau du numéro.
        $this->appeler('send-mobile-money', '0700000002')->assertStatus(429);
        $this->appeler('send-mobile-money', '0700000002', $autre)->assertOk();

        $this->avancer(3601);
        $this->appeler('send', '0700000003')->assertOk();
    }

    /**
     * Des demandes refusées n'envoient rien : relever le plafond doit donc
     * débloquer le numéro tout de suite, quel que soit le nombre de refus.
     */
    public function test_les_demandes_refusees_ne_comptent_pas_pour_le_numero(): void
    {
        config(['otp.max_sms_per_number_per_day' => 1]);

        $this->appeler('send')->assertOk();
        $this->avancer(61);

        for ($i = 0; $i < 5; $i++) {
            $this->appeler('send')->assertStatus(429);
        }

        config(['otp.max_sms_per_number_per_day' => 2]);
        $this->appeler('send')->assertOk();
        $this->assertCount(2, $this->sms->sent);
    }

    public function test_un_refus_du_numero_ne_compte_pas_pour_le_delegue(): void
    {
        config([
            'otp.max_sms_per_number_per_day' => 1,
            'otp.max_sms_per_delegate_per_hour' => 2,
        ]);

        $this->appeler('send')->assertOk();
        $this->avancer(61);

        for ($i = 0; $i < 3; $i++) {
            $this->appeler('send')->assertStatus(429);
        }

        // Un seul SMS est parti : le délégué a encore droit à un second.
        $this->appeler('send-mobile-money')->assertOk();
        $this->assertCount(2, $this->sms->sent);
    }

    public function test_les_demandes_refusees_ne_comptent_pas_pour_le_delegue(): void
    {
        config(['otp.max_sms_per_delegate_per_hour' => 1]);

        $this->appeler('send')->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->appeler('send', '0700000002')->assertStatus(429);
        }

        config(['otp.max_sms_per_delegate_per_hour' => 2]);
        $this->appeler('send', '0700000002')->assertOk();
    }

    public function test_une_panne_sms_n_use_pas_le_plafond_du_producteur(): void
    {
        config(['otp.max_sms_per_number_per_day' => 1]);

        $this->sms->shouldFail = true;
        $this->appeler('send')->assertStatus(502);
        $this->appeler('send')->assertStatus(502);

        $this->sms->shouldFail = false;
        $this->appeler('send')->assertOk();
    }
}
