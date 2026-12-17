<?php

namespace App\Http\Livewire\RechargeRequest;

use App\Models\RechargeRequest;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Demandes de rechargement en attente.
 *
 * Corrigé en reprenant la table : la recherche, faite de orWhere hors groupe,
 * sortait de la coopérative (et des demandes déjà traitées) ; destroySelected()
 * supprimait les demandes cochées sans contrôle de droit et sans bouton :
 * retirée.
 */
class RechargeRequestTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList'   => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    public $alert;
    public $recharge_request;

    public function mount()
    {
        $this->recharge_request = new RechargeRequest();
    }

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $queryRechargeRequest = [
            'search'     => $this->searchTerm() ?: null,
            'start_date' => $this->filterValue('start_date'),
            'end_date'   => $this->filterValue('end_date'),
            'year_id'    => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId'     => auth()->id(),
        ];

        $this->emit('openModal', 'recharge-request.recharge-request-excel', ['queryRechargeRequest' => $queryRechargeRequest]);
    }

    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date)),
        ];
    }

    protected function columns(): array
    {
        return [
            Column::make('Delegue/Pisteur')
                ->format(fn ($value, $column, $row) => view('tables.cells.stacked', [
                    'title' => $row->user->firstname.' '.$row->user->lastname,
                    'subtitle' => $row->user->phone,
                ])),
            Column::make('Montant', 'amount')
                ->format(fn ($value, $column, $row) => format_amount($row->amount).' FCFA'),
            Column::make('Date de demande', 'created_at')
                ->format(fn ($value, $column, $row) => view('backend.recharge-request.date', compact('row')))
                ->sortable(),
            Column::make('TRAITER LA DEMANDE', 'id')
                ->format(function ($value, $column, $row) {
                    $nameTwo = $linkTwo = $nameThree = $linkThree = '';
                    $nameFour = 'Traiter la demande';
                    $linkFour = route('backend.delegues.index', ['recharge_request' => $row]);
                    $nameOne = 'Détails';
                    $linkOne = route('backend.recharge-requests.show', ['recharge_request' => $value]);
                    $user = $row->user;

                    return view('backend.lot.actions', compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'nameFour', 'linkFour', 'row', 'user'));
                }),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $term = $this->searchTerm();

        $query->where(fn (Builder $group) => $group
            ->where('amount', 'like', $this->likeExact($term))
            ->orWhere('created_at', 'like', $like)
            ->orWhereHas('user', fn (Builder $user) => $user
                ->where('firstname', 'like', $like)
                ->orWhere('lastname', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('username', 'like', $like)));
    }

    protected function query(): Builder
    {
        $user = auth()->user();
        $query = RechargeRequest::query()
            ->with('user')
            ->where('status', '=', '0');

        if (! $user->isAdmin() && ! $user->isDeveloper() && ! $user->isPanelysAgent()) {
            $query->whereHas('user', fn (Builder $q) => ! is_null($user->agribusiness_id)
                ? $q->where('agribusiness_id', '=', $user->agribusiness_id)
                : $q->where('buyer_id', '=', $user->buyer_id));
        }

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
