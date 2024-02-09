<?php

namespace App\Http\Livewire\Adg;

use App\Models\Role;
use App\Models\User;
use Panelys\Sms\Sms;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
//use App\Utilities\OSms;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;


class CreateAdg extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $password;
    public $password_confirmation;
	public $agribusiness_id;
	public $agribusinessS;
    public $loading = false;

    protected function rules() {
        return   [
            'user.reference' => [
                'required',
                'numeric',
                'digits:5',
                function($attribute, $value, $fail) {
                    //dd($value);
                    // Vérifier si la référence existe déjà dans la base de données
                    $agribusiness = Agribusiness::where('id',auth()->user()->agribusiness_id)->first();
                    $matricule = 'GES-'.$agribusiness->reference.'-'.$value;
                    Log::info('Validation started for reference: ' . $matricule);
                    $matriculeCount = User::where('reference', $matricule)->count();
                    Log::info('Matricule count in the database: ' . $matriculeCount);
                    if ($matriculeCount > 0) {
                        $fail('Le matricule saiait existe déjà dans notre système');
                    }
                },
            ],
            'user.lastname' => 'required|string',
            'user.firstname' => 'required|string',
            'user.email' => 'email|unique:users,email|nullable',
            //'user.username' => 'required|unique:users,username',
            'user.phone' => 'required|unique:users,phone|numeric|digits:10',
            // 'password' => 'required|min:4|same:password_confirmation',
            // 'password_confirmation' => 'required|min:4|same:password',
        ];
    } 
    protected function messages(){
        return [
            'user.phone.unique'=>'le numero saisit existe déjà dans notre système'
        ];
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }
  

    public function mount()
    {
        $this->user = $user ?? new User();
    }

    public function save()
    {
        $this->user->phone= str_replace(' ', '', $this->user->phone);
        $this->validate();
        $this->loading = true;
        $this->password = $this->user->phone;
        $this->user->email = $this->user->email;
        //$this->user->email = $this->user->phone.'@setbc.ci';
        $this->user->username = $this->user->phone;
        $this->user->password = bcrypt($this->password);
        $this->user->type = "ADG";

        $this->user->agribusiness_id = request()->user()->agribusiness_id;
        $agribusiness = Agribusiness::find($this->user->agribusiness_id);
        $this->user->departement = $agribusiness->departement;
        $this->user->first_activation = 0;
        $this->user->is_active = 1;
        $this->user->reference = 'GES-'.$agribusiness->reference.'-'.$this->user->reference;
        $this->user->save(); 
    
    	//$sms = new OSms();
    	$sms = new Sms();
        
        // $sms->getTokenFromConsumerKey();
        // $sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "[SETBC] Vos accès pour espace d'administation ADG. Login: ".$this->user->username." Mot de passe: ".$this->password);
        $sms->send([$this->user->phone], "[SETBC] Vos accès pour espace d'administation ADG. Login: ".$this->user->username." Mot de passe: ".$this->password);
   		
    	$data = ['user' => $this->user,'password'=>$this->password];

		// Mail::send('backend.user.mail', $data, function($message)
	    // 	{
    	// 	$message->to($this->user->email, $this->user->lastname.' '.$this->user->firstname)->subject('Création de compte du gestionnaire de chargement');
		// });
    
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