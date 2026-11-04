<?php

namespace App\Http\Livewire\Delegue;

use Log;
use App\Models\User;
use Livewire\Component;
use App\Models\Reclamation;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;


class ReclamationDelegue extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $delegue, $delegueId;
    public $matriculeDelegue, $delegueFullname ,$contactDelegue, $cooperativeDelegue, $matriculeCooperative;
    public $fullname, $email, $contact, $typeReclamation, $description, $pieceJointe, $delegation;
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
        $this->delegue = User::where('id', '=', $this->delegueId)->first();
        $this->matriculeDelegue = $this->delegue->reference;
        $this->delegueFullname = $this->delegue->lastname . ' ' . $this->delegue->firstname;
        $this->contactDelegue = $this->delegue->phone;
        $this->cooperativeDelegue = $this->delegue->agribusiness->name;
        $this->matriculeCooperative = $this->delegue->agribusiness->reference;
        $this->delegation = $this->delegue->agribusiness->delegation->delegation_name;
    }


    public function save()
    {
        $this->validate();
        $this->loading = true;
       
        $data = [
            'objet'=> $this->typeReclamation,
            'matriculeDelegue' => $this->matriculeDelegue,
            'delegueFullname' => $this->delegueFullname,
            'contactDelegue' => $this->contactDelegue,
            'cooperative' => $this->cooperativeDelegue,
            'matriculeCooperative' => $this->matriculeCooperative,
            'fullname' => $this->fullname,
            'contact' => str_replace(' ', '', $this->contact),
            'email' => $this->email,
            'pieceJointe' => $this->pieceJointe,
            'description' => $this->description,
            'delegation' => $this->delegation
        ];

        if($this->pieceJointe){
            $stored  = $this->pieceJointe->store('pj', 'public');
            $file = storage_path('app/public/' . $stored);
        }else{
            $file = null;
        }

        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com', 'd.korahi@push-ci.com', 'o.koffi@push-ci.com'];

        try {
            
            //enregistrement de la reclamationdans la table reclamation 
            $reclamation = new Reclamation();
            $firstPrefix = random_int(100, 999);
            $secondPrefix = random_int(100, 999);
            $reclamation->canal = 'Delegue';
            $reclamation->reference = "REC-{$firstPrefix}-{$secondPrefix}";
            $reclamation->initiator = $this->fullname;
            $reclamation->email = $this->email;
            $reclamation->phone =  str_replace(' ', '', $reclamation->phone);
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->description = $this->description;
            $reclamation->attachment = (empty($this->pieceJointe))?'':$this->pieceJointe->getClientOriginalName();
           
            $reclamation->message_content = json_encode($data);
            $reclamation->statut = 'En attente';
            $reclamation->agribusiness_id = $this->delegue->agribusiness->id;
            $reclamation->save();
            $data['reference'] = $reclamation->reference;
           
            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION : ' . $data["objet"]);
            });
        
            Mail::send('backend.reclamation.delegue-mail', ["data" => $data], function ($message) use ($data, $emails, $file) {
                $message->to($emails, '')
                    ->subject('SETBC_RECLAMATION DELEGUE'. $data['reference'].' : '. $data["objet"]);
                    Log::info("attachement location");
                    Log::info($file);
                if (file_exists($file)) {
                    Log::info("image link: " . public_path() . "/storage/" . $file);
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
        return view('livewire.delegue.reclamation-delegue');
    }
}
