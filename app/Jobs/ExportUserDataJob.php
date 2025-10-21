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
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryUser, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryUsers = $queryUser;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryUser['userId'] ?? null;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];

        $userQuery = $this->query();
        
        // Filtre par date si les dates sont spécifiées
        if ($this->startDate) {
            $userQuery->where('created_at', '>=', $this->startDate . ' 00:00:00');
        }
        
        if ($this->endDate) {
            $userQuery->where('created_at', '<=', $this->endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $userQuery->with('roles')->lazy(500)->each(function ($row) use (&$data) {
            $numeroTelephone = $row->phone;

            $groupes = str_split($numeroTelephone, 2);
            $numeroTelephoneFormate = implode(' ', $groupes);

            $role = '';
            foreach ($row->roles as $value) {
                $role = $value->name . ' ';
            }

            $data[] = [
                'Nom ' => $row->lastname,
                'Prénoms ' => $row->firstname,
                'Email' => $row->email,
                'Role' => $role,
                'Contact' => $numeroTelephoneFormate,
                'Date de création ' => date('d/m/Y', strtotime($row->created_at)),
                'Heure de création  ' => date('H:i:s', strtotime($row->created_at)),
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Nom' => '',
                'Prénoms' => '',
                'Email' => '',
                'Role' => '',
                'phone' => '',
                'Date de création ' => '',
                'Heure de création  ' => '',
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SETBC | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }

    public function query()
    {
        $user = User::where('id', '=', $this->userId)->first();

        Log::info($user->type);

        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {
            return User::query()
                ->orderByDesc('created_at');
        }

        if ($user->type == "DELEGATION") {
            return User::query()
                ->orderByDesc('created_at')
                ->where('delegation_id', '=', $user->delegation_id);
        }
        if ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR" || $user->type == "ADG") {
            return User::query()
                ->orderByDesc('created_at')
                //->where('agribusiness_id','=',$user->agribusiness_id)
                ->where('username_panelys', '=', $user->username_panelys)
                ->where('type', '=', 'COOPERATIVE')
                ->orWhere('type', '=', 'COOPERATIVE-SUPERVISEUR')
                ->where('username_panelys', '=', $user->username_panelys);
        }
    }
}