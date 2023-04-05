<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 01:20
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class DepotCreateRequest extends FormRequest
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
            'reference' => 'nullable',
            'synchro_id' => 'unique:depots,synchro_id',
            'storage_id' => 'required|exists:storages,id',
            'culture_id' => 'required|exists:cultures,id',
            'farmer_id' => 'required|exists:farmers,id',
            'representant_name' => 'nullable',
            'representant_phone' => 'required_with:representant_name',
            'representant_type' => 'required_with:representant_name',
            'quantity' => 'required',
            'quality' => 'required',
            'directbuy' => 'boolean',
            'valorisation' => 'nullable',
            'picture' => 'nullable'
        ];
    }

    public function messages()
    {
        return [
            'synchro_id.unique' => 'La valeur du champ synchro id est déjà utilisée.',
        ];
    }
}
