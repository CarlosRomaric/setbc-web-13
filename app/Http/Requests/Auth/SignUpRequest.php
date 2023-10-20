<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

use Session;
use App\Models\Farmer;
use Log;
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

    public function checkIfNumberExists($phoneNumber)
    {
        $farmer = Farmer::where('phone', $phoneNumber)->first();
        if(!is_null($farmer))
        {
            return true;
        }else{
            return false;
        }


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
            'phone' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    // Custom validation logic for the phone field
                    $value = str_replace(' ','',$value);
                    $result = checkCustomerExistsPush($value);
                    if ($result) {
                        $fail('Le numéro de Gérant fourni ('.$value.') est déjà utilisé dans Push.');
                    }
                },
            ],
            'phone_pca' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    // Custom validation logic for the phone field
                    $value = str_replace(' ','',$value);
                    $result = checkCustomerExistsPush($value);
                    if ($result) {
                        $fail('Le numéro de Président fourni ('.$value.') est déjà utilisé dans Push.');
                    }
                },
            ],
            'address' => 'required|string',
            'area' => 'required|string',
            // 'city' => 'required|string',
            'email' => 'required|email',
            'sections_number' => 'required|string',
            'producers_number' => 'required|string',
            'delegue_number' => 'required|string',
            'photo_commercial_register' => 'required|mimes:pdf,png,jpeg,jpg',
            'producers_file' => 'mimes:csv,xlsx,xlsl,xls',
            'photo_dfe' => 'required|mimes:pdf,png,jpeg,jpg',
            'portrait_photo_manager' => 'image',
            'picture_front_identity_document_manager' => 'required|image',
            'picture_back_identity_document_manager' => 'image',
            'picture_front_identity_document_pca'=>'required|image',
            'portrait_photo_manager'=>'required|image',
            'producers_file'=>'required',
            'deleguelastname' => 'required_if:managerAndFocalPoint,off',
            'deleguefirstname' => 'required_if:managerAndFocalPoint,off',
            'deleguecontact' => [
                'required_if:managerAndFocalPoint,off',
                function ($attribute, $value, $fail) {
                    $value = str_replace(' ','',$value);
                    if($value != '')
                    {
                        $result = checkCustomerExistsPush($value);
                        if ($result) {
                            $fail('Le numéro de Point Focal ('.$value.') est déjà utilisé dans Push.');
                        }
                    }

                },
            ],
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
                    Session::flash('alert-class', 'alert-danger mt-3');
                    $fail($attribute.' Echec google reCaptcha');
                }
             },
        ];



        if ($this->input('managerAndFocalPoint')=='on') {
            $rules['delegueemail'] = 'nullable';
        }

        

        return $rules;
    }


    public function messages()
    {
        return [
            
            'address.required'=>'Le champ adrese postale est obligatoire.',
            'area.required'=>'Le champ adrese physique est obligatoire.',
            'sections_number.required'=>'Le champ nombre de sections est obligatoire.',
            'producers_number.required'=>'Le champ nombre de producteurs  est obligatoire.',
            'choice_bank.required'=>'Le champ liste des banques  est obligatoire.',
            'certification_id.required'=>'Le champ liste des certifications  est obligatoire.',
            'delegue_number.required'=>'Le champ nombre de délégués  est obligatoire',
            'delegueemail.required_if' => 'Le champ email du point focal est obligatoire',
            'photo_commercial_register.required'=>'Le champ registre du commerce est obligatoire',
            'photo_dfe.required'=>'Le champ DFE est obligatoire',
            'picture_front_identity_document_manager.required'=>'Le champ pièce d\'identité du gérant (Recto) du gérant est obligatoire',
            'picture_front_identity_document_manager.image'=>'Le champ pièce d\'identité du gérant (Recto) du gérant doit etre fichier de type png, jepg',
            'picture_back_identity_document_manager.image'=>'Le champ pièce d\'identité du gérant (verso) du gérant doit etre fichier de type png, jepg',
            'managerfistname.required'=>'Le champ nom du gérant doit etre obligatoire',
            'managerlastname.required'=>'Le champ prénom du gérant doit etre obligatoire',
            'address.required'=>'Le champ adresse postale doit etre obligatoire',
            'matricule.required'=>'Le champ code de la société coopérative doit etre obligatoire',
        ];
    }
}