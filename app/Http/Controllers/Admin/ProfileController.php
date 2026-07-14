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
use App\Models\User;
use App\Services\Auth\PasswordPolicy;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{

    public function edit(User $user)
    {
        return view('backend.auth.profile', compact('user'));
    }

    public function update(ProfileUpdateRequest $request, User $user, PasswordPolicy $policy)
    {
        $data = $request->except('password', 'agribusiness_id');

        // Le mot de passe n'est traité que si l'utilisateur a rempli les trois
        // champs : cet écran sert aussi, et surtout, à modifier son nom ou son
        // téléphone sans toucher au mot de passe.
        if (!is_null($request->get('current_password')) &&
            !is_null($request->get('password')) && !is_null($request->get('password_confirmation'))) {

            if (Hash::check($request->get('current_password'), $user->password)) {

                if ($request->get('password') != $request->get('password_confirmation')) {
                    return back()->withInput($request->all())->with([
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
                    return back()->withInput($request->all())->with([
                        'status' => 'error', 'message' => PasswordPolicy::MESSAGE
                    ]);
                }

                $data = array_merge(
                    $request->except('password', 'agribusiness_id'),
                    ['password' => bcrypt($request->get('password'))]
                );

            } else {
                return back()->withInput($request->all())->with([
                    'status' => 'error', 'message' => 'Votre ancien mot de passe n\'est pas correct.'
                ]);
            }
        }

        $update = $user->update($data);
        if (!$update) {
            return back()->with([
                'status' => 'error', 'message' => 'Echec de modification'
            ]);
        }
        return back()->with([
            'status' => 'success', 'message' => 'Modification reussie'
        ]);
    }

}
