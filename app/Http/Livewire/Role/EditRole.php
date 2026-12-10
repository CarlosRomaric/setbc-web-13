<?php

namespace App\Http\Livewire\Role;

use App\Models\Role;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditRole extends ModalComponent
{
    use LivewireAlert;

    public $role;
    public $loading = false;

    protected function rules(): array
    {
        return [
            'role.name' => ['required', 'unique:roles,name,' . $this->role->id, \App\Support\NovaAccess::notReservedRule()],
        ];
    }

    public function mount(Role $role)
    {
        abort_unless(\Illuminate\Support\Facades\Gate::allows('ROLE EDITION'), 403);
        // Contre-revue appsec : le rôle NOVA et la permission NOVA ACCES ne se renomment pas.
        abort_if(\App\Support\NovaAccess::isReservedName($role->name), 403);
        $this->role = $role;
    }

    public function update()
    {
        // ⚠️ Un composant Livewire est une route à part entière : la garde est ici.
        abort_unless(\Illuminate\Support\Facades\Gate::allows('ROLE EDITION'), 403);
        abort_if(\App\Support\NovaAccess::isReservedName($this->role->getOriginal('name')), 403);

        $this->validate();

        $this->role->update();
        $this->loading = true;
        $this->reset();
        $this->closeModal();

        sleep(5);
        $this->loading = false;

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
