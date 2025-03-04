<?php

namespace App\Http\Livewire\Reclamation;


use Livewire\Component;
use App\Models\Reclamation;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Mail;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class StatusReclamation extends ModalComponent
{
    use LivewireAlert;
    
    public $reclamationId;
    public $reclamation;
    public $status, $comment;
    public $loading = false;

    public function rules()
    {
        $rules = [
            'status' => 'required',
        ];

        return $rules;
    }

    public function messages()
    {
        return [
            'required' => "Veuillez Changez le statut de la réclamation",
        ];
    }

    public function mount($reclamationId)
    {
        $this->reclamationId = $reclamationId;
        $this->reclamation = Reclamation::where('id', '=', $this->reclamationId)->first();
        $this->status = $this->reclamation->statut;
    }

    public function changeStatus()
    {
       $this->loading = true;
       $this->validate();

       if($this->reclamation->statut == 'En attente'){

       
        $this->reclamation->statut = $this->status;
        $this->reclamation->save();

        $data = [
            'reference' => $this->reclamation->reference,
            'objet' => $this->reclamation->reclamation_type,
            'statut' => $this->reclamation->statut,
            'fullname'=> $this->reclamation->initiator,
            'message' => $this->reclamation->message,
            'comment' => $this->comment,
        ];
        $emailInitiator = $this->reclamation->email;
        
            Mail::send('backend.reclamation.cloture-reclamation', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION CLOTURE DE LA RECLAMATION   '.$data['reference'] .' : '. $data["objet"]);
            });

            $this->alert('success', 'Statut de la réclamation mis à jour avec succès');
            $this->emit('refreshList');
        }else{
            $this->alert('error', 'La réclamation a déjà été traitée');
        }
        $this->loading = false;
        $this->reset(['comment', 'status']);
        $this->closeModal();
    }


    public function render()
    {
        
        return view('livewire.reclamation.status-reclamation');
    }
}
