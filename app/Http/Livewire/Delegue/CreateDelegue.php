<?php

namespace App\Http\Livewire\Delegue;

use App\Models\Role;
use App\Models\User;
use Panelys\Sms\Sms;
use App\Utilities\OSms;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class CreateDelegue extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $password;
    public $password_confirmation;
	public $agribusiness_id;

    protected $rules = [
        'user.reference' => 'required|string|unique:users,reference',
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        //'user.email' => 'required|email||unique:users,email|min:8',
        'user.username' => 'required|unique:users,username',
        'user.phone' => 'required|unique:users,phone|numeric|digits:10',
        'password' => 'required|min:4|same:password_confirmation',
        'password_confirmation' => 'required|min:4|same:password',
    ];

    public function mount()
    {
        $this->user = $user ?? new User();
    }

    public function save()
    {
        $this->validate();

        $this->user->password = bcrypt($this->password);
        $this->user->type = "DELEGUE";
        $this->user->email = $this->user->phone.'@setbc.ci';
    
    	if(is_null($this->agribusiness_id)){
	        $this->user->agribusiness_id = request()->user()->agribusiness_id;
        	$agribusiness = Agribusiness::find($this->user->agribusiness_id);
        	$this->user->departement = $agribusiness->departement;
        	$this->user->first_activation = 0;
        	$this->user->is_active = 1;
        }else{
	        $this->user->agribusiness_id = $this->agribusiness_id;
        	$agribusiness = Agribusiness::find($this->user->agribusiness_id);
        	$this->user->departement = $agribusiness->departement;
        	$this->user->first_activation = 1;
        	$this->user->is_active = 1;
        }
        
        $this->user->save(); 
    
    	$sms = new Sms();
        //$sms->getTokenFromConsumerKey();
        //$sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "[SETBC] Vos accès pour l'applicattion mobile. Login: ".$this->user->username." Mot de passe: ".$this->password);
        $sms->send([$this->user->phone],'tel:+225'.$this->user->phone, "[SETBC] Vos accès pour l'applicattion mobile. Login: ".$this->user->username." Mot de passe: ".$this->password);
   		
    	$data = ['user' => $this->user,'password'=>$this->password];

        Mail::send('backend.user.createDelegue', ['data' => $delegue_save->toArray()], function($message) {
            $message->to(['e.botcheme@panelys.com','i.fleifel@panelys.com'])->subject('CCC - Demande de validation de compte delegue');
        });
    
        $this->user->roles()->sync(Role::whereName('DELEGUE')->first()->id);

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Enregistrement reussi.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);

        $this->emit('refreshList');
    }

    public function render()
    {	
   		$agribusinesses = Agribusiness::all();
        return view('livewire.delegue.create-delegue',compact('agribusinesses'));
    }
}
