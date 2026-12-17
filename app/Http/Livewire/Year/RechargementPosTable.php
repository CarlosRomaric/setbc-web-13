<?php

namespace App\Http\Livewire\Year;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Rechargement;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Concerns\FiltresRechargement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Rechargements des points de vente d'une campagne.
 *
 * Corrigé en reprenant la table : la recherche, hors groupe, sortait de la
 * coopérative et de la campagne ; destroySelected() supprimait les
 * rechargements cochés (ou tout identifiant envoyé) sans contrôle de droit et
 * sans bouton : retirée.
 */
class RechargementPosTable extends BaseTable
{
    use LivewireAlert;
    use FiltresRechargement;

    public $year;

    /** La campagne est fixée par la page. */
    protected array $locked = ['year'];

    protected $listeners = [
        'refreshList' => '$refresh',
        'getStatus',
    ];

    public function mount()
    {
        $this->marquerRechargementsVus();
    }

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->getDataForExcel()), 'document-historique-rechargement'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $data[] = [
                'Intitule' => $row->title,
                'PDV' => $row->user->lastname.' '.$row->user->firstname,
                'Montant (FCFA)' => $row->amount,
                'Date de la Demande' => date('d-m-Y H:i:s', strtotime($row->created_at)),
            ];
        }

        return $data ?: [['Intitule' => '', 'PDV' => '', 'Montant (FCFA)' => '', 'Date de la Demande' => '']];
    }

    protected function columns(): array
    {
        return [
            Column::make('Date de la demande', 'created_at')
                ->format(fn ($value, $column, $row) => view('backend.rechargement.date', compact('row')))
                ->sortable(),
            Column::make('REFERENCE', 'reference')->addClass('w-64'),
            Column::make('MONTANT', 'amount')
                ->format(fn ($value) => format_amount($value).' FCFA')
                ->sortable(),
            Column::make('POINT DE VENTE', 'autor'),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $this->rechercheRechargement($query, $like, ['autor', 'title']);
    }

    protected function query(): Builder
    {
        $agribusinessId = Auth::user()->agribusiness_id;

        $query = Rechargement::query()
            ->where('type', '=', 'POS')
            ->with('user')
            ->whereHas('user', fn (Builder $q) => $q->where('agribusiness_id', '=', $agribusinessId))
            ->whereBetween('created_at', [Carbon::parse($this->year->year_start_at), Carbon::parse($this->year->year_end_at)]);

        $this->appliquerStatut($query);

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('created_at', 'DESC');
    }
}
