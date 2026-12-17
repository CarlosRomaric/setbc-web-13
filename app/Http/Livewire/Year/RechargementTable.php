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

/** Rechargements banque d'une campagne, pour la coopérative connectée. */
class RechargementTable extends BaseTable
{
    use LivewireAlert;
    use FiltresRechargement;

    public $year;

    /** La campagne est fixée par la page. */
    protected array $locked = ['year'];

    public function mount()
    {
        $this->marquerRechargementsVus();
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
                'Initiateur' => $row->user->lastname.' '.$row->user->firstname,
                'Montant (FCFA)' => $row->amount,
                'Statut' => $row->status == 'PENDING' ? 'EN ATTENTE' : 'EFFECTUE',
                'Date de la Demande' => date('d-m-Y H:i:s', strtotime($row->created_at)),
            ];
        }

        return $data ?: [['Intitule' => '', 'Initiateur' => '', 'Montant (FCFA)' => '', 'Statut' => '', 'Date de la Demande' => '']];
    }

    protected function columns(): array
    {
        return [
            Column::make('Libelle', 'title')
                ->format(fn ($value, $column, $row) => view('backend.rechargement.title', compact('row')))
                ->addClass('w-64'),
            Column::make('Montant', 'amount')
                ->format(fn ($value) => format_amount($value).' FCFA')
                ->sortable(),
            Column::make('Initiateur', 'autor'),
            Column::make('Statut', 'status')
                ->format(fn ($value, $column, $row) => isset($row->status) && $row->status == 'PENDING' ? 'EN ATTENTE' : 'TRAITE')
                ->sortable(),
            Column::make('Date de la demande', 'created_at')
                ->format(fn ($value) => date('Y-m-d H:i:s', strtotime($value)))
                ->sortable(),
            Column::make('Date de Traitement', 'updated_at')
                ->format(fn ($value, $column, $row) => $row->status != 'PENDING' ? date('Y-m-d H:i:s', strtotime($value)) : null)
                ->sortable(),
            Column::make('Pièce jointe')
                ->format(fn ($value, $column, $row) => view('backend.rechargement.actions', compact('row'))),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $this->rechercheRechargement($query, $like, ['title', 'autor']);
    }

    protected function query(): Builder
    {
        $agribusinessId = Auth::user()->agribusiness_id;

        $query = Rechargement::query()
            ->where(fn (Builder $q) => $q->where('type', 'BANQUE')->orWhereNull('type'))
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
