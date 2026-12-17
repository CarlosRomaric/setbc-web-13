<?php

namespace App\Http\Livewire\FarmerPreRegister;

use App\Models\Farmer;
use App\Models\FarmerSync;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Les producteurs pré-inscrits (kyc = -2).
 *
 * Corrigé en reprenant la table : la recherche sur le délégué (orWhereHas
 * syncUsers) était hors du groupe. Un terme qui correspondait au nom d'un
 * délégué faisait apparaître des producteurs d'autres coopératives, et même
 * des producteurs qui ne sont pas pré-inscrits.
 */
class FarmerPreRegisterTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    public function exportSelected()
    {
        $queryFarmerPreRegister = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
        ];

        $this->emit('openModal', 'farmer-pre-register.farmer-pre-register-excel', ['queryFarmerPreRegister' => $queryFarmerPreRegister]);
    }

    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('farmers.created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('farmers.created_at', '<=', $date)),
        ];
    }

    protected function columns(): array
    {
        $estCooperative = in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG']);

        $colonnes = [
            Column::make('Date')
                ->format(fn ($value, $column, $row) => date('d-m-Y', strtotime($row->created_at))),
            Column::make('Matricule', 'identifier'),
            Column::make('Nom et prénoms', 'lastname')
                ->format(fn ($value, $column, $row) => view('backend.farmer.fullname', compact('row'))),
            Column::make('Contact', 'phone')
                ->format(fn ($value, $column, $row) => $row->phone ? implode(' ', str_split($row->phone, 2)) : ''),
            Column::make('Délégation')
                ->format(fn ($value, $column, $row) => view('backend.farmer.department', compact('row'))),
            Column::make('Localité', 'residence')
                ->format(fn ($value, $column, $row) => $estCooperative ? $row->residence : ($row->residence ?? 'N/A'))
                ->sortable(),
            Column::make('Délégué')
                ->format(fn ($value, $column, $row) => $this->delegue($row)),
        ];

        if (! $estCooperative) {
            $colonnes[] = Column::make('Cooperative')
                ->format(fn ($value, $column, $row) => $row->agribusiness->name ?? 'N/A');
        }

        $colonnes[] = Column::make('Actions', 'id')
            ->format(function ($value, $column, $row) {
                $nameFive = 'Visualiser';

                return view('backend.farmer.actions', compact('nameFive', 'row'));
            });

        return $colonnes;
    }

    private function delegue($row): string
    {
        if ($row->relationLoaded('syncUsers') && $row->syncUsers->isNotEmpty()) {
            return $row->syncUsers->first()->firstname.' '.$row->syncUsers->first()->lastname;
        }

        $lastSync = FarmerSync::where('farmer_id', $row->id)->orderBy('synced_at', 'desc')->first();

        return $lastSync && $lastSync->user ? $lastSync->user->firstname.' '.$lastSync->user->lastname : 'N/A';
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $group) use ($like) {
            foreach (['identifier', 'phone', 'other_phone', 'civility', 'firstname', 'lastname', 'residence', 'departement'] as $colonne) {
                $group->orWhere('farmers.'.$colonne, 'like', $like);
            }

            $group->orWhereHas('syncUsers', fn (Builder $q) => $q
                ->where('users.firstname', 'like', $like)
                ->orWhere('users.lastname', 'like', $like));
        });
    }

    protected function query(): Builder
    {
        $user = auth()->user();
        $query = Farmer::where('kyc', '=', '-2')
            ->with(['agribusiness', 'syncUsers'])
            ->select('farmers.*');

        if ($user->type == 'DELEGATION') {
            $query->whereHas('agribusiness', fn (Builder $q) => $q->where('delegation_id', $user->delegation_id));
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $query->where('agribusiness_id', $user->agribusiness_id);
        }

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('farmers.created_at', 'desc');
    }
}
