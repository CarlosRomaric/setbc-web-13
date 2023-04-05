<?php

namespace App\Http\Livewire\Lot;

use Livewire\Component;

class Index extends Component
{
	public $data;

    public function render()
    {
        return view('livewire.lot.index');
    }

	public function mount($data)
    {
        $this->data = $data;
    }
	
}
