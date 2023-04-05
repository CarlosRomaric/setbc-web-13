<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 01:20
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class FarmerCreateRequest extends FormRequest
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
            'mtncustomer_id' => 'unique:farmers',
            'synchro_id' => 'unique:farmers,synchro_id',
            'fullname' => 'required',
            'gender' => 'in:Homme,Femme',
            'phone' => 'required|min:7|unique:farmers',
            'birthday' => 'nullable',
            'place_birth' => 'nullable',
            'village' => 'nullable',
            'ss_prefecture' => 'nullable',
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
