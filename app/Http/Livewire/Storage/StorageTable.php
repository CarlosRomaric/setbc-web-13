<?php

namespace App\Http\Livewire\Storage;

use App\Models\Storage;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Les magasins.
 *
 * Corrigé en reprenant la table :
 *  - pour une délégation, la recherche (orWhere hors groupe) montrait les
 *    magasins des autres délégations ;
 *  - destroySelected() supprimait les magasins cochés sans droit : retirée.
 */
class StorageTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date)),
        ];
    }

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $queryStorage = [
            'search' => $this->searchTerm() ?: null,
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'storage.storage-excel', ['queryStorage' => $queryStorage]);
    }

    protected function columns(): array
    {
        $colonnes = [
            Column::make('Magasin', 'name')
                ->format(fn ($value, $column, $row) => view('backend.storage.name', compact('row')))
                ->sortable(),
            Column::make('Cooperative/Acheteur')
                ->format(fn ($value, $column, $row) => view('backend.storage.agri-buyer', compact('row'))),
            Column::make('Village', 'town'),
        ];

        if (auth()->user()->type != 'ADG') {
            $colonnes[] = Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('MAGASIN EDITION')) {
                        return null;
                    }

                    $nameOne = 'Modifier';
                    $nameTwo = $linkTwo = '';

                    return view('backend.storage.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'row'));
                });
        }

        return $colonnes;
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(fn (Builder $group) => $group
            ->where('name', 'like', $like)
            ->orWhere('description', 'like', $like)
            ->orWhereHas('agribusiness', fn (Builder $q) => $q
                ->where('name', 'like', $like)
                ->orWhere('sigle', 'like', $like)
                ->orWhere('address', 'like', $like)
                ->orWhere('created_year', 'like', $like))
            ->orWhereHas('buyer', fn (Builder $q) => $q
                ->where('name', 'like', $like)
                ->orWhere('lastname', 'like', $like)
                ->orWhere('firstname', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('address', 'like', $like)
                ->orWhere('created_year', 'like', $like)
                ->orWhere('type', 'like', $like)));
    }

    protected function query(): Builder
    {
        $user = auth()->user();

        if ($user->type == 'DELEGATION') {
            return Storage::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', fn (Builder $q) => $q->where('delegation_id', '=', $user->delegation_id));
        }

        if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            return Storage::query()
                ->with('agribusiness')
                ->where('agribusiness_id', '=', $user->agribusiness_id);
        }

        if (in_array($user->type, ['CONSEIL', 'AUTRES'])) {
            return Storage::query();
        }

        return Storage::query()->whereRaw('1 = 0');
    }
}
