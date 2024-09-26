<?php

namespace App\Jobs;

use App\Models\Farmer;
use Illuminate\Bus\Queueable;
use App\Actions\GetSelectedYear;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportFarmerDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryFarmer;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryFarmer, $email, $filename)
    {
        $this->queryFarmer = $queryFarmer;
        $this->email = $email;
        $this->filename = $filename;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        //$farmerIds = collect($this->queryFarmer)->pluck('id');
        $farmerIds = $this->queryFarmer;

        $farmer = Farmer::whereIn('id',$farmerIds)->get();
        if($farmer->count()>0){
            foreach ($farmer as $row) {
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
        
        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                    $this->email
            ])->subject('SETBC | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
    }
}
