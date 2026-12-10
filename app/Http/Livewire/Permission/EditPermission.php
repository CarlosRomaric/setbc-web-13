<?php

namespace App\Http\Livewire\Permission;

use App\Models\Permission;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditPermission extends ModalComponent
{
    use LivewireAlert;

    public $permission;

    protected function rules(): array
    {
        return [
            'permission.name' => ['required', 'unique:permissions,name,' . $this->permission->id, \App\Support\NovaAccess::notReservedRule()],
        ];
    }

    public function mount(Permission $permission)
    {
        abort_unless(\Illuminate\Support\Facades\Gate::allows('PERMISSION EDITION'), 403);
        // Contre-revue appsec : le rôle NOVA et la permission NOVA ACCES ne se renomment pas.
        abort_if(\App\Support\NovaAccess::isReservedName($permission->name), 403);
        $this->permission = $permission;
    }

    public function update()
    {
        // ⚠️ Un composant Livewire est une route à part entière : la garde est ici.
        abort_unless(\Illuminate\Support\Facades\Gate::allows('PERMISSION EDITION'), 403);
        abort_if(\App\Support\NovaAccess::isReservedName($this->permission->getOriginal('name')), 403);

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
