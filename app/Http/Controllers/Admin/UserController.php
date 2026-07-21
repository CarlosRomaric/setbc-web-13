<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Auth\PasswordPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Hash;
use App\Models\User;

class UserController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

    protected $rules = [
        'lastname' => 'required|string',
        'firstname' => 'required|string',
        'username' => 'required',
        'phone' => 'required|numeric|digits:10',
    ];

    /**
     * Ici, plus de « min:8 » sur le nouveau mot de passe : sa solidité est jugée
     * par PasswordPolicy, et par elle seule (voir update_password plus bas).
     *
     * Les deux autres champs gardent leur « min:8 » : ce n'est pas une règle de
     * solidité, juste un garde-fou de saisie — un ancien mot de passe de trois
     * caractères ne peut de toute façon correspondre à rien.
     */
    protected $rules_password = [
        'password' => 'required',
        'older_password' => 'required|min:8',
        'password_confirmation' => 'required|min:8',
    ];

    public function index()
    {
        $this->authorize('USER LISTE');


        return view('backend.user.index');
    }

    public function settings()
    {

        $user = auth()->user();
        return view('backend.user.settings', compact('user'));
    }


    public function password()
    {
        $user = auth()->user();
        return view('backend.user.acces', compact('user'));
    }


    public function update_settings(Request $request)
    {

        $this->validate($request, $this->rules);

        $user = auth()->user();

        $user->lastname = $request->lastname;
        $user->firstname = $request->firstname;
        $user->username = $request->username;
        $user->phone = $request->phone;

        if ($user->update()) {
            return redirect()->back()->with('message', 'Paramètres modifier avec succès');
        } else {
            return redirect()->back()->with('error', 'Echec de la modification veuillez réessayer');
        }
    }

    /**
     * Changement de mot de passe depuis l'écran « Accès » (users/acces).
     *
     * ------------------------------------------------------------------------
     *  CE QUI SE TROUVAIT ICI, ET POURQUOI ON L'A ENLEVÉ
     * ------------------------------------------------------------------------
     *
     * Cet écran appliquait la BONNE règle, mais avec sa propre copie du code : le
     * même preg_match recopié à la main, mot pour mot, qu'ailleurs dans
     * l'application. Il ne s'agissait donc pas d'un bug — mais d'une bombe à
     * retardement. Le jour où l'on durcit la politique, on la durcit à un endroit,
     * on oublie les copies, et les règles divergent. C'est très exactement ainsi
     * que l'application s'est retrouvée avec quatre politiques contradictoires.
     *
     * La règle vit désormais à UN SEUL endroit : App\Services\Auth\PasswordPolicy.
     * On la lui demande, on ne la réécrit pas.
     *
     * ------------------------------------------------------------------------
     *  LE PIÈGE QU'ON A TROUVÉ AU PASSAGE : « strlen($password) < $request->char »
     * ------------------------------------------------------------------------
     *
     * La longueur minimale n'était pas écrite dans le code : elle était LUE DANS
     * LA REQUÊTE. Le formulaire postait un champ caché « char » valant 8, et le
     * contrôleur lui faisait confiance.
     *
     * Un champ caché n'a pourtant rien de caché : il suffit d'ouvrir les outils du
     * navigateur pour le renvoyer à 0. La longueur minimale était donc, sur le
     * papier, dictée par le client — c'est-à-dire par la personne qu'on cherche
     * justement à contraindre. Une règle de sécurité que l'attaquant peut choisir
     * lui-même n'est pas une règle de sécurité.
     *
     * En pratique, le « min:8 » du validateur, juste derrière, rattrapait le coup :
     * ce n'était pas exploitable. Mais le trou était bouché PAR ACCIDENT. Le champ
     * « char » a été supprimé (ici comme dans la vue) : la longueur est maintenant
     * une constante du serveur, PasswordPolicy::MIN_LENGTH. Un test le vérifie en
     * postant char=0, comme le ferait un attaquant.
     */
    public function update_password(Request $request, PasswordPolicy $policy)
    {
        if (! $policy->isValid($request->password)) {
            return redirect()->back()->with('error', PasswordPolicy::MESSAGE);
        }

        $this->validate($request, $this->rules_password);

        $user = auth()->user();

        if (Hash::check($request->older_password, $user->password)) {

            if (isset($request->password) && !empty($request->password_confirmation) && $request->password == $request->password_confirmation) {
                $user->password = bcrypt($request->password);
            } else {
                return redirect()->back()->with('error', "Echec de la confirmation du mot de passe");
            }
        } else {
            return redirect()->back()->with('error', "Echec de la modification l'ancien mot de passe ne correspond pas");
        }


        if ($user->update()) {
            return redirect()->back()->with('message', 'Paramètres modifier avec succès');
        } else {
            return redirect()->back()->with('error', 'Echec de la modification veuillez réessayer');
        }
    }


    public function status(User $user)
    {
        // Vérifier si l'utilisateur est un délégué
        if ($user->type === 'DELEGUE') {
            // Vérifier si le délégué a un solde supérieur à 0
            $solde = $user->getSoldeByUser();
            if ($solde && isset($solde->object) && count($solde->object) > 0) {
                foreach ($solde->object as $data) {
                    $balance = (float) $data->balance;
                    if ($balance > 0) {
                        return redirect()->back()->with('error', 'Cet utilisateur a un solde supérieur à 0 et ne peut pas être désactivé');
                    }
                }
            }
        }

        $user->is_active = $user->is_active == 0 ? 1 : 0;
        $user->first_activation = 1;
        $user->update();

        return redirect()->back();
    }

    public function checkBalance(User $user)
    {
        // Vérifier si l'utilisateur est un délégué
        if ($user->type === 'DELEGUE') {
            // Vérifier le solde du délégué
            $solde = $user->getSoldeByUser();
            if ($solde && isset($solde->object) && count($solde->object) > 0) {
                foreach ($solde->object as $data) {
                    $balance = (float) $data->balance;
                    if ($balance > 0) {
                        return response()->json([
                            'has_balance' => true,
                            'balance' => $balance,
                            'message' => 'Le délégué a un solde supérieur à 0'
                        ]);
                    }
                }
            }
        }

        return response()->json([
            'has_balance' => false,
            'balance' => 0,
            'message' => 'Le solde du délégué est acceptable pour la désactivation'
        ]);
    }

    public function reclamation($delegueId)
    {

        return view('backend.delegue.reclamation', ['delegueId' => $delegueId]);
    }
}
