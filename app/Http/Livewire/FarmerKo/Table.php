<?php

namespace App\Http\Livewire\FarmerKo;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\FarmerKo;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Les producteurs KO.
 *
 * Corrigé en reprenant la table :
 *  - ⚠️ l'export calculait la colonne « Département/Délégation » entre
 *    accents graves (`…`). En PHP, c'est shell_exec() : la fiche de la
 *    coopérative, interpolée, partait au shell du serveur comme une commande.
 *    Remplacé par l'expression voulue ;
 *  - « Date de naissance » sort par une vue qui échappe (lieu de naissance) ;
 *  - destroySelected() supprimait sans contrôle de droit : retirée.
 */
class Table extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->getDataForExcel()), 'document-liste-des-producteurs'.date('d-m-Y-H-m').'.xlsx');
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
            $cooperative = $row->agribusiness;
            $delegation = $cooperative && $cooperative->delegation ? $cooperative->delegation->delegation_name : '';

            $data[] = [
                'Matricule' => $row->identifier,
                'Producteur' => $row->civility.' '.$row->lastname.' '.$row->firstname.' '.$row->phone,
                'Ancien/Autre numéro' => $row->older_phone,
                'Date de naissance' => trim(($row->birthday ? date('d/m/Y', strtotime($row->birthday)) : '').' '.$row->birth_place),
                'Département/Délégation' => ($cooperative ? $cooperative->departement : '').'-'.$delegation,
                'Sous préfecture' => $row->sub_prefecture,
                'Résidence' => $row->residence,
            ];
        }

        return $data;
    }

    protected function columns(): array
    {
        return [
            Column::make('Matricule', 'identifier'),
            Column::make('Producteur', 'lastname')
                ->format(fn ($value, $column, $row) => view('backend.farmer-ko.fullname', compact('row')))
                ->sortable(),
            Column::make('Ancien/Autre numéro', 'older_phone'),
            Column::make('Date de naissance', 'birthday')
                ->format(fn ($value, $column, $row) => view('tables.cells.stacked', [
                    'title' => $value ? date('Y-m-d', strtotime($value)) : '',
                    'subtitle' => $row->birth_place,
                ])),
            Column::make('Département/Délégation')
                ->format(fn ($value, $column, $row) => view('backend.farmer.department', compact('row'))),
            Column::make('Sous préfecture', 'sub_prefecture'),
            Column::make('Résidence', 'residence'),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = Gate::check('PRODUCTEUR EDITION') ? 'Modifier' : '';
                    $nameTwo = Gate::check('PRODUCTEUR DETAIL') ? 'Détail' : '';

                    return view('backend.farmer-ko.actions', compact('nameOne', 'nameTwo', 'row'));
                }),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $group) use ($like) {
            foreach (['identifier', 'lastname', 'firstname', 'civility', 'phone', 'older_phone', 'other_phone', 'birthday', 'birth_place', 'residence', 'delegation', 'departement', 'sub_prefecture'] as $colonne) {
                $group->orWhere($colonne, 'like', $like);
            }
        });
    }

    protected function query(): Builder
    {
        return FarmerKo::query();
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
