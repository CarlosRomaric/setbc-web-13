<?php

namespace App\Jobs;

use App\Models\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportAlertDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAlert;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryAlert, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryAlert = $queryAlert;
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
        $data = [];

        // Récupérer les paramètres de la requête
        $alertIds = $this->queryAlert['ids'] ?? [];
        $search = $this->queryAlert['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryAlert['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryAlert['end_date'] ?? null;

        // Construire la requête
        $query = Alert::query()->with(['order.user.agribusiness']);
        
        if (!empty($alertIds)) {
            $query->whereIn('id', $alertIds);
        }
        
        if ($search) {
            $query->where('message', 'like', '%' . $search . '%');
            $query->orWhereHas('order.user.agribusiness', function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%');
            });
        }

        // Filtrer par date si les dates sont spécifiées
        if ($startDate) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        }
        
        if ($endDate) {
            $query->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            $state = $row->state == 0 ? 'En attente' : 'Validée';
            $state = $row->state == 3 ? 'Refusée' : $state;

            $data[] = [
                'Coopérative/Acheteur' => $row->order->user->agribusiness->name ?? $row->order->user->buyer->name ?? $row->order->user->buyer->firstname . ' ' . $row->order->user->buyer->lastname,
                'Message' => $row->message,
                'statut' => $state,
                'Date de commande' => date('d-m-Y', strtotime($row->created_at)),
                'Heure' => date('H:i:s', strtotime($row->created_at))
            ];
        });
        
        if (empty($data)) {
            $data[] = [
                'Coopérative/Acheteur' => '',
                'Message' => '',
                'statut' => '',
                'Date de commande' => '',
                'Heure' => ''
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
