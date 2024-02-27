<?php

namespace App\Http\Requests\Auth;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use Session;
use App\Models\Farmer;
use Illuminate\Foundation\Http\FormRequest;
use Log;

class SignupStepTwoRequest extends FormRequest
{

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
            'name_pca'=>'required',
            'firstname_pca'=>'required',
            'email_pca'=>'required|email',
            'phone_pca' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    // Custom validation logic for the phone field
                    $value = str_replace(' ','',$value);
                    $result = checkCustomerExistsPush($value);
                    $demande = AgribusinessSign::where('phone_pca',$value)->get();
                   
                    if ( $result || ($demande->count() > 0)  ) {
                        $fail('Le numéro saisit ('.$value.') existe déjà dans notre système.');
                    }

                },
            ],
            'picture_front_identity_document_pca'=>'required|image|max:2048',
            'picture_back_identity_document_pca'=>'image|max:2048',
            'managerfistname'=>'required|string|max:100',
            'managerlastname' => 'required|string|max:50',
            'email' => 'required|email|max:50',
            'phone' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    // Custom validation logic for the phone field
                    $value = str_replace(' ','',$value);
                    $result = checkCustomerExistsPush($value);
                    $demande = AgribusinessSign::where('phone',$value)->get();
                    $demande = Agribusiness::where('phone',$value)->get();
                   
                    if ($result || ($demande->count() > 0)) {
                        $fail('Le numéro saisit ('.$value.') existe déjà dans notre système');
                    }

                },
            ],
            
            'portrait_photo_manager' => 'image|max:2048',
            'picture_front_identity_document_manager' => 'required|image|max:2048',
            'picture_back_identity_document_manager' => 'image|max:2048',
            // 'deleguelastname' => 'required_if:managerAndFocalPoint,off',
            // 'deleguefirstname' => 'required_if:managerAndFocalPoint,off',
            // 'delegueemail' => 'required_if:managerAndFocalPoint,off|email|unique:users,email',
            // 'deleguecontact' => [
            //     'required_if:managerAndFocalPoint,off',
            //     function ($attribute, $value, $fail) {
            //         $value = str_replace(' ','',$value);
            //         if($value != '')
            //         {
            //             $result = checkCustomerExistsPush($value);
            //             if ($result) {
            //                 $fail('Le numéro de Point Focal ('.$value.') est déjà utilisé dans Push.');
            //             }
            //         }

            //     },
            // ],  
            // 'picture_front_identity_document_focal_point' => 'image|required_if:managerAndFocalPoint,off|max:2048',
            // 'picture_back_identity_document_focal_point' => 'image|max:2048',
            // 'g-recaptcha-response' => function ($attribute, $value, $fail){
            //     //qa
            //    $secretKey = '6LciKSolAAAAAJl2LI2RMlHKR1U3ETXhRpKOWNUf';
            //    //local 
            //    //$secretKey = "6LfbLTclAAAAAB3moj_rMzHWwnsItXS3IgERmSWN";
            //    $response = $value;
            //    $userIP = $_SERVER['REMOTE_ADDR'];
            //    $url ="https://www.google.com/recaptcha/api/siteverify?secret=$secretKey&response=$response&remoteip=$userIP";
            //    $response = \file_get_contents($url);
            //    $response = json_decode($response);
            //    //dd($response);
            //     if(!$response->success){
            //         Session::flash('g-recaptcha-response', 'S\'il vous plait cocher votre captcha');
            //         Session::flash('alert-class', 'alert-danger mt-3');
            //         $fail($attribute.' Cochez le reCaptcha');
            //     }
            //  },
        ];

        if ($this->input('managerAndFocalPoint')=='on') {
            $rules['delegueemail'] = 'nullable';
        }

        return $rules;
    }

    public function messages(){
        return [
            'name_pca.required'=>'Ce champ est obligatoire',
            'firstname_pca.required'=>'Ce champ est obligatoire',
            'email_pca.required'=>'Ce champ est obligatoire',
            'email_pca.email'=>'vous devez renseignez une adresse email correcte',
            'phone_pca.required'=>'Ce champ est obligatoire',
            'managerfistname.required'=>'Ce champ est obligatoire',
            'managerlastname.required'=>'Ce champ est obligatoire',
            'email.required'=>'Ce champ est obligatoire',
            'email.email'=>'vous devez renseignez une adresse email correcte',
            'email.max'=>'ce champ email ne doit contenir que 50 caractères',
            'phone.required'=>'Ce champ est obligatoire',
            'picture_front_identity_document_pca.required'=>'Ce champ est obligatoire',
            'picture_front_identity_document_pca.image'=>'Ce fichier doit être une image',
            'picture_front_identity_document_pca.max'=>'La taille maximale de ce fichier doit être de 2 M0',
            'picture_back_identity_document_pca.image'=>'Ce fichier doit être une image',
            'picture_back_identity_document_pca.max'=>'La taille maximale de ce fichier doit être de 2 M0',
            'portrait_photo_manager.required'=>'Ce champ est obligatoire',
            'portrait_photo_manager.image'=>'Ce fichier doit être une image',
            'portrait_photo_manager.max'=>'La taille maximale de ce fichier doit être de 2 M0',
            'picture_front_identity_document_manager.required'=>'Ce champ est obligatoire',
            'picture_front_identity_document_manager.image'=>'Ce fichier doit être une image',
            'picture_front_identity_document_manager.max'=>'La taille maximale de ce fichier doit être de 2 M0',
            'picture_back_identity_document_manager.image'=>'Ce fichier doit être une image',
            'picture_back_identity_document_manager.max'=>'La taille maximale de ce fichier doit être de 2 M0',
            'deleguelastname.required_if'=>'Ce champ est obligatoire',
            'deleguefirstname.required_if'=>'Ce champ est obligatoire ',
            'delegueemail.required_if'=>'Ce champ est obligatoire ',
            'delegueemail.email'=>'vous devez renseignez une adresse email correcte',
            'delegueemail.unique'=>'cette une adresse email a déjà été utilisé',
            'deleguecontact.required_if'=>'Cet champ est obligatoire ',
            'picture_front_identity_document_focal_point.required_if'=>'Ce champ est obligatoire',
            'picture_front_identity_document_focal_point.image'=>'Ce fichier doit être une image',
            'picture_front_identity_document_focal_point.max'=>'La taille maximale de ce fichier doit être de 2 M0',
            'picture_back_identity_document_focal_point.image'=>'Ce fichier doit être une image',
            'picture_back_identity_document_focal_point.max'=>'La taille maximale de ce fichier doit être de 2 M0',
        ];
    }
}
