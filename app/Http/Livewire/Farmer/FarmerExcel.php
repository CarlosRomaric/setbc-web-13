<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;

use Livewire\Component;
use App\Jobs\ExportExcelJob;
use App\Actions\GetSelectedYear;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Jobs\ExportFarmerDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class FarmerExcel extends ModalComponent
{
    use LivewireAlert;

    public $email, $queryFarmer;

    public function rules()
    {
        $rules = [
            'email' => 'required|email',
        ];

        return $rules;
    }

    public function mount($sessionKey)
    {
        
        $this->queryFarmer = session($sessionKey);
    }

    public function exportSelected()
    {
        $this->validate();
        dd($this->queryFarmer);
        ExportFarmerDataJob::dispatch($this->queryFarmer, $this->email, 'document-liste-des-producteurs-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours, l vous sera envoyer par email une fois le fichier prêt.');
    }


    public function render()
    {
        return view('livewire.farmer.farmer-excel');
    }
}
