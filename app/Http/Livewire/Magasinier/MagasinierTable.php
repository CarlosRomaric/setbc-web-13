<?php

namespace App\Http\Livewire\Magasinier;

use App\Models\User;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Les magasiniers.
 *
 * Corrigé en reprenant la table :
 *  - le matricule sortait en HTML brut (backend.actions.html) : il est échappé ;
 *  - pour un compte DEVELOPER (prévu par les colonnes) ou tout profil non
 *    prévu, query() ne renvoyait rien et la page plantait. DEVELOPER voit
 *    comme CONSEIL, les autres une liste vide ;
 *  - destroySelected() supprimait des COMPTES cochés sans droit : retirée.
 */
class MagasinierTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    /** Valeurs validées seulement ; les ids cochés sont recoupés avec le périmètre. */
    public function exportSelected()
    {
        $queryMagasinier = [
            'ids' => $this->selectedKeys(),
            'search' => $this->searchTerm() ?: null,
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'magasinier.magasinier-excel', ['queryMagasinier' => $queryMagasinier]);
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

    private function voitToutesLesCooperatives(): bool
    {
        return in_array(auth()->user()->type, ['CONSEIL', 'DELEGATION', 'DEVELOPER', 'AUTRES']);
    }

    protected function columns(): array
    {
        $colonnes = [
            Column::make('Matricule', 'reference')
                ->format(fn ($value, $column, $row) => view('tables.cells.strong', ['value' => $value, 'danger' => ! $row->is_active]))
                ->sortable(),
            Column::make('Nom et prenoms', 'lastname')
                ->format(fn ($value, $column, $row) => view('backend.user.fullname', compact('row')))
                ->sortable(),
        ];

        if ($this->voitToutesLesCooperatives()) {
            $colonnes[] = Column::make('Cooperative')
                ->format(fn ($value, $column, $row) => optional($row->agribusiness)->sigle);
            $colonnes[] = Column::make('Delegation Regionale')
                ->format(fn ($value, $column, $row) => optional(optional($row->agribusiness)->delegation)->delegation_name);
        }

        $colonnes[] = Column::make('Contacts', 'phone')
            ->format(fn ($value, $column, $row) => view('backend.user.phone-splitter', compact('row')));

        if (! $this->voitToutesLesCooperatives() && auth()->user()->type != 'ADG') {
            $colonnes[] = Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('MAGASINIER EDITION')) {
                        return null;
                    }

                    $nameOne = $row->is_active ? 'Modifier' : '';
                    $nameTwo = $row->is_active ? 'Désactiver' : 'Activer';
                    $linkTwo = route('backend.users.status', ['user' => $value]);
                    $nameFour = $linkFour = '';

                    return view('backend.magasinier.actions', compact('nameOne', 'nameFour', 'linkFour', 'row', 'nameTwo', 'linkTwo'));
                });
        }

        return $colonnes;
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $avecCooperative = auth()->user()->type != 'COOPERATIVE'
            && ! in_array(auth()->user()->type, ['COOPERATIVE-SUPERVISEUR', 'ADG']);

        $query->where(function (Builder $group) use ($like, $avecCooperative) {
            foreach (['reference', 'lastname', 'firstname', 'email', 'phone', 'username'] as $colonne) {
                $group->orWhere($colonne, 'like', $like);
            }

            if ($avecCooperative) {
                $group->orWhereHas('agribusiness', fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('sigle', 'like', $like));
            }
        });
    }

    protected function query(): Builder
    {
        $user = auth()->user();
        $query = User::query()->where('type', '=', 'MAGASINIER');

        if ($user->type == 'DELEGATION') {
            return $query->with('agribusiness')
                ->whereHas('agribusiness', fn (Builder $q) => $q->where('delegation_id', '=', $user->delegation_id));
        }

        if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            return $query->where('agribusiness_id', '=', $user->agribusiness_id);
        }

        if (in_array($user->type, ['CONSEIL', 'AUTRES', 'DEVELOPER'])) {
            return $query->with('agribusiness')->retrievingByType();
        }

        return $query->whereRaw('1 = 0');
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
