<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 01:20
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class FarmerPhoneNumberUpdateRequest extends FormRequest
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
            'matricule' => 'required',
            'phone' => 'required|string'
            //'phone' => 'required|string|min:10|max:10|unique:farmers,phone'
        ];
    }

}
