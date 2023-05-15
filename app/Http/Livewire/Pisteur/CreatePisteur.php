<?php

namespace App\Http\Livewire\Pisteur;

use App\Models\Role;
use App\Models\User;
use App\Models\Buyer;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Mail;
use App\Utilities\OSms;

class CreatePisteur extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $password;
    public $password_confirmation;
	public $buyer_id;
    public $loading = false;

    protected $rules = [
        'user.reference' => 'required|string|unique:users,reference',
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        'user.status' => 'numeric',
        'user.email' => 'required|email|unique:users,email|min:8',
        'user.username' => 'required|unique:users,username',
        'user.phone' => 'required|unique:users,phone|numeric|digits:10',
        'user.other_phone' => 'unique:users,other_phone|numeric|digits:10',
        'password' => 'required|min:4|same:password_confirmation',
        'password_confirmation' => 'required|min:4|same:password',
    ];

    public function mount()
    {
        $this->user = $user ?? new User();
    }

    public function save()
    {
        $this->loading = true;
        $this->validate();

        $this->user->password = bcrypt($this->password);
        $this->user->type = "PISTEUR";
        $this->user->status = 0;
        
    	if(is_null($this->buyer_id)){
	        $this->user->buyer_id = request()->user()->buyer_id;
        	$this->user->first_activation = 0;
        	$this->user->is_active = 1;
        }else{
	        $this->user->buyer_id = $this->buyer_id;
        	$this->user->first_activation = 1;
        	$this->user->is_active = 1;
        }
    	
    	$this->user->departement = '';
    
        $this->user->save();
    	
    	$sms = new OSms();
        $sms->getTokenFromConsumerKey();
        $sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "[SETBC] Vos accès pour l'applicattion mobile. Login: ".$this->user->username." Mot de passe: ".$this->password);
    
    	$data = ['user' => $this->user,'password'=>$this->password];

		Mail::send('backend.user.mail', $data, function($message) {
    		$message->to($this->user->email, $this->user->lastname.' '.$this->user->firstname)->subject('Création de compte pisteur');
		});
    
        $this->user->roles()->sync(Role::whereName('PISTEUR')->first()->id);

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
    	$buyers = Buyer::all();
        return view('livewire.pisteur.create-pisteur', compact('buyers'));
    }
}
