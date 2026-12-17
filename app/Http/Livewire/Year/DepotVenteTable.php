<?php

namespace App\Http\Livewire\Year;

use App\Models\Depotvente;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;

class DepotVenteTable extends BaseTable
{
    public $year;

    /** La campagne est fixée par la page. */
    protected array $locked = ['year'];

    protected function columns(): array
    {
        return [
            Column::make('Réference', 'farmer_id')
                ->format(fn ($value, $column, $row) => $row->purchase->reference)
                ->sortable()
                ->addClass('ar'),
            Column::make('producteur', 'farmer_id')
                ->format(fn ($value, $column, $row) => view('backend.depot-vente.fullname', compact('row')))
                ->sortable()
                ->addClass('ap'),
            Column::make('Montant à régler (FCFA)')
                ->format(fn ($value, $column, $row) => view('tables.cells.center', [
                    'value' => format_amount($row->purchase->purchaseItems->sum('amount')),
                ]))
                ->addClass('am'),
            Column::make('Statut du paiement')
                ->format(fn ($value, $column, $row) => view('tables.cells.center', [
                    'value' => $row->status == '1' ? 'Paiement effectué' : 'Paiement non effectué',
                ]))
                ->addClass('as'),
            Column::make('Quantité achetée (Kg)')
                ->format(fn ($value, $column, $row) => view('tables.cells.center', [
                    'value' => $row->purchase->purchaseItems->sum('weight'),
                ])),
            Column::make('Date d\'echeance', 'date_due')
                ->format(fn ($value, $column, $row) => view('backend.depot-vente.due_date', compact('row')))
                ->addClass('ad')
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = 'Payer';
                    $nameTwo = $linkOne = $linkTwo = '';

                    return view('backend.depot-vente.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'linkOne', 'row'));
                })
                ->addClass('aa'),
        ];
    }

    /**
     * Groupé : l'ancien orWhereHas('purchase'), hors groupe, sortait de la
     * coopérative et de la campagne — une référence d'achat tapée dans la
     * recherche montrait les dépôts-ventes des autres coopératives.
     */
    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $group) use ($like) {
            $group->whereHas('farmer', fn (Builder $farmer) => $farmer
                ->where('lastname', 'like', $like)
                ->orWhere('firstname', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('civility', 'like', $like))
                ->orWhereHas('purchase', fn (Builder $purchase) => $purchase->where('reference', 'like', $like));
        });
    }

    protected function query(): Builder
    {
        return Depotvente::query()
            ->where('status', 0)
            ->with('farmer', 'agribusiness', 'purchase')
            ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
            ->whereHas('purchase', fn (Builder $query) => $query->where('year_id', $this->year->id))
            ->whereHas('purchase.year', fn (Builder $query) => $query->where('speculation_id', $this->year->speculation_id));
    }

    protected function defaultSort(Builder $query): void
    {
        $query->latest('created_at');
    }
}
