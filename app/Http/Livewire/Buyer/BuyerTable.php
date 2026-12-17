<?php

namespace App\Http\Livewire\Buyer;

use App\Models\Agribusiness;
use App\Models\Stock;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Les acheteurs (coopératives dont la référence commence par « A »).
 *
 * Corrigé en reprenant la table :
 *  - référence, sigle et délégation sortaient en HTML brut
 *    (backend.actions.html) : un sigle contenant du HTML s'exécutait chez
 *    tous ceux qui ouvraient la liste. Les cellules échappent à présent ;
 *  - destroySelected() supprimait les coopératives cochées sans droit : retirée ;
 *  - la délégation affichée vient de la session, lue côté serveur seulement.
 */
class BuyerTable extends BaseTable
{
    use LivewireAlert;

    public $delegation_id;

    protected array $locked = ['delegation_id'];

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    /** Valeurs validées seulement ; les ids cochés sont recoupés avec le périmètre. */
    public function exportSelected()
    {
        $queryBuyer = [
            'ids' => $this->selectedKeys(),
            'search' => $this->searchTerm() ?: null,
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'buyer.buyer-excel', ['queryBuyer' => $queryBuyer]);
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

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $data[] = [
                'Type/RC' => $row->type.'/'.$row->commercial_register,
                'raison sociale' => $row->type == 'PARTICULIER' ? $row->lastname.' '.$row->firstname : $row->name,
                'Numéro de Téléphone' => implode(' ', str_split((string) $row->phone, 2)),
                'Qté achetée  (kg)' => 0,
                'Qté en stock (kg)' => Stock::buyerVerifiedStock($row->id),
            ];
        }

        return $data;
    }

    protected function columns(): array
    {
        $gras = fn ($valeur) => view('tables.cells.strong', ['value' => $valeur]);

        return [
            Column::make('Identifiant', 'reference')
                ->format(fn ($value) => $gras($value))
                ->sortable(),
            Column::make('Sigle', 'sigle')
                ->format(fn ($value) => $gras($value))
                ->sortable(),
            Column::make('Délégation régionale')
                ->format(fn ($value, $column, $row) => $gras($row->delegation ? $row->delegation->delegation_name : 'N/A')),
            Column::make('Nom Acheteur', 'name')
                ->format(fn ($value, $column, $row) => view('backend.agribusiness.name', compact('row'))),
            Column::make('Contact', 'phone')
                ->format(fn ($value, $column, $row) => view('backend.user.phone-splitter', compact('row'))),
            Column::make('Qté en stock (Kg)')
                ->format(fn ($value, $column, $row) => $gras(format_amount(Stock::agribusinessVerifiedStockQuery($row->id)))),
            Column::make('Qté achetée (Kg)')
                ->format(fn ($value, $column, $row) => $gras(format_amount(Agribusiness::agribusinessBuyQuery($row->id)))),
            Column::make('Action(s)', 'id')
                ->format(function ($value, $column, $row) {
                    $nameTwo = $linkTwo = $nameThree = $linkThree = '';

                    if (in_array(auth()->user()->type, ['CONSEIL', 'DELEGATION'])) {
                        $nameTwo = 'Consulter le tableau de bord';
                        $linkTwo = "/cooperatives/$value/show";
                    }

                    if (Gate::check('COOPERATIVE EDITION')) {
                        $nameOne = 'Modifier';

                        return view('backend.agribusiness.actions', compact(['nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree'], 'row'));
                    }

                    return view('backend.agribusiness.actions', compact(['nameTwo', 'linkTwo', 'nameThree', 'linkThree'], 'row'));
                }),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $term = $this->searchTerm();
        $reference = $this->likeExact(str_starts_with($term, 'A') ? $term : 'A'.$term).'%';
        $telephone = $this->likeExact(str_replace(' ', '', $term)).'%';

        $query->where(function (Builder $group) use ($like, $reference, $telephone) {
            $group->where('reference', 'like', $reference)
                ->orWhere('phone', 'like', $telephone);

            foreach (['name', 'sigle', 'city', 'departement', 'address', 'sms_amount'] as $colonne) {
                $group->orWhere($colonne, 'like', $like);
            }

            $group->orWhereHas('delegation', fn (Builder $q) => $q->where('delegation_name', 'like', $like));
        });
    }

    protected function query(): Builder
    {
        $user = auth()->user();
        $this->delegation_id = session()->get('delegation_id');

        $query = Agribusiness::query()
            ->where('reference', 'like', 'A%')
            ->with(['delegation', 'users']);

        $voitTout = ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) && empty($this->delegation_id);

        if (! $voitTout) {
            $delegationId = $this->delegation_id ?: optional($user->delegation)->id;
            $query->where('delegation_id', $delegationId);
        }

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
