<?php

namespace App\Http\Livewire\Rechargement;

use App\Models\Reclamation;
use App\Models\Rechargement;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;


class RechargementPosReclamation extends ModalComponent
{

    public $rechargement, $rechargementId, $referenceRechargement, $cooperative, $matriculeCooperative, $delegation;
    public $fullname, $email, $contact, $typeReclamation, $description, $pieceJointe;
    public $loading = false;

    protected $rules = [
        'fullname' => 'required',
        'email' => 'required|email',
        'contact' => 'required',
        'description' => 'required',
        'typeReclamation' => 'required',
        'pieceJointe' => 'nullable|file|mimes:jpg,png,pdf|max:2048',
    ];

    public function messages()
    {
        return [
            'required' => "Veuillez remplir ce champ",
        ];
    }

    public function mount()
    {
        $this->rechargement = Rechargement::where('id', '=', $this->rechargementId)->first();
        $this->referenceRechargement = $this->rechargement->reference;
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
            'matriculeCooperative' => $this->matriculeCooperative,
            'cooperative' => $this->cooperative,
            'delegation' => $this->delegation,
        ];

        if($this->pieceJointe){
            $stored  = $this->pieceJointe->store('pj', 'public');
            $file = storage_path('app/public/' . $stored);
        }else{
            $file = null;
        }

        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com'];

        try {
            $reclamation = new Reclamation();
            $firstPrefix = random_int(100, 999);
            $secondPrefix = random_int(100, 999);
            $reclamation->canal = 'Rechargement POS';
            $reclamation->reference = "REC-{$firstPrefix}-{$secondPrefix}";
            $reclamation->initiator = $this->fullname;
            $reclamation->email = $this->email;
            $reclamation->phone = $this->contact;
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->description = $this->description;
            $reclamation->attachment = (empty($this->pieceJointe))?'':$this->pieceJointe->getClientOriginalName();
        
            $reclamation->message_content = json_encode($data);
            $reclamation->statut = 'En attente';
            $reclamation->agribusiness_id  = auth()->user()->agribusiness->id;
            $reclamation->save();

            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION : ' . $data["objet"]);
            });

            Mail::send('backend.reclamation.rechargement-mail', ["data" => $data], function ($message) use ($data, $emails, $file) {
                $message->to($emails, '')
                    ->subject('SETBC_RECLAMATION RECHARGEMENT POS : ' . $data["objet"]);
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
        }finally {
            $this->loading = false;
            $this->reset(['fullname', 'email', 'contact', 'typeReclamation', 'description', 'pieceJointe']);
        }


        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.rechargement.rechargement-pos-reclamation');
    }
}
