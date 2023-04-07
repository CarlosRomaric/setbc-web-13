<?php

namespace App\Http\Livewire\Year;

use App\Models\Year;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class ConfirmYear extends ModalComponent
{
    public $year;
  
    public function render(Year $year)
    {
        return view('livewire.year.confirm-year');
    }
}
