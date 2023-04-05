<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 03:47
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class RechargementCreateRequest extends FormRequest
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
            'amount' => 'required|numeric|min:1000|max:999999999',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
        ];
    }

}
