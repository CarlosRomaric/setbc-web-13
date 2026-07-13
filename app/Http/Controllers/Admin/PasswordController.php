<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Password\ForgotPasswordRequest;
use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\Password\PasswordForgotNotification;
use App\Notifications\Password\PasswordResetNotification;
use Carbon\Carbon;
use Illuminate\Http\Request;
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
    public function changePassword(Request $request)
    {
        $rules = [
            'oldPassword' => 'required',
            'password' => 'required|min:8|confirmed',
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
            'password.min' => "Votre mot de passe doit contenir au moins 8 caractères. Veuillez réessayer",
            "password.confirmed" => "Les nouveaux mots de passe saisis ne correspondent pas. Veuillez réessayer."
        ];

        // Si la validation échoue, validate() interrompt TOUT ici et renvoie
        // l'utilisateur au formulaire avec les erreurs. Le code en dessous n'est
        // jamais atteint : inutile de prévoir un « else ».
        $request->validate($rules, $messages);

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
        $user->save();

        return redirect()->route('backend.dashboard')->with('success', 'Le mot de passe a été changé avec succès.');
    }

    /** Affiche le formulaire « j'ai oublié mon mot de passe ». */
    public function showForgetForm()
    {
        return view('backend.auth.forget');
    }

    /**
     * L'utilisateur a oublié son mot de passe : on lui envoie un lien par e-mail.
     */
    public function forget(ForgotPasswordRequest $request)
    {
        $user = User::where('email', '=', $request->get('email'))->first();

        if ($user === null) {
            // ⚠️ NOTE DE SÉCURITÉ (comportement existant, conservé) :
            // répondre « compte introuvable » révèle à un inconnu quelles adresses
            // e-mail sont inscrites sur la plateforme. On appelle ça une
            // « énumération de comptes ». Les sites prudents affichent le MÊME
            // message dans les deux cas (« si un compte existe, un e-mail a été
            // envoyé »). À traiter séparément : ce n'est pas un déménagement de
            // code, c'est un changement de comportement, et il se discute.
            return back()->withInput($request->input())->with([
                'status' => 'error',
                'message' => 'Compte introuvable, veuillez vérifier votre adresse mail ou inscrivez-vous.'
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
            'message' => "Un email a été envoyé à {$request->get('email')}, veuillez suivre les instructions
            pour la réinitialisation de votre mot de passe."
        ]);
    }

    /**
     * L'utilisateur a cliqué sur le lien reçu et choisit un nouveau mot de passe.
     *
     * ⚠️ INCOHÉRENCE CONNUE, CONSERVÉE TELLE QUELLE POUR L'INSTANT :
     * les exigences ci-dessous (majuscule + minuscule + chiffre + 8 caractères)
     * sont PLUS STRICTES que celles de changePassword() plus haut, qui se
     * contente de 8 caractères quelconques. Deux politiques de mot de passe
     * cohabitent donc dans la même application. Il faudra les unifier dans une
     * classe dédiée — mais c'est un changement de comportement visible par les
     * utilisateurs, il se décide, il ne se glisse pas au détour d'un refactor.
     */
    public function restore(Request $request)
    {
        $password = $request->get('password');

        // preg_match cherche un motif dans une chaîne et renvoie 1 s'il le trouve.
        // Ici on pose trois questions : y a-t-il au moins une majuscule ? une
        // minuscule ? un chiffre ?
        $uppercase = preg_match('@[A-Z]@', $password);
        $lowercase = preg_match('@[a-z]@', $password);
        $number    = preg_match('@[0-9]@', $password);

        if (!$uppercase || !$lowercase || !$number || strlen($password) < 8) {
            return redirect()->back()->with([
                'status' => 'error',
                'message' => 'Le mot de passe doit comporter au moins 8 caractères et doit inclure au moins une lettre majuscule et un chiffre.'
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
        $passwordReset = PasswordReset::where("token", $request->get('token'))->firstOrFail();

        // Le lien n'est valable que 24 h. Sans cette limite, un e-mail oublié dans
        // une boîte mail resterait une porte d'entrée ouverte pour toujours.
        if (Carbon::now()->diffInHours(Carbon::parse($passwordReset->created_at)) > 24) {
            return back()->with([
                'status' => 'error',
                'message' => 'Compte introuvable, veuillez vérifier votre adresse mail ou inscrivez-vous.'
            ]);
        }

        $user = User::where('email', $passwordReset->email)->firstOrFail();
        $user->update(['password' => bcrypt($password)]);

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
