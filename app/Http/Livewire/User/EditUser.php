<?php

namespace App\Http\Livewire\User;

use App\Models\Agribusiness;
use App\Models\Buyer;
use App\Models\User;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditUser extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $type;
    public $password;
    public $password_confirmation;

    public $showingAgribusiness = false;
    public $showingBuyer = false;

    protected $rules = [
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        'user.email' => 'required|email|min:8',
        //'user.username' => 'required',
        'user.phone' => 'required|numeric|digits:10',
        // 'type' => 'required',
        // 'user.agribusiness_id' => 'nullable|exists:agribusinesses,id',
        // 'user.buyer_id' => 'nullable|exists:buyers,id',
        'password' => 'nullable|required_with:password_confirmation|min:4|same:password_confirmation',
        'password_confirmation' => 'nullable|required_with:password|min:4|same:password',
    ];

    public function mount(User $user)
    {
        $this->type = $user->type;
        $this->user = $user;
        $this->setType($user->type);
    }

    public function update()
    {
    
        $this->validate();

        if (isset($this->password) && !empty($this->password)) {
            $this->user->password = bcrypt($this->password);
        }

        // $this->user->type = $this->type;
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

        $this->emit('refreshList');
    }

    public function updatedType($value)
    {
        $this->setType($value);
    }

    private function setType($value)
    {
        if ($value === "COOPERATIVE") {
            $this->showingAgribusiness = true;
            $this->showingBuyer = false;

            $this->user->buyer_id = null;
        } else if ($value === "ACHETEUR") {
            $this->showingBuyer = true;
            $this->showingAgribusiness = false;

            $this->user->agribusiness_id = null;
        } else {
            $this->showingAgribusiness = false;
            $this->showingBuyer = false;

            $this->user->buyer_id = null;
            $this->user->agribusiness_id = null;
        }
    }

    public function render()
    {
        return view('livewire.user.edit-user', [
            'agribusinesses' => Agribusiness::orderBy('name')->get(),
            'buyers' => Buyer::orderBy('name')->get()
        ]);
    }

}
