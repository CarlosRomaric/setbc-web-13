<?php

namespace App\Jobs;

use App\Models\Storage;
use App\Models\Chargement;
use Illuminate\Bus\Queueable;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Mail;

class ExportChargementDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryChargement;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryChargement, $email, $filename)
    {
        $this->queryChargement = $queryChargement;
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
       
        
        $chargementIds = collect($this->queryChargement)->pluck('id');
        $chargements = Chargement::whereIn('id',$chargementIds)->get();
        if($chargements->count() > 0){
            foreach ($chargements as $row) {
                $storage='';
                if(isset($row->storages[0]))
                {
                    $storage = Storage::where('id','=',$row->storages[0]->id)->first();
                    $storage = $storage->name;
                }else{
                    $storage= 'aucun magasin';
                }

                $data[] = [
                    'Référence'=>$row->reference,
                    'Magasin'=>$storage,
                    'Quantité demandée (Kg)'=>$row->quantity,
                    'Quantité chargée (Kg)'=>$row->chargementItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0),
                    'Produit'=> $row->speculation->speculation_name,
                    'statut'=>$row->status,
                    'Date'=>date("d-m-Y",strtotime($row->date)),
                    'Heure'=>date("H:i:s",strtotime($row->date)),
                ];
            }
        }else{
            $data[] = [
                'Référence'=>'',
                'Magasin'=>'',
                'Quantité demandée (Kg)'=>'',
                'Quantité chargée (Kg)'=>'',
                'Produit'=> '',
                'statut'=>'',
                'Date'=>'',
                'Heure'=>'',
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
