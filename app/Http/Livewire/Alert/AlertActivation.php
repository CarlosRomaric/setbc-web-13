<?php

namespace App\Http\Livewire\Alert;

use App\Models\Alert;
use App\Models\User;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Comptes en attente de première activation.
 *
 * Corrigé en reprenant la table :
 *  - « if (auth()->user()->type = "CONSEIL") » était une AFFECTATION : le
 *    compte connecté devenait CONSEIL pour le reste de la requête ;
 *  - la recherche, faite de orWhere hors groupe, sortait de retrievingByType()
 *    et montrait les comptes des autres coopératives ;
 *  - l'export envoyait au navigateur la liste complète des comptes (le job
 *    n'en lit que les id) ;
 *  - destroySelected() supprimait dans `alerts` les lignes dont l'id était
 *    celui d'un compte coché, sans contrôle de droit : retirée.
 */
class AlertActivation extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    public $alert;

    public function mount()
    {
        $this->alert = new Alert();
    }

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    public function exportSelected()
    {
        $queryAlertActivation = $this->builder()->pluck('users.id')
            ->map(fn ($id) => ['id' => $id])
            ->all();

        $this->emit('openModal', 'alert.alert-activation-excel', ['queryAlertActivation' => $queryAlertActivation]);
    }

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $data[] = [
                'Nom' => $row->firstname,
                'Prenom' => $row->lastname,
                'Coopérative/Acheteur' => optional($row->agribusiness)->sigle,
                'Téléphone Coop.' => optional($row->agribusiness)->phone,
                'Date Demande' => date('d-m-Y H:i:s', strtotime($row->created_at)),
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
            Column::make('Nom', 'firstname')->sortable(),
            Column::make('Prénom', 'lastname')->sortable(),
            Column::make('Coopérative/Acheteur')
                ->format(fn ($value, $column, $row) => $row->agribusiness->sigle ?? ''),
            Column::make('Téléphone Coop.')
                ->format(fn ($value, $column, $row) => $row->agribusiness->phone ?? ''),
            Column::make('Date demande', 'created_at')
                ->format(fn ($value, $column, $row) => date('d-m-Y H:i:s', strtotime($row->created_at)))
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = $linkOne = $nameTwo = $linkTwo = '';

                    // Texte fixe (backend.delegue.actions l'affiche en HTML).
                    $nameThree = $row->is_active == 0
                        ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>'
                        : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                    $linkThree = route('backend.users.status', ['user' => $value]);

                    return view('backend.delegue.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'row'));
                }),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $group) use ($like) {
            foreach (['reference', 'lastname', 'firstname', 'email', 'phone', 'username'] as $column) {
                $group->orWhere($column, 'like', $like);
            }

            $group->orWhereHas('agribusiness', fn (Builder $q) => $q->where('sigle', 'like', $like));
        });
    }

    protected function query(): Builder
    {
        return User::query()
            ->retrievingByType()
            ->where('first_activation', '=', 0)
            ->with('agribusiness');
    }
}
