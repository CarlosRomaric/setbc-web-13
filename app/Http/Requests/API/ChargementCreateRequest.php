<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 03:47
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class ChargementCreateRequest extends FormRequest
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
            'status' => 'required', // En attente - Annulé - En pause - Terminé
            'items' => 'required',
            'items.*.chargement_id' => 'required',
            'items.*.storage_id' => 'required',
            'items.*.code' => 'required',
            'items.*.weight' => 'required|numeric',
        ];
    }

}
