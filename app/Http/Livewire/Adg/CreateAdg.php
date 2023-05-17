<?php

namespace App\Http\Livewire\Adg;

use App\Models\Agribusiness;
use App\Models\Role;
use App\Models\User;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Mail;
use App\Utilities\OSms;


class CreateAdg extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $password;
    public $password_confirmation;
	public $agribusiness_id;
    public $loading = false;

    protected $rules = [
        'user.reference' => 'required|string|unique:users,reference',
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        //'user.email' => 'email|unique:users,email|nullable',
        'user.username' => 'required|unique:users,username',
        'user.phone' => 'required|unique:users,phone|numeric|digits:10',
        // 'password' => 'required|min:4|same:password_confirmation',
        // 'password_confirmation' => 'required|min:4|same:password',
    ];

    public function mount()
    {
        $this->user = $user ?? new User();
    }

    public function save()
    {
        $this->validate();
        $this->loading = true;
        $this->password = $this->user->phone;
        $this->user->email = $this->user->phone.'@setbc.ci';
        $this->user->password = bcrypt($this->password);
        $this->user->type = "ADG";
    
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
    
    	$sms = new OSms();
        $sms->getTokenFromConsumerKey();
        $sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "[SETBC] Vos accès pour espace d'administation ADG. Login: ".$this->user->username." Mot de passe: ".$this->password);
   		
    	$data = ['user' => $this->user,'password'=>$this->password];

		//Mail::send('backend.user.mail', $data, function($message)
	//	{
    	//	$message->to($this->user->email, $this->user->lastname.' '.$this->user->firstname)->subject('Création de compte délégué');
		//});
    
        $this->user->roles()->sync(Role::whereName('ADG')->first()->id);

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
   		$agribusinesses = Agribusiness::all();
        return view('livewire.adg.create-adg',compact('agribusinesses'));
    }
}