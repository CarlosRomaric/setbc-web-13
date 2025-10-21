<?php

namespace App\Jobs;

use App\Models\ChargementItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportChargementItemDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryChargementItem;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryChargementItem, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryChargementItem = $queryChargementItem;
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
        $chargementItemIds = $this->queryChargementItem['ids'] ?? [];
        $search = $this->queryChargementItem['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryChargementItem['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryChargementItem['end_date'] ?? null;
        $chargement_id = $this->queryChargementItem['chargement_id'] ?? null;

        // Construire la requête
        $query = ChargementItem::query()
            ->with('sealed', 'user')
            ->orderByDesc('created_at');
        
        if (!empty($chargementItemIds)) {
            $query->whereIn('id', $chargementItemIds);
        }
        
        if ($search) {
            $query->where(function ($query) use ($search) {
                $query->where('weight','like','%'.$search.'%');
                $query->orWhereHas('sealed', function ($q) use ($search) {
                    $q->where('code', 'like', '%' . $search . '%');
                })
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->where('lastname', 'like', '%' . $search . '%')
                        ->orWhere('firstname', 'like', '%' . $search . '%');
                })
                ->orWhereHas('sealed.purchaseItem.purchase.farmer', function ($q) use ($search) {
                    $q->where('lastname', 'like', '%' . $search . '%')
                        ->orWhere('firstname', 'like', '%' . $search . '%');
                })
                ->orWhereHas('sealed.purchaseItem.purchase.user', function ($q) use ($search) {
                    $q->where('lastname', 'like', '%' . $search . '%')
                        ->orWhere('firstname', 'like', '%' . $search . '%');
                 });
            });
        }

        // Filtrer par date si les dates sont spécifiées
        if ($startDate) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        }
        
        if ($endDate) {
            $query->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        // Filtrer par chargement_id si spécifié
        if ($chargement_id) {
            $query->where('chargement_id', '=', $chargement_id)
                ->whereHas('user', function ($q) {
                    $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                });
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            $data[] = [
                'Quantité chargée (kg)' => $row->weight,
                'Producteur' => $row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname,
                'scellé' => ' '.$row->sealed->code.'',
                'Magasinier' => $row->user->firstname.' '.$row->user->lastname,
                'Délégué' => $row->sealed->purchaseItem->first()->purchase->user->lastname.' '.$row->sealed->purchaseItem->first()->purchase->user->firstname,
                'Date' => date("d-m-Y",strtotime($row->created_at)),
                'Heure' => date("H:i:s",strtotime($row->created_at)),
            ];
        });

        if (empty($data)) {
            $data[] = [
                'Quantité chargée (kg)' => '',
                'Producteur' => '',
                'scellé' => '',
                'Magasinier' => '',
                'Délégué' => '',
                'Date' => '',
                'Heure' => ''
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
}
