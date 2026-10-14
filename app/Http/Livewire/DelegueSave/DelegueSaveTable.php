<?php

namespace App\Http\Livewire\DelegueSave;

use App\Models\User;
use App\Models\CccAgrementState;
use App\Models\DelegueSave;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class DelegueSaveTable extends DataTableComponent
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

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $queryDelegueSave = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];
        
        $this->emit('openModal', 'delegue-save.delegue-save-excel', ['queryDelegueSave' => $queryDelegueSave]);
    }

    public function getForDataExcel()
    {
        $data = [];

        foreach ($this->query()->get() as $row) {
            if ($row->status == 0):
                $status = 'En attente de validation CCC';
            elseif ($row->status == 1):
                $status = User::where('username_panelys', '=', $row->username)->count() == 1 ? "Délégué créé" : "Validation PUSH en attente";
            elseif ($row->status == 3):
                $satus = 'Création de compte refusé';
            endif;
            $data[] = [
                'Matricule' => '' . $row->reference . '',
                'Nom et Prénoms' => $row->lastname . ' ' . $row->firstname,
                'Contact' => $row->phone,
                'statut' => $status,
                'Date de creation' => date('Y-m-d', strtotime($row->created_at)),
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
        if (auth()->user()->type == 'COOPERATIVE' || auth()->user()->type == 'COOPERATIVE-SUPERVISEUR') {
            return [
                Column::make('Matricule', 'reference')
                    ->sortable(),
                Column::make('Nom et prénoms')
                    ->format(function ($value, $column, $row) {
                        //dump(auth()->user()->agribusiness_id);
                        return view('backend.user.fullname', compact('row'));
                    }),
                // Column::make('Email', 'email'),
                Column::make('Contacts', 'phone')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.phone-splitter', compact('row'));
                    }),
                Column::make('Statut')
                    ->format(function ($value, $column, $row) {

                        if ($row->status == 0):
                            $data = '<div class="text-red-500">En attente de validation CCC</div>';
                        elseif ($row->status == 1):
                            $data =  User::where('username_panelys', '=', $row->username)->count() == 1 ? '<div class="text-green-500">Délégué validé</div>' : '<div class="text-blue-500">En attente de validation PUSH</div>';
                        elseif ($row->status == 3):
                            $data = '<div class="text-red-500 blink">Création de compte refusé</div">';
                        endif;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Date de création')
                    ->format(function ($value, $column, $row) {
                        return date('d-m-Y', strtotime($row->created_at));
                    })
                // Column::make('Actions', 'id')
                //     ->format(function($value, $column, $row) {
                //         $nameThree = "";
                //         $linkThree = "";
                //         if (Gate::check('DELEGUE DEMANDE VALIDATION') && $row->status==0) {
                //             $nameThree = "Traiter la demande";
                //             $linkThree = route('backend.delegue-saves.status', ['delegue_save' => $value]);
                //             return view('backend.delegue-save.actions', compact('linkThree','nameThree','row'));
                //         }
                //         return null;
                //     })
            ];
        } else {
            return [
                Column::make('Matricule', 'reference')
                    ->sortable(),
                ...$this->colonnesCcc(),
                Column::make('Nom et prenoms')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.fullname', compact('row'));
                    }),
                // Column::make('Email', 'email'),
                Column::make('Contacts', 'phone')
                    ->format(function ($value, $column, $row) {
                        return view('backend.user.phone-splitter', compact('row'));
                    }),
                Column::make('Statut')
                    ->format(function ($value, $column, $row) {

                        if ($row->status == 0):
                            $data = '<div class="text-red-500">En attente de validation CCC</div>';
                        elseif ($row->status == 1):
                            $data =  User::where('username_panelys', '=', $row->username)->count() == 1 ? '<div class="text-green-500">Délégué validé</div>' : '<div class="text-blue-500">En attente de validation</div>';
                        elseif ($row->status == 3):
                            $data = '<div class="text-red-500 blink">Création de compte refusé</div">';
                        endif;
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Date de création')
                    ->format(function ($value, $column, $row) {
                        return date('Y-m-d', strtotime($row->created_at));
                    }),

                Column::make('Actions', 'id')
                    ->format(function ($value, $column, $row) {
                        // dump($value);
                        $nameThree = "";
                        $linkThree = "";
                        if (Gate::check('DELEGUE DEMANDE VALIDATION') && $row->status == 0) {
                            $nameThree = "Traiter la demande";
                            $linkThree = route('backend.delegue-saves.status', ['delegue_save' => $value]);
                            return view('backend.delegue-save.actions', compact('linkThree', 'nameThree', 'row'));
                        }
                        return null;
                    }),


            ];
        }
    }

    /**
     * Les deux colonnes CCC, ou rien selon le profil.
     *
     * Rendues sous forme de tableau pour etre etalees avec « ... » dans la liste
     * des colonnes : une colonne conditionnelle glissee au milieu d'un tableau
     * litteral se lit mal, et un @if dans un tableau ne se fait pas.
     *
     * @return array<int, Column>
     */
    private function colonnesCcc(): array
    {
        if (! $this->montreLesColonnesCcc()) {
            return [];
        }

        return [
            Column::make('Matricule cooperative')
                ->format(function ($value, $column, $row) {
                    return view('backend.delegue-save.matricule-cooperative', compact('row'));
                }),

            /**
             * Non triable a dessein : l'etat est bati a partir d'alias de
             * sous-requetes, pas de colonnes de la table.
             */
            Column::make('Agrement')
                ->format(function ($value, $column, $row) {
                    return view('backend.delegue-save.agrement', compact('row'));
                }),
        ];
    }

    public function query(): Builder
    {

        if (auth()->user()->type == "COOPERATIVE" || auth()->user()->type == "COOPERATIVE-SUPERVISEUR") {

            // return DelegueSave::query()
            //     ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
            //     ->where('status','<>',2)
            //     ->orderByDesc('created_at')
            //     ->when($this->getFilter('search'), function ($query, $search) {
            //         $query->where('reference', 'like', '%'.$search.'%');
            //         $query->orWhere('lastname', 'like', '%'.$search.'%');
            //         $query->orWhere('firstname', 'like', '%'.$search.'%');
            //         $query->orWhere('email', 'like', '%'.$search.'%');
            //         $query->orWhere('phone', 'like', '%'.$search.'%');
            //     });
            return DelegueSave::query()
                ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                ->where('status', '<>', 2)
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                            ->where('reference', 'like', '%' . $search . '%')
                            ->orWhere('lastname', 'like', '%' . $search . '%')
                            ->orWhere('firstname', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%')
                            ->orWhere('phone', 'like', '%' . $search . '%')
                            ->orWhere('created_at', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        } else {
            $requete = DelegueSave::query()
                ->where('status', '<>', 2)
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($subquery) use ($search) {
                        $subquery->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
                            ->where('reference', 'like', '%' . $search . '%')
                            ->orWhere('lastname', 'like', '%' . $search . '%')
                            ->orWhere('firstname', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%')
                            ->orWhere('phone', 'like', '%' . $search . '%')
                            ->orWhere('created_at', 'like', '%' . $search . '%');
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });

            return $this->avecColonnesCcc($requete);
        }
    }

    /**
     * ========================================================================
     *  LES DEUX COLONNES CCC : QUI LES VOIT, ET A QUEL PRIX
     * ========================================================================
     *
     * « Matricule cooperative » et « Agrement » ne sont montres qu'aux
     * ADMINISTRATEURS et aux DEVELOPPEURS. Ce n'est pas un detail de
     * presentation : elles coutent deux sous-requetes par page, et l'ecran ne
     * doit pas les payer pour des profils qui ne les affichent pas.
     *
     * Le role DEVELOPER voit ce que voit l'administrateur : c'est lui qui
     * diagnostique un import CCC en panne, et « Inconnue de l'import » est
     * precisement le signal qu'il vient chercher.
     *
     * columns() et query() interrogent donc LA MEME methode. Les laisser diverger
     * donnerait, au choix, une colonne toujours vide ou une requete alourdie pour
     * rien — deux pannes silencieuses.
     */
    private function montreLesColonnesCcc(): bool
    {
        return auth()->user()->isAdmin() || auth()->user()->isDeveloper();
    }

    /**
     * Attache de quoi renseigner les deux colonnes, sans une requete par ligne.
     *
     * ------------------------------------------------------------------------
     *  POURQUOI DEUX SOUS-REQUETES ET PAS UNE
     * ------------------------------------------------------------------------
     *
     * Une cooperative ABSENTE du miroir et une cooperative PRESENTE mais pas
     * encore agreee rendent toutes deux une date nulle. Elles n'appellent
     * pourtant pas la meme action : la premiere signale un import en panne ou une
     * reference qui ne correspond a rien, la seconde attend simplement le
     * Conseil. « ccc_etat » sert donc de temoin de presence.
     *
     * ------------------------------------------------------------------------
     *  LE RAPPROCHEMENT
     * ------------------------------------------------------------------------
     *
     * Il n'y a pas de cle etrangere entre delegue_saves et le miroir : on passe
     * par la cooperative, dont la reference est le CODE_OP du Conseil. La
     * comparaison se fait en majuscules et sans espaces, comme sur la page
     * /developer/agrements-ccc, parce que les deux referentiels ne s'accordent
     * pas toujours sur la casse.
     *
     * ⚠️ Sans campagne configuree, on n'attache RIEN : comparer cam_code a null
     * ne ramenerait jamais rien, et la colonne annoncerait « inconnue de
     * l'import » pour toutes les cooperatives — un diagnostic faux. Le modele
     * distingue ce cas et le nomme.
     *
     * ⚠️ Requete batie avec le constructeur, jamais en SQL brut : « limit(1) »
     * devient « LIMIT 1 » sur MySQL et « TOP 1 » sur SQL Server, que la
     * production utilise.
     */
    private function avecColonnesCcc(Builder $requete): Builder
    {
        if (! $this->montreLesColonnesCcc()) {
            return $requete;
        }

        // La cooperative elle-meme : une seule requete pour toute la page.
        // Seule la reference est affichee — inutile de ramener le nom.
        $requete->with('agribusiness:id,reference');

        $campagne = config('ccc.campagne');

        if (! $campagne) {
            return $requete;
        }

        foreach (['ccc_etat' => 'etat', 'ccc_date_agrement' => 'date_agrement'] as $alias => $colonne) {
            $requete->addSelect([$alias => CccAgrementState::query()
                ->select('ccc_agrement_states.' . $colonne)
                ->join('agribusinesses', function ($jointure) {
                    $jointure->whereRaw('UPPER(LTRIM(RTRIM(agribusinesses.reference))) = ccc_agrement_states.code_op');
                })
                ->whereColumn('agribusinesses.id', 'delegue_saves.agribusiness_id')
                ->where('ccc_agrement_states.cam_code', $campagne)
                // La plus recente : une cooperative peut porter plusieurs lignes.
                ->orderByDesc('ccc_agrement_states.date_agrement')
                ->limit(1),
            ]);
        }

        // ⚠️ NE PAS AJOUTER « delegue_saves.* » ICI.
        //
        // Laravel le pose lui-meme des le premier addSelect d'une sous-requete
        // (Query\Builder::addSelect, quand la liste des colonnes est encore
        // vide). L'ajouter une seconde fois a mis la production en panne le
        // 07/10/2026 : « delegue_saves.* » figurait DEUX FOIS dans le SELECT, et
        // SQL Server refuse alors « ORDER BY created_at » — la colonne existe en
        // double dans le resultat, il la juge ambigue (SQLSTATE 42000, erreur
        // 209). MySQL, lui, tolere le doublon : le defaut etait invisible en
        // local, et les tests sur MySQL ne le voyaient pas davantage.
        //
        // DelegueSaveCccColumnsVisibilityTest verifie que la table n'est
        // selectionnee qu'une fois.
        return $requete;
    }
}
