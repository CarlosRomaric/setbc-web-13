<?php

namespace App\Http\Requests\Password;

use Illuminate\Foundation\Http\FormRequest;

class NewPasswordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * ⚠️⚠️ NE DURCISSEZ PAS « min:4 » SANS PRÉVENIR L'ÉQUIPE MOBILE ⚠️⚠️
     *
     * Même raison que dans ChangePasswordRequest, allez y lire l'explication
     * complète : cet endpoint sert la réinitialisation de mot de passe depuis
     * l'APPLICATION MOBILE. Le serveur et l'application doivent durcir leurs
     * règles EN MÊME TEMPS, sinon on bloque des agents sur le terrain.
     *
     * Le reste de l'application (le web) applique bien PasswordPolicy.
     *
     * Un mot sur le « id » ci-dessous, qui peut inquiéter au premier regard :
     * non, on ne peut pas réinitialiser le mot de passe de n'importe qui en
     * connaissant son identifiant. Le contrôleur exige en plus un CODE reçu par
     * SMS (table phone_codes), rattaché au téléphone de cet utilisateur précis.
     * L'identifiant seul ne suffit donc pas.
     *
     * Exception verrouillée par un test — voir ChangePasswordRequest.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'id' => 'required|exists:users,id',
            'password' => 'required|string|min:4'
        ];
    }
}
