<?php

namespace App\Http\Livewire\Storage;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Speculation;
use App\Models\VerifiedPurchaseItem;
use App\Models\Year;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Scellés réceptionnés d'un magasin (magasin et campagne lus en session).
 *
 * L'ancienne destroySelected() supprimait dans la table `storages` les lignes
 * dont l'id était celui d'un scellé coché, sans contrôle de droit : aucun
 * bouton ne l'appelait, elle est retirée.
 */
class verifiedPurchaseItemTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    protected function columns(): array
    {
        return [
            Column::make('Scellé', 'code')
                ->sortable()
                ->searchable(),
            Column::make('Producteur')
                ->format(fn ($value, $column, $row) => $row->verifiedPurchase->purchase->farmer->lastname.' '.$row->verifiedPurchase->purchase->farmer->firstname),
            Column::make('Magasinier')
                ->format(fn ($value, $column, $row) => $row->verifiedPurchase->user->lastname.' '.$row->verifiedPurchase->user->firstname),
            Column::make('Délégué/Acheteur')
                ->format(fn ($value, $column, $row) => $row->verifiedPurchase->purchase->user->lastname.' '.$row->verifiedPurchase->purchase->user->firstname),
            Column::make('Quantité Receptionée')
                ->format(fn ($value, $column, $row) => format_amount($row->purchaseItem->weight)),
            Column::make('Prix')
                ->format(fn ($value, $column, $row) => format_amount($row->purchaseItem->amount)),
            Column::make('Date de réception')
                ->format(fn ($value, $column, $row) => date('d/m/Y H:i:s', strtotime($row->created_at))),
        ];
    }

    protected function query(): Builder
    {
        $storageId = session()->get('storage_id');
        $speculationName = null;

        if (! is_null(session()->get('year_id'))) {
            $year = Year::find(session()->get('year_id'));
            $speculationName = optional(Speculation::find(optional($year)->speculation_id))->speculation_name;
        }

        return VerifiedPurchaseItem::query()
            ->with(['purchaseItem', 'verifiedPurchase'])
            ->whereHas('verifiedPurchase', fn (Builder $query) => $query->where('storage_id', '=', $storageId))
            ->whereHas('purchaseItem')
            ->when(! is_null(session()->get('year_id')), function (Builder $query) use ($speculationName) {
                $query->whereHas('purchaseItem.purchase.year.speculation', fn (Builder $q) => $q->where('speculation_name', '=', $speculationName));
            });
    }

    protected function defaultSort(Builder $query): void
    {
        $query->latest('created_at');
    }
}
