<?php

namespace App\Jobs;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\Depotvente;
use App\Models\Speculation;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Models\Delegation;


class PurchaseExportDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $queryPurchase;
    public $email;
    public $filename;
    public $year_id;
    public $user;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPurchase, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPurchase = $queryPurchase;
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


        $year_id = $this->queryPurchase['year_id'];

        $purchase_type = $this->queryPurchase['purchase_type'];

        // Appel de la fonction buildPurchaseQuery pour construire la requête
        $purchaseQuery = $this->query();


        if (isset($this->queryPurchase['user']) && !empty($this->queryPurchase['user'])) {
            $dr_id = $this->queryPurchase['user']['delegation_id'];
            $delegation = Delegation::find($dr_id);
            $departement = $delegation->departements;
            $departement_ids = $departement->pluck('name')->toArray();

            $purchaseQuery->whereHas('user', function ($q) use ($departement_ids) {
                $q->whereIn('departement', $departement_ids);
            });
        }

        if (is_array($year_id)) {
            $purchaseQuery->whereIn('year_id', $year_id);
        } else {
            $purchaseQuery->where('year_id', $year_id);
        }
        
        // Filtre par date si les dates sont spécifiées
        if ($this->startDate) {
            $purchaseQuery->where('created_at', '>=', $this->startDate . ' 00:00:00');
        }
        
        if ($this->endDate) {
            $purchaseQuery->where('created_at', '<=', $this->endDate . ' 23:59:59');
        }

        // Charger les achats sans la relation depotventes pour éviter la limite de 2100 paramètres
        $purchases = $purchaseQuery->with(['farmer', 'purchaseItems', 'user'])->get();

        // Charger les depotventes par lots de 2000 maximum pour respecter la limite SQL Server
        $purchaseIds = $purchases->pluck('id')->toArray();
        $depotventes = $this->loadModelsByChunks(Depotvente::class, 'purchase_id', $purchaseIds);

        // Créer un tableau d'association pour lier facilement les depotventes aux achats
        $depotventesByPurchaseId = $depotventes->groupBy('purchase_id')->toArray();

        foreach ($purchases as $row) {
            $rowDepotventes = isset($depotventesByPurchaseId[$row->id]) ? collect($depotventesByPurchaseId[$row->id]) : collect();

            if ($row->status == 'PAYE') {
                $status = 'PAIEMENT EFFECTUÉ';
            } else {
                if (!empty($rowDepotventes->toArray())) {
                    $status = 'PAIEMENT NON EFFECTUÉ';
                } else {
                    $status = 'PAIEMENT EN ATTENTE';
                }
            }

            if (!empty($rowDepotventes->toArray())) {
                $typeAchat = 'DEPOT VENTE';
            } else {
                $typeAchat = 'VENTE DIRECTE';
            }

            if ($row->origin == 'ONLINE') {
                $origin = 'EN LIGNE';
            } else {
                $origin = 'HORS LIGNE';
            }

            if (!empty($rowDepotventes->toArray())) {
                $depotvente = $rowDepotventes->first();
                $dueDate = $depotvente->due_date;
            } else {
                $dueDate = '';
            }

            $data[] = [
                'Reférence' => $row->reference,
                'Date' => date('d/m/Y', strtotime($row->created_at)),
                'Heure' => date('H:i:s', strtotime($row->created_at)),
                'Quantité achetée (Kg)' => $row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0),
                'Mode d\'achat' => $origin,
                'Type d\'achat' => $typeAchat,
                'Statut' => $status,
                'Montant (FCFA)' => $this->format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0)),
                'Montant réglé sur carte' => $this->format_amount($row->amount_push),
                'Montant réglé en Espèce (FCFA)' => $rowDepotventes->first() && $rowDepotventes->first()->status == 0 ? 0 : $this->format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0) - $row->amount_push),
                'Producteur' => $row->farmer->lastname . ' ' . $row->farmer->firstname . ' ',
                'Numéro de Téléphone Producteur' => $row->farmer->phone,
                'Délégué' => $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                'Numéro de Téléphone Délégué' => $row->user ? $row->user->phone : "",
                'Date d\'echeance' => $dueDate
            ];
        }
        Log::info('data count: ' . count($data));
        if (empty($data)) {
            $data[] = [
                'Reférence' => '',
                'Date' => '',
                'Quantité achetée (Kg)' => '',
                'Type d\'achat' => '',
                'Statut' => '',
                'Montant (FCFA)' => '',
                'Montant réglé sur carte' => '',
                'Montant réglé en espèce' => '',
                'Producteur' => '',
                'Délégué' => '',
                'Date d\'echeance' => ''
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


    public function query(): Builder
    {
        $this->user = User::where('id', '=', $this->queryPurchase['userId'])->first();

        Log::info($this->user->type);

        $user_type = $this->user->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = $this->user->agribusiness->id;
            Log::info('agribusiness_id: ' . $agribusiness_id);
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
            Log::info('session agribusiness_id: ' . $agribusiness_id);
        }

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = Speculation::first()->id;
        }

        $year_purchase_id = session()->get('year_purchase_id');
        Log::info('year_purchase_id: ' . $year_purchase_id);
        if ($speculation_id !== 'tout') {
            $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;
        } else {
            $years = Year::where('state', 1)->get()->pluck('id')->toArray();
            $this->year_id = $years;
        }


        $year_id = $this->year_id;
        Log::info('year_id: ' . $year_id);
        if ($this->user->type == "DELEGATION") {
            return $this->handleDelegationType($year_purchase_id);
        }

        if ($this->user->type == "CONSEIL") {
            return $this->handleConseilType();
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id) && $this->user->isAdmin()) {
            return $this->handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id);
        }

        if (isset($year_id) && !is_null($year_id) && $this->user->isAdmin()) {
            return $this->handleAdminWithYear($year_id);
        }

        if (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            //access cooperative
            return $this->handleAgribusiness($agribusiness_id);
        }

        if ($this->user->isAdmin() || $this->user->isDeveloper() || $this->user->isPanelysAgent()) {
            return $this->handleAdminDeveloperAgent();
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {

            return $this->handleUserWithYearPurchase($year_purchase_id);
        }

        return $this->defaultPurchaseQuery();
    }



    private function handleDelegationType($year_purchase_id): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at');

        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {
            $purchases->where('year_id', $year_purchase_id);
        } else {
            $purchases->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            });
        }

        $purchases->whereHas('user', function ($query) {
            $user = $this->user;
            $query->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', '=', $user->delegation_id);
            });
        });

        return $purchases;
    }

    private function handleConseilType(): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at');
        Log::info('purchases count: ' . $purchases->count());
        if (!is_null(session()->get('agribusiness_id'))) {
            $purchases->whereHas('user', function ($q) {
                $q->where('agribusiness_id', session()->get('agribusiness_id'));
            });
        }

        if (is_array($this->year_id)) {
            $purchases->whereIn('year_id', $this->year_id);
        } else {
            $purchases->where('year_id', $this->year_id);
        }

        return $purchases;
    }
    private function handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id): Builder
    {
        if ($year_purchase_id == 0) {
            $year_purchase_id = Year::where('state', 1)->pluck('id')->toArray();
        }

        if (!is_array($year_purchase_id)) {
            $users = User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
            $purchases = Purchase::query()
                ->with('user', 'farmer', 'purchaseItems', 'year')
                ->latest('created_at')
                ->where('year_id', '=', $year_purchase_id)
                ->WhereIn('user_id', $users);
        } else {
            $users = User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
            $purchases = Purchase::query()
                ->with('user', 'farmer', 'purchaseItems', 'year')
                ->latest('created_at')
                ->whereIn('year_id', $year_purchase_id)
                ->WhereIn('user_id', $users);
        }

        return $purchases;
    }

    private function handleAdminWithYear($year_id): Builder
    {
        $users = User::where('agribusiness_id', session()->get('agribusiness_id'))->where('type', 'delegue')->pluck('id')->toArray();
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->whereIn('user_id', $users)
            ->latest('created_at')
            ->where('year_id', '=', $year_id);

        return $purchases;
    }

    private function handleAgribusiness($agribusiness_id): Builder
    {
        $users = User::where('agribusiness_id', $agribusiness_id)->where('type', 'delegue')->pluck('id')->toArray();

        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->where('year_id', $this->year_id)
            ->latest('created_at')
            ->WhereIn('user_id', $users);

        return $purchases;
    }

    private function handleAdminDeveloperAgent(): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at')
            ->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            });

        return $purchases;
    }

    private function handleUserWithYearPurchase($year_purchase_id): Builder
    {
        $user = $this->user;
        if (is_array($this->year_id)) {
            $purchases = Purchase::with('user', 'farmer', 'purchaseItems')
                ->whereIn('year_id', $this->year_id)
                ->latest('created_at')
                ->whereHas('user.agribusiness', function ($query) use ($user) {
                    $query->where('agribusiness_id', '=', $user->agribusiness->id);
                });
        } else {
            $purchases = Purchase::with('user', 'farmer', 'purchaseItems')
                ->where('year_id', $this->year_id)
                ->latest('created_at')
                ->whereHas('user.agribusiness', function ($query) use ($user) {
                    $query->where('agribusiness_id', '=', $user->agribusiness->id);
                });
        }





        return $purchases;
    }

    private function defaultPurchaseQuery(): Builder
    {
        $user = $this->user;
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at')
            ->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            })
            ->whereHas('user', function ($query) use ($user) {
                $query->whereHas('agribusiness', function ($query) use ($user) {
                    $query->where('agribusiness_id', '=', $user->agribusiness->id);
                });
            });


        return $purchases;
    }


    /**
     * Chargement paginé des modèles par lots pour éviter la limite de 2100 paramètres de SQL Server
     *
     * @param string $model
     * @param string $column
     * @param array $values
     * @param int $chunkSize
     * @return \Illuminate\Support\Collection
     */
    private function loadModelsByChunks($model, $column, $values, $chunkSize = 2000)
    {
        $results = collect();

        if (empty($values)) {
            return $results;
        }

        $chunks = array_chunk($values, $chunkSize);
        foreach ($chunks as $chunk) {
            $results = $results->merge($model::whereIn($column, $chunk)->get());
        }

        return $results;
    }


    function format_amount($amount)
    {
        return number_format($amount, 0, '.', ' ');
    }


    function date_format_fr($date)
    {
        return $date;
        if (is_null($date)) {
            return null;
        }
        return Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('d/m/Y H:i:s');
    }
}
