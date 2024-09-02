<?php

namespace App\Jobs\ExportExcel;

use App\Models\User;
use App\Models\Year;
use App\Models\Speculation;
use App\Mail\ExcelExportMail;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class DelegueExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $query;
    public $email;
    public $filename;
    public $date_debut, $date_fin;
    public $year;
    public $user;
    public $sessionYear;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($query, $date_debut, $date_fin, $year, $user, $sessionYear)
    {
        $this->query = $query;
        $this->date_debut = $date_debut;
        $this->date_fin = $date_fin;
        $this->year = $year;
        $this->user = $user;
        $this->sessionYear = $sessionYear;
    }




    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];
        $this->query->chunk(100, function ($rows) use (&$data) {
            foreach ($rows as $row) {
                $commonData = [
                    'Matricule' => $row->reference,
                    'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                    'Contact' => $row->phone,
                    'Coopérative' => $row->agribusiness->sigle,
                ];

                if ($this->user->type == "CONSEIL" || $this->user->type == "DELEGATION" || $this->user->type == "DEVELOPER") {
                    $data[] = array_merge($commonData, [
                        'Qte achetée (Kg)' => $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + $purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0);
                        }, 0),
                    ]);
                } else {
                    $object_solde = $row->getSoldeByUser();
                    $solde = isset($object_solde->object) && count($object_solde->object) > 0 ? format_amount($object_solde->object[0]->balance) . ' FCFA' : '0';

                    $data[] = array_merge($commonData, [
                        'solde (FCFA)' => $solde,
                        'Qte achetée (Kg)' => $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                            return $total + $purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0);
                        }, 0),
                    ]);
                }
            }
        });

        if (empty($data)) {
            $data[] = [
                'Matricule' => '',
                'Nom & Prénoms' => '',
                'Contact' => '',
                'Coopérative' => '',
                'solde (FCFA)' => '',
                'Qte achetée (Kg)' => ''
            ];
        }

        return $data;
    }

}
