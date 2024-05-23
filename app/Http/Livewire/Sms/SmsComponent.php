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
        if(isset($this->sms->balance()['balance'])){
        $this->balance_sms = $this->sms->balance()['balance'];
        }else{
            $this->balance_sms ='';
        }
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
