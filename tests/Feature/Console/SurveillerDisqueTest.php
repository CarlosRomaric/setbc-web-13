<?php

namespace Tests\Feature\Console;

use App\Mail\DisquePresquePleinMail;
use App\Services\Systeme\EspaceDisque;
use Illuminate\Cache\ArrayStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SurveillerDisqueTest extends TestCase
{
    /** Occupation simulée, en %, par dossier. */
    private array $occupation = [];

    /** Numéro d'appareil simulé par dossier (même numéro = même disque). */
    private array $appareil = [];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();
        config([
            'setbc.notifications.disque_presque_plein' => ['equipe@example.com'],
            'setbc.surveillance_disque.seuil' => 90,
            'setbc.surveillance_disque.rappel_heures' => 24,
            'setbc.surveillance_disque.chemins' => ['/code'],
        ]);
        $this->occupation = ['/code' => 50];
        $this->appareil = ['/code' => '1'];

        $test = $this;
        $this->app->instance(EspaceDisque::class, new class ($test) extends EspaceDisque {
            private $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function mesurer(string $chemin): ?array
            {
                return $this->test->mesureSimulee($chemin);
            }
        });
    }

    public function mesureSimulee(string $chemin): ?array
    {
        if (! isset($this->occupation[$chemin])) {
            return null;
        }
        $total = 500 * 1073741824;
        $utilise = $total * $this->occupation[$chemin] / 100;

        return [
            'chemin' => $chemin,
            'appareil' => $this->appareil[$chemin],
            'total' => $total,
            'libre' => $total - $utilise,
            'utilise' => $utilise,
            'pourcentage' => (float) $this->occupation[$chemin],
        ];
    }

    private function surveiller(): void
    {
        $this->artisan('disque:surveiller')->assertExitCode(0);
    }

    public function test_sous_le_seuil_aucune_alerte(): void
    {
        $this->occupation['/code'] = 89.9;

        $this->surveiller();

        Mail::assertNothingSent();
    }

    public function test_au_dessus_du_seuil_l_alerte_part_et_se_rend_sans_vue_blade(): void
    {
        $this->occupation['/code'] = 92.5;

        $this->surveiller();

        Mail::assertSent(DisquePresquePleinMail::class, function (DisquePresquePleinMail $mail) {
            // Le corps est posé par html() : aucune vue Blade à compiler sur le disque.
            $mail->build();
            $html = (string) (fn () => $this->html)->call($mail);

            return $mail->hasTo('equipe@example.com')
                && str_contains($mail->subject, '92,5 %')
                && str_contains($html, '/code')
                && str_contains($html, '37,50 Go'); // libre : 7,5 % de 500 Go
        });
    }

    public function test_une_seule_alerte_par_palier_puis_une_nouvelle_au_palier_suivant(): void
    {
        $this->occupation['/code'] = 91;
        $this->surveiller();
        $this->occupation['/code'] = 94;
        $this->surveiller();
        $this->surveiller();

        Mail::assertSent(DisquePresquePleinMail::class, 1);

        $this->occupation['/code'] = 95.2;
        $this->surveiller();

        Mail::assertSent(DisquePresquePleinMail::class, 2);
    }

    public function test_rappel_quand_le_disque_reste_plein_plus_de_24_heures(): void
    {
        $this->occupation['/code'] = 91;
        $this->surveiller();

        $this->travel(23)->hours();
        $this->surveiller();
        Mail::assertSent(DisquePresquePleinMail::class, 1);

        $this->travel(1)->hours();
        $this->surveiller();

        Mail::assertSent(DisquePresquePleinMail::class, 2);
    }

    public function test_repasse_sous_le_seuil_puis_redepasse_nouvelle_alerte_immediate(): void
    {
        $this->occupation['/code'] = 91;
        $this->surveiller();
        $this->occupation['/code'] = 80; // ménage fait
        $this->surveiller();
        $this->occupation['/code'] = 91;
        $this->surveiller();

        Mail::assertSent(DisquePresquePleinMail::class, 2);
    }

    public function test_deux_dossiers_sur_le_meme_disque_ne_font_qu_une_ligne(): void
    {
        config(['setbc.surveillance_disque.chemins' => ['/code', '/code/storage', '/autre']]);
        $this->occupation = ['/code' => 93, '/code/storage' => 93, '/autre' => 96];
        $this->appareil = ['/code' => '1', '/code/storage' => '1', '/autre' => '2'];

        $this->surveiller();

        Mail::assertSent(DisquePresquePleinMail::class, function (DisquePresquePleinMail $mail) {
            return array_column($mail->disques, 'chemin') === ['/code', '/autre'];
        });
    }

    public function test_un_cache_en_panne_n_empeche_pas_l_alerte(): void
    {
        $this->occupation['/code'] = 99;
        // Un cache dont chaque lecture ou écriture échoue, comme sur un disque plein.
        Cache::extend('panne', fn () => Cache::repository(new class extends ArrayStore {
            public function get($key)
            {
                throw new \RuntimeException('No space left on device');
            }

            public function forever($key, $value)
            {
                throw new \RuntimeException('No space left on device');
            }

            public function forget($key)
            {
                throw new \RuntimeException('No space left on device');
            }
        }));
        config(['cache.stores.panne' => ['driver' => 'panne']]);
        Cache::setDefaultDriver('panne');

        $this->surveiller();

        Mail::assertSent(DisquePresquePleinMail::class, 1);
    }

    public function test_sans_destinataire_ou_avec_no_mail_rien_ne_part(): void
    {
        $this->occupation['/code'] = 97;

        $this->artisan('disque:surveiller', ['--no-mail' => true])->assertExitCode(0);
        config(['setbc.notifications.disque_presque_plein' => ['']]);
        $this->surveiller();

        Mail::assertNothingSent();
    }

    public function test_planifiee_toutes_les_30_minutes_sans_verrou_dans_le_cache(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'disque:surveiller'));

        $this->assertNotNull($event, 'La commande disque:surveiller n\'est pas planifiée.');
        $this->assertSame('0,30 * * * *', $event->expression);
        $this->assertFalse($event->withoutOverlapping);
        $this->assertFalse($event->onOneServer);
        $this->assertTrue($event->runInBackground, 'L\'alerte ne doit pas attendre les tâches lentes de :00 et :30.');
    }

    /**
     * @dataProvider seuilsInvalides
     */
    public function test_un_seuil_invalide_est_refuse_au_lieu_de_tomber_a_zero($seuil): void
    {
        $this->occupation['/code'] = 50;

        $this->artisan('disque:surveiller', ['--seuil' => $seuil])->assertExitCode(1);

        Mail::assertNothingSent();
    }

    public function seuilsInvalides(): array
    {
        return ['texte' => ['abc'], 'zéro' => ['0'], 'au-delà de 100' => ['150']];
    }

    public function test_un_seuil_invalide_dans_la_config_est_aussi_refuse(): void
    {
        config(['setbc.surveillance_disque.seuil' => 'quatre-vingt-dix']);

        $this->artisan('disque:surveiller')->assertExitCode(1);

        Mail::assertNothingSent();
    }

    public function test_un_envoi_rate_est_signale_et_retente_au_passage_suivant(): void
    {
        $this->occupation['/code'] = 93;
        $erreurs = $this->spy(ExceptionHandler::class);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('454 Throttling failure'));

        $this->artisan('disque:surveiller')->assertExitCode(1);

        $erreurs->shouldHaveReceived('report')->once()
            ->with(\Mockery::on(fn ($e) => $e->getMessage() === '454 Throttling failure'));
        // Rien n'a été mémorisé : le prochain passage retentera l'envoi.
        $this->assertNull(Cache::get('surveillance-disque:' . md5('1')));
    }

    public function test_une_mesure_impossible_est_signalee_au_lieu_de_rester_muette(): void
    {
        config(['setbc.surveillance_disque.chemins' => ['/introuvable']]);
        $erreurs = $this->spy(ExceptionHandler::class);

        $this->artisan('disque:surveiller')->assertExitCode(1);

        $erreurs->shouldHaveReceived('report')->once()
            ->with(\Mockery::on(fn ($e) => str_contains($e->getMessage(), '/introuvable')));
        Mail::assertNothingSent();
    }
}
