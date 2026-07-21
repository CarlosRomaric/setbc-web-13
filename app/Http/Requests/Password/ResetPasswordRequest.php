<?php

namespace App\Http\Requests\Password;

use App\Rules\StrongPassword;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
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
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'token' => 'required|exists:password_resets,token',

            // Ce parcours est celui de la réinitialisation lancée depuis
            // l'application mobile. Il se contentait de « min:4 » : quatre
            // caractères, majuscule et chiffre non exigés. C'était, de loin, le
            // maillon le plus faible — et il suffit du maillon le plus faible pour
            // que toute la chaîne cède.
            //
            // Il applique désormais EXACTEMENT la même politique que les autres
            // chemins (App\Services\Auth\PasswordPolicy), via l'adaptateur
            // StrongPassword.
            'password' => ['required', new StrongPassword()],

            // « same:password » vérifie que la confirmation est identique. Inutile
            // de lui réimposer la politique : si les deux champs sont identiques et
            // que le premier est conforme, le second l'est forcément.
            'password_confirmation' => ['required', 'same:password'],
        ];
    }
}
