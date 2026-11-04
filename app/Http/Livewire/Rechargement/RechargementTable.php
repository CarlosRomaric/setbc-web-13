<?php

namespace App\Http\Livewire\Rechargement;

use App\Models\Rechargement;
use App\Services\Rechargement\RelancerRechargement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Route;
use App\Jobs\ExportRechargementDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Carbon\Carbon;

class RechargementTable extends DataTableComponent
{
    use LivewireAlert;

    public $visible = "";
    public $selectedStatus;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'name' => 'Année',
        'price' => 'Prix bord champ (FCFA)',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    /**
     * ========================================================================
     *  REPRÉSENTER À PANELYS UNE DEMANDE QUI N'Y EST JAMAIS ARRIVÉE
     * ========================================================================
     *
     * ⚠️ TOUT CE QUI EST VÉRIFIÉ ICI EST REVÉRIFIÉ CÔTÉ SERVICE.
     * Une méthode Livewire publique est appelable depuis le navigateur : il
     * suffit d'ouvrir la console pour l'invoquer avec l'identifiant de son
     * choix. Les deux contrôles ci-dessous — la demande appartient bien à MA
     * coopérative, et elle n'est pas déjà partie — ne sont donc pas des
     * commodités d'affichage, ce sont les seules barrières entre un visiteur et
     * l'approvisionnement d'une coopérative qui n'est pas la sienne.
     *
     * Le service revérifie de son côté qu'elle n'a pas été transmise entre
     * temps, parce qu'entre l'affichage de la liste et le clic, l'état a pu
     * changer.
     */
    public function relancer($rechargementId)
    {
        $demande = Rechargement::whereKey($rechargementId)
            ->whereHas('user', function ($query) {
                $query->where('agribusiness_id', '=', Auth::user()->agribusiness_id);
            })
            ->first();

        if (is_null($demande) || ! $demande->peutEtreRelancee()) {
            $this->alert('error', "Cette demande ne peut pas être relancée.", [
                'position' => 'top-end',
                'timer' => 5000,
                'toast' => true,
                'text' => "Actualisez la page : son état a peut-être changé.",
                'width' => '400',
            ]);

            return;
        }

        $issue = app(RelancerRechargement::class)->relancer($demande);

        // Le composant se redessine de lui-meme a la fin d'une action Livewire :
        // la ligne relancee perd donc son bouton sans qu'on ait rien a emettre.
        $this->annoncer($issue);
    }

    /**
     * Dire à l'utilisateur ce qui vient de se passer, dans ses mots.
     *
     * ⚠️ « BARÈME INDISPONIBLE » N'EST PAS UN ÉCHEC DE SA PART, et le message
     * doit le dire : la passerelle est momentanément muette, la demande est
     * intacte, il n'y a rien à ressaisir et rien à corriger. Un message qui
     * laisserait croire à une erreur de saisie le ferait recommencer une
     * demande qui existe déjà.
     */
    private function annoncer(string $issue): void
    {
        $messages = [
            RelancerRechargement::TRANSMISE => [
                'success',
                'Demande représentée au système de paiement.',
                '',
            ],
            RelancerRechargement::BAREME_INDISPONIBLE => [
                'warning',
                'Le système de paiement est momentanément indisponible.',
                "Votre demande est intacte. Réessayez dans quelques minutes.",
            ],
            RelancerRechargement::DEJA_TRANSMISE => [
                'info',
                'Cette demande est déjà partie.',
                "Elle a été transmise entre temps : il n'y a rien à relancer.",
            ],
            RelancerRechargement::DEMANDEUR_INTROUVABLE => [
                'error',
                "Relance impossible : le compte de la coopérative est incomplet.",
                'Contactez le support.',
            ],
        ];

        [$niveau, $titre, $detail] = $messages[$issue];

        $this->alert($niveau, $titre, [
            'position' => 'top-end',
            'timer' => 6000,
            'toast' => true,
            'text' => $detail,
            'width' => '400',
        ]);
    }



    protected string $tableName = 'rechargements';

    /**
     * ⚠️ L'IDENTIFIANT LIVEWIRE EST TRANSMIS AU PARENT.
     *
     * Livewire construit chaque composant avec son identifiant : new Table($id).
     * Ce constructeur appelait le constructeur parent SANS le transmettre : le
     * parent en tirait un nouveau au hasard à chaque requête, et le composant
     * changeait d'identité d'un clic à l'autre.
     */
    public function __construct($id = null)
    {
        parent::__construct($id);
        $this->selectedStatus = 'tout';
    }

    public function getStatus($value)
    {
        $this->selectedStatus = $value;
        //dd($this->selectedStatus);
    }

    public function mount()
    {

        $this->visible = Rechargement::where('visible', '=', 1)->get();
        return ($this->visible->reduce(function ($total, $item) {
            if ($item->visible == 1) {
                $item->visible = 0;
                $item->updated_at = Carbon::now()->format('Ymd H:i:00');
                $item->save();
            }
        }, 0));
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


    public function exportSelected()
    {
        $queryRechargement = [
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
            'selectedStatus' => $this->selectedStatus
        ];

        $this->emit('openModal', 'rechargement.rechargement-export-excel', ['queryRechargement' => $queryRechargement]);
    }

    public function getDataForExcel()
    {

        $data = [];
        if ($this->query()->get()->count() > 0) {
            foreach ($this->query()->get() as $row) {
                if ($row->status == "PENDING") {
                    $status = 'EN ATTENTE';
                } else {
                    $status = 'EFFECTUE';
                }
                $data[] = [
                    'Intitule' => $row->title,
                    'Initiateur' => $row->user->lastname . ' ' . $row->user->firstname,
                    'Montant (FCFA)' => $row->amount,
                    'Statut' => $status,
                    'Date de la Demande' => date('d-m-Y H:i:s', strtotime($row->created_at)),
                ];
            }
        } else {
            $data[] = [
                'Intitule' => '',
                'Initiateur' => '',
                'Montant (FCFA)' => '',
                'Statut' => '',
                'Date de la Demande' => '',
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
            Column::make('REFERENCE', 'title')
                ->format(function ($value, $column, $row) {
                    //return view('backend.rechargement.title', compact('row'));
                    return $row->reference;
                })->addClass('w-64'),

            Column::make('Libelle', 'title')
                ->format(function ($value, $column, $row) {
                    return view('backend.rechargement.title', compact('row'));
                })->addClass('w-64'),

            Column::make('Montant (CFA)', 'amount')
                ->format(function ($value, $column, $row) {
                    return format_amount($value);
                })
                ->sortable(),
            Column::make('Initiateur', 'autor')
                ->format(function ($value, $column, $row) {
                    //dump($row);
                    //return $row->user->lastname.' '.$row->user->firstname;
                    return $row->autor;
                }),

            Column::make('Statut', 'status')
                ->format(function ($value, $column, $row) {
                    /*
                     if(isset($row->status) && ($row->status=="PENDING")){

                         $status = 'EN ATTENTE';

                     }else{

                         $status = 'TRAITE';

                     }
                         */

                    switch ($row->status) {
                        case 'PENDING':
                            $status = 'EN ATTENTE';

                            break;

                        case 'TOP UP DONE':
                            $status = 'VALIDEE';
                            break;

                        case 'TOP UP FAILED':
                            $status = 'ECHOUEE';
                            break;

                        default:
                            $status = 'EN ATTENTE';
                            break;
                    }

                    return $status;
                })
                ->sortable(),

            Column::make('Date de la demande', 'created_at')
                ->format(function ($value, $column, $row) {
                    return format_date_two_lines($value);
                })
                ->asHtml()
                ->sortable(),

            Column::make('Date de Traitement', 'updated_at')
                ->format(function ($value, $column, $row) {
                    // Une demande encore EN ATTENTE n'a pas de date de traitement :
                    // updated_at vaudrait alors la date de creation, ce qui laisserait
                    // croire qu'elle a deja ete traitee. On laisse donc la case vide.
                    if ($row->status == 'PENDING') {
                        return '';
                    }

                    return format_date_two_lines($value);
                })
                ->asHtml()
                ->sortable(),

            Column::make('Pièce jointe')
                ->format(function ($value, $column, $row) {

                    return view('backend.rechargement.piece_jointe', compact('row'));
                }),
            Column::make('Actions')
                ->format(function ($value, $column, $row) {
                    $nameOne = "";
                    $nameTwo = "";
                    $linkOne = "";
                    $linkTwo = "";
                    $typeRechargement = "BANQUE";

                    $nameOne = "Reclamation";
                    $linkOne = "rechargement.rechargement-reclamation";
                    return view('backend.rechargement.actions', compact('nameOne', 'nameTwo', 'linkOne', 'row', 'typeRechargement'));
                })
        ];
    }

    public function query(): Builder
    {
        $agribusiness_id = Auth::user()->agribusiness_id;

        $query = Rechargement::query()
            ->orderBy('created_at', 'DESC')
            ->where(function ($query) {
                $query
                    ->where('type', 'BANQUE')
                    ->orWhereNull('type');
            })
            ->with('user')
            ->when($this->getFilter('search'), function ($query, $search) use ($agribusiness_id) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', '%' . $search . '%')
                        ->orWhere('reference', 'like', $search)
                        ->orWhere('amount', 'like', $search)
                        ->orWhere('autor', 'like', '%' . $search . '%')
                        ->orWhereDate('created_at', '=', date('Y-m-d', strtotime($search)));
                })->whereHas('user', function ($query) use ($agribusiness_id) {
                    $query->where('agribusiness_id', '=', $agribusiness_id);
                });
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            })
            ->whereHas('user', function ($query) use ($agribusiness_id) {
                $query->where('agribusiness_id', '=', $agribusiness_id);
            });

        if ($this->selectedStatus !== 'tout') {
            if ($this->selectedStatus == 'en attente') {
                $query->where('status', 'PENDING');
            } else {
                $query->where('status', '<>', 'PENDING');
            }
        }

        return $query;
    }
}
