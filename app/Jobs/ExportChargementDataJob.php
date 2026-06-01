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
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryChargement, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryChargement = $queryChargement;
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
        $chargementIds = $this->queryChargement['ids'] ?? [];
        $search = $this->queryChargement['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryChargement['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryChargement['end_date'] ?? null;
        $selectedStatus = $this->queryChargement['selectedStatus'] ?? null;
        $userId = $this->queryChargement['userId'] ?? null;

        // Construire la requête
        $query = Chargement::query()
            ->with('speculation', 'storages', 'year')
            ->orderByDesc('created_at');
        
        if (!empty($chargementIds)) {
            $query->whereIn('id', $chargementIds);
        }
        
        if ($search) {
            $query->where('reference', 'like', '%' . $search . '%')
                ->orWhere('quantity', 'like', '%' . $search . '%')
                ->orWhere('load_quantity', 'like', '%' . $search . '%')
                ->orWhereHas('speculation', function($subquery) use ($search) {
                    $subquery->where('speculation_name', 'like', '%' . $search . '%');
                })
                ->orWhereHas('storages', function($subquery) use ($search) {
                    $subquery->where('name', 'like', '%' . $search . '%');
                });
        }

        // Filtrer par date si les dates sont spécifiées
        if ($startDate) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        }
        
        if ($endDate) {
            $query->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        // Filtrer par statut si spécifié
        if ($selectedStatus && $selectedStatus !== 'tout') {
            if ($selectedStatus == 'en attente') {
                $query->where('status', 'En attente');
            } elseif ($selectedStatus == 'terminé') {
                $query->where('status', 'Terminé');
            } elseif ($selectedStatus == 'Démarré') {
                $query->where('status', 'Démarré');
            } else {
                $query->where('status', 'En pause');
            }
        }

        // Filtrer par utilisateur si spécifié
        if ($userId) {
            $user = \App\Models\User::find($userId);
            if ($user && $user->agribusiness_id) {
                $usersCoop = \App\Models\User::where('agribusiness_id', $user->agribusiness_id)->get();
                $userCoopId = $usersCoop->pluck('id')->toArray();
                $query->whereIn('user_id', $userCoopId);
            }
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            $storage = '';
            if (isset($row->storages[0])) {
                $storage = Storage::where('id', '=', $row->storages[0]->id)->first();
                $storage = $storage->name;
            } else {
                $storage = 'aucun magasin';
            }

            $data[] = [
                'Référence' => $row->reference,
                'Magasin' => $storage,
                'Quantité demandée (Kg)' => $row->quantity,
                'Quantité chargée (Kg)' => $row->chargementItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0),
                'Produit' => $row->speculation->speculation_name,
                'Campagne' => $row->year->name ?? '-',
                'statut' => $row->status,
                'Date' => date("d-m-Y", strtotime($row->date)),
                'Heure' => date("H:i:s", strtotime($row->date)),
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Référence' => '',
                'Magasin' => '',
                'Quantité demandée (Kg)' => '',
                'Quantité chargée (Kg)' => '',
                'Produit' => '',
                'Campagne' => '',
                'statut' => '',
                'Date' => '',
                'Heure' => '',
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
