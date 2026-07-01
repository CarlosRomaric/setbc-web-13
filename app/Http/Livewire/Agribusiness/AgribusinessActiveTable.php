<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\Year;
use App\Models\Speculation;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class AgribusinessActiveTable extends DataTableComponent
{
    protected string $tableName = 'agribusiness_active';

    /**
     * Colonnes affichées.
     *  - ADMIN / DEVELOPER : référence, sigle, nom, délégation régionale,
     *    référence + date du premier achat.
     *  - DELEGATION        : référence, sigle, nom, référence + date du premier achat.
     */
    public function columns(): array
    {
        $user = auth()->user();

        $columns = [
            Column::make('Référence', 'reference')->sortable()->searchable(),
            Column::make('Sigle', 'sigle')->sortable()->searchable(),
            Column::make('Nom', 'name')->sortable()->searchable(),
        ];

        if ($user->isAdmin() || $user->isDeveloper()) {
            $columns[] = Column::make('Délégation régionale', 'delegation_name');
        }

        $columns[] = Column::make('Réf. premier achat', 'first_purchase_reference');
        $columns[] = Column::make('Date premier achat', 'first_purchase_date')
            ->format(fn ($value) => !empty($value) ? date('d-m-Y', strtotime($value)) : 'N/A');

        return $columns;
    }

    public function query(): Builder
    {
        $currentYearIds = $this->currentCampaignYearIds();

        // Sous-requête corrélée : achats de la coopérative (via ses utilisateurs)
        // sur les campagnes en cours retenues.
        $firstPurchase = function () use ($currentYearIds) {
            return DB::table('purchases')
                ->join('users', 'users.id', '=', 'purchases.user_id')
                ->whereColumn('users.agribusiness_id', 'agribusinesses.id')
                ->whereIn('purchases.year_id', $currentYearIds);
        };

        $query = Agribusiness::query()
            ->leftJoin('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
            ->select([
                'agribusinesses.id',
                'agribusinesses.reference',
                'agribusinesses.sigle',
                'agribusinesses.name',
                'delegations.delegation_name as delegation_name',
            ])
            ->selectSub(
                $firstPurchase()->orderBy('purchases.created_at')->limit(1)->select('purchases.reference'),
                'first_purchase_reference'
            )
            ->selectSub(
                $firstPurchase()->orderBy('purchases.created_at')->limit(1)->select('purchases.created_at'),
                'first_purchase_date'
            )
            // Coopérative active = au moins un achat sur les campagnes en cours retenues.
            ->whereExists(function ($q) use ($currentYearIds) {
                $q->select(DB::raw(1))
                    ->from('users')
                    ->join('purchases', 'purchases.user_id', '=', 'users.id')
                    ->whereColumn('users.agribusiness_id', 'agribusinesses.id')
                    ->whereIn('purchases.year_id', $currentYearIds);
            })
            ->orderBy('agribusinesses.name');

        // Périmètre par rôle.
        $user = auth()->user();
        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            // toutes les coopératives
        } elseif ($user->type === 'DELEGATION') {
            $query->where('agribusinesses.delegation_id', $user->delegation_id);
        } elseif (!is_null($user->agribusiness)) {
            $query->where('agribusinesses.id', $user->agribusiness->id);
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * Campagnes en cours (state = 1) de la spéculation sélectionnée
     * (« tout » → toutes les campagnes en cours). Renvoie toujours un tableau
     * non vide pour rester compatible avec whereIn (0 = 1 si aucune campagne).
     *
     * @return array<int, string>
     */
    private function currentCampaignYearIds(): array
    {
        $speculationId = session()->get('speculation_id');
        if (is_null($speculationId)) {
            $speculationId = optional(Speculation::first())->id;
        }

        return Year::where('state', 1)
            ->when($speculationId !== 'tout', function ($q) use ($speculationId) {
                $q->where('speculation_id', $speculationId);
            })
            ->pluck('id')
            ->toArray();
    }
}
