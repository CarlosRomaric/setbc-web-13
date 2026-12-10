<?php

namespace App\Http\Livewire\Permission;

use App\Models\Permission;
use LivewireUI\Modal\ModalComponent;

class CreatePermission extends ModalComponent
{

    public $name;
    public $permission;

    protected function rules(): array
    {
        return [
            'permission.name' => ['required', 'unique:permissions,name', \App\Support\NovaAccess::notReservedRule()],
        ];
    }

    public function mount()
    {
        abort_unless(\Illuminate\Support\Facades\Gate::allows('PERMISSION AJOUT'), 403);
        $this->permission = new Permission();
    }

    public function save()
    {
        // ⚠️ Un composant Livewire est une route à part entière : la garde est ici.
        abort_unless(\Illuminate\Support\Facades\Gate::allows('PERMISSION AJOUT'), 403);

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
