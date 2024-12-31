<?php

namespace App\Jobs\ExportExcel;

use App\Models\User;
use App\Models\Year;
use App\Models\Speculation;
use App\Mail\ExcelExportMail;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;


class DelegueExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDelegue;
    public $email;
    public $filename;
    public $userId;
    public $yearId;
    public $year;

    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $email, $filename, $yearId)
    {
        $this->userId = $userId;
        $this->email = $email;
        $this->filename = $filename;
        $this->userId = $userId;
        $this->yearId = $yearId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $this->year = Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first();
        $data = [];
        $delegueIds = collect($this->queryDelegue)->pluck('id');

        $delegue = User::whereIn('id',$delegueIds)->get();
        $user = User::find($this->userId);
        if($delegue->count()>0){
            foreach ($delegue as $row) {

                if($user->type=="CONSEIL" || $user->type=="DELEGATION" || $user->type=="DEVELOPER" || $user->type=="AUTRES"){
                    $data[]=[
                        'Matricule'=>$row->reference,
                        'Nom & Prénoms'=>$row->lastname.' '.$row->firstname,
                        'Contact'=>$row->phone,
                        'Coopérative'=>$row->agribusiness->sigle,
                        'Qte achetée (Kg)'=> $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                                        return $t + $item->weight;
                                                    }, 0));
                                            }, 0),

                    ];
                }else{
                        $object_solde = $row->getSoldeByUser();

                        if(isset($object_solde->object) && count($object_solde->object)>0){
                            $solde=format_amount($object_solde->object[0]->balance).' FCFA';
                        }else{
                            $solde='0';
                        }


                    $data[]=[
                        'Matricule'=>$row->reference,
                        'Nom & Prénoms'=>$row->lastname.' '.$row->firstname,
                        'Contact'=>$row->phone,
                       
                        'solde (FCFA)'=>$solde,
                        'Qte achetée (Kg)'=> $row->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                                                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                                        return $t + $item->weight;
                                                    }, 0));
                                            }, 0),

                    ];
                }

            }
        }else{
            if($user->type=="CONSEIL" || $user->type=="DELEGATION" || $user->type=="DEVELOPER" || $user->type=="AUTRES"){
                $data[]=[
                    'Matricule'=>'',
                    'Nom & Prénoms'=>'',
                    'Contact'=>'',
                    'Coopérative'=>'',
                    'Qte achetée (Kg)'=> '',

                ];
            }else{

                $data[]=[
                    'Matricule'=>'',
                    'Nom & Prénoms'=>'',
                    'Contact'=>'',
                    'solde (FCFA)'=>'',
                    'Qte achetée (Kg)'=> '',

                ];
            }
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


    public function query(): Builder
    {

        Log::info("inside query");

        $user = User::find($this->userId);
        $this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id'))) ? Year::where([['state', 1], ['speculation_id', Speculation::where('speculation_name', 'Cacao')->first()->id]])->first() : Year::find(session()->get('year_id'));

        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {

            return User::query()
                ->where('type', '=', 'DELEGUE')
                ->with('agribusiness')
                ->orderByDesc('created_at');
        }
        if($user->type=="DELEGATION")
        {
            return User::query()
                ->where('type', '=', 'DELEGUE')
                ->with('agribusiness')
                ->where('delegation_id', '=', $user->delegation_id)
                ->orderByDesc('created_at');
        }

        if ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR") {
            return User::query()
                ->where('type', '=', 'DELEGUE')
                ->with('agribusiness')
                ->where('agribusiness_id', '=', $user->agribusiness_id)
                ->orderByDesc('created_at');
            ;
        }
    }
    

}
