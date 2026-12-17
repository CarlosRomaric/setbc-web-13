<?php

namespace App\Http\Livewire\Alert;

use App\Models\Alert;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Alertes (demandes de rechargement). L'ancienne destroySelected() supprimait
 * les alertes cochées sans contrôle de droit ; aucun bouton ne l'appelait :
 * elle est retirée.
 */
class AlertTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    public $alert;

    public function mount()
    {
        $this->alert = new Alert();
    }

    public function exportSelected()
    {
        $queryAlert = [
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'alert.alert-excel', ['queryAlert' => $queryAlert]);
    }

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $data[] = [
                'Coopérative/Acheteur' => $this->requester($row),
                'Message' => $row->message,
                'statut' => $this->state($row),
                'Date de commande' => date('d-m-Y H:i:s', strtotime($row->created_at)),
            ];
        }

        return $data;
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
            Column::make('Coopérative/Acheteur')
                ->format(fn ($value, $column, $row) => $this->requester($row)),
            Column::make('Message', 'message'),
            Column::make('Statut')
                ->format(fn ($value, $column, $row) => $this->state($row)),
            Column::make('Date de commande', 'created_at')
                ->format(fn ($value, $column, $row) => date('d-m-Y H:i:s', strtotime($row->created_at))),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = $linkOne = '';

                    if ($row->state == 0) {
                        // Texte fixe (backend.lot.actions l'affiche en HTML).
                        $nameOne = "Traiter la demande <i class='fa fa-check' ></i>";
                        $linkOne = route('backend.alerts.treaty', ['alert' => $value]);
                    }

                    return view('backend.lot.actions', compact('nameOne', 'linkOne', 'row'));
                }),
        ];
    }

    private function requester($row): ?string
    {
        $user = $row->order->user;

        return $user->agribusiness->name ?? $user->buyer->name ?? $user->buyer->firstname.' '.$user->buyer->lastname;
    }

    private function state($row): string
    {
        if ($row->state == 3) {
            return 'Refusée';
        }

        return $row->state == 0 ? 'En attente' : 'Validée';
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(fn (Builder $group) => $group
            ->where('message', 'like', $like)
            ->orWhereHas('order.user.agribusiness', fn (Builder $q) => $q->where('name', 'like', $like)));
    }

    protected function query(): Builder
    {
        return Alert::query()->with(['order.user.agribusiness']);
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
