<?php

namespace App\Http\Requests\API;

use App\Models\FarmerPayout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FarmerPayoutCreateRequest extends FormRequest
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
            'matricule' => 'required|string|exists:farmers,identifier',
            'pos_id' => 'required|integer',
            'deposit_amount' => 'required|integer|min:1',
            /**
             * ⚠️ « lte » N'EST PAS UNE PRÉCAUTION THÉORIQUE.
             *
             * Le dépôt et le versement sont les deux mouvements du MÊME argent :
             * il entre sur le compte du producteur, puis il en ressort. Un
             * versement supérieur au dépôt CRÉE de l'argent.
             *
             * C'est arrivé par l'autre porte d'entrée, /purchase/store, sur un
             * achat mixte : le mobile y envoyait le total de l'achat comme
             * montant à verser, et Panelys a accepté un versement de 28 000 sur
             * un dépôt de 20 000. Cette règle ferme la même porte ici.
             */
            'payout_amount' => 'required|integer|min:1|lte:deposit_amount',
            'receiver_reference' => 'required|digits:10',
            'receiver_prefix' => 'nullable|string|max:5',
            'gateway' => ['nullable', Rule::in([FarmerPayout::GATEWAY_MOBILE_MONEY, FarmerPayout::GATEWAY_WAVE])],
            'sender_number' => 'nullable|digits:10',
            'transaction_reason' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array
     */
    public function messages()
    {
        return [
            'matricule.required' => 'Le matricule du producteur est obligatoire.',
            'matricule.exists' => "Ce matricule ne correspond à aucun producteur enregistré.",
            'pos_id.required' => "L'identifiant POS est obligatoire.",
            'pos_id.integer' => "L'identifiant POS doit être un entier.",
            'deposit_amount.required' => 'Le montant du dépôt est obligatoire.',
            'deposit_amount.integer' => 'Le montant du dépôt doit être un entier en XOF.',
            'deposit_amount.min' => 'Le montant du dépôt doit être supérieur à 0.',
            'payout_amount.required' => 'Le montant du transfert Mobile Money est obligatoire.',
            'payout_amount.integer' => 'Le montant du transfert Mobile Money doit être un entier en XOF.',
            'payout_amount.min' => 'Le montant du transfert Mobile Money doit être supérieur à 0.',
            'payout_amount.lte' => 'Le montant du transfert Mobile Money ne peut pas dépasser le montant du dépôt.',
            'receiver_reference.required' => 'Le numéro Mobile Money du producteur est obligatoire.',
            'receiver_reference.digits' => 'Le numéro Mobile Money doit comporter exactement 10 chiffres.',
            'gateway.in' => 'La passerelle doit être MOBILE MONEY ou WAVE.',
            'sender_number.digits' => 'Le numéro du délégué doit comporter exactement 10 chiffres.',
        ];
    }
}
