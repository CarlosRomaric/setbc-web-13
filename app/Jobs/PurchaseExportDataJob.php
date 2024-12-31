<?php

namespace App\Jobs;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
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
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPurchase, $email, $filename)
    {
        $this->queryPurchase = $queryPurchase;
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
       
        $data = [];
       

        $year_id = $this->queryPurchase['year_id'];
        $purchase_type = $this->queryPurchase['purchase_type'];

        // Appel de la fonction buildPurchaseQuery pour construire la requête
       $purchaseQuery = $this->query()->get();
       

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

        $purchaseQuery->chunk(2000, function ($purchases) use (&$data) {
            $purchases->load(['farmer', 'purchaseItems']);

            foreach ($purchases as $row) {
                if ($row->status == 'PAYE') {
                    $status = 'PAIEMENT EFFECTUÉ';
                } elseif (!empty($row->depotventes->toArray())) {
                    $status = 'DEPOT VENTE';
                } else {
                    $status = 'PAIEMENT EN ATTENTE';
                }

                $data[] = [
                    'Ref/Date' => $row->reference . ' | ' . $this->date_format_fr($row->created_at),
                    'Quantité achetée (Kg)' => $row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0),
                    'Type d\'achat/statut' => $row->origin . ' - ' . $status,
                    'Coût (FCFA)' => $this->format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0)),
                    'Montant réglé : carte / espèce (FCFA)' => $this->format_amount($row->amount_push) . ' / ' . $this->format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0) - $row->amount_push),
                    'Producteur' => $row->farmer->lastname . ' ' . $row->farmer->firstname . ' ' . $row->farmer->phone,
                    'Délégué' => $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                ];
            }
        });

        if (empty($data)) {
            $data[] = [
                'Ref/Date' => '',
                'Quantité achetée (Kg)' => '',
                'Type d\'achat/statut' => '',
                'Coût (FCFA)' => '',
                'Montant réglé : carte / espèce (FCFA)' => '',
                'Producteur' => '',
                'Délégué' => '',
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
        $this->user = User::where('id', '=', $this->queryPurchase['user_id'])->first();

        $user_type = $this->user->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = $this->user->agribusiness->id;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = Speculation::first()->id;
        }

        $year_purchase_id = session()->get('year_purchase_id');
        if ($speculation_id !== 'tout') {
            $this->year_id = Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;
        } else {
            $years = Year::where('state', 1)->get()->pluck('id')->toArray();
            $this->year_id = $years;
        }


        $year_id = $this->year_id;
        if (auth()->user()->type == "DELEGATION") {
            return $this->handleDelegationType($year_purchase_id);
        }

        if (auth()->user()->type == "CONSEIL") {
            return $this->handleConseilType();
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id);
        }

        if (isset($year_id) && !is_null($year_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYear($year_id);
        }

        if (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            //access cooperative
            return $this->handleAgribusiness($agribusiness_id);
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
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
   
}