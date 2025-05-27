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


    protected function rules()
    {
        return [
            'user.reference' => [
                'required',
                'numeric',
                'digits:5',
                function ($attribute, $value, $fail) {
                    //dd($value);
                    // Vérifier si la référence existe déjà dans la base de données
                    $agribusiness = Agribusiness::where('id', auth()->user()->agribusiness_id)->first();
                    $matricule = 'MAG-' . $agribusiness->reference . '-' . $value;
                    Log::info('Validation started for reference: ' . $matricule);
                    $matriculeCount = User::where('reference', $matricule)->count();
                    Log::info('Matricule count in the database: ' . $matriculeCount);
                    if ($matriculeCount > 0) {
                        $fail('Le matricule saisi existe déjà dans notre système');
                    }
                },
            ],
            'user.lastname' => 'required|string',
            'user.firstname' => 'required|string',
            //'user.email' => 'email|unique:users,email|nullable',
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

    public function mount()
    {
        $this->user = new User();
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



        if (is_null($this->agribusiness_id)) {
            $agribusiness = Agribusiness::find($this->user->agribusiness_id);
            $this->user->departement = $agribusiness->departement;
        } else {
            $this->user->departement = request()->user()->agribusiness_id;
        }
        $this->user->reference = 'MAG-' . $agribusiness->reference . '-' . $this->user->reference;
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
