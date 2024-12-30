<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Year;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Database\Eloquent\Builder;

class ExportYearDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryYear;
    public $email;
    public $filename;
    public $userId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct( $email, $filename, $userId)
    {
      
        $this->email = $email;
        $this->filename = $filename;
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $user = User::find($this->userId);
        $yearIds = collect($this->queryYear)->pluck('id');
 
        $years = Year::whereIn('id',$yearIds)->get();
       
        if($years->count() > 0){

            foreach ($years as $row) {
                $state = '';
                if($row->state==1){
                    $state =  'En cours';
                }
                if($row->state==3){
                    $state =  'Clôturé';
                }
                if($row->state==0){
                    $state =  "En attende d'activation";
                }
                $start = date('d-m-Y',strtotime($row->year_start_at));
                $end = date('d-m-Y',strtotime($row->year_end_at));

                $dataQuantityAttentue = 0;

                if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()):
                    foreach($row->quotaFarmers()->get() as $quota_farmer) {
                        $dataQuantityAttentue += $quota_farmer->quota;
                    }
                else:
                    if (!is_null($user->agribusiness)) {
                        foreach($user->agribusiness->farmers()->get() as $farmer) {
                            $dataQuantityAttentue += $farmer->QuotaFarmers->where('year_id',$row->id)->first()->quota ?? 0;
                        }
                    }
                endif;

                if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
                    $dataQuantityAchete = $row->purchases->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);

                } elseif($user->type == 'DELEGATION') {

                    $dataQuantityAchete = $user->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($row)  {
                        return $total + $agribusiness->users->reduce(function ($total, $users) use ($row) {
                            return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                            }, 0);
                        }, 0);
                    }, 0);

                } else {

                    $dataQuantityAchete = $user->agribusiness->users->reduce(function ($total, $users) use ($row) {
                        return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                        }, 0);
                    }, 0);
                }
                

                $data[] = [
                    'Spéculation' => $row->speculation->speculation_name,  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                    'Campagne' => $row->name.' '.$row->type. ' - '.$state,
                    'Péridoe' => ' Du'.$start. ' -  Au '.$end,
                    'Quantité attendue (KG)'=>format_double($dataQuantityAttentue),
                    'Quantitée achetée (KG)'=>format_double($dataQuantityAchete),
                    'Prix bord champ'=>$row->price
                    // Ajoutez d'autres colonnes ici si nécessaire
                ];
            }

        }else{
            $data[] = [
                'Spéculation' =>'',
                'Campagne' =>'',
                'Péridoe' => '',
                'Quantité attendue (KG)'=>'',
                'Quantitée achetée (KG)'=>'',
                'Prix bord champ'=>''
                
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

    public function query():Builder
    {
        return Year::query();
    }
}
