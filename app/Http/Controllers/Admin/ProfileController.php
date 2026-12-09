<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Date: 25/01/2022
 * Time: 06:02
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ProfileUpdateRequest;
use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\Password\EmailChangedNotification;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\UserAccessRevoker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class ProfileController extends Controller
{

    public function edit(User $user)
    {
        // Même règle que ProfileUpdateRequest::authorize : son propre profil seulement.
        abort_unless((string) auth()->id() === (string) $user->getKey(), 403);

        return view('backend.auth.profile', compact('user'));
    }

    /**
     * Seul l'email (et le mot de passe, plus bas) est enregistré.
     *
     * Avant : $user->update($request->except('password', 'agribusiness_id')).
     * Tout ce qui était posté et figurait dans le $fillable de User passait :
     * username, phone, departement, buyer_id, type, is_active... Combiné à
     * l'absence de contrôle du propriétaire, n'importe quel compte connecté
     * pouvait changer le téléphone d'un autre (détournement des OTP), désactiver
     * un compte, ou changer de département pour sortir de son périmètre.
     *
     * Une liste blanche ne dépend plus du $fillable : un champ ajouté demain au
     * modèle ne deviendra pas modifiable ici par accident.
     */
    public function update(ProfileUpdateRequest $request, User $user, PasswordPolicy $policy, UserAccessRevoker $revoker)
    {
        // ProfileUpdateRequest::authorize garantit que {user} est l'utilisateur
        // connecté. On travaille pourtant sur l'objet du guard, pas sur celui de la
        // liaison de route : AuthenticateSession mémorise en fin de requête
        // l'empreinte du mot de passe de CET objet. Modifier l'autre laissait
        // l'ancienne empreinte en session, et l'utilisateur était déconnecté à la
        // page suivante juste après avoir changé son mot de passe.
        /** @var User $user */
        $user = $request->user();

        // Jamais de mot de passe dans la session flash : withInput($request->all())
        // y recopiait les trois champs en clair (stockés côté serveur, Redis).
        $saisieSansMotsDePasse = $request->except(self::CHAMPS_MOT_DE_PASSE);

        $ancienEmail = $user->email;
        $nouvelEmail = $request->get('email');
        $emailChange = $nouvelEmail !== $ancienEmail;

        // Le mot de passe n'est traité que si l'utilisateur a rempli les trois
        // champs : cet écran sert aussi à modifier son email sans toucher au mot
        // de passe.
        $motDePasseChange = !is_null($request->get('current_password'))
            && !is_null($request->get('password'))
            && !is_null($request->get('password_confirmation'));

        // Changer d'email, c'est changer l'adresse qui reçoit « mot de passe
        // oublié ». Sans cette vérification, quelqu'un tombant sur une session
        // restée ouverte mettait son adresse sur le compte, puis le récupérait
        // définitivement en réinitialisant le mot de passe.
        if ($emailChange && is_null($request->get('current_password'))) {
            return back()->withInput($saisieSansMotsDePasse)
                ->withErrors(['current_password' => self::MESSAGE_MOT_DE_PASSE_REQUIS])
                ->with(['status' => 'error', 'message' => self::MESSAGE_MOT_DE_PASSE_REQUIS]);
        }

        if (($emailChange || $motDePasseChange)
            && ! Hash::check((string) $request->get('current_password'), $user->password)) {
            return back()->withInput($saisieSansMotsDePasse)->with([
                'status' => 'error', 'message' => 'Votre ancien mot de passe n\'est pas correct.'
            ]);
        }

        $data = ['email' => $nouvelEmail];

        if ($motDePasseChange) {
            if ($request->get('password') != $request->get('password_confirmation')) {
                return back()->withInput($saisieSansMotsDePasse)->with([
                    'status' => 'error', 'message' => 'Les deux mot de passe ne correspondent pas'
                ]);
            }

            // Ce chemin n'imposait AUCUNE exigence de solidité : « a » aurait
            // été accepté. Il applique désormais la même politique que les trois
            // autres chemins de changement de mot de passe de l'application.
            //
            // C'est le point essentiel : une politique de mot de passe ne vaut
            // que si elle est appliquée sur TOUS les chemins. Il suffit d'un
            // seul écran oublié pour qu'elle ne serve plus à rien.
            if (! $policy->isValid($request->get('password'))) {
                return back()->withInput($saisieSansMotsDePasse)->with([
                    'status' => 'error', 'message' => PasswordPolicy::MESSAGE
                ]);
            }

            $data['password'] = bcrypt($request->get('password'));

            // Comme les autres chemins (PasswordController::changePassword) : c'est
            // cette date qui décide s'il faut faire changer le mot de passe.
            // Les AUTRES sessions web sont coupées par le middleware
            // AuthenticateSession dès que l'empreinte du mot de passe change ; la
            // session courante, elle, reçoit la nouvelle empreinte et reste ouverte.
            $data['last_password_change_date'] = now();
        }

        // Une seule transaction : si la coupure des jetons échouait, le nouveau mot
        // de passe ne doit pas être enregistré pour autant (jetons encore actifs).
        $update = DB::transaction(function () use ($user, $data, $motDePasseChange, $revoker) {
            $ok = $user->update($data);

            if ($ok && $motDePasseChange) {
                // Un jeton mobile volé ne redemande jamais le mot de passe : il
                // tombe avec l'ancien. Ce navigateur-ci reste connecté.
                $revoker->revokeApiTokens($user);
            }

            return $ok;
        });

        if (!$update) {
            return back()->with([
                'status' => 'error', 'message' => 'Echec de modification'
            ]);
        }

        if ($emailChange || $motDePasseChange) {
            // Un lien « mot de passe oublié » encore valable ne doit pas survivre :
            //  - à un changement de mot de passe (il le contournerait) ;
            //  - à un changement d'email : le jeton est rattaché à une ADRESSE. Si
            //    l'ancienne adresse est reprise un jour par un autre compte, un
            //    vieux lien permettrait de réinitialiser le mot de passe de ce
            //    nouveau compte.
            PasswordReset::whereIn('email', array_filter([$ancienEmail, $nouvelEmail]))->delete();
        }

        if ($emailChange && !empty($ancienEmail)) {
            // Le changement est déjà enregistré : un incident d'envoi (file
            // d'attente ou serveur mail indisponible) est journalisé, mais ne doit
            // pas transformer une modification réussie en page d'erreur.
            try {
                Notification::route('mail', $ancienEmail)
                    ->notify(new EmailChangedNotification((string) $user->username, (string) $nouvelEmail));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with([
            'status' => 'success', 'message' => 'Modification reussie'
        ]);
    }

    private const CHAMPS_MOT_DE_PASSE = ['current_password', 'password', 'password_confirmation'];

    private const MESSAGE_MOT_DE_PASSE_REQUIS =
        'Pour changer d\'adresse email, saisissez votre mot de passe actuel.';

}
