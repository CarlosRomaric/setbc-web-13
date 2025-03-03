<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Reclamation;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ReclamationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $userId;
    public $user;
    public $queryReclamation;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $email, $filename)
    {
        $this->userId = $userId;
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
        Log::info($this->userId);
        $this->user = User::where('id',$this->userId)->first();
        $this->queryReclamation = $this->query()->get();
        $data = [];
       
            if($this->queryReclamation->count()>0){
                foreach ($this->queryReclamation as $row) {
                    $data[] = [
                        'Reference'=>$row->reference,
                        'Canal'=>$row->canal,
                        'initiateur'=> $row->initiator,
                        'Contact'=>$row->phone,
                        'Email'=>$row->email,
                        'Coopérative'=>$row->agribusiness->name,
                        'Type de réclamation'=>$row->reclamation_type,
                        'Date de la réclamation'=>date('d-m-Y', strtotime($row->created_at)),
                        'Heure de la réclamation'=>date('H:i:s', strtotime($row->created_at)),
                        'Statut'=>$row->status,
                    ];
                }
             }else{
                $data[] = [
                    'Reference'=>'',
                    'Canal'=>'',
                    'initiateur'=> '',
                    'Contact'=>'',
                    'Email'=>'',
                    'Coopérative'=>'',
                    'Type de réclamation'=>'',
                    'Date de la réclamation'=>'',
                    'Heure de la réclamation'=>'',
                    'Statut'=>'',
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


    public function query(): Builder
    {
        
        if($this->user->type =="COOPERATIVE" || $this->user->type=="COOPERATIVE-SUPERVISEUR" || $this->user->type=="ADG")
        {
            $query =  Reclamation::query()->where('agribusiness_id','=',$this->user->agribusiness_id);
        }else{
            $query = Reclamation::query();
        }

        return $query;
    }
}
