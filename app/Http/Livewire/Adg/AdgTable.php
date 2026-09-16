<?php

namespace App\Http\Livewire\Adg;

use App\Models\User;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class AdgTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => 'query',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
    ];

    public array $bulkActions = [];

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $queryAdg = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
        ];

        $this->emit('openModal', 'adg.adg-excel', ['queryAdg' => $queryAdg]);
    }

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {

            if (isset($row->sender)) {
                $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage

                // Extraire les 3 premiers chiffres
                $firstThreeDigits = substr($numeroTelephone, 0, 3);

                // Extraire les chiffres restants
                $remainingDigits = substr($numeroTelephone, 3);

                // Diviser la chaîne de caractères en groupes de trois chiffres
                $groupes = str_split($remainingDigits, 2);
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
            } else {
                $numeroTelephone =  $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
            }
            $data[] = [
                "Matricule" => $row->reference,
                'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contact' => $numeroTelephoneFormate
            ];
        }
        return $data;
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
            DB::table($this->tableName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Matricule', 'reference')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.reference', compact('row'));
                }),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Contacts', 'phone')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.phone-splitter', compact('row'));
                }),
            /**
             * ============================================================================
             *  LES ACTIONS SUR UN GESTIONNAIRE DE CHARGEMENTS
             * ============================================================================
             *
             * « Modifier » et « Désactiver » administrent le COMPTE : elles
             * demandent « ADG EDITION ». Le profil CONSEIL ne l'a plus (voir
             * BoCccPermissionSeeder) : la colonne reste, vide, pour lui.
             *
             * ⚠️ **CE MASQUAGE NE PROTÈGE RIEN À LUI SEUL.** Il retire des liens,
             * pas des droits. Les portes réelles sont ailleurs, et il y en a DEUX,
             * parce qu'il y a deux chemins :
             *
             *   « Désactiver » -> UserController::status(), qui n'avait AUCUN
             *                     contrôle d'accès : l'adresse suffisait.
             *   « Modifier »   -> Livewire\Adg\EditAdg, joignable par la route
             *                     interne de Livewire avec son seul nom.
             *
             * Ne jamais retirer l'une en croyant que l'autre en tient lieu.
             *
             * 🐞 « Reclamation » était affectée à $nameFour / $linkFour… que le
             * compact() ci-dessous NE TRANSMET PAS à la vue. Le bouton n'a donc
             * jamais pu s'afficher. On retire ces deux variables mortes plutôt que
             * de les laisser suggérer une fonctionnalité qui n'existe pas — si ce
             * bouton doit exister, c'est un développement, pas un oubli de
             * compact().
             */
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('ADG EDITION')) {
                        return null;
                    }

                    $nameOne = $row->is_active ? "Modifier" : "";
                    $nameTwo = $row->is_active ? "Désactiver" : "Activer";
                    $linkTwo = route('backend.users.status', ['user' => $value]);
                    $nameThree = "";
                    $linkThree = "";

                    return view('backend.adg.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'row'));
                })
        ];
    }

    public function query(): Builder
    {
        $user = auth()->user();

        if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            return User::query()
                ->where('agribusiness_id', $user->agribusiness_id)
                ->retrievingByType()
                ->where('type', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('reference', 'like', "%$search%")
                            ->orWhere('lastname', 'like', "%$search%")
                            ->orWhere('firstname', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%")
                            ->orWhere('phone', 'like', "%$search%")
                            ->orWhere('username', 'like', "%$search%");
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if ($user->type === 'DELEGATION') {
            return User::query()
                ->with('agribusiness')
                ->whereHas('agribusiness', function ($query) use ($user) {
                    $query->where('delegation_id', $user->delegation_id);
                })
                ->where('type', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('reference', 'like', "%$search%")
                            ->orWhere('lastname', 'like', "%$search%")
                            ->orWhere('firstname', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%")
                            ->orWhere('phone', 'like', "%$search%")
                            ->orWhere('username', 'like', "%$search%");
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if (in_array($user->type, ['CONSEIL', 'AUTRES'])) {
            return User::query()
                ->where('type', 'ADG')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('reference', 'like', "%$search%")
                            ->orWhere('lastname', 'like', "%$search%")
                            ->orWhere('firstname', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%")
                            ->orWhere('phone', 'like', "%$search%")
                            ->orWhere('username', 'like', "%$search%");
                    });
                })
                ->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
    }
}
