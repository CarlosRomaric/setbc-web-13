<?php

namespace App\Jobs;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\Depotvente;
use App\Models\Speculation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Delegation;

class PurchaseExportYearDataJob implements ShouldQueue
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
            // Charger la délégation avec ses départements en une seule requête
            $delegation = Delegation::with('departements')->find($dr_id);
            if ($delegation) {
                $departement = $delegation->departements;
                $departement_ids = $departement->pluck('name')->toArray();

                $purchaseQuery->whereHas('user', function ($q) use ($departement_ids) {
                    $q->whereIn('departement', $departement_ids);
                });
            }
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
        $purchases = $purchaseQuery->with([
                'farmer:id,firstname,lastname,phone',
                'user:id,firstname,lastname,phone',
                'purchaseItems:id,purchase_id,weight,amount'
            ])->get();

        // Charger les depotventes par lots de 2000 maximum pour respecter la limite SQL Server
        $purchaseIds = $purchases->pluck('id')->toArray();
        $depotventes = $this->loadModelsByChunks(Depotvente::class, 'purchase_id', $purchaseIds);

        // Créer un tableau d'association pour lier facilement les depotventes aux achats
        $depotventeData = $depotventes->keyBy('purchase_id');

        foreach ($purchases as $row) {
            $hasDepotVente = $depotventeData->has($row->id);
            $depotvente = $hasDepotVente ? $depotventeData[$row->id] : null;

            if ($row->status == 'PAYE') {
                $status = 'PAIEMENT EFFECTUÉ';
            } else {
                $status = $hasDepotVente ? 'PAIEMENT NON EFFECTUÉ' : 'PAIEMENT EN ATTENTE';
            }

            $typeAchat = $hasDepotVente ? 'DEPOT VENTE' : 'VENTE DIRECTE';
            $origin = $row->origin == 'ONLINE' ? 'EN LIGNE' : 'HORS LIGNE';
            $dueDate = $hasDepotVente ? $depotvente->due_date : '';

            // Calculer les totaux une seule fois
            $totalWeight = $row->purchaseItems->sum('weight');
            $totalAmount = $row->purchaseItems->sum('amount');

            $data[] = [
                'Reférence' => $row->reference,
                'Date' => date('d/m/Y', strtotime($row->created_at)),
                'Heure' => date('H:i:s', strtotime($row->created_at)),
                'Quantité achetée (Kg)' => $this->format_amount($totalWeight),
                'Mode d\'achat' => $origin,
                'Type d\'achat' => $typeAchat,
                'Statut' => $status,
                'Montant (FCFA)' => $this->format_amount($totalAmount),
                'Montant réglé sur carte' => $this->format_amount($row->amount_push),
                'Montant réglé en Espèce (FCFA)' => $hasDepotVente && $depotvente->status == 0 ? 0 : $this->format_amount($totalAmount - $row->amount_push),
                'Producteur' => $row->farmer ? $row->farmer->lastname . ' ' . $row->farmer->firstname . ' ' : '',
                'Numéro de Téléphone Producteur' => $row->farmer ? $row->farmer->phone : '',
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
                'Mode d\'achat' => '',
                'Type d\'achat' => '',
                'Statut' => '',
                'Montant (FCFA)' => '',
                'Montant réglé sur carte' => '',
                'Montant réglé en Espèce (FCFA)' => '',
                'Producteur' => '',
                'Numéro de Téléphone Producteur' => '',
                'Délégué' => '',
                'Numéro de Téléphone Délégué' => '',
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


        if ($this->user->type == "DELEGATION") {
            return $this->handleDelegationType($this->queryPurchase['year_id']);
        }

        if ($this->user->type == "CONSEIL") {
            return $this->handleConseilType();
        }

        if (isset($this->queryPurchase['year_id']) && !is_null($this->queryPurchase['year_id']) && $this->user->isAdmin()) {
            return $this->handleAdminWithYearPurchase($this->queryPurchase['year_id'], $agribusiness_id);
        }

        if (isset($this->queryPurchase['year_id']) && !is_null($this->queryPurchase['year_id']) && $this->user->isAdmin()) {
            return $this->handleAdminWithYear($this->queryPurchase['year_id']);
        }

        if (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            //access cooperative
            return $this->handleAgribusiness($agribusiness_id);
        }

        if ($this->user->isAdmin() || $this->user->isDeveloper() || $this->user->isPanelysAgent()) {
            return $this->handleAdminDeveloperAgent();
        }

        if (isset($this->queryPurchase['year_id']) && !is_null($this->queryPurchase['year_id'])) {

            return $this->handleUserWithYearPurchase($this->queryPurchase['year_id']);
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

        if (is_array($this->queryPurchase['year_id'])) {
            $purchases->whereIn('year_id', $this->queryPurchase['year_id']);
        } else {
            $purchases->where('year_id', $this->queryPurchase['year_id']);
        }

        return $purchases;
    }
    private function handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id): Builder
    {
        $users = User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at')
            ->whereIn('year_id', $year_purchase_id)
            ->WhereIn('user_id', $users);


        return $purchases;
    }

    private function handleAdminWithYear($year_id): Builder
    {
        $users = User::where('agribusiness_id', session()->get('agribusiness_id'))->where('type', 'delegue')->pluck('id')->toArray();
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at')
            ->whereIn('user_id', $users)
            ->where('year_id', '=', $year_id);

        return $purchases;
    }

    private function handleAgribusiness($agribusiness_id): Builder
    {
        $users = User::where('agribusiness_id', $agribusiness_id)->where('type', 'delegue')->pluck('id')->toArray();

        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->orderByDesc('created_at')
            ->where('year_id', $this->queryPurchase['year_id'])
            ->WhereIn('user_id', $users);

        return $purchases;
    }

    private function handleAdminDeveloperAgent(): Builder
    {
        $purchases = Purchase::query()
            ->with('user', 'farmer', 'purchaseItems', 'year')
            ->latest('created_at');


        return $purchases;
    }

    private function handleUserWithYearPurchase($year_purchase_id): Builder
    {
        $user = $this->user;
        if (is_array($year_purchase_id)) {
            $purchases = Purchase::with('user', 'farmer', 'purchaseItems')
                ->orderByDesc('created_at')
                ->whereIn('year_id', $year_purchase_id)
                ->whereHas('user.agribusiness', function ($query) use ($user) {
                    $query->where('agribusiness_id', '=', $user->agribusiness->id);
                });
        } else {
            $purchases = Purchase::with('user', 'farmer', 'purchaseItems')
                ->orderByDesc('created_at')
                ->where('year_id', $year_purchase_id)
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
            ->orderByDesc('created_at')
            ->where('year_id', $this->queryPurchase['year_id'])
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
