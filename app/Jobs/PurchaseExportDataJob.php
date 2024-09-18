<?php

namespace App\Jobs;

use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;


class PurchaseExportDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $queryPurchase;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPurchase, $email, $filename)
    {
        $this->queryPurchase = $queryPurchase;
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
        $data = [];
        $purchaseIds = collect($this->queryPurchase)->pluck('id');

        $purchase = Purchase::whereIn('id',$purchaseIds)->get();
        Log::debug('Dump of $purchases:', $purchase->toArray());

        if($purchase->count()>0){
            foreach ($purchase as $row) {
                if($row->status == 'PAYE'){

                    $status = 'PAIEMENT EFFECTUÉ';

                }elseif(!empty($row->depotventes->toArray())){

                    $status = 'DEPOT VENTE';

                }else{
                    
                    $status = 'PAIEMENT EN ATTENTE';
                }
                
                $data[]=[
                    'Ref/Date'=>$row->reference.' | '. $this->date_format_fr($row->created_at),
                    'Quantité achetée (Kg)'=>$row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0),
                    'Type d\'achat/statut'=>$row->origin.' - '.$status,
                    'Coût (FCFA)'=>$this->format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0)),
                    'Montant réglé : carte / espèce (FCFA)'=>format_amount($row->amount_push).' / '.format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0) - $row->amount_push),
                    'Producteur'=>$row->farmer->lastname.' '.$row->farmer->firstname.' '.$row->farmer->phone,
                    'Délégué'=>$row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                ];
            }
        }else{
            $data[]=[
                'Ref/Date'=>'',
                'Quantité achetée (Kg)'=>'',
                'Type d\'achat/statut'=>'',
                'Coût (FCFA)'=>'', 
                'Montant réglé : carte / espèce (FCFA)'=>'',
                'Producteur'=>'',
                'Délégué'=>'',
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

    function date_format_fr($date) {
        if (is_null($date)) {
            return null;
        }
       
        return Carbon::parse($date)->format('d/m/Y H:i:s');
    }

    function format_amount($amount) {
        return number_format($amount,0, '.', ' ');
    }
}
