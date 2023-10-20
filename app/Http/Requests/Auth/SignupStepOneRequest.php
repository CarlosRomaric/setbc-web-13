<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class SignupStepOneRequest extends FormRequest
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
            'address' => 'required|string',
            'area' => 'required|string',
            'photo_commercial_register' => 'required|mimes:pdf,png,jpeg,jpg',
            'photo_dfe' => 'required|mimes:pdf,png,jpeg,jpg',
            'certification_id' => 'required',
            'choice_bank' => 'required',
            'sections_number' => 'required|string',
            'producers_number' => 'required|string',
            'delegue_number' => 'required|string',
            'producers_file' => 'mimes:csv,xlsx,xlsl,xls',
        ];
        
        return $rules;
    }

    public function messages()
    {
        return [
            'matricule.required'=>'Ce champ est  obligatoire',
            'name.required'=>'Ce champ est  obligatoire',
            'sigle.required'=>'Ce champ est obligatoire',
            'delegation_id.required'=>'Ce champ est obligatoire',
            'departement.required'=>'Ce Champ est obligatoire',
            'address.required'=>'Ce champ est  obligatoire',
            'area.required'=>'Ce champ est  obligatoire',
            'photo_commercial_register.required'=>'Ce champ est obligatoire',
            'photo_dfe.required'=>'Ce champ est obligatoire',
            'choice_bank.required'=>'Ce champ est  obligatoire',
            'certification_id.required'=>'Ce champ est  obligatoire',
            'sections_number.required'=>'Ce champ est  obligatoire',
            'producers_number.required'=>'Ce champ est  obligatoire',
            'delegue_number.required'=>'Ce champ est  obligatoire',
            'producers_file.mimes' => 'le fichier que vous devez uploader doit être de l\'un de ces types csv,xlsx,xlsl,xls ',
        ];
    }
}
