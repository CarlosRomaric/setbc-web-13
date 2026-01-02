<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Year;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;

    public $farmer;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'purchases';

    public function mount(Farmer $farmer)
    {
        $this->farmer = $farmer;
    }

    public function exportSelected()
    {
        //$data = $this->getDataForExcel();
        //return Excel::download(new ExportExcel($data), 'document-historique-des-achats-'.$this->farmer->lastname.'-'.$this->farmer->firstname.'-'.date('d-m-Y-H-m').'.xlsx');

        $queryPurchase = [
            'farmer_id' => $this->farmer->id,
            'user_id' => auth()->user()->id,
        ];



        $queryPurchase['agribusiness_id'] = auth()->user()->agribusiness_id;

        $this->emit('openModal', 'farmer.purchase-excel', ['queryPurchase' => $queryPurchase]);
    }

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {
            if ($row->status == 'PAYE') {
                $status = 'PAIEMENT EFFECTUÉ';
            } else {
                $status = 'PAIEMENT EN ATTENTE';
            }
            $data[] = [
                'Ref/Date' => $row->reference . ' / ' . date_format_fr($row->created_at),
                'Quantité achetée (Kg)' => $row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0),
                'Type d\'achat/statut' => $row->origin . ' - ' . $status,
                'Montant (FCFA)' => format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0)),
                'Montant réglé : carte / espèce (FCFA)' => format_amount($row->amount_push) . ' / ' . format_amount($row->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0) - $row->amount_push),
                'Producteur' => $row->farmer->lastname . ' ' . $row->farmer->firstname . ' ' . $row->farmer->phone,
                'Délégué' => $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
            ];
        }
        return $data;
    }

    public function destroySelected()
    {
        if ($this->selectedKeys() < 1) {
            $this->alert('success', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
        } else {
            DB::table($this->tableName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Reférence', 'reference')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.reference', compact('row'));
                }),
            Column::make('Date de paiement')
                ->format(function ($value, $column, $row) {
                    return $row->created_at ? date('d-m-Y', strtotime($row->created_at)) : 'N/A';
                }),
            Column::make('Quantité achetée', 'id')
                ->format(function ($value, $column, $row) {
                    return $row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0);
                }),
            Column::make('Montant (FCFA)', 'id')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0));
                }),
            Column::make('Montant reglé en PUSH / ESPECES (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.amount', compact('row'));
                }),
            Column::make('Delegue ou pisteur', 'id')
                ->format(function ($value, $column, $row) {
                    return $row->user ? $row->user->lastname . " " . $row->user->firstname : "";
                }),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('ACHAT DETAIL')) {
                        $nameTwo = "Détail";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                        return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    public int $perPage = 25;
    public array $perPageAccepted = [10, 25, 50, 100];

    protected array $computableProperties = ['search'];

    public function query(): Builder
    {
        $query = Purchase::query()
            ->where('farmer_id', '=', $this->farmer->id)
            ->whereHas('year', function ($q) {
                $q->where('state', '=', 1);
            });

        // Optimisation : charger uniquement les relations nécessaires pour l'affichage
        $query->select('purchases.*') // Sélectionner uniquement les colonnes nécessaires
            ->with([
                'user:id,firstname,lastname,phone,email,username',
                'farmer:id,firstname,lastname,phone,identifier,residence,delegation',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code'
            ])
            ->orderByDesc('created_at');

        // Appliquer la recherche seulement si un terme de recherche est fourni
        if ($this->getFilter('search')) {
            $search = $this->getFilter('search');
            $phoneSearch = preg_replace('/[^0-9]/', '', $search); // Extraire uniquement les chiffres pour la recherche de téléphone

            $query->where(function($q) use ($search, $phoneSearch) {
                $q->where('purchases.reference', 'like', '%' . $search . '%')
                  ->orWhereDate('purchases.created_at', $search) // Utiliser la date complète de la table principale
                  ->orWhereHas('farmer', function ($q) use ($search, $phoneSearch) {
                      $q->where(function($subQ) use ($search, $phoneSearch) {
                          $subQ->where('farmers.identifier', 'like', '%' . $search . '%')
                               ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                               ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                               ->orWhereRaw("farmers.phone LIKE ?", [$phoneSearch . '%']) // Recherche par préfixe pour les numéros de téléphone
                               ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                               ->orWhere('farmers.delegation', 'like', '%' . $search . '%');
                      });
                  });
            });
        }

        return $query;
    }
}
