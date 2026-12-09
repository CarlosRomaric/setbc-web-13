<?php

namespace Tests\Feature\Auth;

use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\Password\EmailChangedNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Écran « Profil » : changement d'email et de mot de passe.
 *
 * Le scénario visé : quelqu'un tombe sur une session restée ouverte, met SON
 * adresse sur le compte, puis fait « mot de passe oublié » pour le récupérer
 * définitivement — sans que le titulaire en sache rien.
 */
class ProfilChangementEmailSecuriseTest extends TestCase
{
    use DatabaseTransactions;

    private const MOT_DE_PASSE = 'Ancien123';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function makeUser(): User
    {
        return User::factory()->create([
            'password' => Hash::make(self::MOT_DE_PASSE),
            'is_active' => 1,
            'first_activation' => 0,
        ]);
    }

    private function formulaire(User $user, array $extra = []): array
    {
        return array_merge([
            'fullname' => 'Jean Dupont',
            'email' => $user->email,
            'job' => 'Gestionnaire',
        ], $extra);
    }

    private function nouvelEmail(User $user): string
    {
        return 'nouvel.' . $user->id . '@example.test';
    }

    private function jeton(string $email): void
    {
        PasswordReset::create(['email' => $email, 'token' => Str::random(60), 'created_at' => now()]);
    }

    // --- Mot de passe exigé pour changer d'email -----------------------------------

    public function test_changer_d_email_sans_mot_de_passe_est_refuse(): void
    {
        $user = $this->makeUser();
        $emailAvant = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $this->nouvelEmail($user),
            ]))
            ->assertSessionHasErrors('current_password')
            ->assertSessionHas('status', 'error');

        $this->assertSame($emailAvant, $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_changer_d_email_avec_un_mauvais_mot_de_passe_est_refuse(): void
    {
        $user = $this->makeUser();
        $emailAvant = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $this->nouvelEmail($user),
                'current_password' => 'Mauvais123',
            ]))
            ->assertSessionHas('status', 'error');

        $this->assertSame($emailAvant, $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_changer_d_email_avec_le_bon_mot_de_passe_est_accepte(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $this->nouvelEmail($user),
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertSame($this->nouvelEmail($user), $user->fresh()->email);
    }

    public function test_enregistrer_sans_changer_d_email_n_exige_pas_de_mot_de_passe(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        Notification::assertNothingSent();
    }

    // --- Ancienne adresse prévenue -------------------------------------------------

    public function test_l_ancienne_adresse_est_prevenue_du_changement(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;
        $nouveau = $this->nouvelEmail($user);

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $nouveau,
                'current_password' => self::MOT_DE_PASSE,
            ]));

        Notification::assertSentTo(
            new AnonymousNotifiable(),
            EmailChangedNotification::class,
            function (EmailChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($ancien, $nouveau) {
                return ($notifiable->routes['mail'] ?? null) === $ancien
                    && $notification->nouvelEmail === $nouveau
                    && $channels === ['mail'];
            }
        );
    }

    public function test_le_message_mentionne_la_nouvelle_adresse_et_le_support(): void
    {
        $mail = (new EmailChangedNotification('jdupont', 'nouvel@example.test'))
            ->toMail(new AnonymousNotifiable());

        $texte = implode(' ', $mail->introLines);

        $this->assertStringContainsString('nouvel@example.test', $texte);
        $this->assertStringContainsString('jdupont', $texte);
        $this->assertStringContainsString('support', $texte);
    }

    // --- Jetons « mot de passe oublié » purgés -------------------------------------

    public function test_un_changement_d_email_purge_les_jetons_des_deux_adresses(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;
        $nouveau = $this->nouvelEmail($user);
        $this->jeton($ancien);
        $this->jeton($nouveau);
        $this->jeton('temoin.' . $user->id . '@example.test');

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $nouveau,
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertSessionHas('status', 'success');

        $this->assertSame(0, PasswordReset::whereIn('email', [$ancien, $nouveau])->count());
        // Les demandes des autres adresses ne sont pas touchées.
        $this->assertSame(1, PasswordReset::where('email', 'temoin.' . $user->id . '@example.test')->count());
    }

    public function test_un_changement_de_mot_de_passe_purge_le_jeton_du_compte(): void
    {
        $user = $this->makeUser();
        $this->jeton($user->email);

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'current_password' => self::MOT_DE_PASSE,
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHas('status', 'success');

        $this->assertSame(0, PasswordReset::where('email', $user->email)->count());
    }

    public function test_un_changement_refuse_ne_purge_aucun_jeton(): void
    {
        $user = $this->makeUser();
        $this->jeton($user->email);

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $this->nouvelEmail($user),
                'current_password' => 'Mauvais123',
            ]))
            ->assertSessionHas('status', 'error');

        $this->assertSame(1, PasswordReset::where('email', $user->email)->count());
    }

    // --- Mots de passe hors de la session flash ------------------------------------

    public function test_les_mots_de_passe_ne_sont_pas_recopies_dans_la_session(): void
    {
        $user = $this->makeUser();

        // Trois refus différents : mauvais mot de passe actuel, confirmation
        // différente (contrôlée par le contrôleur après validation), mot de passe faible.
        $cas = [
            ['current_password' => 'Mauvais123', 'password' => 'Nouveau123', 'password_confirmation' => 'Nouveau123'],
            ['current_password' => self::MOT_DE_PASSE, 'password' => 'aaaa', 'password_confirmation' => 'aaaa'],
            ['email' => $this->nouvelEmail($user), 'current_password' => 'Mauvais123'],
        ];

        foreach ($cas as $champs) {
            $this->actingAs($user)
                ->post(route('backend.profile.update', $user), $this->formulaire($user, $champs))
                ->assertSessionHas('status', 'error')
                ->assertSessionHasInput('fullname')
                ->assertSessionMissing('_old_input.current_password')
                ->assertSessionMissing('_old_input.password')
                ->assertSessionMissing('_old_input.password_confirmation');
        }
    }

    // --- Date du dernier changement de mot de passe --------------------------------

    public function test_un_changement_de_mot_de_passe_est_date(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['last_password_change_date' => now()->subYear()])->save();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'current_password' => self::MOT_DE_PASSE,
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHas('status', 'success');

        $date = $user->fresh()->last_password_change_date;
        $this->assertNotNull($date);
        $this->assertTrue(\Carbon\Carbon::parse($date)->greaterThan(now()->subMinute()));
    }

    public function test_la_session_courante_reste_ouverte_apres_un_changement_de_mot_de_passe(): void
    {
        $user = $this->makeUser();

        // ⚠️ Pas d'actingAs ici : il garde le MÊME objet utilisateur en mémoire
        // d'une requête à l'autre, et ce test passait alors à tort. On connecte
        // l'utilisateur par la session, comme un vrai navigateur, et on oublie les
        // guards entre deux requêtes pour que l'utilisateur soit relu en base.
        $guard = $this->app['auth']->guard('web');
        $this->withSession([$guard->getName() => $user->getKey()]);

        $this->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'current_password' => self::MOT_DE_PASSE,
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHas('status', 'success');

        $this->app['auth']->forgetGuards();

        // AuthenticateSession compare l'empreinte du mot de passe gardée en
        // session à celle relue en base : si la session avait gardé l'ancienne,
        // l'utilisateur serait renvoyé à l'écran de connexion.
        $this->get(route('backend.profile.edit', $user))->assertOk();
        $this->assertAuthenticated();
        $this->assertSame((string) $user->getKey(), (string) auth()->id());
    }

    // --- Limite d'essais ----------------------------------------------------------

    public function test_les_essais_de_mot_de_passe_sont_limites(): void
    {
        $user = $this->makeUser();
        $emailAvant = $user->email;

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)
                ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                    'email' => $this->nouvelEmail($user),
                    'current_password' => 'Mauvais' . $i . 'A',
                ]))
                ->assertSessionHas('status', 'error');
        }

        // Le 7e essai, même avec le BON mot de passe, est bloqué.
        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $this->nouvelEmail($user),
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertStatus(429);

        $this->assertSame($emailAvant, $user->fresh()->email);
    }

    // --- Recette QA : cas complémentaires ------------------------------------------

    public function test_qa_changer_email_et_mot_de_passe_en_meme_temps(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;
        $nouveau = $this->nouvelEmail($user);
        $this->jeton($ancien);
        $this->jeton($nouveau);
        $user->forceFill(['last_password_change_date' => now()->subYear()])->save();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $nouveau,
                'current_password' => self::MOT_DE_PASSE,
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $frais = $user->fresh();
        $this->assertSame($nouveau, $frais->email);
        $this->assertTrue(Hash::check('Nouveau123', $frais->password));
        $this->assertTrue(\Carbon\Carbon::parse($frais->last_password_change_date)->greaterThan(now()->subMinute()));
        $this->assertSame(0, PasswordReset::whereIn('email', [$ancien, $nouveau])->count());
        Notification::assertSentTo(
            new AnonymousNotifiable(),
            EmailChangedNotification::class,
            function ($n, $c, AnonymousNotifiable $notifiable) use ($ancien, $nouveau) {
                return ($notifiable->routes['mail'] ?? null) === $ancien && $n->nouvelEmail === $nouveau;
            }
        );
    }

    public function test_qa_email_et_mot_de_passe_faible_tout_est_refuse(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;
        $hashAvant = $user->password;
        $this->jeton($ancien);

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $this->nouvelEmail($user),
                'current_password' => self::MOT_DE_PASSE,
                'password' => 'aaaa',
                'password_confirmation' => 'aaaa',
            ]))
            ->assertSessionHas('status', 'error');

        $frais = $user->fresh();
        $this->assertSame($ancien, $frais->email);
        $this->assertSame($hashAvant, $frais->password);
        $this->assertSame(1, PasswordReset::where('email', $ancien)->count());
        Notification::assertNothingSent();
    }

    public function test_qa_email_et_mot_de_passe_avec_mauvais_mot_de_passe_actuel_refuse(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;
        $hashAvant = $user->password;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $this->nouvelEmail($user),
                'current_password' => 'Mauvais123',
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHas('status', 'error');

        $this->assertSame($ancien, $user->fresh()->email);
        $this->assertSame($hashAvant, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    public function test_qa_email_identique_en_casse_differente_exige_le_mot_de_passe(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => strtoupper($ancien),
            ]))
            ->assertSessionHasErrors('current_password')
            ->assertSessionHas('status', 'error');

        $this->assertSame($ancien, $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_qa_email_identique_en_casse_differente_avec_mot_de_passe_accepte(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => strtoupper($ancien),
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertSame(strtoupper($ancien), $user->fresh()->email);
    }

    public function test_qa_email_identique_entoure_d_espaces_n_est_pas_un_changement(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => '  ' . $ancien . '  ',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertSame($ancien, $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_qa_un_echec_d_envoi_de_la_notification_n_empeche_pas_l_enregistrement(): void
    {
        $user = $this->makeUser();
        $ancien = $user->email;
        $nouveau = $this->nouvelEmail($user);
        $this->jeton($ancien);

        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP indisponible'));
        $signales = new \ArrayObject();
        $this->app->instance(
            \Illuminate\Contracts\Debug\ExceptionHandler::class,
            new class($this->app, $signales) extends \App\Exceptions\Handler {
                private $signales;
                public function __construct($app, $signales) { parent::__construct($app); $this->signales = $signales; }
                public function report(\Throwable $e) { $this->signales->append($e); }
            }
        );

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => $nouveau,
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertSame($nouveau, $user->fresh()->email);
        $this->assertSame(0, PasswordReset::where('email', $ancien)->count());
        // L'incident est journalisé (report), pas avalé en silence.
        $this->assertCount(1, $signales);
        $this->assertSame('SMTP indisponible', $signales[0]->getMessage());
    }

    public function test_qa_email_deja_pris_par_un_autre_compte_est_refuse_meme_avec_mot_de_passe(): void
    {
        $user = $this->makeUser();
        $autre = $this->makeUser();
        $ancien = $user->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => strtoupper($autre->email),
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertSessionHasErrors('email');

        $this->assertSame($ancien, $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_qa_mot_de_passe_actuel_seul_sans_changement_ne_modifie_rien(): void
    {
        $user = $this->makeUser();
        $hashAvant = $user->password;
        $user->forceFill(['last_password_change_date' => now()->subYear()])->save();
        $dateAvant = (string) $user->fresh()->last_password_change_date;
        $this->jeton($user->email);

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'success');

        $this->assertSame($hashAvant, $user->fresh()->password);
        $this->assertSame($dateAvant, (string) $user->fresh()->last_password_change_date);
        $this->assertSame(1, PasswordReset::where('email', $user->email)->count());
        Notification::assertNothingSent();
    }

    public function test_qa_erreur_de_validation_ne_recopie_pas_les_mots_de_passe(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), $this->formulaire($user, [
                'email' => 'pas-un-email',
                'current_password' => self::MOT_DE_PASSE,
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ]))
            ->assertSessionHasErrors('email')
            ->assertSessionHasInput('fullname')
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
    }

    public function test_qa_profil_d_un_autre_compte_refuse_meme_avec_son_mot_de_passe(): void
    {
        $user = $this->makeUser();
        $victime = $this->makeUser();
        $emailVictime = $victime->email;

        $this->actingAs($user)
            ->post(route('backend.profile.update', $victime), $this->formulaire($victime, [
                'email' => $this->nouvelEmail($user),
                'current_password' => self::MOT_DE_PASSE,
            ]))
            ->assertForbidden();

        $this->assertSame($emailVictime, $victime->fresh()->email);
        Notification::assertNothingSent();
    }
}
