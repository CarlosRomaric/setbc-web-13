<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Year;
use App\Models\Storage;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;


class ExportStorageDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $userId;
    public $queryStorage;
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
        $data = [];

        // chunk de 500 pour éviter l'erreur SQL Server
        $this->query()->chunk(500, function ($storages) use (&$data) {
            foreach ($storages as $row) {
                $buyer = $row->buyer_id ? optional($row->buyer)->address : '';
                $sigle = optional($row->agribusiness)->sigle;
                $delegation = optional($row->agribusiness->delegation)->delegation_name ?? optional($row->agribusiness)->city ?? '';

                $data[] = [
                    'Magasin'     => $row->name . ' ' . $row->town,
                    'Cooperative' => $sigle . '-' . $buyer,
                    'village'     => $row->town,
                ];
            }
        });

        // Génération du fichier Excel
        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        // Envoi du mail avec pièce jointe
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

        if ($user->type == "DELEGATION") {
            return Storage::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) use ($user) {
                    $query->where('delegation_id', '=', $user->delegation_id);
                });
        }

        if ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR" || $user->type == "ADG") {
            return Storage::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) use ($user) {
                    $query->where('id', '=', $user->agribusiness_id);
                })
                ->orderBy('created_at', 'desc');
        }

        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {
            return Storage::query()
                ->orderBy('created_at', 'desc');
        }
    }
}
