<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Session;
class SignUpRequest extends FormRequest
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
        $rules = [
        	'matricule' => 'required|string|unique:agribusinesses,reference',
            'name' => 'required|string',
            'sigle' => 'required|string',
            'delegation_id' => 'required|exists:delegations,identifier',
            'departement' => 'required|string',
            'managerfistname' => 'required|string',
            'managerlastname' => 'required|string',
            'phone' => 'required|string',
            'address' => 'required|string',
            'area' => 'string',
            // 'city' => 'required|string',
            'email' => 'required|email',
            'sections_number' => 'required|string',
            'producers_number' => 'required|string',
            'delegue_number' => 'required|string',
            'photo_commercial_register' => 'required|mimes:pdf,png,jpeg',
            'producers_file' => 'mimes:csv,xlsx,xlsl',
            'photo_dfe' => 'required|mimes:pdf,png,jpeg',
            'portrait_photo_manager' => 'image',
            'picture_front_identity_document_manager' => 'required|image',
            'picture_back_identity_document_manager' => 'image',
            'deleguelastname' => 'required_if:managerAndFocalPoint,off',
            'deleguefirstname' => 'required_if:managerAndFocalPoint,off',
            'deleguecontact' => 'required_if:managerAndFocalPoint,off|unique:users,phone',
            'delegueemail' => 'required_if:managerAndFocalPoint,off|email|unique:users,email',
            //'deleguecity' => 'required|string',
            'choice_bank' => 'required',
            'certification_id' => 'required',
            // 'deleguebirthdate' => 'string',
            // 'deleguebirthplace' => 'string',
            'picture_front_identity_document_focal_point' => 'image',
            'picture_back_identity_document_focal_point' => 'image',
            'g-recaptcha-response' => function ($attribute, $value, $fail){
                //qa
               $secretKey = '6LciKSolAAAAAJl2LI2RMlHKR1U3ETXhRpKOWNUf';
               //local 
               //$secretKey = "6LfbLTclAAAAAB3moj_rMzHWwnsItXS3IgERmSWN";
               $response = $value;
               $userIP = $_SERVER['REMOTE_ADDR'];
               $url ="https://www.google.com/recaptcha/api/siteverify?secret=$secretKey&response=$response&remoteip=$userIP";
               $response = \file_get_contents($url);
               $response = json_decode($response);
               //dd($response);
                if(!$response->success){
                    Session::flash('g-recaptcha-response', 'S\'il vous plait cocher votre captcha');
                    Session::flash('alert-class', 'alert-danger');
                    $fail($attribute.'Echec google reCaptcha');
                }
             },
        ];

        if ($this->input('managerAndFocalPoint')=='on') {
            $rules['delegueemail'] = 'nullable';
        }

        return $rules;
    }
}