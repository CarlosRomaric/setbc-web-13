<?php

namespace App\Jobs;

use App\Models\Year;
use App\Models\Storage;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;


class ExportStorageDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryStorage;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryStorage, $email, $filename)
    {
        $this->queryStorage = $queryStorage;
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
        $storageIds = collect($this->queryStorage)->pluck('id');

        $storage = Storage::whereIn('id',$storageIds)->get();

        $data = [];
        foreach($storage as $row) {

            if($row->agribusiness_id){
                $agribusiness = $row->agribusiness->delegation->delegation_name ?? ''.$row->agribusiness->city ?? '';
            }
        
          $buyer = ($row->buyer_id)?$row->buyer->address:'';

          $data[]=[
            'Magasin'=> $row->name.' '.$row->town,
            'Cooperative/Acheteur'=>$row->agribusiness->sigle ?? $row->buyer->name  ?? $row->buyer->firstname.' '.$row->buyer->lastname.'-'.$buyer.'-'.$agribusiness,
            'Qté Receptionée Café (Kg)' =>$row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                        $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                        if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Café' && $year->state==1)
                            return $t + $Verified_purchase_item->purchaseItem->weight;
                    }, 0));
            }, 0),
            'Qté Receptionée Cacao (Kg)'=>$row->verifiedPurchases->reduce(function ($total, $verified_purchase) {
                return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                        $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                        if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name=='Cacao' && $year->state==1)
                            return $t + $Verified_purchase_item->purchaseItem->weight;
                    }, 0));
            }, 0),
            'Qté en stock Café (Kg)'=> $row->CafeStock,
            'Qté en stock Cacao (Kg)'=> $row->CacaoStock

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
