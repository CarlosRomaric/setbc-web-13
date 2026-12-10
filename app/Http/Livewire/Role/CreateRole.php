<?php

namespace App\Http\Livewire\Role;

use App\Models\Role;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateRole extends ModalComponent
{
    use LivewireAlert;

    public $role;
    public $loading = false;

    protected function rules(): array
    {
        return [
            'role.name' => ['required', 'unique:roles,name', \App\Support\NovaAccess::notReservedRule()],
        ];
    }

    public function mount()
    {
        abort_unless(\Illuminate\Support\Facades\Gate::allows('ROLE AJOUT'), 403);
        $this->role = new Role();
    }

    public function save()
    {
        // ⚠️ Un composant Livewire est une route à part entière : la garde est ici.
        abort_unless(\Illuminate\Support\Facades\Gate::allows('ROLE AJOUT'), 403);

        $this->validate();
        $this->loading = true;
        $this->role->save();

        $this->reset();
        $this->closeModal();

        sleep(5);
        $this->loading = false;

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
