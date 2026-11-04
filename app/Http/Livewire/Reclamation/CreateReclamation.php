<?php

namespace App\Http\Livewire\Reclamation;

use Log;
use App\Models\Reclamation;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class CreateReclamation extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    // Champs saisis par l'utilisateur
    public string $fullname        = '';
    public string $email           = '';
    public string $contact         = '';
    public string $motif           = '';
    public string $typeReclamation = '';
    public string $description     = '';
    public        $pieceJointe     = null;
    public bool   $loading         = false;

    // Contexte coopérative (lecture seule, alimenté dans mount)
    public string $cooperative   = '';
    public string $matriculeCoop = '';
    public string $departement   = '';
    public string $delegation    = '';
    public        $agribusinessId;

    // Données chargées depuis le JSON
    public array $motifs           = [];
    public array $typesDisponibles = [];

    // Livewire v2 : équivalent de #[Validate]
    protected $rules = [
        'fullname'         => ['required', 'string', 'max:255', 'regex:/^[\p{L}\s\'\-]+$/u'],
        'email'            => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/'],
        'contact'          => ['required', 'string', 'max:20', 'regex:/^(01|05|07)[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}$/'],
        'motif'            => 'nullable|string',
        'typeReclamation'  => 'required|string',
        'description'      => 'required|string|min:10',
        'pieceJointe'      => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
    ];

    public function messages(): array
    {
        return [
            'fullname.regex'        => 'Le nom ne doit contenir que des lettres, espaces, tirets ou apostrophes',
            'contact.regex'         => 'Le numéro de téléphone doit commencer par 01, 05 ou 07 et contenir 10 chiffres',
            'required'              => 'Veuillez remplir ce champ',
            'email.regex'           => 'L\'adresse email doit être au format valide (ex: nom.prenom@domaine.com)',
            'description.min'       => 'La description doit contenir au moins 10 caractères',
            'pieceJointe.mimes'     => 'Le fichier doit être au format JPG, PNG ou PDF',
            'pieceJointe.max'       => 'Le fichier ne doit pas dépasser 2 Mo',
        ];
    }

    public function mount(): void
    {
        // Eager-load en une seule requête pour éviter le N+1
        $agribusiness = auth()->user()->load('agribusiness.delegation')->agribusiness;

        $this->agribusinessId = $agribusiness->id;
        $this->cooperative    = $agribusiness->name ?? '';
        $this->matriculeCoop  = $agribusiness->reference ?? '';
        $this->departement    = $agribusiness->departement ?? '';
        $this->delegation     = optional($agribusiness->delegation)->delegation_name ?? '';

        $this->motifs = array_keys($this->loadMotifTypes());
    }

    public function updatedMotif(): void
    {
        $this->typeReclamation = '';
        $this->typesDisponibles = $this->loadMotifTypes()[$this->motif] ?? [];
    }

    private function loadMotifTypes(): array
    {
        return json_decode(
            file_get_contents(resource_path('json/reclamation_types.json')),
            true
        );
    }

    public function save(): void
    {
        $this->validate();
        $this->loading = true;

        $contactSanitized = str_replace(' ', '', $this->contact);

        $data = [
            'objet'         => $this->typeReclamation,
            'motif'         => $this->motif,
            'cooperative'   => $this->cooperative,
            'matriculeCoop' => $this->matriculeCoop,
            'departement'   => $this->departement,
            'delegation'    => $this->delegation,
            'fullname'      => $this->fullname,
            'email'         => $this->email,
            'contact'       => $contactSanitized,
            'description'   => $this->description,
        ];

        $file = null;
        if ($this->pieceJointe) {
            $stored = $this->pieceJointe->store('pj', 'public');
            $file   = storage_path('app/public/' . $stored);
        }

        $emails = [
            'c.nguetta@push-ci.com',
            'i.fleifel@push-ci.com',
            'a.nadou@push-ci.com',
            'e.botcheme@push-ci.com',
            'agbozia@push-ci.com',
            'r.gnaba@push-ci.com',
            's.ehui@push-ci.com',
            'd.korahi@push-ci.com',
            'o.koffi@push-ci.com',
        ];

        try {
            $reclamation                   = new Reclamation();
            $reclamation->canal            = 'BO Reclamation';
            $reclamation->reference        = 'REC-' . random_int(100, 999) . '-' . random_int(100, 999);
            $reclamation->initiator        = $this->fullname;
            $reclamation->email            = $this->email;
            $reclamation->phone            = $contactSanitized;
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->motif            = $this->motif ?: null;
            $reclamation->description      = $this->description;
            $reclamation->attachment       = $this->pieceJointe
                ? $this->pieceJointe->getClientOriginalName()
                : '';
            if (isset($stored)) {
                $data['attachmentPath'] = $stored;
            }
            $reclamation->message_content  = json_encode($data);
            $reclamation->statut           = 'En attente';
            $reclamation->agribusiness_id  = $this->agribusinessId;
            $reclamation->user_id          = auth()->user()->type === 'ADG'
                ? auth()->user()->id
                : null;
            $reclamation->save();

            $data['reference']       = $reclamation->reference;
            $data['canal']           = $reclamation->canal;
            $data['dateReclamation'] = now()->format('d/m/Y H:i:s');

            $emailInitiator = $this->email;

            Mail::send(
                'backend.reclamation.accusee-reception',
                ['data' => $data],
                function ($message) use ($data, $emailInitiator) {
                    $message->to($emailInitiator)
                        ->subject('SEBTC BO RECLAMATION ACCUSÉ DE RECEPTION : ' . $data['objet']);
                }
            );

            Mail::send(
                'backend.reclamation.general-mail',
                ['data' => $data],
                function ($message) use ($data, $emails, $file, $reclamation) {
                    $message->to($emails)
                        ->subject('SEBTC BO RECLAMATION ' . $reclamation->reference . ' : ' . $data['objet']);
                    if ($file && file_exists($file)) {
                        $message->attach($file);
                    }
                }
            );

            $this->alert('success', 'Votre réclamation a été soumise. Elle sera traitée dans les meilleurs délais. Le support SNT vous contactera si nécessaire.', [
                'position' => 'center',
                'timer'    => 14000,
                'height'   => '400',
                'width'    => '700',
            ]);
        } catch (\Exception $e) {
            Log::error('CreateReclamation::save() — ' . $e->getMessage());
            $this->alert('error', 'Échec de l\'envoi de la réclamation. Veuillez réessayer.');
        } finally {
            $this->loading = false;
            $this->reset(['fullname', 'email', 'contact', 'motif', 'typeReclamation', 'description', 'pieceJointe']);
        }

        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.reclamation.create-reclamation');
    }
}
