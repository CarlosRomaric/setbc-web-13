<?php

namespace App\Http\Livewire\Log;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Jenssegers\Agent\Agent;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog as Log;

class AuthentificationLogTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public string $defaultSortColumn = 'login_at';
    public string $defaultSortDirection = 'desc';
    public string $tableName = 'authentication-log-table';

    /**
     * Show the search field.
     *
     * @var bool
     */
    public bool $showSearch = false;

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        'destroySelected' => 'Suppression',
    ];

    public function exportSelected()
    {

    }

    public function destroySelected()
    {
        if ($this->selectedKeys() < 1) {
            $this->alert('success', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

        } else {
            DB::table('roles')
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Utilisateur', 'authenticatable')
                //->searchable()
                ->format(function($value) {
                    return $value ? $value->lastname.' '.$value->firstname : '-';
                }),
            Column::make('Adresse IP', 'ip_address'),
                //->searchable(),
            Column::make('Navigateur', 'user_agent')
                //->searchable()
                ->format(function($value) {
                    $agent = tap(new Agent, fn($agent) => $agent->setUserAgent($value));
                    return $agent->platform() . ' - ' . $agent->browser();
                }),
            Column::make('Localisation', 'location')
                /*->searchable(function (Builder $query, $searchTerm) {
                    $query->orWhere('location->city', 'like', '%'.$searchTerm.'%')
                        ->orWhere('location->state', 'like', '%'.$searchTerm.'%')
                        ->orWhere('location->state_name', 'like', '%'.$searchTerm.'%')
                        ->orWhere('location->postal_code', 'like', '%'.$searchTerm.'%');
                })*/
                ->format(fn ($value) => $value && $value['default'] === false ? $value['city'] . ', ' . $value['state'] : '-'),
            Column::make('Connecté(e) à', 'login_at')
                ->sortable()
                ->format(fn($value) => $value ?  date_format_fr($value) : '-'),
            Column::make('Connexion reussie', 'login_successful')
                ->sortable()
                ->format(fn($value) => $value === true ? 'Oui' : 'Non'),
            Column::make('Déconnecté(e) à', 'logout_at')
                ->sortable()
                ->format(fn($value) => $value ? date_format_fr($value) : '-'),
        ];
    }

    public function query(): Builder
    {
        return Log::query()
            ->with('authenticatable');
            /*->when($this->getFilter('search'), function ($query, $search) {
                $query->whereHas('authenticatable', function ($query) use ($search) {
                    $query->where('lastname', 'like', '%'.$search.'%');
                    $query->orWhere('firstname', 'like', '%'.$search.'%');
                    $query->orWhere('username', 'like', '%'.$search.'%');
                    $query->orWhere('phone', 'like', '%'.$search.'%');
                    $query->orWhere('email', 'like', '%'.$search.'%');
                    $query->orWhereHas('roles',function ($q) use ($search) {
                        $q->where('name', 'like', '%'.$search.'%');
                    });
                });
            });*/
    }
}
