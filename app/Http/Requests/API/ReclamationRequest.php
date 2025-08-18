<?php

namespace App\Http\Requests\API;

use Illuminate\Foundation\Http\FormRequest;

class ReclamationRequest extends FormRequest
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
            'initiator' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'reclamation_type' => 'required|string|in:payment_issue,transaction_dispute,product_quality,pricing_issue,service_complaint,technical_issue,other',
            'description' => 'required|string|max:5000',
            'message_content' => 'nullable|string|max:5000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:5120', // 5MB max
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'initiator.required' => 'Le nom de l\'initiateur est requis',
            'email.email' => 'L\'adresse email doit être valide',
            'reclamation_type.required' => 'Le type de réclamation est requis',
            'reclamation_type.in' => 'Le type de réclamation sélectionné n\'est pas valide',
            'description.required' => 'La description est requise',
            'description.max' => 'La description ne peut pas dépasser 5000 caractères',
            'attachment.mimes' => 'Le fichier doit être de type: jpg, jpeg, png, pdf, doc, docx',
            'attachment.max' => 'Le fichier ne peut pas dépasser 5MB',
        ];
    }
}