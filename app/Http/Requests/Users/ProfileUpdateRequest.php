<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * On ne modifie que SON propre profil.
     *
     * L'identifiant de l'utilisateur est dans l'URL (profile/{user}/update) : le
     * remplacer par celui d'un autre compte permettait de modifier ce compte.
     *
     * @return bool
     */
    public function authorize()
    {
        $cible = $this->route('user');

        return $cible instanceof User
            && $this->user() !== null
            && (string) $this->user()->getKey() === (string) $cible->getKey();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'fullname' => 'required|string',
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->route('user')),
            ],
            // Le téléphone (OTP, SMS) n'est pas modifiable depuis cet écran : il
            // n'est plus ni exigé ni lu (voir ProfileController::update).
            'job' => 'required|string',
            'current_password' => 'nullable|required_with:password_confirmation,password|min:4',
            // Le mot de passe actuel seul ne déclenche plus un changement de mot de
            // passe : il sert aussi à confirmer un changement d'email.
            'password' => 'nullable|min:4|required_with:password_confirmation|same:password_confirmation',
            'password_confirmation' => 'nullable|min:4|required_with:password|same:password',
        ];
    }
}
