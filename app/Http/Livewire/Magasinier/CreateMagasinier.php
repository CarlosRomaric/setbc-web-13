<?php

namespace App\Http\Livewire\Magasinier;

use App\Models\Role;
use App\Models\User;
use Panelys\Sms\Sms;
use App\Utilities\OSms;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Illuminate\Support\Facades\Log;


class CreateMagasinier extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $password;
    public $password_confirmation;
    public $storage_id;
    public $agribusiness_id = null;
    public $loading = false;
    public $generated_reference = '';


    protected function rules()
    {
        return [
            'user.lastname' => 'required|string',
            'user.firstname' => 'required|string',
            'user.email' => 'email|unique:users,email|nullable',
            //'user.username' => 'required|unique:users,username',
            'user.phone' => [
                'required',
                //'unique:users,phone'
                function ($attribute, $value, $fail) {
                    $value = str_replace(' ', '', $value);

                    // Vérifier que le numéro commence par 01, 05 ou 07
                    if (!preg_match('/^(01|05|07)/', $value)) {
                        $fail('Le numéro de téléphone doit commencer par 01, 05 ou 07');
                    }


                    if (strlen($value) !== 10) {
                        $fail("Le numéro doit contenir exactement 10 chiffres.");
                        return;
                    }

                    if (!in_array(substr($value, 0, 2), ['01', '05', '07'])) {
                        $fail("Le numéro doit commencer par 01, 05 ou 07.");
                        return;
                    }


                    $result = checkCustomerExistsPush($value);


                    if ($result) {
                        $fail('Le numéro saisit (' . $value . ') existe déjà dans notre système');
                    }
                }
            ],
            //'password' => 'required|min:4|same:password_confirmation',
            //'password_confirmation' => 'required|min:4|same:password',
        ];
    }

    protected function messages()
    {
        return [
            'user.phone.unique' => 'le numero saisi existe déjà dans notre système'
        ];
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    public function updateGeneratedReference()
    {
        // Récupérer l'agribusiness_id actuel
        $currentAgribusinessId = request()->user()->agribusiness_id;
        $agribusiness = Agribusiness::find($currentAgribusinessId);
        
        if ($agribusiness) {
            // Compter le nombre de magasiniers existants pour la coopérative
            $existingMagasinierCount = User::where('type', 'MAGASINIER')
                                           ->where('agribusiness_id', $currentAgribusinessId)
                                           ->count();
            $increment = str_pad($existingMagasinierCount + 1, 5, '0', STR_PAD_LEFT); // Format sur 5 chiffres
            $this->generated_reference = 'MAG-' . $agribusiness->reference . '-' . $increment;
        } else {
            $this->generated_reference = 'MAG-XXX-XXXXX'; // Valeur par défaut si l'agribusiness n'est pas trouvé
        }
    }

    public function mount()
    {
        $this->user = new User();
        $this->updateGeneratedReference();
    }

    public function save()
    {
        $this->loading = true;

        $this->user->phone = str_replace(' ', '', $this->user->phone);
        $this->validate();

        $this->user->username = $this->user->phone;
        $this->user->email = $this->user->phone . '@setbc.ci';
        $this->password = $this->user->phone;
        $this->user->password = bcrypt($this->password);
        $this->user->type = "MAGASINIER";
        $this->user->agribusiness_id = request()->user()->agribusiness_id ?: null;
        $this->user->buyer_id = request()->user()->buyer_id ?: null;
        $this->user->is_active = 1;

        // Récupérer l'agribusiness actuel
        $agribusiness = Agribusiness::find($this->user->agribusiness_id);
        
        // Compter le nombre de magasiniers existants pour la coopérative
        $existingMagasinierCount = User::where('type', 'MAGASINIER')
                                       ->where('agribusiness_id', $this->user->agribusiness_id)
                                       ->count();
        $increment = str_pad($existingMagasinierCount + 1, 5, '0', STR_PAD_LEFT); // Format sur 5 chiffres
        $this->user->reference = 'MAG-' . $agribusiness->reference . '-' . $increment;

        if (is_null($this->agribusiness_id)) {
            $this->user->departement = $agribusiness->departement;
            $this->user->delegation_id = $agribusiness->delegation_id;
        } else {
            $this->user->departement = request()->user()->agribusiness_id;
        }
        // dd($this->user);
        $this->user->save();

        // $data = ['user' => $this->user,'password'=>$this->password];
        // Mail::send('backend.user.mail', $data, function($message)
        // {
        // 	$message->to($this->user->email, $this->user->lastname.' '.$this->user->firstname)->subject('Création de compte magasinier');
        // });

        //$sms = new OSms();
        $sms = new Sms();
        // $sms->getTokenFromConsumerKey();
        // $sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "[SETBC] Vos accès pour l'application mobile. Login: ".$this->user->username." Mot de passe: ".$this->password);
        $sms->send([$this->user->phone], "[SETBC] Vos accès pour l'application mobile. Login: " . $this->user->username . " Mot de passe: " . $this->password);

        $this->user->roles()->sync(Role::whereName('MAGASINIER')->first()->id);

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
        return view('livewire.magasinier.create-magasinier');
    }
}
