<?php

namespace App\Http\Livewire\Permission;

use App\Models\Permission;
use LivewireUI\Modal\ModalComponent;

class CreatePermission extends ModalComponent
{

    public $name;
    public $permission;

    protected $rules = [
        'permission.name' => 'required|unique:permissions,name',
    ];

    public function mount()
    {
        $this->permission = $permission ?? new Permission();
    }

    public function save()
    {
        $this->validate();

        $this->permission->save();

        $this->reset();
        $this->closeModal();
    }

    public function updated($name)
    {
        $this->validateOnly($name, [
            'permission.name' => 'required|min:2',
        ]);
    }

    public function render()
    {
        return view('livewire.permission.create-permission');
    }
}
