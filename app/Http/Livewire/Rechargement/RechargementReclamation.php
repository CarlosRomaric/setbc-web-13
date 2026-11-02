<?php

namespace App\Http\Livewire\Rechargement;

use Log;
use Livewire\Component;
use App\Models\Reclamation;
use App\Models\Rechargement;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class RechargementReclamation extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $rechargement, $rechargementId, $referenceRechargement, $montant,  $cooperative, $matriculeCooperative, $typeRechargement;
    public $fullname, $email, $contact, $typeReclamation, $description, $pieceJointe, $delegation;
    public $loading = false;

    protected $rules = [
        'fullname'        => ['required', 'string', 'max:255', 'regex:/^[\p{L}\s\'\-]+$/u'],
        'email'           => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/'],
        'contact'         => ['required', 'string', 'max:20', 'regex:/^(01|05|07)[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}$/'],
        'description'     => 'required|string|min:10',
        'typeReclamation' => 'required|string',
        'pieceJointe'     => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
    ];

    public function messages(): array
    {
        return [
            'fullname.regex'    => 'Le nom ne doit contenir que des lettres, espaces, tirets ou apostrophes',
            'contact.regex'     => 'Le numéro de téléphone doit commencer par 01, 05 ou 07 et contenir 10 chiffres',
            'required'          => 'Veuillez remplir ce champ',
            'email.regex'       => 'L\'adresse email doit être au format valide (ex: nom.prenom@domaine.com)',
            'description.min'   => 'La description doit contenir au moins 10 caractères',
            'pieceJointe.mimes' => 'Le fichier doit être au format JPG, PNG ou PDF',
            'pieceJointe.max'   => 'Le fichier ne doit pas dépasser 2 Mo',
        ];
    }

    public function mount()
    {

        $this->rechargement = Rechargement::where('id', $this->rechargementId)->first();
        $this->referenceRechargement = $this->rechargement->reference;
        $this->montant = $this->rechargement->amount;
        $this->cooperative = auth()->user()->agribusiness->name;
        $this->matriculeCooperative = auth()->user()->agribusiness->reference;
        $this->delegation = auth()->user()->agribusiness->delegation->delegation_name;
    }

    public function save()
    {
        $this->validate();
        $this->loading = true;

        $data = [
            'objet' => $this->typeReclamation,
            'referenceRechargement' => $this->referenceRechargement,
            'montant' => number_format($this->montant, 0, ',', ' '),
            'dateRechargement' => date('d-m-Y H:i:s', strtotime($this->rechargement->created_at)),
            'matriculeCooperative' => $this->matriculeCooperative,
            'cooperative' => $this->cooperative,
            'typeReclamation' => $this->typeReclamation,
            'fullname' => $this->fullname,
            'email' => $this->email,
            'contact' => str_replace(' ', '', $this->contact),
            'description' => $this->description,
            'pieceJointe' => $this->pieceJointe,
            'delegation' => $this->delegation,
        ];
        if ($this->pieceJointe) {
            $stored  = $this->pieceJointe->store('pj', 'public');
            $file = storage_path('app/public/' . $stored);
        } else {
            $file = null;
        }

        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com', 'd.korahi@push-ci.com', 'o.koffi@push-ci.com'];

        try {
            $reclamation = new Reclamation();
            $firstPrefix = random_int(100, 999);
            $secondPrefix = random_int(100, 999);
            $reclamation->canal = 'Rechargement';
            $reclamation->reference = "REC-{$firstPrefix}-{$secondPrefix}";
            $reclamation->initiator = $this->fullname;
            $reclamation->email = $this->email;
            $reclamation->phone = str_replace(' ', '', $this->contact);
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->description = $this->description;
            $reclamation->attachment = (empty($this->pieceJointe)) ? '' : $this->pieceJointe->getClientOriginalName();

            $reclamation->message_content = json_encode($data);
            $reclamation->statut = 'En attente';
            $reclamation->agribusiness_id  = auth()->user()->agribusiness->id;
            $reclamation->save();
            $data['reference'] = $reclamation->reference;
            $data['dateReclamation'] = date('d-m-Y H:i:s', strtotime($reclamation->created_at));
            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION ' . $data['reference'] . ' : ' . $data["objet"]);
            });


            Mail::send('backend.reclamation.rechargement-mail', ["data" => $data], function ($message) use ($data, $emails, $file) {
                $message->to($emails, '')
                    ->subject('SETBC_RECLAMATION RECHARGEMENT ' . $this->typeRechargement . ' : ' . $data["objet"]);
                Log::info("attachement location");
                Log::info($file);
                if (file_exists($file)) {
                    Log::info("image link: " . public_path() . "/pj/" . $file);
                    $message->attach($file);
                }
            });
            $this->alert('success', 'Votre réclamation a été soumise. Elle sera traitée dans les meilleurs délais. Le support SNT vous contactera si nécessaire.', [
                'position' => 'top-end',
                'timer' => 14000,
                'position' => 'center',
                'height' => '400',
                'width' => '700'
            ]);
        } catch (\Exception $e) {

            $this->alert('error', 'Échec de l\'envoi de la réclamation. Veuillez réessayer.');
        } finally {
            $this->loading = false;
            $this->reset(['fullname', 'email', 'contact', 'typeReclamation', 'description', 'pieceJointe']);
        }

        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.rechargement.rechargement-reclamation');
    }
}
