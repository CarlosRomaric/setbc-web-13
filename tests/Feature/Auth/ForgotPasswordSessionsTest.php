<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  APRÈS UN MOT DE PASSE OUBLIÉ, PLUS PERSONNE NE RESTE CONNECTÉ
 * ============================================================================
 *
 * Quelqu'un réinitialise souvent son mot de passe parce qu'on le lui a volé.
 * Changer le mot de passe ne suffit alors pas : le voleur garde sa session web
 * et ses jetons mobiles, qui ne redemandent jamais le mot de passe.
 *
 * Un jeton Passport se teste ici directement en base : ce qui nous intéresse est
 * sa colonne « revoked », que Passport consulte à chaque appel de l'API.
 */
class ForgotPasswordSessionsTest extends TestCase
{
    use ForgotPasswordScenario;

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

    public function test_le_lien_web_revoque_tous_les_jetons_du_compte(): void
    {
        $user = $this->compte();
        $telephone = $this->jetonApi($user);
        $tablette = $this->jetonApi($user);

        $this->reinitialiser($this->jeton($user))->assertRedirect('/');

        $this->assertJetonRevoque($telephone);
        $this->assertJetonRevoque($tablette);
    }

    public function test_le_jeton_d_un_autre_compte_reste_valable(): void
    {
        $user = $this->compte();
        $collegue = $this->jetonApi($this->compte());

        $this->reinitialiser($this->jeton($user));

        $this->assertJetonRevoque($collegue, false);
    }

    /** Sans cela, le cookie « se souvenir de moi » rouvrirait une session. */
    public function test_le_lien_web_change_le_jeton_se_souvenir_de_moi(): void
    {
        $user = $this->compte();
        $user->setRememberToken('ancien-jeton');
        $user->save();

        $this->reinitialiser($this->jeton($user));

        $this->assertNotSame('ancien-jeton', $user->refresh()->getRememberToken());
    }

    /** Le formulaire ouvert depuis le lien envoyé à l'application mobile. */
    public function test_le_formulaire_mobile_revoque_les_jetons(): void
    {
        $user = $this->compte();
        $jetonApi = $this->jetonApi($user);
        $motDePasse = $this->nouveauMotDePasse;

        $this->post(route('backend.users.password-reset'), [
            'token' => $this->jeton($user),
            'password' => $motDePasse,
            'password_confirmation' => $motDePasse,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check($motDePasse, $user->refresh()->password));
        $this->assertJetonRevoque($jetonApi);
    }

    public function test_le_code_sms_revoque_les_jetons(): void
    {
        $user = $this->compte();
        $jetonApi = $this->jetonApi($user);

        $this->postJson('/api/v1/password/reset', [
            'id' => $user->id,
            'code' => $this->codeSms($user),
            'password' => $this->nouveauMotDePasse,
        ])->assertOk();

        $this->assertJetonRevoque($jetonApi);
    }

    /** Sinon, n'importe qui déconnecterait un agent avec un faux code. */
    public function test_un_code_sms_faux_ne_revoque_rien(): void
    {
        $user = $this->compte();
        $jetonApi = $this->jetonApi($user);
        $bon = $this->codeSms($user);

        $this->postJson('/api/v1/password/reset', [
            'id' => $user->id,
            'code' => $bon === '11111' ? '22222' : '11111',
            'password' => $this->nouveauMotDePasse,
        ])->assertStatus(400);

        $this->assertJetonRevoque($jetonApi, false);
    }

    /**
     * La session retient l'empreinte du mot de passe vu à l'ouverture. Elle ne
     * correspond plus : c'est le cas d'une session ouverte AVANT le changement.
     * Le renvoi doit viser la page de connexion du back-office.
     */
    public function test_une_session_ouverte_avant_le_changement_est_coupee(): void
    {
        $user = $this->compte();

        $this->actingAs($user)
            ->withSession(['password_hash_web' => 'empreinte-de-l-ancien-mot-de-passe'])
            ->get(route('backend.auth.changePassword'))
            ->assertRedirect(route('backend.auth.showLoginForm'));
    }

    /** Une session ancienne, sans empreinte, n'est pas déconnectée au déploiement. */
    public function test_une_session_sans_empreinte_reste_ouverte(): void
    {
        $this->actingAs($this->compte())
            ->get(route('backend.auth.changePassword'))
            ->assertOk()
            ->assertSessionHas('password_hash_web');
    }

    /** Deux agents qui se succèdent sur un même poste : le second reste connecté. */
    public function test_un_autre_compte_sur_le_meme_navigateur_reste_connecte(): void
    {
        $premier = $this->compte();
        $second = $this->compte();

        $this->actingAs($premier)->get(route('backend.auth.changePassword'))->assertOk();
        $this->actingAs($second)->get(route('backend.auth.changePassword'))->assertOk();
    }

    /** Changer SON mot de passe en étant connecté ne doit pas se déconnecter soi-même. */
    public function test_changer_son_mot_de_passe_connecte_garde_la_session(): void
    {
        $user = $this->compte();

        $reponse = $this->actingAs($user)
            ->withSession(['password_hash_web' => $user->password])
            ->post(route('backend.changePassword'), [
                'oldPassword' => $this->ancienMotDePasse,
                'password' => $this->nouveauMotDePasse,
                'password_confirmation' => $this->nouveauMotDePasse,
            ]);

        $reponse->assertRedirect(route('backend.dashboard'));
        $reponse->assertSessionHas('password_hash_web', $user->refresh()->password);
    }
}
