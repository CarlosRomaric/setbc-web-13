<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Changer son mot de passe DEPUIS LE WEB coupe les jetons de l'API.
 *
 * Un jeton mobile volé ne redemande jamais le mot de passe : sans cette coupure,
 * il restait valable après que le titulaire avait changé son mot de passe. Le
 * navigateur utilisé, lui, reste connecté (« se souvenir de moi » intact).
 *
 * Trois écrans web le permettent : Profil, « Changer le mot de passe », « Accès ».
 */
class ChangementMotDePasseWebRevoqueJetonsApiTest extends TestCase
{
    use DatabaseTransactions;

    private const ANCIEN = 'Ancien123';
    private const NOUVEAU = 'Nouveau123';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function compte(): User
    {
        return User::factory()->create([
            'password' => Hash::make(self::ANCIEN),
            'is_active' => 1,
            'first_activation' => 0,
            'remember_token' => 'jeton-se-souvenir-de-moi',
        ]);
    }

    /** Pose un jeton d'accès et son jeton de renouvellement, encore valables. */
    private function jetonApi(User $user): string
    {
        $id = Str::random(80);

        DB::table('oauth_access_tokens')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'client_id' => (string) Str::uuid(),
            'name' => 'test',
            'scopes' => '[]',
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        DB::table('oauth_refresh_tokens')->insert([
            'id' => Str::random(80),
            'access_token_id' => $id,
            'revoked' => false,
            'expires_at' => now()->addYear(),
        ]);

        return $id;
    }

    private function assertJetonRevoque(string $id, bool $revoque = true): void
    {
        $this->assertSame($revoque, (bool) DB::table('oauth_access_tokens')->where('id', $id)->value('revoked'));
        $this->assertSame($revoque, (bool) DB::table('oauth_refresh_tokens')->where('access_token_id', $id)->value('revoked'));
    }

    /** Les trois écrans, avec le formulaire que chacun poste. */
    public function ecrans(): array
    {
        return [
            'Profil' => ['profil'],
            'Changer le mot de passe' => ['changePassword'],
            'Accès' => ['acces'],
        ];
    }

    private function changer(
        string $ecran,
        User $user,
        string $ancien = self::ANCIEN,
        string $nouveau = self::NOUVEAU,
        ?string $confirmation = null
    ) {
        $confirmation = $confirmation ?? $nouveau;

        $this->actingAs($user);

        switch ($ecran) {
            case 'profil':
                return $this->post(route('backend.profile.update', $user), [
                    'fullname' => 'Jean Dupont',
                    'email' => $user->email,
                    'job' => 'Gestionnaire',
                    'current_password' => $ancien,
                    'password' => $nouveau,
                    'password_confirmation' => $confirmation,
                ]);
            case 'changePassword':
                return $this->post(route('backend.changePassword'), [
                    'oldPassword' => $ancien,
                    'password' => $nouveau,
                    'password_confirmation' => $confirmation,
                ]);
            case 'acces':
                return $this->post(route('backend.users.update_password'), [
                    'older_password' => $ancien,
                    'password' => $nouveau,
                    'password_confirmation' => $confirmation,
                ]);
        }

        throw new \InvalidArgumentException($ecran);
    }

    /** @dataProvider ecrans */
    public function test_un_changement_reussi_revoque_les_jetons_api_du_compte(string $ecran): void
    {
        $user = $this->compte();
        $jeton1 = $this->jetonApi($user);
        $jeton2 = $this->jetonApi($user);

        $this->changer($ecran, $user);

        $this->assertTrue(Hash::check(self::NOUVEAU, $user->fresh()->password), 'le mot de passe doit avoir changé');
        $this->assertJetonRevoque($jeton1);
        $this->assertJetonRevoque($jeton2);
    }

    /** @dataProvider ecrans */
    public function test_les_jetons_d_un_autre_compte_restent_valables(string $ecran): void
    {
        $user = $this->compte();
        $autre = $this->compte();
        $jetonAutre = $this->jetonApi($autre);

        $this->changer($ecran, $user);

        $this->assertJetonRevoque($jetonAutre, false);
    }

    /** @dataProvider ecrans */
    public function test_un_changement_refuse_ne_revoque_rien(string $ecran): void
    {
        $user = $this->compte();
        $jeton = $this->jetonApi($user);

        $this->changer($ecran, $user, 'Mauvais123');

        $this->assertTrue(Hash::check(self::ANCIEN, $user->fresh()->password));
        $this->assertJetonRevoque($jeton, false);
    }

    /** @dataProvider ecrans */
    public function test_le_se_souvenir_de_moi_du_navigateur_est_conserve(string $ecran): void
    {
        $user = $this->compte();

        $this->changer($ecran, $user);

        $this->assertSame('jeton-se-souvenir-de-moi', $user->fresh()->getRememberToken());
    }

    public function test_changer_seulement_son_email_ne_revoque_rien(): void
    {
        $user = $this->compte();
        $jeton = $this->jetonApi($user);

        $this->actingAs($user)
            ->post(route('backend.profile.update', $user), [
                'fullname' => 'Jean Dupont',
                'email' => 'nouvel.' . $user->id . '@example.test',
                'job' => 'Gestionnaire',
                'current_password' => self::ANCIEN,
            ])
            ->assertSessionHas('status', 'success');

        $this->assertJetonRevoque($jeton, false);
    }

    /** @dataProvider ecrans */
    public function test_un_mot_de_passe_faible_refuse_ne_revoque_rien(string $ecran): void
    {
        $user = $this->compte();
        $jeton = $this->jetonApi($user);

        // Ni majuscule ni chiffre : refusé par PasswordPolicy sur les trois écrans.
        $this->changer($ecran, $user, self::ANCIEN, 'faiblefaible');

        $this->assertTrue(Hash::check(self::ANCIEN, $user->fresh()->password));
        $this->assertJetonRevoque($jeton, false);
    }

    /** @dataProvider ecrans */
    public function test_une_confirmation_differente_ne_revoque_rien(string $ecran): void
    {
        $user = $this->compte();
        $jeton = $this->jetonApi($user);

        $this->changer($ecran, $user, self::ANCIEN, self::NOUVEAU, 'Autre1234');

        $this->assertTrue(Hash::check(self::ANCIEN, $user->fresh()->password));
        $this->assertJetonRevoque($jeton, false);
    }

    /** @dataProvider ecrans */
    public function test_la_session_web_courante_reste_ouverte_apres_le_changement(string $ecran): void
    {
        $user = $this->compte();
        $this->jetonApi($user);

        // Session ouverte avec l'empreinte de l'ancien mot de passe, comme en vrai.
        $this->withSession(['password_hash_web' => $user->password]);

        $reponse = $this->changer($ecran, $user);

        $this->assertTrue(Hash::check(self::NOUVEAU, $user->fresh()->password));
        $reponse->assertSessionHas('password_hash_web', $user->fresh()->password);

        // Page suivante : pas de renvoi vers la connexion.
        $this->get(route('backend.auth.changePassword'))->assertOk();
    }

    public function test_un_jeton_deja_revoque_ou_expire_reste_revoque(): void
    {
        $user = $this->compte();
        $jeton = $this->jetonApi($user);
        DB::table('oauth_access_tokens')->where('id', $jeton)->update(['revoked' => true, 'expires_at' => now()->subDay()]);

        $this->changer('changePassword', $user);

        $this->assertJetonRevoque($jeton);
    }

    /**
     * Mot de passe et coupure des jetons forment un tout : si la coupure échoue,
     * le nouveau mot de passe n'est pas enregistré (sinon les jetons resteraient
     * actifs alors que l'utilisateur croit avoir tout sécurisé).
     *
     * @dataProvider ecrans
     */
    public function test_si_la_coupure_des_jetons_echoue_le_mot_de_passe_n_est_pas_change(string $ecran): void
    {
        $user = $this->compte();
        $this->withoutExceptionHandling();

        $this->app->instance(\App\Services\Auth\UserAccessRevoker::class, new class extends \App\Services\Auth\UserAccessRevoker {
            public function revokeApiTokens(User $user): void
            {
                throw new \RuntimeException('base indisponible');
            }
        });

        try {
            $this->changer($ecran, $user);
            $this->fail('L\'exception aurait dû remonter.');
        } catch (\RuntimeException $e) {
            $this->assertSame('base indisponible', $e->getMessage());
        }

        $this->assertTrue(Hash::check(self::ANCIEN, $user->fresh()->password));
    }

    /** @dataProvider ecrans */
    public function test_le_changement_est_date_sur_chaque_ecran(string $ecran): void
    {
        $user = $this->compte();
        $user->forceFill(['last_password_change_date' => now()->subYear()])->save();

        $this->changer($ecran, $user);

        $this->assertTrue(
            \Carbon\Carbon::parse($user->fresh()->last_password_change_date)->greaterThan(now()->subMinute())
        );
    }
}
