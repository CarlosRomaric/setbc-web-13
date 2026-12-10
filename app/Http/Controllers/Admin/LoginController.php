<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tools\CredentialsTrait;
use App\Http\Controllers\Tools\ThrottlesLogins;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\CredentialResolver;
use App\Services\Auth\LoginGuard;
use Illuminate\Http\Request;

/**
 * ============================================================================
 *  LA CONNEXION À L'ESPACE D'ADMINISTRATION — ET RIEN D'AUTRE
 * ============================================================================
 *
 * Ce fichier faisait 1021 lignes et s'occupait de QUATRE métiers sans rapport :
 * la connexion, les mots de passe, l'inscription des coopératives, et la liste
 * des départements. Il en fait aujourd'hui une centaine, et ne parle plus que de
 * connexion. Les trois autres métiers ont chacun leur contrôleur :
 *
 *      PasswordController            -> changer / réinitialiser un mot de passe
 *      CooperativeSignupController   -> inscription d'une coopérative
 *      DepartementController         -> listes déroulantes liées
 *
 * ----------------------------------------------------------------------------
 *  UN CONTRÔLEUR NE DOIT PAS « RÉFLÉCHIR »
 * ----------------------------------------------------------------------------
 *
 * Retenez ce principe, c'est le plus utile de tout ce refactor. Le rôle d'un
 * contrôleur se limite à trois gestes :
 *
 *      1. lire la requête HTTP (ce que l'utilisateur a envoyé) ;
 *      2. demander à des SERVICES de faire le vrai travail ;
 *      3. traduire le résultat en réponse HTTP (une redirection, un JSON...).
 *
 * Toute la RÉFLEXION — « ce compte a-t-il le droit d'entrer ? » — est confiée à
 * des services (ici LoginGuard et CredentialResolver). Pourquoi ? Parce qu'un
 * contrôleur est pénible à tester : il faut simuler une vraie requête web. Un
 * service, lui, se teste en trois lignes.
 *
 * Regardez la méthode login() plus bas : elle se lit comme une phrase, du haut
 * vers le bas, sans le moindre calcul.
 */
class LoginController extends Controller
{
    /**
     * Deux « traits ». Un trait est un bloc de méthodes tout prêt qu'on greffe
     * dans une classe — une manière de partager du code sans héritage.
     *
     *   CredentialsTrait -> sait quel champ du formulaire porte l'identifiant
     *   ThrottlesLogins  -> compte les tentatives ratées et bloque au bout de 5
     *
     * Ils sont partagés avec le contrôleur de connexion de l'API mobile. C'est
     * d'ailleurs pour ça que la correction du compteur de tentatives (voir plus
     * bas) a réparé les DEUX applications d'un coup.
     */
    use CredentialsTrait, ThrottlesLogins;

    /** Nombre d'essais ratés tolérés avant blocage temporaire du compte. */
    public $maxAttempts = 5;

    /**
     * Durée du blocage, en minutes, une fois le quota épuisé. Passée de 1 à 5
     * (pentest V3/V15) : 5 essais toutes les 5 minutes par identifiant, au lieu
     * de 5 par minute. Le blocage reste temporaire : un tiers qui connaît un
     * identifiant ne peut pas verrouiller le compte durablement.
     */
    public $decayMinutes = 5;

    /** Affiche le formulaire de connexion. */
    public function showLoginForm()
    {
        return view('backend.auth.login');
    }

    /**
     * Traite une tentative de connexion.
     *
     * ----------------------------------------------------------------------------
     *  D'OÙ SORTENT $guard ET $credentials ?
     * ----------------------------------------------------------------------------
     *
     * On ne les crée nulle part, et pourtant ils sont là. C'est Laravel qui les
     * fabrique et nous les remet automatiquement, simplement parce qu'on a écrit
     * leur type dans la signature de la méthode. Ce mécanisme s'appelle
     * l'INJECTION DE DÉPENDANCES, et la recette de fabrication est décrite dans
     * AppServiceProvider.
     *
     * Le gros avantage : dans un test, on peut remettre à la place de $guard un
     * faux objet qui refuse tout le monde, et vérifier que le contrôleur réagit
     * bien. Impossible à faire si on écrivait « new LoginGuard(...) » ici même.
     */
    public function login(LoginRequest $request, LoginGuard $guard, CredentialResolver $credentials)
    {
        // ---- 1. Ce compte a-t-il déjà trop échoué récemment ? ----------------
        //
        // On vérifie AVANT même de regarder le mot de passe. C'est la protection
        // contre l'attaque « par force brute » : essayer des milliers de mots de
        // passe à la suite jusqu'à tomber sur le bon. Au bout de 5 échecs, on
        // bloque, et la machine de l'attaquant n'y peut plus rien.
        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        // ---- 2. Le mot de passe est-il le bon ? (AUTHENTIFICATION) -----------
        //
        // Le formulaire n'a qu'un champ « login », dans lequel l'utilisateur peut
        // mettre son téléphone, son e-mail ou son nom d'utilisateur. Le resolver
        // devine de quoi il s'agit et dit à Laravel dans quelle colonne chercher.
        $identifiants = $credentials->resolve($request->get('login'), $request->get('password'));

        // auth()->attempt() vérifie le mot de passe ET, si c'est bon, ouvre la
        // session. Le second argument gère la case « se souvenir de moi ».
        if (! auth()->attempt($identifiants, $request->has('remember_me'))) {
            return $this->failedLogin($request);
        }

        // ---- 3. Premier passage ? --------------------------------------------
        //
        // Un compte créé par un administrateur reçoit un mot de passe provisoire.
        // Tant qu'il ne l'a pas remplacé, on ne le laisse aller nulle part
        // d'autre. Ce contrôle passe AVANT les règles d'accès ci-dessous : c'est
        // le comportement d'origine, et il est figé par un test.
        if (auth()->user()->first_activation) {
            return redirect()->route('backend.auth.changePassword');
        }

        // ---- 4. A-t-il le droit d'entrer ici ? (AUTORISATION) ----------------
        //
        // Attention à bien distinguer des étapes 2 et 4 : savoir QUI est
        // quelqu'un (son mot de passe est bon) ne dit rien de ce qu'il a le DROIT
        // de faire. Un délégué a un mot de passe parfaitement valide... mais il
        // travaille sur l'application mobile, pas ici.
        //
        // Le garde passe ses règles en revue et renvoie le premier refus, ou null
        // si tout va bien. Ce contrôleur, lui, ignore totalement quelles sont ces
        // règles — et c'est exactement le but recherché.
        $denial = $guard->denialFor(auth()->user());

        if ($denial !== null) {
            return $this->accessDenied($request, $denial->message());
        }

        // ---- 5. Tout est bon : on ouvre ! ------------------------------------

        // Connexion réussie => on efface le compteur d'échecs. Sans cette ligne,
        // quatre erreurs de frappe suivies d'une réussite laisseraient le compteur
        // à 4, et le prochain faux pas bloquerait le compte pour rien.
        $this->clearLoginAttempts($request);

        // Connexion demandée par Claude (serveur MCP) : on renvoie vers l'écran
        // de consentement OAuth, ou vers la proposition à confirmer, qui l'a
        // déclenchée — sinon le parcours s'arrête au tableau de bord. Uniquement
        // pour ces deux adresses : le reste de l'application garde son
        // comportement, toujours le tableau de bord.
        $intended = (string) parse_url((string) $request->session()->get('url.intended', ''), PHP_URL_PATH);
        if ($intended === '/oauth/authorize' || strpos($intended, '/mcp/propositions/') === 0) {
            return redirect()->intended(route('backend.dashboard'));
        }

        return redirect()->route('backend.dashboard');
    }

    /**
     * Mauvais identifiants : on compte l'échec et on annonce ce qu'il reste.
     *
     * ⚠️ C'est ici que se cachait une vraie faille. Le compteur d'échecs est rangé
     * sous une « clé » censée combiner l'identifiant saisi ET l'adresse IP. Or, à
     * cause d'une confusion dans CredentialsTrait::getUsername() (elle renvoyait la
     * VALEUR du champ login au lieu de son NOM), l'identifiant disparaissait de la
     * clé : il ne restait que l'adresse IP.
     *
     * Conséquence, très concrète : tous les comptes se connectant depuis une même
     * IP — typiquement, tout un bureau derrière la même connexion Internet —
     * partageaient UN SEUL compteur de 5 tentatives. Un utilisateur malveillant
     * n'avait qu'à épuiser le quota sur son propre compte pour bloquer tous ses
     * collègues. C'est corrigé, et un test veille désormais à ce que ça ne
     * revienne pas.
     */
    private function failedLogin(Request $request)
    {
        $this->incrementLoginAttempts($request);
        // Compté aussi par adresse IP (middleware login.ip, pentest V3).
        // request() et non $request : $request est le LoginRequest, une COPIE
        // de la requête, dont les attributs ne remontent pas au middleware.
        request()->attributes->set('login_failed', true);

        // Pentest V15 : on n'annonce plus le nombre d'essais restants, qui
        // renseignait l'attaquant sur l'état de la limitation.
        return back()->withInput($request->except('password'))->with([
            'status' => 'error',
            'message' => "Echec de connexion. \n" .
                "Veuillez vérifier vos informations et réessayer.",
        ]);
    }

    /**
     * Le mot de passe était bon, mais une règle refuse l'accès.
     *
     * On DÉCONNECTE : c'est indispensable. auth()->attempt() a déjà ouvert la
     * session à l'étape 2. Sans ce logout(), l'utilisateur repartirait avec une
     * session valide et pourrait accéder au site en tapant simplement une autre
     * adresse dans son navigateur.
     *
     * ⚠️ Le « return » de cette méthode a longtemps été oublié par l'appelant. Sa
     * réponse partait à la poubelle, l'exécution continuait, et l'utilisateur était
     * redirigé vers le tableau de bord... déconnecté. Il rebondissait alors vers le
     * formulaire de connexion, sans jamais voir le message qui lui expliquait
     * pourquoi. Un « return » manquant, et un message d'erreur invisible.
     */
    private function accessDenied(Request $request, string $message)
    {
        auth()->logout();

        return back()->withInput($request->input())->with([
            'status' => 'error',
            'message' => $message,
        ]);
    }
}
