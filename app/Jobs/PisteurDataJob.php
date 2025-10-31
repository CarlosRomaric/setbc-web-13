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
        
        // Reproduire la logique de PisteurTable::query()
        $baseQuery = User::query()
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->where(function($query) {
                $query->where('users.type', '=', 'PISTEUR')
                      ->orWhere(function($q) {
                          $q->where('users.type', '=', 'DELEGUE')
                            ->where('agribusinesses.reference', 'like', 'A%');
                      });
            })
            ->select('users.*');

        // Appliquer les mêmes conditions que dans PisteurTable::query() selon le type d'utilisateur
        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {
            $query = $baseQuery
                ->with('agribusiness');
        } elseif ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR") {
            $query = $baseQuery
                ->with('agribusiness')
                ->where('users.agribusiness_id', '=', $user->agribusiness_id);
        } elseif ($user->type == "DELEGATION") {
            $delegation = $user->delegation->identifier;
            $departements = Departement::where('delegation_id', $delegation)->pluck('name');
            $query = $baseQuery
                ->with('agribusiness')
                ->whereIn('users.departement', $departements);
        } else {
            // Pour les autres types d'utilisateurs (ADMIN, DEVELOPPER, etc.), utiliser la requête de base
            $query = $baseQuery
                ->with('agribusiness');
        }

        // Appliquer les filtres de recherche et de dates
        if (!empty($this->queryPisteur['search'])) {
            $search = $this->queryPisteur['search'];
            $query = $query->where(function ($subquery) use ($search) {
                $subquery->where(function($q) {
                    $q->where('users.type', '=', 'PISTEUR')
                      ->orWhere(function($subQ) {
                          $subQ->where('users.type', '=', 'DELEGUE')
                               ->where('agribusinesses.reference', 'like', 'A%');
                      });
                })
                ->where(function ($q) use ($search) {
                    $q->where('users.reference', 'like', '%' . $search . '%')
                      ->orWhere('users.lastname', 'like', '%' . $search . '%')
                      ->orWhere('users.firstname', 'like', '%' . $search . '%')
                      ->orWhere('users.email', 'like', '%' . $search . '%')
                      ->orWhereHas('agribusiness', function ($query) use ($search) {
                          $query->where('sigle', 'like', '%' . $search . '%');
                      })
                      ->orWhere('users.phone', 'like', '%' . $search . '%')
                      ->orWhere('users.username', 'like', '%' . $search . '%');
                });
            });
        }

        // Filtres de date
        if ($this->startDate && $this->endDate) {
            $query = $query->whereBetween('users.created_at', [$this->startDate, $this->endDate]);
        } elseif ($this->startDate) {
            $query = $query->where('users.created_at', '>=', $this->startDate);
        } elseif ($this->endDate) {
            $query = $query->where('users.created_at', '<=', $this->endDate);
        }

        // Si des IDs spécifiques sont fournis dans la requête
        if (!empty($this->queryPisteur['ids']) && is_array($this->queryPisteur['ids'])) {
            $query = $query->whereIn('users.id', $this->queryPisteur['ids']);
        }
        
        $data = [];
        $hasData = false;
        
        $query->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $yearId = $this->queryPisteur['year_id'] ?? session()->get('year_id');
            
            $data[] = [
                'Matricule' => $row->reference,
                'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contacts' => $row->phone,
                'Coopérative' => optional($row->agribusiness)->sigle ?? 'N/A',
                'Qte achetée (Kg)' => $row->purchases()
                    ->where('year_id', $yearId)
                    ->get()
                    ->reduce(function ($total, $purchase) {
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