<?php

namespace App\Http\Livewire\Simbox;
use App\Models\Simbox;
use App\Models\Delegation;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;



class CreateSimbox extends ModalComponent
{
    use LivewireAlert;

    public $loading = false;
    public $simbox;
    public $delegation_id;
    
    protected $rules = [
        'simbox.number_simbox'=>'required',
       
    ];

    public function mount(Delegation $delegation)
    {
        $this->delegation_id = $delegation->id;
        $this->simbox = new Simbox();
    }

    public function save(){
        $this->simbox->delegation_id =  $this->delegation_id;
        $this->simbox->number_simbox =  str_replace(' ', '', $this->simbox->number_simbox);
        $this->simbox->save();
        $this->loading = true;
        $this->validate();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Enregistrement reussi.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);
        sleep(5);
        $this->loading = false;
        $this->emit('refreshList');
    }

    public function render()
    {
        return view('livewire.simbox.create-simbox');
    }
}
