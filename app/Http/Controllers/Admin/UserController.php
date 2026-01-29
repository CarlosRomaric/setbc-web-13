<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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

    protected $rules_password = [
        'password' => 'required|min:8',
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

    public function update_password(Request $request)
    {

        $uppercase = preg_match('@[A-Z]@',  $request->password);
        $lowercase = preg_match('@[a-z]@',  $request->password);
        $number    = preg_match('@[0-9]@',  $request->password);

        if (!$uppercase || !$lowercase || !$number || strlen($request->password) < (int)$request->char) {

            return redirect()->back()->with('error', "Le mot de passe doit comporter au moins 8 caractères et doit inclure au moins une lettre majuscule, une lettre ninuscule et un chiffre.");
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
