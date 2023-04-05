<?php

namespace App\Http\Livewire\Role;

use App\Models\Role;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditRole extends ModalComponent
{
    use LivewireAlert;

    public $role;

    protected $rules = [
        'role.name' => 'required|unique:roles,name',
    ];

    public function mount(Role $role)
    {
        $this->role = $role;
    }

    public function update()
    {
        $this->validate();

        $this->role->update();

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

    public function render()
    {
        return view('livewire.role.edit-role');
    }
}
