<?php

namespace App\Jobs;

use App\Models\Delegation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportDelegationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDelegation;
    public $email;
    public $filename;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($email, $filename)
    {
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
        $this->queryDelegation = $this->query()->get();
        $delegationIds = collect($this->queryDelegation)->pluck('id');

        $delegation = Delegation::whereIn('id',$delegationIds)->get();

        if($delegation->count()>0){
            foreach ($delegation as  $row) {
                $numeroTelephone =  $row->manager_phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);
               
                 // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
                //$data = "<b>$numeroTelephoneFormate</b>";
                 $data[] = [
                    'Délégation'=>$row->delegation_name,
                    'Nom responsable'=>$row->manager_lastname,
                    'Prenom(s) responsable'=>$row->manager_firstname,
                    'Contact du responsable'=>$numeroTelephoneFormate,
                   ];
            }
        }else{
            $data[] = [
                'Délégation'=>'',
                'Nom responsable'=>'',
                'Prenom(s) responsable'=>'',
                'Contact du responsable'=>'',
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

    public function query():Builder
    {
        return Delegation::query()
        ->orderByDesc('delegation_name');
    }
}
