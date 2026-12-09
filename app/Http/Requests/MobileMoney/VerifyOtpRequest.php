<?php

namespace App\Http\Requests\MobileMoney;

/**
 * « On m'a dicté ce code : est-il le bon ? »
 *
 * Sert aux deux vérifications : code du producteur et code du numéro Mobile Money.
 */
class VerifyOtpRequest extends MobileMoneyRequest
{
    public function rules(): array
    {
        return [
            // Le numéro du producteur identifie celui-ci — voir SendOtpRequest.
            'phone' => 'required|digits:10',
            'mobile_money_phone' => 'required|digits:10',

            // La longueur du code vient de la configuration : si un jour on passe à
            // 6 chiffres, cette règle suit toute seule. La réécrire en dur ici, ce
            // serait recopier une décision — et deux copies finissent toujours par
            // diverger (c'est exactement ce qui a produit quatre politiques de mot
            // de passe contradictoires dans cette application).
            //
            // « regex » et non « digits » : dans cette version de Laravel, digits
            // plante (500) quand on lui envoie un tableau.
            'code' => ['required', 'regex:/^[0-9]{' . (int) config('otp.length') . '}$/D'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Le numéro du producteur est obligatoire.',
            'phone.digits' => 'Le numéro du producteur doit comporter 10 chiffres.',
            'mobile_money_phone.required' => 'Le numéro Mobile Money est obligatoire.',
            'mobile_money_phone.digits' => 'Le numéro Mobile Money doit comporter 10 chiffres.',
            'code.required' => 'Le code reçu par SMS est obligatoire.',
            'code.regex' => 'Le code doit comporter ' . (int) config('otp.length') . ' chiffres.',
        ];
    }
}
