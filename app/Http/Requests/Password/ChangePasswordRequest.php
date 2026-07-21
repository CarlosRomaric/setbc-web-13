<?php

namespace App\Http\Requests\Password;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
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
     * ⚠️⚠️ NE DURCISSEZ PAS CES RÈGLES SANS PRÉVENIR L'ÉQUIPE MOBILE ⚠️⚠️
     *
     * Oui, « min:4 » est laxiste. Oui, le reste de l'application applique une
     * politique bien plus stricte (App\Services\Auth\PasswordPolicy : majuscule +
     * minuscule + chiffre + 8 caractères). Non, ce n'est pas un oubli.
     *
     * Cet endpoint sert l'APPLICATION MOBILE, utilisée par les agents sur le
     * terrain. Deux raisons de ne pas y toucher unilatéralement :
     *
     *   1. L'application mobile a ses PROPRES contrôles de saisie. Si le serveur
     *      devient plus strict qu'elle, l'utilisateur voit un formulaire qui
     *      l'accepte, puis un rejet incompréhensible du serveur. Sur le terrain,
     *      sans support à portée de main, c'est un agent bloqué.
     *
     *   2. Des agents utilisent aujourd'hui des mots de passe courts. Durcir la
     *      règle les empêcherait d'en choisir un nouveau du même genre, sans
     *      qu'on les ait prévenus.
     *
     * Décision prise : on aligne le web (fait), on laisse le mobile en l'état, et
     * on durcira l'API en même temps qu'une version de l'application mobile qui
     * applique la même règle côté client. Les deux doivent bouger ENSEMBLE.
     *
     * Cette exception est verrouillée par un test :
     * tests/Feature/Auth/PasswordPolicyEnforcementTest::test_l_api_mobile_reste_volontairement_permissive
     * Si vous durcissez ici, ce test devient rouge — et c'est voulu : il vous
     * force à venir lire ce commentaire plutôt qu'à casser le terrain sans le
     * savoir.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'current_password' => 'required|string|min:4',
            'new_password' => 'required|string|min:4',
        ];
    }
}
