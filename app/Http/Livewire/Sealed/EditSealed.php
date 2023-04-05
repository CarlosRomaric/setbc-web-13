<?php

namespace App\Http\Livewire\Sealed;

use App\Models\Sealed;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditSealed extends ModalComponent
{
    use LivewireAlert;

    public $sealed;

    public function mount(Sealed $sealed)
    {
        $this->sealed = $sealed;
    }

    public function update()
    {
       
    }

    public function render()
    {
        return view('livewire.sealed.edit-sealed');
    }

}
