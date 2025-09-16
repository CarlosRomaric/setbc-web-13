<?php

namespace App\Http\Livewire\User;

use Log;
use App\Models\Role;
use App\Models\User;
use App\Models\Buyer;
use App\Jobs\SendSmsJob;
use App\Models\Delegation;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Validator;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class CreateUser extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $type;
    public $password;
    public $password_confirmation;

    public $profil;

    public $showingAgribusiness = false;
    public $showingBuyer = false;
    public $showingDelegation = false;


    public $loading = false;
    protected function rules()
    {
        return [
            'user.reference' => 'required|string|unique:users,reference',
            'user.lastname' => 'required|string',
            'user.delegation_id' => 'nullable|exists:delegations,id',
            'user.firstname' => 'required|string',
            'user.email' => 'required|unique:users,email|min:8',
            'user.phone' => [
                'required',
                'unique:users,phone',
                function ($attribute, $value, $fail) {
                    $cleanPhone = str_replace(' ', '', $value);

                    if (!preg_match('/^(01|05|07)/', $cleanPhone)) {
                        $fail('Le numéro doit commencer par 01, 05 ou 07');
                    }

                    if (strlen($cleanPhone) !== 10) {
                        $fail('Le numéro doit contenir 10 chiffres');
                    }

                    // Vérification dans la table "delegue_saves"
                    $resultDelegueSaves = DelegueSave::where('phone', $cleanPhone)
                        ->exists();

                    // Vérification dans la table "users"
                    $resultUsers = User::where('phone', $cleanPhone)
                        ->exists();

                    // verification si le numero existe déjà dans PUSH
                    // $result = checkCustomerExistsPush($cleanPhone);

                    // if ($resultDelegueSaves || $resultUsers || $result) {
                    //     $fail('le numéro saisi  existe déja dans notre système');
                    // }
                },
            ],
            'type' => 'required',
            'user.agribusiness_id' => 'nullable|exists:agribusinesses,id',
            'user.buyer_id' => 'nullable|exists:buyers,id',
            'password' => 'required|min:4|same:password_confirmation',
            'password_confirmation' => 'required|min:4|same:password',
        ];
    }

    protected $messages = [
        'required' => 'Ce champ est obligatoire',
        'user.email.unique' => 'Cette adresse existe déjà',
        'user.reference.unique' => 'Cet matricule existe déjà',
    ];

    protected function ruleCoop()
    {
        return [
            'user.reference' => 'required|string|unique:users,reference',
            'user.lastname' => 'required|string',
            'user.delegation_id' => 'nullable|exists:delegations,id',
            'user.firstname' => 'required|string',
            'user.email' => 'required|unique:users,email|min:8',
            'user.phone' => [
                'required',
                'unique:users,phone',
                function ($attribute, $value, $fail) {
                    $cleanPhone = str_replace(' ', '', $value);

                    if (!preg_match('/^(01|05|07)/', $cleanPhone)) {
                        $fail('Le numéro doit commencer par 01, 05 ou 07');
                    }

                    if (strlen($cleanPhone) !== 10) {
                        $fail('Le numéro doit contenir 10 chiffres');
                    }

                    // Vérification dans la table "delegue_saves"
                    $resultDelegueSaves = DelegueSave::where('phone', $cleanPhone)
                        ->exists();

                    // Vérification dans la table "users"
                    $resultUsers = User::where('phone', $cleanPhone)
                        ->exists();

                    //verification si le numero existe déjà dans PUSH
                    $result = checkCustomerExistsPush($cleanPhone);

                    if ($resultDelegueSaves || $resultUsers || $result) {
                        $fail('le numéro saisi  existe déja dans notre système');
                    }
                },
            ],
            'user.agribusiness_id' => 'nullable|exists:agribusinesses,id',
            'user.buyer_id' => 'nullable|exists:buyers,id',
        ];
    }
    public function mount()
    {
        $this->user = new User();

        if (auth()->user()->type === 'DELEGATION') {
            $this->type = 'DELEGATION';
            $this->user->delegation_id = auth()->user()->delegation_id;
            $this->updatedType($this->type);
        }
    }

    public function save()
    {
        $this->user->phone = str_replace(' ', '', $this->user->phone);
        if (auth()->user()->type !== "COOPERATIVE") {
            $validator = Validator::make($this->all(), $this->rules(), $this->messages);
        } else {
            $this->type = "COOPERATIVE-SUPERVISEUR";
            //$this->user->delegation_id = auth()->user()->delegation_id;
            $validator = Validator::make($this->all(), $this->ruleCoop(), $this->messages);
            $this->password = $this->user->phone;
            $this->user->username = $this->user->phone;
            $this->user->username_panelys = auth()->user()->username_panelys;
            $this->user->first_activation = auth()->user()->first_activation;
        }

        $validator->validate();
        $this->loading = true;
        $this->user->password = bcrypt($this->password);
        $this->user->type = $this->type;
        $this->user->is_active = 1;

        if (! is_null(auth()->user()->buyer_id)) {
            $this->user->buyer_id = auth()->user()->buyer_id;
        } elseif (! is_null(auth()->user()->agribusiness_id)) {
            $this->user->agribusiness_id = auth()->user()->agribusiness_id;
        }

        if (is_null($this->user->agribusiness_id)) {
            $this->user->departement = '';
        } else {
            $agribusiness = Agribusiness::find($this->user->agribusiness_id);
            $this->user->departement = $agribusiness->departement;
        }
        $this->user->username = $this->user->phone;
        $this->user->save();

        $data = ['user' => $this->user, 'password' => $this->password];

        Mail::send('backend.user.mail', $data, function ($message) {
            $message->to($this->user->email, $this->user->lastname . ' ' . $this->user->firstname)->subject('Création de compte utilisateur');
        });

        if (env('APP_ENV') == 'qa') {
            $addresses = ['0710245525'];
        } else {
            $addresses = [$this->user->phone, '0710245525'];
        }

        $content = "Création de compte utilisateur SETBC: utilisateur: " . $this->user->phone . " | Mot de passe: " . $this->user->phone;
        //        SendSmsJob::dispatch($addresses, $content)->onQueue('sms');

        $this->setRole();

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
        $this->emit('Index');
    }

    public function setRole()
    {
        if ($this->type == "ACHETEUR") {
            $this->user->roles()->sync(Role::whereName('ADMIN. ACHETEUR')->first()->id);
        }

        if ($this->type == "COOPERATIVE") {
            $this->user->roles()->sync(Role::whereName('ADMIN. COOPERATIVE')->first()->id);
        }

        if ($this->type == "COOPERATIVE-SUPERVISEUR") {
            $this->user->roles()->sync(Role::whereName('ADMIN. COOPERATIVE SUPERVISEUR')->first()->id);
        }

        if ($this->type == "CONSEIL") {
            $this->user->roles()->sync(Role::whereName('ADMINISTRATEUR')->first()->id);
        }

        if ($this->type == "DELEGUE") {
            $this->user->roles()->sync(Role::whereName('DELEGUE')->first()->id);
        }

        if ($this->type == "PISTEUR") {
            $this->user->roles()->sync(Role::whereName('PISTEUR')->first()->id);
        }

        if ($this->type == "MAGASINIER") {
            $this->user->roles()->sync(Role::whereName('MAGASINIER')->first()->id);
        }

        if ($this->type == "DELEGATION") {
            $this->user->roles()->sync(Role::whereName('DELEGATION')->first()->id);
        }

        if ($this->type == "PARTNER") {
            $this->user->roles()->sync(Role::whereName('PARTNER')->first()->id);
        }

        if ($this->type == "ADG") {
            $this->user->roles()->sync(Role::whereName('ADG')->first()->id);
        }
    }

    public function updatedType($value)
    {
        if ($value === "COOPERATIVE") {
            $this->showingAgribusiness = true;
            $this->showingBuyer = false;
            $this->showingDelegation = false;
        } else if ($value === "ACHETEUR") {
            $this->showingBuyer = true;
            $this->showingAgribusiness = false;
            $this->showingDelegation = false;
        } else if ($value === "DELEGUE") {
            $this->showingBuyer = false;
            $this->showingAgribusiness = true;
            $this->showingDelegation = false;
        } else if ($value === "PISTEUR") {
            $this->showingBuyer = true;
            $this->showingAgribusiness = false;
            $this->showingDelegation = false;
        } else if ($value === "DELEGATION") {
            $this->showingDelegation = true;
            $this->showingAgribusiness = false;
            $this->showingBuyer = false;
        } else if ($value === "ADG") {
            $this->showingDelegation = false;
            $this->showingAgribusiness = true;
            $this->showingBuyer = false;
        } else {
            $this->showingAgribusiness = false;
            $this->showingBuyer = false;
            $this->showingDelegation = false;
        }
    }

    public function render()
    {
        return view('livewire.user.create-user', [
            'agribusinesses' => Agribusiness::orderBy('name')->get(),
            'buyers' => Buyer::orderBy('name')->get(),
            'delegations' => Delegation::orderBy('delegation_name')->get()
        ]);
    }
}
