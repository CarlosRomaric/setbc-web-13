<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Year;
use App\Models\Departement;
use App\Models\Speculation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class PisteurDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryPisteur;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPisteur, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPisteur = $queryPisteur;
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
        $userId = $this->queryPisteur['userId'];
        $user = User::find($userId);

        $pisteurIds = collect($this->queryPisteur['ids']);
        
        $query = User::with('agribusiness')->whereIn('id', $pisteurIds);
        
        if ($this->startDate && $this->endDate) {
            $query = $query->whereBetween('created_at', [$this->startDate, $this->endDate]);
        } elseif ($this->startDate) {
            $query = $query->where('created_at', '>=', $this->startDate);
        } elseif ($this->endDate) {
            $query = $query->where('created_at', '<=', $this->endDate);
        }

        // Filtrer par type pisteur comme il devrait l'être
        $query = $query->where('type', '=', 'PISTEUR');

        $data = [];
        $hasData = false;
        
        $query->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $data[] = [
                'Matricule' => $row->reference,
                'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contacts' => $row->phone,
                'Coopérative' => optional($row->agribusiness)->sigle ?? 'N/A',

                'Qte achetée (Kg)' => $row->purchases()->where('year_id', $this->queryPisteur['year_id'] ?? session()->get('year_id'))->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0),

            ];
        });
        
        if (!$hasData) {
            $data[] = [
                'Matricule' => '',
                'Nom & Prénoms' => '',
                'Contacts' => '',
                'Coopérative' => '',
                'Qte achetée (Kg)' => '',

            ];
        }


        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SETBC | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
}