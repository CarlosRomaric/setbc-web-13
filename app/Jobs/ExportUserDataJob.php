<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class ExportUserDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryUsers;
    public $email;
    public $userId;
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
        $this->queryUsers = $this->query()->get();
        $userIds = collect($this->queryUsers)->pluck('id');

        $data = [];

        User::whereIn('id', $userIds)->chunk(2000, function ($users) use (&$data) {
            foreach ($users as $row) {
                $numeroTelephone = $row->phone; // Numéro de téléphone sans formatage

                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
                $name = "";
                
                $role = [];
                foreach ($row->roles as $value) {
                    $role = $value->name . ' ';
                }

                $data[] = [
                    'Nom ' => $row->lastname,
                    'Prénoms ' => $row->firstname,
                    'Email' => $row->email,
                    'Role' => $role,
                    'phone'=>$numeroTelephoneFormate,
                    'Date de création ' => date('d/m/Y', strtotime($row->created_at)),
                    'Heure de création  ' => date('H:i:s', strtotime($row->created_at)),
                ];
            }
        });

        if (empty($data)) {
            $data[] = [
                'Nom' => '',
                'Prénoms' => '',
                'Email' => '',
                'Role' => '',
                'phone'=>'',
                'Date de création ' => '',
                'Heure de création  ' => '',
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SETBC | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }

    public function query()
    {
        $user = User::where('id','=',$this->userId)->first();

        Log::info($user->type);
        
        if($user->type=="CONSEIL" || $user->type=="AUTRES")
        {
            return User::query()
            ->orderByDesc('created_at');
        }

        if ($user->type=="DELEGATION") {
            return User::query()
            ->orderByDesc('created_at')
            ->where('delegation_id','=',$user->delegation_id);
        }
        if($user->type=="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG"){
            return User::query()
            ->orderByDesc('created_at')
            ->where('agribusiness_id','=',$user->agribusiness_id)
            ->where('type','=','COOPERATIVE')
            ->orWhere('type','=','COOPERATIVE-SUPERVISEUR')
            ->where('username_panelys','=',$user->username_panelys);
        }

        if($user->type=="DELEGATION")
        {
            return User::query()
            ->orderByDesc('created_at')
            ->where('delegation_id','=',$user->delegation_id);
        }
        
    }
}
