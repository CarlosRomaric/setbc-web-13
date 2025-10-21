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
    public function __construct($queryStorage, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryStorage = $queryStorage;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $storageIds = collect($this->queryStorage['ids']);
        
        $query = $this->query($this->queryStorage);
        
        // Filtrer par les IDs sélectionnés
        $query = $query->whereIn('id', $storageIds);
        
        // Appliquer les filtres de date si présents
        $startDate = $this->startDate;
        $endDate = $this->endDate;
        
        if ($startDate && $endDate) {
            $query = $query->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query = $query->where('created_at', '>=', $startDate);
        } elseif ($endDate) {
            $query = $query->where('created_at', '<=', $endDate);
        }

        $data = [];
        $hasData = false;
        
        $query->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $buyer = $row->buyer_id ? optional($row->buyer)->address : '';
            $sigle = optional($row->agribusiness)->sigle;

            $data[] = [
                'Magasin'     => $row->name . ' ' . $row->town,
                'Cooperative' => $sigle . '-' . $buyer,
                'village'     => $row->town,
            ];
        });
        
        if (!$hasData) {
            $data[] = [
                'Magasin'     => '',
                'Cooperative' => '',
                'village'     => '',
            ];
        }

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

    public function query($queryStorage)
    {
        $userId = $queryStorage['userId'];
        $user = User::find($userId);
        
        $query = Storage::query();

        if ($user->type == "DELEGATION") {
            $query = $query
                ->with('agribusiness', 'buyer')
                ->whereHas('agribusiness', function ($subquery) use ($user) {
                    $subquery->where('delegation_id', '=', $user->delegation_id);
                });
        }

        if ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR" || $user->type == "ADG") {
            $query = $query
                ->with('agribusiness', 'buyer')
                ->whereHas('agribusiness', function ($subquery) use ($user) {
                    $subquery->where('id', '=', $user->agribusiness_id);
                })
                ->orderBy('created_at', 'desc');
        }

        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {
            $query = $query
                ->with('agribusiness', 'buyer')
                ->orderBy('created_at', 'desc');
        }

        return $query;
    }
}
