<?php

namespace App\Http\Requests\SupportTicket;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Saisie d'un ticket de support depuis le back-office
 * (/support-tickets/visualization), même formulaire que l'application mobile
 * Support Call center. Réservé au rôle DEVELOPER, comme la page.
 *
 * Les listes fermées (fonction, canal, domaine, motif, délégation) sont
 * validées contre config/support_tickets.php et la table delegations : un
 * libellé saisi à la main créerait une nouvelle barre dans les graphiques.
 */
class StoreSupportTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) optional($this->user())->hasRole('DEVELOPER');
    }

    protected function prepareForValidation(): void
    {
        // Les champs vides du formulaire arrivent en "" : on les veut NULL en base,
        // comme les tickets du mobile, pour que les filtres whereNotNull restent justes.
        $this->merge(collect($this->except('attachments'))
            ->map(function ($value) {
                return is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value);
            })
            ->all());

        // Même format que le journal d'appels du mobile : chiffres collés (0778546846).
        if (is_string($this->input('phone_number'))) {
            $this->merge(['phone_number' => str_replace(' ', '', $this->input('phone_number'))]);
        }

        $this->completerCooperativeEtMatricule();
    }

    /**
     * Le matricule saisi par le support est la référence SCxxxxxx de la
     * coopérative : si un seul des deux arrive, on déduit l'autre, pour que les
     * tickets du back-office soient aussi complets que ceux du mobile.
     * Le nom n'est pas unique en base : on ne déduit le matricule que si le nom
     * désigne une seule coopérative.
     */
    private function completerCooperativeEtMatricule(): void
    {
        $cooperative = $this->input('cooperative');
        $matricule = $this->input('matricule');

        if (is_string($matricule) && $cooperative === null) {
            $nom = DB::table('agribusinesses')->where('reference', $matricule)->value('name');
            if ($nom !== null) {
                $this->merge(['cooperative' => trim($nom)]);
            }
        } elseif (is_string($cooperative) && $matricule === null) {
            $references = DB::table('agribusinesses')
                ->where('name', $cooperative)
                ->whereNotNull('reference')
                ->limit(2)
                ->pluck('reference');
            if ($references->count() === 1) {
                $this->merge(['matricule' => trim($references->first())]);
            }
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $cooperative = $this->input('cooperative');
            $matricule = $this->input('matricule');

            if (! is_string($cooperative) || ! is_string($matricule) || $validator->errors()->hasAny(['cooperative', 'matricule'])) {
                return;
            }

            $coherent = DB::table('agribusinesses')
                ->where('name', $cooperative)
                ->where('reference', $matricule)
                ->exists();

            if (! $coherent) {
                $validator->errors()->add('matricule', 'Ce matricule n\'est pas celui de la coopérative choisie.');
            }
        });
    }

    private function fonctionRattacheeACooperative(): bool
    {
        return in_array($this->input('fonction_appelant'), config('support_tickets.fonctions_cooperative'), true);
    }

    public function rules(): array
    {
        $attachments = config('support_tickets.attachments');

        return [
            'call_type' => ['required', Rule::in(array_keys(config('support_tickets.call_types')))],
            'phone_number' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9]{8,20}$/'],
            'call_time' => ['required', 'date', 'before_or_equal:now'],
            'call_duration' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'canal_contact' => ['required', Rule::in(config('support_tickets.canaux_contact'))],
            'fonction_appelant' => ['required', Rule::in(config('support_tickets.fonctions_appelant'))],
            'cooperative' => [
                Rule::requiredIf(function () {
                    return $this->fonctionRattacheeACooperative();
                }),
                'nullable', 'string', 'max:255', Rule::exists('agribusinesses', 'name'),
            ],
            'matricule' => ['nullable', 'string', 'max:255', Rule::exists('agribusinesses', 'reference')],
            'delegation_regionale' => ['nullable', 'string', Rule::exists('delegations', 'delegation_name')],
            'localite' => ['nullable', 'string', 'max:255'],
            'motif_appel' => ['required', Rule::in(config('support_tickets.motifs_appel'))],
            'domaine_resolution' => ['nullable', Rule::in(config('support_tickets.domaines_resolution'))],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(array_keys(config('support_tickets.statuses')))],
            'attachments' => ['nullable', 'array', 'max:' . $attachments['max_files']],
            'attachments.*' => ['file', 'mimes:' . $attachments['mimes'], 'max:' . $attachments['max_kb']],
        ];
    }

    public function attributes(): array
    {
        return [
            'call_type' => 'type d\'appel',
            'phone_number' => 'numéro de téléphone',
            'call_time' => 'date et heure de l\'appel',
            'call_duration' => 'durée',
            'canal_contact' => 'canal de contact',
            'fonction_appelant' => 'fonction de l\'appelant',
            'cooperative' => 'coopérative',
            'delegation_regionale' => 'délégation régionale',
            'localite' => 'localité',
            'motif_appel' => 'motif de l\'appel',
            'domaine_resolution' => 'domaine de résolution',
            'attachments.*' => 'pièce jointe',
        ];
    }

    public function messages(): array
    {
        return [
            'phone_number.regex' => 'Le numéro de téléphone ne doit contenir que des chiffres (8 à 20).',
            'call_time.before_or_equal' => 'La date de l\'appel ne peut pas être dans le futur.',
            'cooperative.required' => 'La coopérative est obligatoire pour cette fonction de l\'appelant.',
            'matricule.exists' => 'Ce matricule ne correspond à aucune coopérative.',
        ];
    }
}
