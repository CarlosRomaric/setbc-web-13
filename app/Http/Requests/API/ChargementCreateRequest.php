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
            'chargement_id' => 'required',
            'storage_id' => 'required',
            'user_id' => 'required',
            'sealed_id' => 'required',
            'weight' => 'required|numeric',
        ];
    }

}
