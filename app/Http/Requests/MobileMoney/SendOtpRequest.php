<?php

namespace App\Http\Requests\MobileMoney;

/**
 * « Envoie un code de confirmation à ce numéro Mobile Money, pour ce producteur. »
 */
class SendOtpRequest extends MobileMoneyRequest
{
    public function rules(): array
    {
        return [
            // Le numéro du producteur : c'est lui qui l'identifie, farmers.phone
            // portant une contrainte d'unicité (create_farmers_table). Il remplace
            // le matricule, que l'équipe mobile ne souhaitait plus transporter.
            'phone' => 'required|digits:10',

            // 10 chiffres : le format ivoirien, et celui de toute la base
            // (farmers.phone, users.phone). Le numéro a déjà été débarrassé de son
            // indicatif et de ses espaces par prepareForValidation().
            //
            // « digits:10 » plutôt que « numeric » : un numéro n'est pas un nombre.
            // « numeric » accepterait « 7e9 » ou « -700000001 », et surtout mangerait
            // le zéro initial — or tous les numéros ivoiriens commencent par 0.
            'mobile_money_phone' => 'required|digits:10',
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Le numéro du producteur est obligatoire.',
            'phone.digits' => 'Le numéro du producteur doit comporter 10 chiffres.',
            'mobile_money_phone.required' => 'Le numéro Mobile Money est obligatoire.',
            'mobile_money_phone.digits' => 'Le numéro Mobile Money doit comporter 10 chiffres.',
        ];
    }
}
