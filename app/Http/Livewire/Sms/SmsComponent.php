<?php

namespace App\Http\Livewire\Sms;

use Livewire\Component;
use Panelys\Sms\Sms;

class SmsComponent extends Component
{
    private $sms = []; 
    public $balance_sms;

    public function mount(){
        $this->sms = new Sms();
        // Un seul appel : balance() peut renvoyer une chaîne ou un tableau d'erreur sans clé 'balance'
        $balance = $this->sms->balance();
        $this->balance_sms = is_array($balance) ? ($balance['balance'] ?? '') : '';
        //dd($this->balance_sms);
    }
    public function render()
    {
        $data = [
            'balance_sms'=>$this->balance_sms
        ];
        return view('livewire.sms.sms-component', $data);
    }
}
