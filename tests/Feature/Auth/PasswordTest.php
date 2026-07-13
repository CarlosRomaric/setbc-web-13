<?php

namespace Tests\Feature\Auth;

use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\Password\PasswordForgotNotification;
use App\Notifications\Password\PasswordResetNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * ============================================================================
 *  TEST DE CARACTÉRISATION DES PARCOURS « MOT DE PASSE »
 * ============================================================================
 *
 * Un test de CARACTÉRISATION, ça veut dire : on écrit des tests qui décrivent ce
 * que le code fait AUJOURD'HUI, sans chercher à savoir si c'est bien ou mal.
 *
 * Pourquoi ? Parce qu'on s'apprête à déplacer ce code dans un autre contrôleur.
 * Ces tests sont un FILET DE SÉCURITÉ : ils sont verts avant le déménagement,
 * ils doivent rester verts après. S'ils passent au rouge, c'est qu'on a changé
 * un comportement sans le vouloir.
 *
 * Trois parcours sont couverts ici :
 *
 *   1. changePassword : l'utilisateur est CONNECTÉ et change son mot de passe.
 *   2. forget         : il a oublié son mot de passe, on lui envoie un e-mail.
 *   3. restore        : il clique sur le lien de l'e-mail et en choisit un nouveau.
 *
 * ⚠️ Ces tests documentent au passage une INCOHÉRENCE bien réelle : « restore »
 *    exige une majuscule et un chiffre, alors que « changePassword » se contente
 *    de 8 caractères quelconques. Deux politiques de mot de passe différentes
 *    dans le même contrôleur. On la fige ici ; on la traitera séparément.
 */
class PasswordTest extends TestCase
{
    use DatabaseTransactions;

    private const ANCIEN_MOT_DE_PASSE = 'ancien123';

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'password' => Hash::make(self::ANCIEN_MOT_DE_PASSE),
            'is_active' => 1,
            'first_activation' => 1,
        ], $attributes));
    }

    // ------------------------------------------------------------------------
    // 1. CHANGEMENT DE MOT DE PASSE (utilisateur déjà connecté)
    // ------------------------------------------------------------------------

    public function test_changement_de_mot_de_passe_reussi(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.changePassword'), [
                'oldPassword' => self::ANCIEN_MOT_DE_PASSE,
                'password' => 'nouveau123',
                'password_confirmation' => 'nouveau123',
            ])
            ->assertRedirect(route('backend.dashboard'))
            ->assertSessionHas('success');

        $user->refresh();

        // Le nouveau mot de passe est bien celui enregistré...
        $this->assertTrue(Hash::check('nouveau123', $user->password));

        // ...et « first_activation » retombe à faux : c'est ce drapeau qui force
        // un utilisateur fraîchement créé à changer son mot de passe provisoire.
        // Une fois le changement fait, il ne doit plus être redirigé ici.
        $this->assertFalse((bool) $user->first_activation);
    }

    public function test_un_ancien_mot_de_passe_faux_est_refuse(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.changePassword'), [
                'oldPassword' => 'ce-n-est-pas-le-bon',
                'password' => 'nouveau123',
                'password_confirmation' => 'nouveau123',
            ])
            ->assertSessionHasErrors('oldPassword');

        // Le mot de passe en base n'a pas bougé.
        $user->refresh();
        $this->assertTrue(Hash::check(self::ANCIEN_MOT_DE_PASSE, $user->password));
    }

    public function test_les_deux_nouveaux_mots_de_passe_doivent_correspondre(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.changePassword'), [
                'oldPassword' => self::ANCIEN_MOT_DE_PASSE,
                'password' => 'nouveau123',
                'password_confirmation' => 'pas-la-meme-chose',
            ])
            ->assertSessionHasErrors('password');
    }

    /**
     * Comportement figé : ici, 8 caractères suffisent. Aucune exigence de
     * majuscule ni de chiffre — contrairement à « restore » (voir plus bas).
     */
    public function test_changement_accepte_un_mot_de_passe_sans_majuscule_ni_chiffre(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.changePassword'), [
                'oldPassword' => self::ANCIEN_MOT_DE_PASSE,
                'password' => 'abcdefgh',
                'password_confirmation' => 'abcdefgh',
            ])
            ->assertRedirect(route('backend.dashboard'));

        $user->refresh();
        $this->assertTrue(Hash::check('abcdefgh', $user->password));
    }

    // ------------------------------------------------------------------------
    // 2. MOT DE PASSE OUBLIÉ (envoi de l'e-mail)
    // ------------------------------------------------------------------------

    public function test_mot_de_passe_oublie_cree_un_jeton_et_notifie_l_utilisateur(): void
    {
        // Notification::fake() intercepte les notifications au lieu de les envoyer
        // pour de vrai. On peut ensuite vérifier « laquelle aurait été envoyée,
        // et à qui » — sans jamais expédier le moindre e-mail.
        Notification::fake();

        $user = $this->makeUser();

        $this->post(route('backend.auth.forget'), ['email' => $user->email])
            ->assertRedirect('/')
            ->assertSessionHas('status', 'success');

        // Un jeton de réinitialisation a bien été créé pour cette adresse.
        $this->assertDatabaseHas('password_resets', ['email' => $user->email]);

        // ⚠️ Le refresh() n'est pas cosmétique, il est OBLIGATOIRE ici.
        // Les identifiants sont des UUID, et une factory laisse l'id sous forme
        // d'objet « paresseux » (LazyUuidFromString). Or assertSentTo() s'en sert
        // comme clé de tableau — ce qu'un objet ne peut pas faire, d'où un
        // plantage. Recharger le modèle depuis la base transforme l'id en simple
        // chaîne de caractères, et l'assertion fonctionne.
        $user->refresh();

        Notification::assertSentTo($user, PasswordForgotNotification::class);
    }

    /**
     * Comportement figé : le site répond « compte introuvable ».
     *
     * ⚠️ Au passage, c'est ce qu'on appelle une « énumération de comptes » : la
     * réponse permet à un inconnu de deviner quelles adresses sont inscrites.
     * Les applications prudentes affichent le même message dans les deux cas.
     * On ne corrige PAS ici : on constate, et on le note.
     */
    public function test_une_adresse_inconnue_annonce_que_le_compte_est_introuvable(): void
    {
        Notification::fake();

        $this->post(route('backend.auth.forget'), ['email' => 'inconnu@exemple.com'])
            ->assertSessionHas('status', 'error');

        Notification::assertNothingSent();
    }

    // ------------------------------------------------------------------------
    // 3. RÉINITIALISATION (clic sur le lien reçu par e-mail)
    // ------------------------------------------------------------------------

    /** Crée un jeton de réinitialisation valide pour cet utilisateur. */
    private function jetonPour(User $user, ?Carbon $creeLe = null): string
    {
        $token = 'jeton-de-test-' . uniqid();

        PasswordReset::create([
            'email' => $user->email,
            'token' => $token,
            'created_at' => $creeLe ?? Carbon::now(),
        ]);

        return $token;
    }

    public function test_reinitialisation_reussie(): void
    {
        Notification::fake();

        $user = $this->makeUser();
        $token = $this->jetonPour($user);

        $this->post(route('backend.auth.restore'), [
            'token' => $token,
            'password' => 'Nouveau123',
            'password_confirmation' => 'Nouveau123',
        ])
            ->assertRedirect('/')
            ->assertSessionHas('status', 'success');

        $user->refresh();
        $this->assertTrue(Hash::check('Nouveau123', $user->password));

        // Le jeton est consommé : il ne doit plus pouvoir resservir.
        $this->assertDatabaseMissing('password_resets', ['email' => $user->email]);

        Notification::assertSentTo($user, PasswordResetNotification::class);
    }

    /**
     * Comportement figé : « restore » impose majuscule + minuscule + chiffre + 8
     * caractères. C'est PLUS strict que changePassword. Voir l'avertissement en
     * tête de fichier.
     *
     * @dataProvider motsDePasseTropFaibles
     */
    public function test_reinitialisation_refuse_un_mot_de_passe_trop_faible(string $motDePasse): void
    {
        $user = $this->makeUser();
        $token = $this->jetonPour($user);

        $this->post(route('backend.auth.restore'), [
            'token' => $token,
            'password' => $motDePasse,
            'password_confirmation' => $motDePasse,
        ])->assertSessionHas('status', 'error');

        // Le mot de passe d'origine est intact.
        $user->refresh();
        $this->assertTrue(Hash::check(self::ANCIEN_MOT_DE_PASSE, $user->password));
    }

    public function motsDePasseTropFaibles(): array
    {
        return [
            'trop court' => ['Ab1'],
            'sans majuscule' => ['abcdefg1'],
            'sans minuscule' => ['ABCDEFG1'],
            'sans chiffre' => ['Abcdefgh'],
        ];
    }

    public function test_reinitialisation_refuse_deux_mots_de_passe_differents(): void
    {
        $user = $this->makeUser();
        $token = $this->jetonPour($user);

        $this->post(route('backend.auth.restore'), [
            'token' => $token,
            'password' => 'Nouveau123',
            'password_confirmation' => 'Different123',
        ])->assertSessionHas('status', 'error');
    }

    /** Un jeton vieux de plus de 24 h n'est plus valable. */
    public function test_un_jeton_expire_est_refuse(): void
    {
        $user = $this->makeUser();
        $token = $this->jetonPour($user, Carbon::now()->subHours(25));

        $this->post(route('backend.auth.restore'), [
            'token' => $token,
            'password' => 'Nouveau123',
            'password_confirmation' => 'Nouveau123',
        ])->assertSessionHas('status', 'error');

        $user->refresh();
        $this->assertTrue(Hash::check(self::ANCIEN_MOT_DE_PASSE, $user->password));
    }
}
