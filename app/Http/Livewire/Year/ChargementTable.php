<?php

namespace App\Http\Livewire\Year;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Chargement;
use App\Models\Lot;
use App\Models\User;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Les chargements d'une campagne.
 *
 * Corrigé en reprenant la table :
 *  - la recherche, faite de orWhere hors groupe, sortait de la campagne et de
 *    la coopérative : on voyait les chargements des autres ;
 *  - hors coopérative, elle cherchait dans « delegation_name », colonne que la
 *    table chargements n'a pas : la page tombait en erreur SQL ;
 *  - la vue des actions attend $currentUser, que la table ne lui passait pas :
 *    la page plantait dès qu'un chargement s'affichait.
 */
class ChargementTable extends BaseTable
{
    use LivewireAlert;

    public $year;
    public $lot;
    public $selectedStatus = 'tout';
    public $usernametest;

    /** La campagne est fixée par la page. */
    protected array $locked = ['year'];

    protected $listeners = [
        'refreshList' => '$refresh',
        'getStatus',
    ];

    public function mount()
    {
        $this->lot = new Lot();
    }

    public function getStatus($value)
    {
        $this->selectedStatus = is_string($value) ? $value : 'tout';
    }

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->getDataForExcel()), 'document-liste-des-chargemeents-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $data[] = [
                'Référence' => $row->reference,
                'Magasin' => optional($row->storages->first())->name ?? 'aucun magasin',
                'Quantité demandé (Kg)' => $row->quantity,
                'Quantité chargée (Kg)' => $row->chargementItems->sum('weight'),
                'Spéculation' => $row->speculation->speculation_name,
                'statut' => $row->status,
                'Date' => date('d-m-Y', strtotime($row->date)),
            ];
        }

        return $data;
    }

    protected function columns(): array
    {
        return [
            Column::make('Référence', 'reference'),
            Column::make('Magasin')
                ->format(fn ($value, $column, $row) => optional($row->storages->first())->name),
            Column::make('Quantité demandée (Kg)', 'quantity'),
            Column::make('Quantité chargée (Kg)')
                ->format(fn ($value, $column, $row) => $row->chargementItems->sum('weight')),
            Column::make('Produit')
                ->format(fn ($value, $column, $row) => optional($row->speculation)->speculation_name),
            Column::make('Statut')
                ->format(fn ($value, $column, $row) => 'Chargement '.$row->status),
            Column::make('Date')
                ->format(fn ($value, $column, $row) => date('d-m-Y', strtotime($row->date))),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = $nameTwo = $nameThree = $nameFour = $linkFour = $linkTwo = '';
                    $loadQuantity = $row->chargementItems->sum('weight');

                    if (Gate::check('CHARGEMENT TRANSFERT') && $loadQuantity == $row->quantity) {
                        $nameThree = 'Transferer';
                    }
                    if (Gate::check('CHARGEMENT DETAIL LISTE') && $loadQuantity != 0) {
                        $nameTwo = 'Détails';
                        $linkTwo = route('backend.chargement_items.index', ['id' => $row->id]);
                    }
                    if (Gate::check('CHARGEMENT SUPPRESSION') && $row->status == 'En attente') {
                        $nameFour = 'Supprimer';
                    }
                    if (Gate::check('CHARGEMENT EDITION') && $row->status == 'En attente') {
                        $nameOne = 'Modifier';
                    }

                    // La vue lit $currentUser : sans lui, toute ligne faisait
                    // planter la page (« Undefined variable $currentUser »).
                    // « Transferer » ($nameThree) n'a jamais été transmis à la
                    // vue : on garde ce comportement, à trancher à part.
                    $currentUser = auth()->user();

                    return view('backend.chargement.actions', compact('nameOne', 'nameTwo', 'nameFour', 'linkTwo', 'linkFour', 'row', 'currentUser'));
                }),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(fn (Builder $group) => $group
            ->where('reference', 'like', $like)
            ->orWhere('quantity', 'like', $like)
            ->orWhere('load_quantity', 'like', $like)
            ->orWhereHas('speculation', fn (Builder $q) => $q->where('speculation_name', 'like', $like))
            ->orWhereHas('storages', fn (Builder $q) => $q->where('name', 'like', $like)));
    }

    protected function query(): Builder
    {
        $user = auth()->user();

        if (! in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            return Chargement::query()->with('speculation', 'storages', 'chargementItems');
        }

        $query = Chargement::query()
            ->where('year_id', $this->year->id)
            ->with('speculation', 'storages', 'chargementItems')
            ->whereIn('user_id', User::where('agribusiness_id', '=', $user->agribusiness_id)->select('id'));

        if ($this->selectedStatus === 'en attente') {
            $query->where('status', 'En attente');
        } elseif ($this->selectedStatus === 'terminé') {
            $query->where('status', '=', 'Terminé');
        } elseif ($this->selectedStatus !== 'tout') {
            $query->where('status', '=', 'En pause');
        }

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }

    public function revertDate($date)
    {
        return implode('-', array_reverse(explode('-', $date)));
    }
}
