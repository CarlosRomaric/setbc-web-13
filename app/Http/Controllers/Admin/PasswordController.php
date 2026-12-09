<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Password\ForgotPasswordRequest;
use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\Password\PasswordForgotNotification;
use App\Notifications\Password\PasswordResetNotification;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\UserAccessRevoker;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  TOUT CE QUI TOUCHE AU MOT DE PASSE
 * ============================================================================
 *
 * Ce fichier n'existait pas : ces méthodes vivaient dans LoginController, qui
 * faisait à lui seul QUATRE métiers différents (connexion, mots de passe,
 * inscription des coopératives, liste des départements). Un fichier de 1000
 * lignes que plus personne n'osait toucher.
 *
 * On applique ici le principe le plus simple — et le plus utile — de SOLID :
 * UNE CLASSE = UNE RESPONSABILITÉ (le « S », pour Single Responsibility).
 *
 * Le test pour savoir si c'est respecté : essayez de décrire la classe en une
 * phrase, SANS utiliser le mot « et ». Ici : « elle gère le mot de passe d'un
 * utilisateur ». Ça passe. L'ancien LoginController, lui, aurait donné : « elle
 * gère la connexion ET les mots de passe ET l'inscription ET les départements ».
 *
 * Le bénéfice est très concret : quand un bug touche le mot de passe, on sait
 * où regarder, et on est sûr de ne rien casser d'autre en le corrigeant.
 *
 * ----------------------------------------------------------------------------
 *  LES TROIS PARCOURS, À NE PAS CONFONDRE
 * ----------------------------------------------------------------------------
 *
 *   changePassword : je suis CONNECTÉ, je connais mon mot de passe, j'en veux
 *                    un autre. (Je dois donner l'ancien pour prouver que c'est
 *                    bien moi devant l'écran, et pas quelqu'un qui a profité de
 *                    ma session restée ouverte.)
 *
 *   forget         : je NE SUIS PAS connecté, j'ai oublié mon mot de passe.
 *                    On m'envoie un e-mail contenant un jeton (un long code
 *                    aléatoire, valable 24 h).
 *
 *   restore        : j'ai cliqué sur le lien reçu. Le jeton prouve que j'ai bien
 *                    accès à la boîte mail du compte, donc que je suis bien son
 *                    propriétaire. Je choisis un nouveau mot de passe.
 */
class PasswordController extends Controller
{
    /** Affiche simplement le formulaire de changement de mot de passe. */
    public function showChangePassword()
    {
        return view('backend.auth.changePassword');
    }

    /**
     * L'utilisateur est connecté et change lui-même son mot de passe.
     *
     * C'est aussi ce parcours qui est imposé à la toute première connexion : un
     * compte créé par un administrateur reçoit un mot de passe provisoire, et le
     * drapeau « first_activation » force son remplacement avant d'aller plus loin.
     */
    public function changePassword(Request $request, PasswordPolicy $policy, UserAccessRevoker $revoker)
    {
        $rules = [
            'oldPassword' => 'required',
            'password' => 'required|confirmed',
        ];

        // Les messages par défaut de Laravel sont en anglais : on fournit les
        // nôtres, en français, pour les erreurs que l'utilisateur peut réellement
        // rencontrer.
        //
        // La règle « confirmed » est une convention de Laravel : elle vérifie
        // automatiquement que le champ « password » est identique au champ
        // « password_confirmation » du formulaire. Il n'y a rien à coder.
        $messages = [
            'oldPassword.required' => 'Le mot de passe actuel est obligatoire',
            "password.confirmed" => "Les nouveaux mots de passe saisis ne correspondent pas. Veuillez réessayer."
        ];

        // Si la validation échoue, validate() interrompt TOUT ici et renvoie
        // l'utilisateur au formulaire avec les erreurs. Le code en dessous n'est
        // jamais atteint : inutile de prévoir un « else ».
        $request->validate($rules, $messages);

        // La solidité du mot de passe n'est plus jugée ici : c'est PasswordPolicy
        // qui décide, et c'est la MÊME classe qui juge la réinitialisation par
        // e-mail (méthode restore() plus bas).
        //
        // Auparavant, ce parcours se contentait de « min:8 » — n'importe quels 8
        // caractères — alors que la réinitialisation exigeait majuscule + chiffre.
        // Un utilisateur pouvait donc contourner la règle stricte en passant tout
        // simplement par son profil.
        if (! $policy->isValid($request->get('password'))) {
            return redirect()->back()->withErrors(['password' => PasswordPolicy::MESSAGE]);
        }

        // L'annotation @var indique aux outils d'analyse qu'il s'agit bien d'un
        // modèle User : auth()->user() est déclaré comme renvoyant un type plus
        // général, qui ne connaît pas save().
        /** @var User $user */
        $user = auth()->user();

        // Hash::check compare un mot de passe en clair avec sa version chiffrée.
        //
        // Pourquoi ne pas simplement écrire « $ancien == $user->password » ? Parce
        // qu'un mot de passe n'est JAMAIS stocké en clair en base : on n'en garde
        // qu'une empreinte, impossible à inverser. Même nous, on ne peut pas lire
        // le mot de passe de l'utilisateur. On peut seulement vérifier qu'une
        // saisie produit bien la même empreinte.
        if (! Hash::check($request->oldPassword, $user->password)) {
            return redirect()->back()->withErrors(['oldPassword' => 'L\'ancien mot de passe est incorrect.']);
        }

        // Hash::make fabrique l'empreinte du nouveau mot de passe. C'est ELLE
        // qu'on stocke — jamais le mot de passe lui-même.
        $user->password = Hash::make($request->password);

        // Le mot de passe provisoire a été remplacé : on baisse le drapeau, sinon
        // l'utilisateur serait renvoyé indéfiniment sur ce formulaire.
        $user->first_activation = false;

        // On date le changement, comme le fait l'API mobile : c'est cette date
        // que l'application lit pour décider s'il faut faire changer le mot de
        // passe. Sans elle, un mot de passe tout neuf passait pour « ancien ».
        $user->last_password_change_date = now();

        // Un jeton mobile volé ne redemande jamais le mot de passe : il tombe avec
        // l'ancien. Ce navigateur-ci reste connecté (AuthenticateSession reçoit la
        // nouvelle empreinte en fin de requête). Une seule transaction : pas de
        // nouveau mot de passe enregistré si la coupure des jetons échoue.
        DB::transaction(function () use ($user, $revoker) {
            $user->save();
            $revoker->revokeApiTokens($user);
        });

        // Le message rappelle que l'ancien mot de passe (souvent celui donné par
        // le support) ne marche plus : c'était la source de la confusion
        // « je me suis connecté une fois, et plus jamais ensuite ».
        return redirect()->route('backend.dashboard')->with(
            'success',
            'Le mot de passe a été changé avec succès. Utilisez désormais ce nouveau mot de passe, '
                . 'sur le site comme sur l\'application mobile : l\'ancien ne fonctionne plus.'
        );
    }

    /** Affiche le formulaire « j'ai oublié mon mot de passe ». */
    public function showForgetForm()
    {
        return view('backend.auth.forget');
    }

    /**
     * Message de « mot de passe oublié », VOLONTAIREMENT identique que le compte
     * existe ou non. Voir l'explication détaillée dans forget().
     */
    private const FORGET_MESSAGE = "Si un compte existe pour cette adresse, un email vient d'y être envoyé.
            Veuillez suivre les instructions qu'il contient pour réinitialiser votre mot de passe.";

    /**
     * L'utilisateur a oublié son mot de passe : on lui envoie un lien par e-mail.
     *
     * ----------------------------------------------------------------------------
     *  POURQUOI LA RÉPONSE EST LA MÊME DANS LES DEUX CAS
     * ----------------------------------------------------------------------------
     *
     * Cette page est PUBLIQUE : n'importe qui, sans compte, peut y taper une
     * adresse. Auparavant, elle répondait « Compte introuvable » quand l'adresse
     * était inconnue, et « un email a été envoyé » sinon.
     *
     * Le problème : ces deux réponses différentes transforment le formulaire en
     * outil de renseignement. Un inconnu n'a qu'à essayer des adresses les unes
     * après les autres pour dresser la liste de VOS utilisateurs — leurs noms,
     * leur employeur — sans jamais avoir eu besoin d'un mot de passe. On appelle
     * ça une « énumération de comptes ». Cette liste sert ensuite à cibler des
     * e-mails de hameçonnage crédibles.
     *
     * La parade est simple : répondre EXACTEMENT la même chose dans les deux cas.
     * L'attaquant n'apprend plus rien.
     *
     * ⚠️ La contrepartie est réelle et il faut l'assumer : un utilisateur qui se
     * trompe d'adresse ne sera pas prévenu, et attendra un e-mail qui n'arrivera
     * jamais. C'est le prix à payer, et c'est le compromis retenu par la plupart
     * des sites sérieux (formulez donc bien le message : « SI un compte existe »).
     */
    public function forget(ForgotPasswordRequest $request)
    {
        $user = User::where('email', '=', $request->get('email'))->first();

        // Adresse inconnue : on ne crée aucun jeton, on n'envoie aucun e-mail...
        // mais on répond exactement comme si tout s'était bien passé.
        if ($user === null) {
            return redirect('/')->with([
                'status' => 'success',
                'message' => self::FORGET_MESSAGE,
            ]);
        }

        // updateOrCreate : s'il existe déjà une demande pour cette adresse, on la
        // REMPLACE (nouveau jeton, nouvelle date) ; sinon on en crée une.
        // Conséquence utile : redemander un lien invalide automatiquement le
        // précédent, et un seul lien est valable à la fois.
        //
        // Str::random(60) produit un code de 60 caractères imprévisible : c'est
        // lui qui fait office de preuve d'identité. Il doit être assez long pour
        // qu'on ne puisse pas le deviner en essayant au hasard.
        $passwordReset = PasswordReset::updateOrCreate($request->only('email'), [
            'token' => Str::random(60),
            'created_at' => Carbon::now()
        ]);

        // notify() envoie l'e-mail contenant le lien de réinitialisation.
        $user->notify(new PasswordForgotNotification($user, $passwordReset));

        return redirect('/')->with([
            'status' => 'success',
            'message' => self::FORGET_MESSAGE,
        ]);
    }

    /**
     * L'utilisateur a cliqué sur le lien reçu et choisit un nouveau mot de passe.
     *
     * La solidité du mot de passe est jugée par PasswordPolicy — la MÊME classe
     * que celle utilisée par changePassword(). Les règles étaient auparavant
     * écrites deux fois, et elles avaient divergé : ce parcours exigeait une
     * majuscule et un chiffre, l'autre non. Il suffisait donc de passer par son
     * profil pour contourner la règle stricte.
     */
    public function restore(Request $request, PasswordPolicy $policy, UserAccessRevoker $revoker)
    {
        // Une requête forgée peut envoyer un tableau (password[]=…), que la
        // politique, typée « chaîne », ferait planter. On le traite comme vide.
        $password = is_string($request->get('password')) ? $request->get('password') : null;

        if (! $policy->isValid($password)) {
            return redirect()->back()->with([
                'status' => 'error',
                'message' => PasswordPolicy::MESSAGE,
            ]);
        }

        if ($password != $request->get('password_confirmation')) {
            return back()->with([
                'status' => 'error',
                'message' => 'Les mot de passe sont differents.'
            ]);
        }

        // On retrouve la demande grâce au jeton contenu dans le lien de l'e-mail.
        // firstOrFail() lève une erreur 404 si le jeton n'existe pas : un lien
        // inventé de toutes pièces ne mène donc nulle part.
        abort_unless(is_string($request->get('token')), 404);
        $passwordReset = PasswordReset::where("token", $request->get('token'))->firstOrFail();

        // Le lien n'est valable que 24 h. Sans cette limite, un e-mail oublié dans
        // une boîte mail resterait une porte d'entrée ouverte pour toujours.
        if ($passwordReset->isExpired()) {
            return back()->with([
                'status' => 'error',
                'message' => 'Le lien a expiré, veuillez effectuer une nouvelle demande.'
            ]);
        }

        $user = User::where('email', $passwordReset->email)->firstOrFail();
        $user->password = bcrypt($password);

        // Le mot de passe provisoire vient d'être remplacé : sans cela, la
        // connexion suivante imposerait encore un changement inutile.
        // Affectation directe car first_activation n'est pas dans $fillable.
        $user->first_activation = false;
        $user->save();

        // Si le compte avait été volé, le voleur ne doit pas rester connecté.
        $revoker->revokeAll($user);

        // Le jeton a servi : on le supprime pour qu'il ne puisse pas resservir.
        // C'est essentiel — sans ça, le même lien permettrait de reprendre la main
        // sur le compte autant de fois qu'on veut, indéfiniment.
        PasswordReset::where('email', $user->email)->delete();

        // On prévient l'utilisateur que son mot de passe vient d'être changé.
        // Si ce n'était pas lui, il est ainsi alerté immédiatement.
        $user->notify(new PasswordResetNotification($user));

        return redirect('/')->with([
            'message' => 'Votre mot de passe a été réinitialisé avec succès.',
            'status' => 'success'
        ]);
    }
}
