<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\Agribusiness;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class AgribusinessActiveTable extends DataTableComponent
{
    protected string $tableName = 'agribusiness_active';

    protected $listeners = [
        'refreshList'   => 'query',
        'triggerExport' => 'exportSelected',
    ];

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
        // Source de vérité unique, partagée avec l'export (cf. le job).
        return Agribusiness::activeInCurrentCampaignsQuery(
            auth()->user(),
            session()->get('speculation_id')
        );
    }

    /**
     * Ouvre la fenêtre d'export en transmettant le contexte nécessaire au job
     * (le job n'a ni session ni utilisateur connecté).
     */
    public function exportSelected()
    {
        $queryCooperative = [
            'userId'         => auth()->user()->id,
            'user_type'      => auth()->user()->type,
            'speculation_id' => session()->get('speculation_id'),
        ];

        $this->emit('openModal', 'agribusiness.agribusiness-active-excel', [
            'queryCooperative' => $queryCooperative,
        ]);
    }
}
