<?php

namespace App\Http\Livewire\Sealed;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Sealed;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Les scellés d'un lot.
 *
 * Corrigé en reprenant la table :
 *  - le filtre du lot passait par whereHas('lot', lot_id = …) : la table
 *    `lots` n'a pas de colonne lot_id, la page tombait en erreur SQL ;
 *  - la recherche exigeait num ET code sur le lot (qui n'a pas de code) :
 *    elle cherche à présent le code du scellé OU le numéro du lot ;
 *  - le lot est figé à l'ouverture (la session est partagée entre onglets) ;
 *  - les colonnes affectaient $row->statut = "USED" au lieu de comparer ;
 *  - l'export lisait purchaseItem comme un objet (c'est une liste) et
 *    plantait ;
 *  - la date d'utilisation passait par date_format_fr(), qui attend le
 *    format « Ymd H:i:s » et plantait sur toute date réelle ;
 *  - destroySelected() supprimait les scellés cochés sans droit : retirée.
 */
class SealedTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    public $sealed;
    public $lot_id = null;

    protected array $locked = ['lot_id'];

    public function mount()
    {
        $this->sealed = new Sealed();
        $this->lot_id = session()->get('lot_id');
    }

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->getDataForExcel()), 'document-liste-des-scellés-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $achat = optional($row->purchaseItem->first())->purchase;

            $data[] = [
                'Code' => $row->code,
                'Délégué' => $achat && $achat->user ? $achat->user->lastname.' '.$achat->user->firstname : '',
                'Producteur' => $achat && $achat->farmer ? $achat->farmer->lastname.' '.$achat->farmer->firstname : '',
                'Date du scanne' => optional($row->updated_at)->format('d/m/Y H:i:s'),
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

    private function personne($row, string $relation): ?string
    {
        if ($row->statut !== 'USED') {
            return null;
        }

        $personne = optional(optional($row->purchaseItem->first())->purchase)->{$relation};

        return $personne ? $personne->lastname.' '.$personne->firstname : null;
    }

    protected function columns(): array
    {
        return [
            Column::make('Code', 'code')->sortable(),
            Column::make('Delegue')->format(fn ($value, $column, $row) => $this->personne($row, 'user')),
            Column::make('Producteur')->format(fn ($value, $column, $row) => $this->personne($row, 'farmer')),
            Column::make('Date d\'utilisation', 'updated_at')
                ->format(fn ($value, $column, $row) => $row->statut == 'USED' ? optional($row->updated_at)->format('d/m/Y H:i:s') : null)
                ->sortable(),
            Column::make('Statut', 'statut')
                ->format(fn ($value) => $value == 'USED' ? 'utilisé' : 'Non utilisé')
                ->sortable(),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(fn (Builder $group) => $group
            ->where('code', 'like', $like)
            ->orWhereHas('lot', fn (Builder $lot) => $lot->where('num', 'like', $like)));
    }

    protected function query(): Builder
    {
        return Sealed::query()
            ->with(['lot', 'purchaseItem.purchase.user', 'purchaseItem.purchase.farmer'])
            ->where('lot_id', '=', $this->lot_id);
    }
}
