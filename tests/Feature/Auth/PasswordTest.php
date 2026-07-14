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
 * ----------------------------------------------------------------------------
 *  CES TESTS ONT DEPUIS CHANGÉ DE RÔLE
 * ----------------------------------------------------------------------------
 *
 * Écrits d'abord pour FIGER l'existant le temps du déménagement, ils ont ensuite
 * servi à valider deux corrections décidées :
 *
 *   1. Les deux parcours appliquent désormais la MÊME politique de mot de passe
 *      (App\Services\Auth\PasswordPolicy). Auparavant, « restore » exigeait une
 *      majuscule et un chiffre, mais « changePassword » se contentait de 8
 *      caractères quelconques : la règle stricte était contournable en passant
 *      simplement par son profil.
 *
 *   2. « Mot de passe oublié » répond la même chose, que l'adresse existe ou non
 *      (protection contre l'énumération de comptes).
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
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
            ])
            ->assertRedirect(route('backend.dashboard'))
            ->assertSessionHas('success');

        $user->refresh();

        // Le nouveau mot de passe est bien celui enregistré...
        $this->assertTrue(Hash::check('Nouveau123', $user->password));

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
                'password' => 'Nouveau123',
                'password_confirmation' => 'Nouveau123',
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
                'password' => 'Nouveau123',
                'password_confirmation' => 'pas-la-meme-chose',
            ])
            ->assertSessionHasErrors('password');
    }

    /**
     * Le changement depuis le profil applique désormais la MÊME politique que la
     * réinitialisation par e-mail (PasswordPolicy).
     *
     * Avant, ce parcours acceptait n'importe quels 8 caractères : la règle stricte
     * de « restore » était donc contournable en passant simplement par son profil.
     *
     * @dataProvider motsDePasseTropFaibles
     */
    public function test_changement_refuse_un_mot_de_passe_trop_faible(string $motDePasse): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('backend.changePassword'), [
                'oldPassword' => self::ANCIEN_MOT_DE_PASSE,
                'password' => $motDePasse,
                'password_confirmation' => $motDePasse,
            ])
            ->assertSessionHasErrors('password');

        // Le mot de passe n'a pas été remplacé.
        $user->refresh();
        $this->assertTrue(Hash::check(self::ANCIEN_MOT_DE_PASSE, $user->password));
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
     * Une adresse INCONNUE reçoit exactement la même réponse qu'une adresse connue.
     *
     * C'est la protection contre « l'énumération de comptes » : si le site
     * répondait « compte introuvable », n'importe qui pourrait essayer des adresses
     * à la chaîne sur ce formulaire PUBLIC et dresser la liste des utilisateurs
     * inscrits — de quoi préparer ensuite des e-mails de hameçonnage crédibles.
     *
     * Ce test compare les DEUX réponses et exige qu'elles soient identiques. Si
     * quelqu'un réintroduit un jour un message distinct, il devient rouge.
     */
    public function test_une_adresse_inconnue_donne_exactement_la_meme_reponse_qu_une_adresse_connue(): void
    {
        Notification::fake();

        $connu = $this->makeUser();

        // Réponse pour une adresse QUI EXISTE.
        $this->post(route('backend.auth.forget'), ['email' => $connu->email]);
        $reponseConnue = [session('status'), session('message')];

        $this->flushSession();

        // Réponse pour une adresse QUI N'EXISTE PAS.
        $this->post(route('backend.auth.forget'), ['email' => 'inconnu@exemple.com'])
            ->assertRedirect('/');
        $reponseInconnue = [session('status'), session('message')];

        // Aucun indice ne filtre : même statut, même message, mot pour mot.
        $this->assertSame($reponseConnue, $reponseInconnue);

        // Et bien sûr, aucun e-mail n'est parti pour l'adresse inconnue : on ne
        // notifie qu'un seul utilisateur en tout, celui qui existe vraiment.
        Notification::assertSentTimes(PasswordForgotNotification::class, 1);

        // Aucun jeton n'a été créé pour l'adresse inconnue.
        $this->assertDatabaseMissing('password_resets', ['email' => 'inconnu@exemple.com']);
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
