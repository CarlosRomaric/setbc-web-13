<?php

namespace App\Jobs;

use App\Models\Year;
use Illuminate\Bus\Queueable;
use Maatwebsite\Excel\Facades\Excel;

use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Notification;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Notifications\ExportYearDataNotification;

class SendYearExcel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $dateDebut, $dateFin;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($dateDebut, $dateFin)
    {
        $this->dateDebut = $dateDebut;
        $this->dateFin = $dateFin;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = $this->getDataForExport();
        //dd($data);
        $filePath = 'documents/document-campagne- '.date('d-m-Y-H-m').'.xlsx';
        Excel::store(new ExportExcel($data), $filePath);

         // Envoyer le fichier par email
         Notification::route('mail', auth()->user()->email)
         ->notify(new ExportYearDataNotification($filePath));

        // Supprimer le fichier après l'envoi
        Storage::delete($filePath);
    }

    /**
     * Obtenir les données à exporter.
     */
    protected function getDataForExport()
    {
        $data = [];
        
        $query = Year::query()
            ->orderBy('created_at', 'DESC')
            ->with('speculation');

        if ($this->dateDebut) {
            $query->where('created_at', '>=', $this->dateDebut);
        }

        if ($this->dateFin) {
            $query->where('created_at', '<=', $this->dateFin);
        }

        foreach ($query->get() as $row) {
            // Logique pour construire les données comme dans ton composant Livewire
            $state = '';
            if ($row->state == 1) {
                $state = 'En cours';
            }
            if ($row->state == 3) {
                $state = 'Clôturé';
            }
            if ($row->state == 0) {
                $state = "En attente d'activation";
            }

            $start = date('d-m-Y', strtotime($row->year_start_at));
            $end = date('d-m-Y', strtotime($row->year_end_at));

            $dataQuantityAttentue = 0;
            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
                foreach($row->quotaFarmers()->get() as $quota_farmer) {
                    $dataQuantityAttentue += $quota_farmer->quota;
                }
            else:
                if (!is_null(auth()->user()->agribusiness)) {
                    foreach(auth()->user()->agribusiness->farmers()->get() as $farmer) {
                        $dataQuantityAttentue += $farmer->QuotaFarmers->where('year_id',$row->id)->first()->quota ?? 0;
                    }
                }
            endif;

            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
                $dataQuantityAchete = $row->purchases->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);

            } elseif(auth()->user()->type == 'DELEGATION') {

                $dataQuantityAchete = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($row)  {
                    return $total + $agribusiness->users->reduce(function ($total, $users) use ($row) {
                        return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                        }, 0);
                    }, 0);
                }, 0);

            } else {

                $dataQuantityAchete = auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($row) {
                    return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }
            

            $data[] = [
                'Spéculation' => $row->speculation->speculation_name,
                'Campagne' => $row->name.' '.$row->type.' - '.$state,
                'Période' => 'Du '.$start.' - Au '.$end,
                'Quantité attendue (KG)' => format_double($dataQuantityAttentue),
                'Quantité achetée (KG)' => format_double($dataQuantityAchete),
                'Prix bord champ' => $row->price
            ];
        }

        if (empty($data)) {
            $data[] = [
                'Spéculation' => '',
                'Campagne' => '',
                'Période' => '',
                'Quantité attendue (KG)' => '',
                'Quantité achetée (KG)' => '',
                'Prix bord champ' => ''
            ];
        }

        return $data;
    }

}
