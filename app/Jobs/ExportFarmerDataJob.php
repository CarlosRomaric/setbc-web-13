<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Farmer;
use Illuminate\Bus\Queueable;
use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Log;

class ExportFarmerDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryFarmer;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryFarmer, $email, $filename)
    {
        $this->queryFarmer = $queryFarmer;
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
        // Initialisation de la variable $data
        $data = [];

        $user = User::where('id', '=', $this->queryFarmer['userId'])->first();
        if ($user->type == "DELEGATION") { 
            $farmerQuery = Farmer::query()
                ->with('purchases')
                ->whereHas('purchases', function ($query) use ($user) {
                    $query->whereHas('user', function ($query) use ($user) {
                        $query->whereHas('agribusiness', function ($query) use ($user) {
                            $query->where('delegation_id', '=', $user->delegation_id);
                        });
                    });
                });
        } elseif ($user->isAdmin() || $user->isDeveloper()) {
            $farmerQuery = Farmer::query();
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $agribusinessId = $user->agribusiness()->first()->id;
            $farmerQuery = Farmer::whereHas('purchases', function ($query) use ($agribusinessId) {
                $query->whereHas('user', function ($query) use ($agribusinessId) {
                    $query->where('agribusiness_id', $agribusinessId);
                });
            });
        } else {
            $farmerQuery = collect(); // Retourne une collection vide si aucun type ne correspond
        }

        if ($farmerQuery->count() > 0) {
            foreach ($farmerQuery->get() as $row) { // Utilisez get() pour exécuter la query
                $year = (new GetSelectedYear())->run();

                $weight = $row->purchases()->where('year_id', $year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);

                $amount_no_push = format_amount($row->totalAmountQuery($row->id) - $row->totalPushAmountQuery($row->id));
                $amount_push = format_amount($row->totalPushAmountQuery($row->id));

                $data[] = [
                    'Matricule' => $row->identifier,
                    'Nom et prénoms' => $row->civility . ' ' . $row->lastname . ' ' . $row->firstname . ' ' . $row->phone,
                    'Département/Délégation'=>`$row->agribusiness ? $row->agribusiness->departement :. '-'.$row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : ''`,
                    'Qte vendue /Quota' => $weight . ' / ' . $row->getQuotaFarmers(),
                    'Montant réglé (FCFA)' => format_amount($row->totalAmountQuery($row->id)),
                    'Montant réglé en PUSH / CASH (FCFA)' => $amount_push . ' / ' . $amount_no_push,
                ];
            }
        } else {
            $data[] = [
                'Matricule' => '',
                'Nom et prénoms' => '',
                'Département/Délégation' => '',
                'Qte vendue /Quota' => '',
                'Montant réglé (FCFA)' => '',
                'Montant réglé en PUSH / CASH (FCFA)' => '',
            ];
        }

        Log::info($data);

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SETBC | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }

}
