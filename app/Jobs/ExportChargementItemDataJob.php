<?php

namespace App\Jobs;

use App\Models\ChargementItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportChargementItemDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryChargementItem;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryChargementItem, $email, $filename)
    {
        $this->queryChargementItem = $queryChargementItem;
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
        $chargementItemIds = collect($this->queryChargementItem)->pluck('id');

        $chargementItem = ChargementItem::whereIn('id',$chargementItemIds)->get();
        $data = [];
        if($chargementItem->count()>0){
            foreach($chargementItem as $row){
                $data[]= [
                    'Quantité chargée (kg)'=>$row->weight,
                    'Producteur'=>$row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname,
                    'scellé'=>' '.$row->sealed->code.'',
                    'Magasinier'=> $row->user->firstname.' '.$row->user->lastname,
                    'Délégué'=>$row->sealed->purchaseItem->first()->purchase->user->lastname.' '.$row->sealed->purchaseItem->first()->purchase->user->firstname,
                    'Date'=>date("d-m-Y",strtotime($row->created_at)),
                    'Heure'=>date("H:i:s",strtotime($row->created_at)),
                ];
            }
        }else{
            $data[]= [
                'Quantité chargée (kg)'=>'',
                'Producteur'=>'',
                'scellé'=>'',
                'Magasinier'=> '',
                'Délégué'=>'',
                'Date'=>'',
                'Heure'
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
