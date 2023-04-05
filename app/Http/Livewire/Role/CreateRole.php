<?php

namespace App\Http\Livewire\Role;

use App\Models\Role;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateRole extends ModalComponent
{
    use LivewireAlert;

    public $role;

    protected $rules = [
        'role.name' => 'required|unique:roles,name',
    ];

    public function mount()
    {
        $this->role = $role ?? new Role();
    }

    public function save()
    {
        $this->validate();

        $this->role->save();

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
        return view('livewire.role.create-role');
    }
}
