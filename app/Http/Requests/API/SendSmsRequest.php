<?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Time: 01:20
 */

namespace App\Http\Requests\API;


use Illuminate\Foundation\Http\FormRequest;

class SendSmsRequest extends FormRequest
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
            'message' => 'required|string',
            'senders' => 'required|string',
            'type' => 'required|string',
            'synchro_id' => 'unique:sms,synchro_id',
        ];
    }
}
