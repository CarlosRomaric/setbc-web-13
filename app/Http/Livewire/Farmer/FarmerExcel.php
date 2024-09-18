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

    public function exportSelected()
    {
        $this->validate();
        
        ExportFarmerDataJob::dispatch($this->queryFarmer, $this->email, 'document-liste-des-producteurs-'.date('d-m-Y-H-m'));
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours, l vous sera envoyer par email une fois le fichier prêt.');
    }

    public function getDataForExcel(){
        $data = [];
        if($this->query()->count()>0)
        {
            foreach ($this->query()->get() as $row) {
                $year = (new GetSelectedYear())->run();
    
                        $weight = $row->purchases()->where('year_id', $year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                        }, 0);
    
                        $amount_no_push = format_amount($row->totalAmountQuery($row->id) - $row->totalPushAmountQuery($row->id));
                        $amount_push = format_amount($row->totalPushAmountQuery($row->id));
    
                $data[]=[
                    'Matricule'=>$row->identifier,
                    'Nom et prénoms'=> $row->civility.' '.$row->lastname.' '.$row->firstname.' '.$row->phone,
                    'Département/Délégation'=>`$row->agribusiness ? $row->agribusiness->departement :. '-'.$row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : ''`,
                    'Qte vendue /Quota'=>$weight.' / '.$row->getQuotaFarmers(),
                    'Montant réglé (FCFA)'=>format_amount($row->totalAmountQuery($row->id)),
                    'Montant réglé en PUSH / CASH (FCFA)'=> $amount_push.' / '.$amount_no_push,
                ];
            }
        }else{
            $data[]=[
                'Matricule'=>'',
                'Nom et prénoms'=> '',
                'Département/Délégation'=>'',
                'Qte vendue /Quota'=>'',
                'Montant réglé (FCFA)'=>'',
                'Montant réglé en PUSH / CASH (FCFA)'=> '',
            ];
        }

        return $data;
    }

    public function render()
    {
        return view('livewire.farmer.farmer-excel');
    }
}
