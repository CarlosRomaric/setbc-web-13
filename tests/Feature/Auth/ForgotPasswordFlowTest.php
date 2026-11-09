<?php

namespace Tests\Feature\Auth;

use App\Jobs\SendSmsJob;
use App\Models\PasswordReset;
use App\Notifications\Password\PasswordForgotNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ============================================================================
 *  MOT DE PASSE OUBLIÉ : CE QUI FONCTIONNE ET DOIT LE RESTER
 * ============================================================================
 *
 * Complète PasswordTest sur les cas que celui-ci ne couvrait pas : le rejeu d'un
 * lien, l'invalidation par une nouvelle demande, et surtout l'API mobile (code
 * SMS), qui n'avait aucun test.
 *
 * Ces tests sont VERTS. S'ils passent au rouge, c'est une régression.
 * L'énumération de comptes sur l'API mobile est couverte ici elle aussi.
 */
class ForgotPasswordFlowTest extends TestCase
{
    use ForgotPasswordScenario;

    // ------------------------------------------------------------------------
    // PARCOURS WEB (lien par e-mail)
    // ------------------------------------------------------------------------

    public function test_le_mail_contient_un_lien_qui_ouvre_le_formulaire(): void
    {
        $user = $this->compte();

        $this->post(route('backend.auth.forget'), ['email' => $user->email])->assertRedirect('/');

        $demande = PasswordReset::where('email', $user->email)->firstOrFail();
        $mail = view('emails.password.password-forgot', ['user' => $user, 'passwordReset' => $demande])->render();

        $this->assertStringContainsString('password-reset?token=' . $demande->token, $mail);
        // Une balise mal écrite (<htm) peut déformer le mail dans certaines messageries.
        $this->assertStringContainsString('<html lang="fr"', $mail);
        $this->ouvrirLien($demande->token)->assertOk()->assertSee('Nouveau mot de passe');
    }

    /** Un mail ancien retrouvé par un tiers ne doit plus ouvrir le compte. */
    public function test_une_nouvelle_demande_invalide_l_ancien_lien(): void
    {
        $user = $this->compte();

        $this->post(route('backend.auth.forget'), ['email' => $user->email]);
        $premierJeton = PasswordReset::where('email', $user->email)->value('token');
        $this->post(route('backend.auth.forget'), ['email' => $user->email]);

        $this->assertSame(1, PasswordReset::where('email', $user->email)->count());
        $this->reinitialiser($premierJeton)->assertNotFound();
        $this->assertTrue(Hash::check($this->ancienMotDePasse, $user->fresh()->password));
    }

    public function test_un_lien_ne_sert_qu_une_seule_fois(): void
    {
        $user = $this->compte();
        $jeton = $this->jeton($user);

        $this->reinitialiser($jeton)->assertRedirect('/');
        $this->reinitialiser($jeton, 'Pirate12345')->assertNotFound();

        $this->assertTrue(Hash::check($this->nouveauMotDePasse, $user->fresh()->password));
    }

    /** Le bord intérieur de la fenêtre de 24 h : le lien doit encore marcher. */
    public function test_un_lien_de_23h59_est_accepte(): void
    {
        $user = $this->compte();

        $this->reinitialiser($this->jeton($user, Carbon::now()->subMinutes(1439)))
            ->assertSessionHas('status', 'success');
    }

    public function test_un_email_vide_est_refuse(): void
    {
        $this->post(route('backend.auth.forget'), ['email' => ''])->assertSessionHasErrors('email');
    }

    /** Un champ envoyé en tableau (email[]=…) est une requête forgée : pas de 500. */
    public function test_un_email_envoye_en_tableau_ne_plante_pas(): void
    {
        $reponse = $this->post(route('backend.auth.forget'), ['email' => ['a@exemple.ci']]);

        $this->assertLessThan(500, $reponse->getStatusCode());
    }

    /** MAJUSCULES ou minuscules : c'est la même personne, donc une seule demande. */
    public function test_une_casse_differente_ne_cree_pas_de_doublon(): void
    {
        $user = $this->compte(['email' => 'qa.casse' . uniqid() . '@exemple.ci']);

        $this->post(route('backend.auth.forget'), ['email' => $user->email]);
        $this->post(route('backend.auth.forget'), ['email' => strtoupper($user->email)]);

        $this->assertSame(1, PasswordReset::where('email', $user->email)->count());
    }

    /**
     * Le mail part par la file Redis, visible dans Horizon. L'empreinte du mot de
     * passe ne doit pas y voyager : la notification ne transporte qu'une référence
     * vers le modèle, rechargé ensuite par le worker.
     */
    public function test_la_file_d_attente_ne_transporte_pas_l_empreinte_du_mot_de_passe(): void
    {
        $user = $this->compte();

        $charge = serialize(new PasswordForgotNotification(
            $user,
            new PasswordReset(['email' => $user->email, 'token' => 'x'])
        ));

        $this->assertStringNotContainsString($user->password, $charge);
    }

    // ------------------------------------------------------------------------
    // API MOBILE (code SMS)
    // ------------------------------------------------------------------------

    public function test_la_demande_de_code_envoie_un_sms(): void
    {
        $user = $this->compte();

        $this->getJson('/api/v1/phone-code/' . $user->phone)->assertOk();

        Queue::assertPushed(SendSmsJob::class);
        $this->assertDatabaseHas('phone_codes', ['phone' => $user->phone]);
    }

    public function test_un_code_valide_change_le_mot_de_passe_une_seule_fois(): void
    {
        $user = $this->compte();
        $code = $this->codeSms($user);

        $this->postJson('/api/v1/password/reset', [
            'id' => $user->id, 'code' => $code, 'password' => $this->nouveauMotDePasse,
        ])->assertOk();
        $this->assertTrue(Hash::check($this->nouveauMotDePasse, $user->fresh()->password));

        $this->postJson('/api/v1/password/reset', [
            'id' => $user->id, 'code' => $code, 'password' => 'Pirate12345',
        ])->assertStatus(400);
    }

    // ------------------------------------------------------------------------
    // ÉNUMÉRATION : l'API ne doit pas révéler quels comptes existent
    // ------------------------------------------------------------------------

    public function test_l_api_forgot_repond_pareil_pour_un_compte_connu_ou_inconnu(): void
    {
        $user = $this->compte();

        $connu = $this->postJson('/api/v1/password/forgot', ['email' => $user->email]);
        $inconnu = $this->postJson('/api/v1/password/forgot', ['email' => 'personne@exemple.ci']);

        $connu->assertOk();
        $this->assertSame($connu->getContent(), $inconnu->assertOk()->getContent());
        $this->assertFalse(PasswordReset::where('email', 'personne@exemple.ci')->exists());
    }

    public function test_l_api_phone_code_repond_pareil_pour_un_compte_connu_ou_inconnu(): void
    {
        $user = $this->compte();

        $connu = $this->getJson('/api/v1/phone-code/' . $user->phone);
        $inconnu = $this->getJson('/api/v1/phone-code/0100000000');

        $connu->assertOk();
        $this->assertSame($connu->getContent(), $inconnu->assertOk()->getContent());
        Queue::assertPushed(SendSmsJob::class, 1);
    }

    /** Un compte sans droit au SMS répond pareil, mais ne reçoit aucun code. */
    public function test_un_compte_non_eligible_ne_recoit_pas_de_code(): void
    {
        $user = \App\Models\User::factory()->create(['phone' => '0512345678']);

        $this->getJson('/api/v1/phone-code/' . $user->phone)->assertOk();

        Queue::assertNotPushed(SendSmsJob::class);
    }

    /**
     * La base ignore les espaces de fin : « 0701… » et « 0701…%20 » désignent le
     * même agent, mais le compteur y voyait deux numéros différents.
     *
     * @dataProvider numerosDeguises
     */
    public function test_un_numero_deguise_ne_declenche_aucun_sms(string $suffixe): void
    {
        $user = $this->compte();

        $this->getJson('/api/v1/phone-code/' . $user->phone . $suffixe)->assertOk();

        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function numerosDeguises(): array
    {
        return ['espace final' => ['%20'], 'caractère invisible' => ['%E2%80%8B']];
    }

    /** Le cycle « 5 faux codes, code détruit, nouveau code » ne doit pas repartir. */
    public function test_un_code_detruit_n_est_pas_regenere_par_un_espace(): void
    {
        $user = $this->compte();
        $this->codeSms($user);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/phone-code/verify', ['phone' => $user->phone, 'code' => '00000']);
        }

        $this->getJson('/api/v1/phone-code/' . $user->phone . '%20')->assertOk();

        $this->assertFalse(\App\Models\PhoneCode::where('phone', $user->phone)->exists());
    }

    /** Si seuls les comptes connus se bloquaient, le blocage les dénoncerait. */
    public function test_un_numero_inconnu_est_bloque_comme_un_numero_connu(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->getJson('/api/v1/phone-code/0100000001')->assertOk();
        }

        $this->getJson('/api/v1/phone-code/0100000001')->assertStatus(422);
    }

    /**
     * Le cas à ne jamais perdre : l'identifiant est envoyé par le client, seul le
     * lien entre le code et le téléphone du compte empêche de viser quelqu'un d'autre.
     */
    public function test_le_code_d_un_autre_utilisateur_est_refuse(): void
    {
        $victime = $this->compte();
        $attaquant = $this->compte();
        $code = $this->codeSms($attaquant);

        $this->postJson('/api/v1/password/reset', [
            'id' => $victime->id, 'code' => $code, 'password' => $this->nouveauMotDePasse,
        ])->assertStatus(400);

        $this->assertTrue(Hash::check($this->ancienMotDePasse, $victime->fresh()->password));
    }

    public function test_un_code_de_plus_de_24h_est_refuse_a_la_reinitialisation(): void
    {
        $user = $this->compte();
        $code = $this->codeSms($user, Carbon::now()->subMinutes(1441));

        $this->postJson('/api/v1/password/reset', [
            'id' => $user->id, 'code' => $code, 'password' => $this->nouveauMotDePasse,
        ])->assertStatus(400);
    }

    public function test_une_reinitialisation_sans_code_est_refusee(): void
    {
        $user = $this->compte();

        $this->postJson('/api/v1/password/reset', [
            'id' => $user->id, 'password' => $this->nouveauMotDePasse,
        ])->assertStatus(400);

        $this->assertTrue(Hash::check($this->ancienMotDePasse, $user->fresh()->password));
    }

    /** Plafond général de l'API : au plus 60 appels par minute. */
    public function test_la_verification_de_code_respecte_le_plafond_general_de_l_api(): void
    {
        $user = $this->compte();
        $this->codeSms($user);

        $acceptes = 0;
        for ($essai = 0; $essai < 65; $essai++) {
            $statut = $this->postJson('/api/v1/phone-code/verify', [
                'phone' => $user->phone, 'code' => '00000',
            ])->getStatusCode();

            if ($statut === 429) {
                break;
            }
            $acceptes++;
        }

        $this->assertLessThanOrEqual(60, $acceptes);
    }

    // ------------------------------------------------------------------------
    // DÉFAUTS CORRIGÉS (recette du 09/11/2026) : ILS NE DOIVENT PAS REVENIR
    // ------------------------------------------------------------------------

    /** Le correctif de la force brute : le bon code arrive trop tard. */
    public function test_cinq_codes_faux_detruisent_le_code(): void
    {
        $user = $this->compte();
        $code = $this->codeSms($user);

        for ($essai = 0; $essai < 5; $essai++) {
            $this->postJson('/api/v1/phone-code/verify', ['phone' => $user->phone, 'code' => '00000'])
                ->assertStatus(400);
        }

        $this->postJson('/api/v1/phone-code/verify', ['phone' => $user->phone, 'code' => $code])
            ->assertStatus(400);
        $this->assertDatabaseMissing('phone_codes', ['phone' => $user->phone]);
    }

    /** Password/reset accepte aussi un code : il doit partager le même compteur. */
    public function test_les_echecs_sur_la_reinitialisation_comptent_aussi(): void
    {
        $user = $this->compte();
        $this->codeSms($user);

        for ($essai = 0; $essai < 5; $essai++) {
            $this->postJson('/api/v1/password/reset', [
                'id' => $user->id, 'code' => '00000', 'password' => $this->nouveauMotDePasse,
            ])->assertStatus(400);
        }

        $this->assertDatabaseMissing('phone_codes', ['phone' => $user->phone]);
        $this->assertTrue(Hash::check($this->ancienMotDePasse, $user->fresh()->password));
    }

    public function test_une_nouvelle_demande_redonne_tous_les_essais(): void
    {
        $user = $this->compte();
        $this->getJson('/api/v1/phone-code/' . $user->phone)->assertOk();

        for ($essai = 0; $essai < 4; $essai++) {
            $this->postJson('/api/v1/phone-code/verify', ['phone' => $user->phone, 'code' => '00000']);
        }

        $this->getJson('/api/v1/phone-code/' . $user->phone)->assertOk();
        $this->postJson('/api/v1/phone-code/verify', ['phone' => $user->phone, 'code' => '00000']);

        $this->assertDatabaseHas('phone_codes', ['phone' => $user->phone]);
    }

    /** Sans ce plafond, détruire le code ne servirait à rien : on en redemanderait. */
    public function test_les_demandes_de_code_sont_plafonnees_a_cinq_par_numero(): void
    {
        $user = $this->compte();

        for ($demande = 0; $demande < 5; $demande++) {
            $this->getJson('/api/v1/phone-code/' . $user->phone)->assertOk();
        }

        $this->getJson('/api/v1/phone-code/' . $user->phone)->assertStatus(422);
    }

    /** Le numéro est dans l'URL : le compteur ne doit pas être partagé par IP. */
    public function test_le_blocage_d_un_numero_ne_touche_pas_les_autres_numeros(): void
    {
        $agentA = $this->compte();
        $agentB = $this->compte();

        for ($demande = 0; $demande < 7; $demande++) {
            $this->getJson('/api/v1/phone-code/' . $agentA->phone);
        }

        $this->getJson('/api/v1/phone-code/' . $agentB->phone)->assertOk();
    }

    public function test_verify_refuse_un_code_expire(): void
    {
        $user = $this->compte();
        $code = $this->codeSms($user, Carbon::now()->subDays(30));

        $this->postJson('/api/v1/phone-code/verify', [
            'phone' => $user->phone, 'code' => $code,
        ])->assertStatus(400);
    }

    /** Sans limite, ce formulaire public permet d'inonder une boîte et de saturer SES. */
    public function test_le_formulaire_public_est_limite_en_debit(): void
    {
        $user = $this->compte();

        for ($demande = 0; $demande < 3; $demande++) {
            $this->post(route('backend.auth.forget'), ['email' => $user->email])->assertRedirect('/');
        }

        $this->post(route('backend.auth.forget'), ['email' => $user->email])
            ->assertStatus(429)
            ->assertSee('Trop de demandes');
    }

    /** Sans type="password", le mot de passe s'affiche et se mémorise en clair. */
    public function test_les_champs_du_nouveau_mot_de_passe_sont_masques(): void
    {
        $user = $this->compte();

        $html = $this->ouvrirLien($this->jeton($user))->getContent();

        $this->assertSame(2, preg_match_all('/<input[^>]*type="password"/s', $html));
    }

    /** Avant : formulaire normal, puis page 404 une fois qu'il était rempli. */
    public function test_un_lien_invalide_le_dit_des_l_ouverture(): void
    {
        $this->ouvrirLien('inexistant')
            ->assertSee('Le lien a expiré')
            ->assertDontSee('name="password"', false);
    }

    /** diffInHours tronquait : 24 h 59 valait « 24 », qui n'est pas « > 24 ». */
    public function test_un_lien_de_24h30_est_refuse_comme_annonce_dans_le_mail(): void
    {
        $user = $this->compte();

        $this->reinitialiser($this->jeton($user, Carbon::now()->subMinutes(1470)));

        $this->assertTrue(Hash::check($this->ancienMotDePasse, $user->fresh()->password));
    }

    public function test_un_lien_expire_ne_parle_pas_de_compte_introuvable(): void
    {
        $user = $this->compte();

        $this->reinitialiser($this->jeton($user, Carbon::now()->subHours(30)));

        $this->assertStringNotContainsString('Compte introuvable', (string) session('message'));
    }

    /** Le mot de passe provisoire a été remplacé : plus besoin de le changer encore. */
    public function test_la_reinitialisation_leve_la_premiere_activation(): void
    {
        $user = $this->compte(['first_activation' => 1]);

        $this->reinitialiser($this->jeton($user));

        $this->assertFalse((bool) $user->fresh()->first_activation);
    }

    public function test_un_mot_de_passe_envoye_en_tableau_ne_plante_pas(): void
    {
        $user = $this->compte();

        $reponse = $this->post(route('backend.auth.restore'), [
            'token' => $this->jeton($user),
            'password' => ['x'],
            'password_confirmation' => ['x'],
        ]);

        $this->assertLessThan(500, $reponse->getStatusCode());
    }

    public function test_un_jeton_envoye_en_tableau_ne_plante_pas(): void
    {
        $this->assertLessThan(500, $this->get('/password-reset?token[]=x')->getStatusCode());
    }
}
