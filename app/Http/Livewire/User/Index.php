<?php

namespace App\Http\Livewire\User;

use App\Models\User;
use Livewire\Component;


class Index extends Component
{
  

    public $userCount;

    protected $listeners = ['Index' => '$refresh'];

    public function render()
    {

        if(isset(auth()->user()->agribusiness->id)){
            $this->userCount = User::UserLimitWithCoopAdminProfile(auth()->user()->username_panelys);
            //dd($userCount);
        }
        
        return view('livewire.user.index');
    }
}
