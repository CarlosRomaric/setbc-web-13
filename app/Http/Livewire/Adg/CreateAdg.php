<?php

namespace App\Http\Livewire\Adg;

use App\Models\Role;
use App\Models\User;
use Panelys\Sms\Sms;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Log;
//use App\Utilities\OSms;
use Illuminate\Support\Facades\Mail;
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

    protected function rules()
    {
        return   [
            'user.reference' => [
                'required',
                'numeric',
                'digits:5',
                function ($attribute, $value, $fail) {
                    //dd($value);
                    // Vérifier si la référence existe déjà dans la base de données
                    $agribusiness = Agribusiness::where('id', auth()->user()->agribusiness_id)->first();
                    $matricule = 'GES-' . $agribusiness->reference . '-' . $value;

                    $matriculeCount = User::where('reference', $matricule)->count();

                    if ($matriculeCount > 0) {
                        $fail('Le matricule saisi existe déjà dans notre système');
                    }
                },
            ],
            'user.lastname' => 'required|string',
            'user.firstname' => 'required|string',
            'user.email' => 'required|email|unique:users,email|nullable',
            //'user.username' => 'required|unique:users,username',
            'unique:users,user.phone' => [
                'required',
                function ($attribute, $value, $fail) {
                    // Supprimer les espaces pour la validation
                    $value = str_replace(' ', '', $value);


                    // Vérifier que le numéro commence par 01, 05 ou 07
                    if (!preg_match('/^(01|05|07)/', $value)) {
                        $fail('Le numéro de téléphone doit commencer par 01, 05 ou 07');
                    }

                    // Vérifier que le numéro a exactement 10 chiffres
                    if (strlen($value) !== 10) {
                        $fail('Le numéro de téléphone doit contenir 10 chiffres');
                    }

                    // Vérification dans la table "delegue_saves"
                    $resultDelegueSaves = DelegueSave::where('phone', $value)
                        ->exists();

                    // Vérification dans la table "users"
                    $resultUsers = User::where('phone', $value)
                        ->exists();

                    // verification si le numero existe déjà dans PUSH
                    $result = checkCustomerExistsPush($value);

                    if ($resultDelegueSaves || $resultUsers || $result) {
                        $fail('le numéro saisi  existe déja dans notre système');
                    }
                }
            ],
            // 'password' => 'required|min:4|same:password_confirmation',
            // 'password_confirmation' => 'required|min:4|same:password',
        ];
    }
    protected function messages()
    {
        return [
            'user.phone.unique' => 'le numero saisi existe déjà dans notre système',
            'user.email' => 'le Champ  Adresse email est obligatoire'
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

        $this->validate();
        $this->loading = true;
        $this->user->phone = str_replace(' ', '', $this->user->phone);
        $this->password = $this->user->phone;
        $this->user->username = $this->user->phone;
        $this->user->password = bcrypt($this->password);
        $this->user->type = "ADG";

        $this->user->agribusiness_id = request()->user()->agribusiness_id;
        $agribusiness = Agribusiness::find($this->user->agribusiness_id);
        $this->user->departement = $agribusiness->departement;
        $this->user->first_activation = 0;
        $this->user->is_active = 1;
        $this->user->reference = 'GES-' . $agribusiness->reference . '-' . $this->user->reference;
        $this->user->save();

        //$sms = new OSms();
        $sms = new Sms();

        // $sms->getTokenFromConsumerKey();
        // $sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "[SETBC] Vos accès pour espace d'administation ADG. Login: ".$this->user->username." Mot de passe: ".$this->password);
        $sms->send([$this->user->phone], "[SETBC] Vos accès pour espace d'administation ADG. Login: " . $this->user->username . " Mot de passe: " . $this->password);

        $data = ['user' => $this->user, 'password' => $this->password];

        Mail::send('backend.user.mail', $data, function ($message) {
            $message->to($this->user->email, $this->user->lastname . ' ' . $this->user->firstname)->subject('Création de compte du gestionnaire de chargement');
        });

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
        return view('livewire.adg.create-adg', compact('agribusinesses'));
    }
}
