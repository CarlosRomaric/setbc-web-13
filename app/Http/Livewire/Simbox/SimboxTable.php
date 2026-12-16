<?php

namespace App\Http\Livewire\Simbox;

use App\Models\Delegation;
use App\Models\Simbox;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class SimboxTable extends BaseTable
{
    use LivewireAlert;
    use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;

    protected $listeners = ['refreshList' => '$refresh'];

    /**
     * ⚠️ **LA PORTE EST ICI AUSSI, PAS SEULEMENT DANS LE CONTRÔLEUR.**
     *
     * Un composant Livewire est joignable par sa propre route interne, avec son
     * nom pour seule clé : gardé uniquement dans SimboxController, ce tableau
     * resterait atteignable par tout utilisateur connecté. Un masquage de lien
     * n'est pas un contrôle d'accès, et une page gardée dont les composants ne le
     * sont pas non plus.
     */
    public function mount(Delegation $delegation)
    {
        $this->authorize(\Database\Seeders\BoCccPermissionSeeder::SIMBOX_LISTE);

        session()->put('delegation_id', $delegation->id);
    }

    /** La recherche n'a jamais rien filtré ici : on ne l'affiche plus. */
    protected function hasSearch(): bool
    {
        return false;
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

    protected function columns(): array
    {
        return [
            Column::make('numéro ', 'number_simbox')
                ->format(fn ($value, $column, $row) => view('backend.user.phone-splitter', compact('row'))),
        ];
    }

    protected function query(): Builder
    {
        return Simbox::query()
            ->where('delegation_id', '=', session()->get('delegation_id'));
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
