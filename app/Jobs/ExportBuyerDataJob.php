<?php

namespace App\Jobs;

use App\Models\Buyer;
use App\Models\Stock;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;


class ExportBuyerDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryBuyer;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryBuyer, $email, $filename)
    {
        $this->queryBuyer = $queryBuyer;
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
        $buyerIds = collect($this->queryBuyer)->pluck('id');
 
        $buyers = Buyer::whereIn('id',$buyerIds)->get();

        if($buyers->count() >0 )
            foreach($buyers as $row){
                $numeroTelephone =  $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);
            
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
                $data[]=[
                    'Type/RC'=>$row->type.'/'.$row->commercial_register,
                    'raison sociale'=>$row->type=='PARTICULIER' ? $row->lastname.' '.$row->firstname : $row->name,
                    'Numéro de Téléphone'=>$numeroTelephoneFormate,
                    'Qté achetée  (kg)'=>0,
                    'Qté en stock (kg)'=>Stock::buyerVerifiedStock($row->id)
                ];
            }
        else{
                $data[]=[
                    'Type/RC'=>'',
                    'raison sociale'=>'',
                    'Numéro de Téléphone'=>'',
                    'Qté achetée  (kg)'=>'',
                    'Qté en stock (kg)'=>''
                ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                    $this->email
            ])->subject('SETBC | Extraction en excel Cooperative')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
    }
}
