<?php

namespace App\Http\Requests\Auth;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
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
            'matricule' => [
                'required',
                'string',
                // 'regex:/^SC\d{6}$/',
                'regex:/^(SC\d{6}|A\d{8})$/',

                function ($attribute, $value, $fail) {
                    $matriculeAgribusinessExist = Agribusiness::where('reference', $value)->first();
                    $matriculeAgribusinessSignExist = AgribusinessSign::where('matricule', $value)
                        ->whereNotIn('matricule', function ($query) {
                            $query->select('reference')
                                ->from('agribusinesses'); // Correction du nom de la table
                        })
                        ->first();
                    //dd($matriculeAgribusinessSignExist, $matriculeAgribusinessExist);
                    if ($matriculeAgribusinessSignExist || $matriculeAgribusinessExist) {
                        $fail('Le matricule existe déjà dans le système. Entrez un nouveau matricule');
                    }
                }
            ],
            'name' => 'required|string|max:100',
            'sigle' => 'required|string|regex:/^[A-Za-z]+$/|max:10',
            'delegation_id' => 'required|exists:delegations,identifier',
            'departement' => 'required|string',
            // Le libellé de ce champ porte un astérisque depuis toujours, mais la
            // règle correspondante manquait : le formulaire annonçait un champ
            // obligatoire que rien ne vérifiait. Un astérisque sans règle n'est
            // qu'une décoration.
            'sous_prefecture' => 'required|string|max:100',
            'address' => 'required|string|max:100',
            'area' => 'required|string|max:50',
            'photo_commercial_register' => 'required|mimes:pdf,png,jpeg,jpg|max:2048',
            'photo_dfe' => 'required|mimes:pdf,png,jpeg,jpg|max:2048',
            'certification_id' => 'required',
            'choice_bank' => 'required',
            'sections_number' => 'required|string',
            'producers_number' => 'required|string',
            'delegue_number' => 'required|string',
            'producers_file' => 'mimes:csv,xlsx,xlsl,xls|max:20480',
        ];

        return $rules;
    }

    public function messages()
    {
        return [
            'matricule.required' => 'Ce champ est  obligatoire',
            'matricule.regex' => 'Le matricule doit commencer par "SC" suivi de 6 chiffres. ou "A" suivi de 8 chiffres',
            'matricule.regex' => '',
            'name.required' => 'Ce champ est  obligatoire',
            'name.max' => 'Ce champ ne doit contenir que 100 caractères',
            'sigle.required' => 'Ce champ est obligatoire',
            'sigle.regex' => 'Ce champ ne doit contenir que des caractères alphabétiques',
            'delegation_id.required' => 'Ce champ est obligatoire',
            'departement.required' => 'Ce Champ est obligatoire',
            'sous_prefecture.required' => 'Ce champ est obligatoire',
            'sous_prefecture.max' => 'Ce champ ne doit contenir que 100 caractères',
            'address.required' => 'Ce champ est  obligatoire',
            'address.max' => 'Ce champ ne doit contenir que 100 caractères',
            'area.required' => 'Ce champ est  obligatoire',
            'area.max' => 'Ce champ ne doit contenir que 50 caractères',
            'photo_commercial_register.required' => 'Ce champ est obligatoire',
            'photo_commercial_register.max' => 'la taille maximale du fichier doit etre de 2 Mo',
            'photo_dfe.required' => 'Ce champ est obligatoire',
            'photo_dfe.max' => 'La taille maximale de ce fichier doit être de 2 M0',
            'choice_bank.required' => 'Ce champ est  obligatoire',
            'certification_id.required' => 'Ce champ est  obligatoire',
            'sections_number.required' => 'Ce champ est  obligatoire',
            'producers_number.required' => 'Ce champ est  obligatoire',
            'delegue_number.required' => 'Ce champ est  obligatoire',
            'producers_file.mimes' => 'le fichier que vous devez uploader doit être de l\'un de ces types csv,xlsx,xlsl,xls',
            'producers_file.max' => 'La taille maximale de ce fichier doit être de 20 M0',
        ];
    }
}
