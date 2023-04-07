<?php

namespace App\Http\Livewire\Permission;

use App\Models\Permission;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditPermission extends ModalComponent
{
    use LivewireAlert;

    public $permission;

    protected $rules = [
        'permission.name' => 'required|unique:permissions,name',
    ];

    public function mount(Permission $permission)
    {
        $this->permission = $permission;
    }

    public function update()
    {
        $this->validate();

        $this->permission->update();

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
        return view('livewire.permission.edit-permission');
    }
}
