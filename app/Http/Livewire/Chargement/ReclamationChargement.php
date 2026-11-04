<?php

namespace App\Http\Livewire\Chargement;

use Log;
use App\Models\User;
use Livewire\Component;
use App\Models\Chargement;
use App\Models\Reclamation;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;


class ReclamationChargement extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $chargement, $chargementId, $status;
    public $referenceChargement, $storage, $produit;
    public $cooperative, $matriculeCooperative, $departement, $delegation;
    public $fullname, $email, $contact, $typeReclamation, $description, $pieceJointe;
    public $loading = false;

    protected $rules = [
        'fullname'        => ['required', 'string', 'max:255', 'regex:/^[\p{L}\s\'\-]+$/u'],
        'email'           => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/'],
        'contact'         => ['required', 'string', 'max:20', 'regex:/^(01|05|07)[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}$/'],
        'description'     => 'required',
        'typeReclamation' => 'required',
        'pieceJointe'     => 'nullable|file|mimes:jpg,png,pdf|max:2048',
    ];

    public function messages()
    {
        return [
            'fullname.regex' => 'Le nom ne doit contenir que des lettres, espaces, tirets ou apostrophes',
            'contact.regex'  => 'Le numéro de téléphone doit commencer par 01, 05 ou 07 et contenir 10 chiffres',
            'email.regex'    => 'L\'adresse email doit être au format valide (ex: nom.prenom@domaine.com)',
            'required'       => "Veuillez remplir ce champ",
        ];
    }

    public function mount()
    {

        $this->chargement = Chargement::where('id', '=', $this->chargementId)->first();
        $this->referenceChargement = $this->chargement->reference;
        $this->storage = $this->chargement->storages->first()->name;
        $this->cooperative = auth()->user()->agribusiness->name;
        $this->matriculeCooperative = auth()->user()->agribusiness->reference;
        $this->departement = auth()->user()->agribusiness->departement;
        $this->produit = $this->chargement->speculation->speculation_name;
        $this->status = $this->chargement->status;
        $this->delegation = auth()->user()->agribusiness->delegation->delegation_name;
    }

    public function save()
    {
        $this->validate();
        $this->loading = true;

        $data = [
            'objet' => $this->typeReclamation,
            'motif' => 'Anomalie chargement',
            'referenceChargement' => $this->referenceChargement,
            'poids' => $this->chargement->quantity,
            'storage' => $this->storage,
            'produit' => $this->produit,
            'statut' => $this->status,
            'cooperative' => $this->cooperative,
            'matriculeCooperative' => $this->matriculeCooperative,
            'typeReclamation' => $this->typeReclamation,
            'fullname' => $this->fullname,
            'email' => $this->email,
            'contact' => str_replace(' ', '', $this->contact),
            'description' => $this->description,
            'pieceJointe' => $this->pieceJointe,
            'delegation' => $this->delegation,
        ];


        if ($this->pieceJointe) {
            $stored = $this->pieceJointe->store('pj', 'public');
            $file = storage_path('app/public/' . $stored);
        } else {
            $file = null;
        }

        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com', 'd.korahi@push-ci.com', 'o.koffi@push-ci.com'];

        try {

            $reclamation = new Reclamation();
            $firstPrefix = random_int(100, 999);
            $secondPrefix = random_int(100, 999);
            $reclamation->canal = 'Chargement';
            $reclamation->reference = "REC-{$firstPrefix}-{$secondPrefix}";
            $data['reference'] = $reclamation->reference;
            $reclamation->initiator = $this->fullname;
            $reclamation->email = $this->email;
            $reclamation->phone = $this->contact;
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->motif = 'Anomalie chargement';
            $reclamation->description = $this->description;
            $reclamation->attachment = (empty($this->pieceJointe)) ? '' : $this->pieceJointe->getClientOriginalName();

            $reclamation->message_content = json_encode($data);
            $reclamation->statut = 'En attente';
            $reclamation->agribusiness_id = auth()->user()->agribusiness->id;
            if(auth()->user()->type=="ADG")
            {
                $reclamation->user_id = auth()->user()->id;
            }
            else
            {
                $reclamation->user_id = null;
            }
            $reclamation->save();
            $data['dateReclamation'] = date('d/m/Y', strtotime($reclamation->created_at));

            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION : ' . $data["objet"]);
            });

            Mail::send('backend.reclamation.chargement-mail', ["data" => $data], function ($message) use ($data, $emails, $file) {
                $message->to($emails, '')
                    ->subject('SETBC_RECLAMATION CHARGEMENT ' . $data['reference'] . ' : ' . $data["objet"]);
                Log::info("attachement location");
                Log::info($file);
                if (file_exists($file)) {
                    Log::info("image link: " . public_path() . "/pj/" . $file);
                    $message->attach($file);
                }
            });
            $this->alert('success', 'Votre réclamation a été soumise. Elle sera traitée dans les meilleurs délais. Le support SETBC vous contactera si nécessaire.', [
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


        $this->loading = false;
        $this->reset();
    }

    public function render()
    {
        return view('livewire.chargement.reclamation-chargement');
    }
}
