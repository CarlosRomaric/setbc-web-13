<?php 

namespace App\Http\Livewire\ExportExcel;

use Maatwebsite\Excel\Concerns\FromCollection;

class ExportExcel implements FromCollection
{
    public $data;

    public function __construct($data){
        
        $this->data = $data;
    }

    public function collection()
    {
        return $this->data;
    }
}