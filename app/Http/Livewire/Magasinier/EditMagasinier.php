<?php

namespace App\Http\Livewire\Magasinier;

use App\Models\Agribusiness;
use App\Models\User;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditMagasinier extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $password;
    public $password_confirmation;
    public $storage_id;
    public $loading = false;
    public $champDesactive = true;

    protected $rules = [
        'user.reference' => 'required|string',
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        //'user.email' => 'required|email|min:8',
        //'user.username' => 'required',
        'user.phone' => 'required|numeric|digits:10',
        'password' => 'nullable|required_with:password_confirmation|min:4|same:password_confirmation',
        'password_confirmation' => 'nullable|required_with:password|min:4|same:password',
    ];

    public function mount(User $user)
    {
        $this->user = $user;
    }

    public function update()
    {
        $this->loading = true;
        $this->validate();

        if (isset($this->password) && !empty($this->password)) {
            $this->user->password = bcrypt($this->password);
        }
        $this->user->phone = str_replace(' ', '', $this->user->phone);
        $this->user->update();
        
        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Modification reussie.', [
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
        return view('livewire.magasinier.edit-magasinier');
    }

}
