<?php

namespace App\Http\Livewire\Chargement;

use App\Services\Chargement\ChargementListService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

/**
 * ============================================================================
 *  L'ÉCRAN « LISTE DES CHARGEMENTS »
 * ============================================================================
 *
 * Ce composant ne fait plus que ce qu'un composant d'affichage doit faire :
 * décrire les COLONNES, les FILTRES visibles, et transmettre l'état de l'écran.
 * La question « quels chargements cet utilisateur a-t-il le droit de voir ? »
 * vit désormais dans App\Services\Chargement\ChargementListService, seule et
 * testée à part.
 *
 * ⚠️ Le service est construit à CHAQUE appel de query(). Ce n'est pas un
 * gaspillage : le socle appelle query() plusieurs fois par rendu, et une
 * instance conservée entre deux appels garderait des filtres périmés. Un service
 * qui ne dépend que de ses arguments n'a pas ce problème.
 */
class ChargementTable extends DataTableComponent
{
    protected $listeners = [
        'refreshList' => 'query',
        'getStatus',
        'getYear',
        'triggerExport' => 'exportSelected',
    ];

    /** Valeur du menu « Statut », émise par DropdownStatusComponent. */
    public $selectedStatus;

    /** Valeur du menu « Campagne », émise par DropdownYearComponent. */
    public $selectedYear = ChargementListService::AUCUN_FILTRE;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    /**
     * ⚠️ CE N'EST PAS UN NOM DE TABLE, MALGRÉ SON NOM.
     *
     * Dans le socle rappasoft, cette propriété ne sert qu'à PRÉFIXER les
     * préférences d'écran mises en session : lignes par page, colonnes
     * affichées, ordre de tri. Elle ne désigne rien en base.
     *
     * Elle valait « lots » — la table des SCELLÉS — parce que ce composant avait
     * été recopié depuis l'écran des lots. Deux conséquences : trois écrans de
     * la famille chargement partageaient les mêmes préférences en session, et
     * surtout destroySelected() lisait cette valeur comme une vraie table et
     * supprimait chez les scellés. La méthode a été retirée, la valeur corrigée.
     * Garde : ChargementTableMassDeleteTest.
     */
    protected string $tableName = 'chargements';

    public function __construct()
    {
        parent::__construct();

        $this->selectedStatus = ChargementListService::AUCUN_FILTRE;
    }

    public function getStatus($value)
    {
        $this->selectedStatus = $value;
    }

    public function getYear($value)
    {
        $this->selectedYear = $value;
    }

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')->date([]),
            'end_date' => Filter::make('Date de fin')->date([]),
        ];
    }

    /**
     * Ouvre le popup d'extraction en lui remettant l'état de l'écran.
     *
     * ⚠️ Le périmètre voyage sous forme d'IDENTIFIANT D'UTILISATEUR, pas de
     * session : le job tourne dans un worker, où la session n'existe pas. C'est
     * le job (ExportChargementDataJob) qui recalcule le périmètre — il en a
     * aujourd'hui sa PROPRE copie, qui diverge de celle de l'écran. Les réunir
     * derrière ChargementListService est le sujet d'une tranche à part : le job
     * n'a pas exactement les mêmes règles, et les aligner CHANGE ce que
     * contiennent les fichiers déjà diffusés.
     */
    public function exportSelected()
    {
        $queryChargement = [
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
            'selectedStatus' => $this->selectedStatus,
        ];

        $this->emit('openModal', 'chargement.chargement-excel', ['queryChargement' => $queryChargement]);
    }

    /*
     * destroySelected() A ÉTÉ RETIRÉE. Ne pas la remettre sans lire la note de
     * $tableName et ChargementTableMassDeleteTest : elle supprimait dans la
     * table des scellés, et n'avait aucun contrôle de permission.
     *
     * La suppression d'UN chargement passe par le chemin prévu — le bouton
     * « Supprimer » de la colonne Actions, gardé par CHARGEMENT SUPPRESSION,
     * qui appelle la route backend.chargements.destroy.
     */

    public function columns(): array
    {
        return [
            Column::make('Référence', 'reference'),

            Column::make('Magasin', 'storage_id')
                ->format(function ($value, $column, $row) {
                    return $row->storages->first()->name ?? null;
                })->addAttributes(['style' => 'width: 30px;']),

            Column::make('Quantité demandée (Kg)', 'quantity')
                ->format(function ($value, $column, $row) {
                    $data = $value;

                    return view('backend.actions.html', compact('data'));
                })->addAttributes(['style' => 'width: 20px;']),

            Column::make('Quantité chargée (Kg)')
                ->format(function ($value, $column, $row) {
                    $data = $this->quantiteChargee($row);

                    return view('backend.actions.html', compact('data'));
                }),

            Column::make('Produit')
                ->format(function ($value, $column, $row) {
                    return $row->speculation->speculation_name;
                }),

            Column::make('Statut', '')
                ->format(function ($value, $column, $row) {
                    return $row->status;
                }),

            Column::make('Campagne')
                ->format(function ($value, $column, $row) {
                    return $row->year->name ?? '-';
                }),

            Column::make('Date', '')
                ->format(function ($value, $column, $row) {
                    return date('d-m-Y', strtotime($row->date));
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    return $this->actions($row);
                })->addAttributes(['style' => 'width: 30px;']),
        ];
    }

    /**
     * Ce qui a réellement été chargé : la somme des poids des lignes.
     *
     * ⚠️ On somme la relation DÉJÀ PRÉCHARGÉE (voir ChargementListService::
     * RELATIONS). Trois colonnes lisaient cette valeur, chacune la recalculait,
     * et la relation n'était pas préchargée : c'était une requête par ligne
     * affichée. Ne pas remplacer par un « ->sum('weight') » sur la relation,
     * qui repartirait en base à chaque appel.
     */
    private function quantiteChargee($row): float
    {
        return (float) $row->chargementItems->reduce(function ($total, $item) {
            return $total + $item->weight;
        }, 0);
    }

    /**
     * Les boutons de la colonne « Actions ».
     *
     * ⚠️ LES LIBELLÉS SONT LA COMMANDE. La vue backend.chargement.actions
     * n'affiche un bouton que si son libellé est non vide : une chaîne vide vaut
     * « bouton masqué ». D'où ces variables initialisées à '' plutôt qu'à null.
     *
     * ⚠️ « Terminé » ET « Terminée ». Le test du bouton « Supprimer » compare à
     * « Terminée » (avec un E final), alors que la valeur écrite en base est
     * « Terminé ». La condition est donc TOUJOURS vraie. Reproduit tel quel :
     * la corriger masquerait un bouton aujourd'hui visible, ce qui est un
     * changement de comportement, pas une refactorisation.
     */
    private function actions($row)
    {
        $nameOne = '';
        $nameTwo = '';
        $nameFour = '';
        $linkTwo = '';
        $linkFour = '';

        $quantiteChargee = $this->quantiteChargee($row);

        if (Gate::check('CHARGEMENT DETAIL LISTE') && $quantiteChargee != 0) {
            if ($row->status == 'Terminé' || $row->status == 'En pause') {
                $nameTwo = 'Détails';
                $linkTwo = route('backend.chargement_items.index', ['id' => $row->id]);
            }
        }

        // Voir la note du bloc de documentation : « Terminée » ne correspond à
        // aucune valeur stockée, donc cette condition ne filtre rien.
        if ($row->status != 'Terminée') {
            if (Gate::check('CHARGEMENT SUPPRESSION') && $row->status == 'En attente') {
                $nameFour = 'Supprimer';
            }
        }

        if (Gate::check('CHARGEMENT EDITION')
            && ($row->status == 'En attente' || $row->status == 'En pause' || $row->status == 'Démarrer')) {
            $nameOne = 'Modifier';
        }

        $nameFive = 'reclamation';
        $linkFive = 'chargement.reclamation-chargement';
        $currentUser = Auth::user();

        return view('backend.chargement.actions', compact(
            'nameOne',
            'nameTwo',
            'nameFour',
            'linkTwo',
            'linkFour',
            'nameFive',
            'linkFive',
            'row',
            'currentUser'
        ));
    }

    /**
     * La requête de l'écran — déléguée au service.
     *
     * ⚠️ Les deux menus sont convertis en CHAÎNE. Une propriété Livewire peut
     * revenir nulle d'une hydratation ; le code d'origine comparait alors null à
     * « tout », concluait « une valeur est choisie » et retombait sur son
     * « sinon ». La conversion reproduit ce comportement à l'identique plutôt
     * que de le corriger en passant.
     */
    public function query(): Builder
    {
        return (new ChargementListService(
            auth()->user(),
            $this->getFilter('search'),
            $this->getFilter('start_date'),
            $this->getFilter('end_date'),
            (string) $this->selectedStatus,
            (string) $this->selectedYear
        ))->query();
    }
}
