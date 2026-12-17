<?php

namespace App\Http\Livewire\Adg;

use App\Models\User;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Les gestionnaires de chargements (comptes ADG).
 *
 * Corrigé en reprenant la table :
 *  - destroySelected() supprimait les COMPTES cochés (ou tout identifiant
 *    envoyé) sans contrôle de droit et sans bouton : retirée ;
 *  - pour un compte hors des profils prévus (DEVELOPER, ADMINISTRATEUR…),
 *    query() ne renvoyait rien et la page plantait : elle est vide à présent.
 */
class AdgTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    public function exportSelected()
    {
        $queryAdg = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
        ];

        $this->emit('openModal', 'adg.adg-excel', ['queryAdg' => $queryAdg]);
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
            if (isset($row->sender)) {
                $numero = substr($row->sender, 0, 3).' '.implode(' ', str_split(substr($row->sender, 3), 2));
            } else {
                $numero = implode(' ', str_split((string) $row->phone, 2));
            }

            $data[] = [
                'Matricule' => $row->reference,
                'Nom & Prénoms' => $row->lastname.' '.$row->firstname,
                'Contact' => $numero,
            ];
        }

        return $data;
    }

    protected function columns(): array
    {
        return [
            Column::make('Matricule', 'reference')
                ->format(fn ($value, $column, $row) => view('backend.user.reference', compact('row'))),
            Column::make('Nom et prénoms', 'lastname')
                ->format(fn ($value, $column, $row) => view('backend.user.fullname', compact('row')))
                ->sortable(),
            Column::make('Contacts', 'phone')
                ->format(fn ($value, $column, $row) => view('backend.user.phone-splitter', compact('row'))),
            /*
             * « Modifier » et « Désactiver » administrent le COMPTE : elles
             * demandent « ADG EDITION ». Ce masquage retire des liens, pas des
             * droits : les portes réelles sont UserController::status() et
             * Livewire\Adg\EditAdg. Ne jamais retirer l'une en croyant que
             * l'autre en tient lieu.
             */
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('ADG EDITION')) {
                        return null;
                    }

                    $nameOne = $row->is_active ? 'Modifier' : '';
                    $nameTwo = $row->is_active ? 'Désactiver' : 'Activer';
                    $linkTwo = route('backend.users.status', ['user' => $value]);
                    $nameThree = $linkThree = '';

                    return view('backend.adg.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'row'));
                }),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $group) use ($like) {
            foreach (['reference', 'lastname', 'firstname', 'email', 'phone', 'username'] as $column) {
                $group->orWhere($column, 'like', $like);
            }
        });
    }

    protected function query(): Builder
    {
        $user = auth()->user();
        $query = User::query()->where('type', 'ADG');

        if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            return $query->where('agribusiness_id', $user->agribusiness_id)->retrievingByType();
        }

        if ($user->type === 'DELEGATION') {
            return $query->with('agribusiness')
                ->whereHas('agribusiness', fn (Builder $q) => $q->where('delegation_id', $user->delegation_id));
        }

        if (in_array($user->type, ['CONSEIL', 'AUTRES'])) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }
}
