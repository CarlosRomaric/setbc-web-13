<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;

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
        $user = User::find($this->queryChargementItem['userId']);
        $startDate = $this->startDate ?? $this->queryChargementItem['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryChargementItem['end_date'] ?? null;
        $chargement_id = $this->queryChargementItem['chargement_id'] ?? null;

        // Construire la requête
        $query = ChargementItem::query()
            ->with('sealed', 'user')
            ->orderByDesc('created_at');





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
                ->whereHas('user', function ($q) use ($user) {
                    $q->where('agribusiness_id', '=', $user->agribusiness_id);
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
