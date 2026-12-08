<?php

namespace App\Http\Requests\MobileMoney;

/**
 * « Le producteur m'a dicté ce code : est-il le bon ? »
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
            'code' => 'required|digits:' . (int) config('otp.length'),

            // Le second code, reçu sur le numéro Mobile Money. Facultatif ICI : c'est
            // OtpService qui sait s'il est exigé, selon la demande en cours.
            // « regex » et non « digits » : dans cette version de Laravel, digits
            // plante (500) quand on lui envoie un tableau.
            'mobile_money_code' => ['nullable', 'regex:/^[0-9]{' . (int) config('otp.length') . '}$/D'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Le numéro du producteur est obligatoire.',
            'phone.digits' => 'Le numéro du producteur doit comporter 10 chiffres.',
            'code.required' => 'Le code reçu par SMS est obligatoire.',
            'code.digits' => 'Le code doit comporter ' . (int) config('otp.length') . ' chiffres.',
            'mobile_money_code.regex' => 'Le code reçu sur le numéro Mobile Money doit comporter '
                . (int) config('otp.length') . ' chiffres.',
        ];
    }
}
