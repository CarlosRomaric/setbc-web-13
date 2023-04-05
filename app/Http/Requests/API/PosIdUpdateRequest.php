<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 01:20
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class PosIdUpdateRequest extends FormRequest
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
            'reference' => 'required',
            'pos_id' => 'required|string|unique:agribusinesses,reference'
        ];
    }

}
