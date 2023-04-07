<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 01:20
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class FarmerUpdateRequest extends FormRequest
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
            'mtncustomer_id' => 'exists:farmers',
//            'synchro_id' => 'exists:farmers,synchro_id',
            'fullname' => 'required',
            'gender' => 'in:Homme,Femme',
            'phone' => 'required|min:7|exists:farmers',
            'birthday' => 'nullable',
            'place_birth' => 'nullable',
            'village' => 'nullable',
            'ss_prefecture' => 'nullable',
            'picture' => 'nullable'
        ];
    }

}
