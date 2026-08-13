<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\Delegation;
use App\Services\Agribusiness\AgribusinessListService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

/**
 * ============================================================================
 *  LA LISTE DES COOPÉRATIVES — L'ÉCRAN
 * ============================================================================
 *
 * ⚠️ **CE FICHIER NE CONTIENT PLUS DE RÈGLE MÉTIER.** Il s'occupe de l'écran :
 * les colonnes, le HTML des cellules, les filtres proposés, le tri des en-têtes.
 *
 * Le « qui voit quoi » et le « d'où viennent les chiffres » vivent désormais dans
 * App\Services\Agribusiness\AgribusinessListService. Si vous cherchez le
 * cloisonnement par délégation, le calcul de la quantité achetée ou la recherche,
 * c'est là-bas — et c'est là-bas qu'il faut les modifier, pas ici.
 *
 * ----------------------------------------------------------------------------
 *  LE PARTAGE DES RÔLES, ET POURQUOI IL EST DANS CE SENS
 * ----------------------------------------------------------------------------
 *
 * Le composant lit la SESSION et l'UTILISATEUR CONNECTÉ, puis remet ces valeurs
 * au service. Le service, lui, n'y touche jamais.
 *
 * Ce n'est pas une préférence d'écriture. Un job de queue ou une commande n'a NI
 * session NI utilisateur connecté : une classe métier qui appelle « session() »
 * y reçoit silencieusement null et calcule faux. En exigeant qu'on lui REMETTE
 * ses valeurs, le service ne peut pas se tromper de contexte — et il se teste
 * sans monter d'écran (voir AgribusinessListServiceTest).
 *
 * C'est la convention déjà suivie par StatsService dans ce dépôt.
 *
 * ----------------------------------------------------------------------------
 *  LA SEULE RÈGLE À NE PAS PERDRE DE VUE EN TOUCHANT AUX COLONNES
 * ----------------------------------------------------------------------------
 *
 * ⚡ **AUCUNE CELLULE NE DOIT INTERROGER LA BASE.** Les valeurs affichées
 * arrivent déjà calculées par la requête de la liste. Rappeler une méthode de
 * modèle dans un « format() » — même « juste pour une petite valeur » —
 * réintroduit une requête PAR LIGNE AFFICHÉE, et rien à l'écran ne le signale.
 * AgribusinessTableTest garde cette porte en comptant les requêtes.
 */
class AgribusinessTable extends DataTableComponent
{
    use LivewireAlert;

    /**
     * ⚠️ CES DEUX PROPRIÉTÉS NE SERVENT PAS À LA MÊME CHOSE, MALGRÉ LEUR VALEUR
     * IDENTIQUE. Les confondre est l'erreur que ce fichier contenait.
     *
     * - « $pageName » est le nom du PARAMÈTRE D'URL de pagination (« ?agribusinesses=2 »).
     *   On le conserve tel quel : le changer casserait les liens déjà partagés.
     *
     * - « $tableName » est la clé sous laquelle le socle mémorise les préférences
     *   de l'utilisateur, notamment le nombre de lignes par page
     *   (« <tableName>-perPage » en session). Il valait « table », la valeur par
     *   défaut du socle — donc **partagée avec tous les autres tableaux** qui ne
     *   l'ont pas redéfinie : changer la taille de page ici la changeait ailleurs.
     *
     * Effet du correctif : la préférence « lignes par page » repart une fois à sa
     * valeur par défaut, puis devient propre à cet écran.
     */
    protected string $pageName = 'agribusinesses';

    protected string $tableName = 'agribusinesses';

    protected $listeners = [
        'refreshList' => 'query',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'name' => 'Nom',
        'sigle' => 'Sigle',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    /**
     * Le service, construit une seule fois par affichage.
     *
     * ⚠️ IL EST MÉMORISÉ, ET CE N'EST PAS UN DÉTAIL. query() est appelée
     * PLUSIEURS FOIS par rendu (les lignes, puis le comptage de la pagination…).
     * Reconstruire le service à chaque fois relancerait à chaque fois la
     * résolution de la campagne de référence — exactement le genre de requête
     * répétée que cet écran vient d'éliminer.
     *
     * Privée : Livewire ne sérialise que les propriétés publiques, celle-ci ne
     * pollue donc pas l'état du composant et repart proprement à chaque requête.
     */
    private ?AgribusinessListService $service = null;

    // ------------------------------------------------------------------------
    // LA REQUÊTE — DÉLÉGUÉE AU SERVICE
    // ------------------------------------------------------------------------

    public function query(): Builder
    {
        return $this->service()->query([
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'delegation_filter' => $this->getFilter('delegation_filter'),
        ]);
    }

    /**
     * Le service, muni du contexte de l'écran : qui regarde, et depuis quelle
     * délégation / spéculation / campagne.
     *
     * C'est LE point où la session est lue — nulle part ailleurs.
     */
    private function service(): AgribusinessListService
    {
        if ($this->service === null) {
            $this->service = new AgribusinessListService(
                auth()->user(),
                session()->get('delegation_id'),
                session()->get('speculation_id'),
                session()->get('year_id')
            );
        }

        return $this->service;
    }

    // ------------------------------------------------------------------------
    // L'EXPORT
    // ------------------------------------------------------------------------

    /**
     * Ouvre la fenêtre d'export en transmettant le contexte nécessaire au job.
     *
     * ⚠️ LA SPÉCULATION ET LA CAMPAGNE DOIVENT VOYAGER AVEC LE JOB. Un job de
     * queue s'exécute plus tard, dans un autre processus : il n'a NI session NI
     * utilisateur connecté, et un « session('speculation_id') » y renvoie
     * silencieusement null.
     *
     * 🐞 C'est ce qui clochait : le calcul de la quantité achetée lisait la
     * session, ne trouvait rien, et retombait toujours sur le Cacao. Un
     * utilisateur ayant choisi Café — ou « toutes spéculations » — recevait un
     * fichier qui ne correspondait pas à son écran, sans aucun avertissement.
     *
     * Ces valeurs ne peuvent être lues qu'ICI, où la session existe encore.
     * C'est le même procédé que AgribusinessActiveExcel, juste à côté.
     */
    public function exportSelected()
    {
        $queryAgribusiness = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
            'speculation_id' => session()->get('speculation_id'),
            'year_id' => session()->get('year_id'),
        ];

        $this->emit('openModal', 'agribusiness.agribusiness-excel', ['queryAgribusiness' => $queryAgribusiness]);
    }

    // ------------------------------------------------------------------------
    // LES FILTRES PROPOSÉS À L'ÉCRAN
    // ------------------------------------------------------------------------

    public function filters(): array
    {
        $filters = [
            'start_date' => Filter::make('Date de début')->date([]),
            'end_date' => Filter::make('Date de fin')->date([]),
        ];

        // Le filtre « Délégation » n'a de sens que pour les profils qui voient
        // plusieurs délégations : les autres sont déjà bornés à la leur.
        $user = auth()->user();

        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            $filters['delegation_filter'] = Filter::make('Délégation')
                ->select(
                    Delegation::orderBy('delegation_name')->pluck('delegation_name', 'id')->toArray(),
                    'Toutes les délégations'
                );
        }

        return $filters;
    }

    // ------------------------------------------------------------------------
    // LES COLONNES
    // ------------------------------------------------------------------------

    public function columns(): array
    {
        return [
            Column::make('Identifiant', 'reference')
                ->format(fn ($value) => $this->cellule('<b>' . e($value) . '</b>'))
                ->sortable(),

            Column::make('Sigle', 'sigle')
                ->format(fn ($value) => $this->cellule('<b>' . e($value) . '</b>'))
                ->sortable(),

            /**
             * ============================================================================
             *  DÉLÉGATION RÉGIONALE — DEUX DÉFAUTS CORRIGÉS ICI
             * ============================================================================
             *
             * 🐞 1. LE TRI PLANTAIT. La colonne était déclarée « Column::make('Délégation
             *    régionale') », SANS second argument. Le socle déduit alors le champ du
             *    libellé par Str::snake(), ce qui donne « délégation_régionale » —
             *    vérifié en l'exécutant. Avec ->sortable(), cliquer l'en-tête produisait
             *    donc « order by `délégation_régionale` », c'est-à-dire une erreur SQL
             *    sur une colonne inexistante.
             *
             * 🐞 2. LA PAGE ENTIÈRE PLANTAIT SUR UNE COOPÉRATIVE SANS DÉLÉGATION. La
             *    cellule lisait « $row->delegation->delegation_name » sans garde, or
             *    « agribusinesses.delegation_id » est nullable en base : une seule ligne
             *    sans délégation suffisait à faire échouer le rendu de tout le tableau
             *    (« Attempt to read property on null »).
             *
             * Les deux disparaissent parce que le nom arrive PAR LA REQUÊTE, sous forme
             * de colonne « delegation_name » (voir le service) : le tri porte sur une
             * vraie expression, et une absence de délégation donne une cellule vide au
             * lieu d'un accès sur null.
             */
            Column::make('Délégation régionale', 'delegation_name')
                ->format(fn ($value) => $this->cellule('<b>' . e($value) . '</b>'))
                ->sortable(),

            Column::make('Nom de coopérative', 'name')
                ->format(fn ($value, $column, $row) => view('backend.agribusiness.name', compact('row'))),

            Column::make('Contact', 'phone')
                ->format(fn ($value, $column, $row) => view('backend.user.phone-splitter', compact('row'))),

            /**
             * ⚠️ CETTE CELLULE NE DOIT DÉCLENCHER AUCUNE REQUÊTE.
             *
             * Elle appelait « Agribusiness::agribusinessBuyQuery($id) », soit, POUR
             * CHAQUE LIGNE AFFICHÉE : une requête pour retrouver la campagne, puis un
             * SUM sur une jointure de quatre tables dont « purchase_items », l'une des
             * plus grosses de l'application. La valeur arrive désormais avec la
             * requête de la liste.
             */
            Column::make('Qté achetée (Kg)', 'purchased_weight')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>')),

            Column::make('Action(s)', 'id')
                ->format(function ($value, $column, $row) {
                    // Les variables attendues par la vue. Elles restent vides quand le
                    // profil n'a pas le droit correspondant : la vue teste chacune.
                    $nameOne = '';
                    $nameTwo = '';
                    $linkTwo = '';
                    $nameThree = '';
                    $linkThree = '';

                    if (in_array(auth()->user()->type, ['CONSEIL', 'DELEGATION'], true)) {
                        $nameTwo = 'Consulter le tableau de bord';
                        $linkTwo = "/cooperatives/$value/show";
                    }

                    if (Gate::check('COOPERATIVE EDITION')) {
                        $nameOne = 'Modifier';
                    }

                    return view(
                        'backend.agribusiness.actions',
                        compact('nameOne', 'nameTwo', 'linkTwo', 'nameThree', 'linkThree', 'row')
                    );
                }),
        ];
    }

    /**
     * L'habillage commun des cellules simples.
     *
     * ⚠️ La vue « backend.actions.html » affiche son contenu avec « {!! !!} »,
     * c'est-à-dire SANS échappement : tout ce qu'on lui passe est interprété comme
     * du HTML. Les valeurs venant de la base sont donc passées par « e() » aux
     * points d'appel — sans quoi un sigle ou un nom contenant une balise
     * s'exécuterait dans le navigateur des autres utilisateurs.
     */
    private function cellule(string $html)
    {
        $data = '<div class="flex flex-row text-cent"><div class="flex flex-col px">'
            . '<div class="text-md font-bolder">' . $html . '</div>'
            . '</div></div>';

        return view('backend.actions.html', compact('data'));
    }

    // ------------------------------------------------------------------------
    // LE TRI DES EN-TÊTES
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  LE TRI CHOISI PAR L'UTILISATEUR — POURQUOI IL FAUT LE REPOSER SOI-MÊME
     * ============================================================================
     *
     * 🐞 SANS CETTE MÉTHODE, CLIQUER UN EN-TÊTE NE FAIT RIEN. Pas d'erreur, pas de
     * message : les lignes ne bougent simplement pas.
     *
     * La raison tient à l'ordre des opérations. La requête du service termine par
     * « orderByDesc(created_at) », et le socle AJOUTE ensuite le tri demandé
     * (DataTableComponent::rowsQuery appelle applySorting sur le résultat de
     * query()). La base reçoit donc :
     *
     *     ORDER BY agribusinesses.created_at DESC, sigle ASC
     *
     * Le second critère ne départage que les ex æquo du premier. Or « created_at »
     * est presque unique : il n'y a pratiquement jamais d'ex æquo, et le tri
     * demandé n'a donc AUCUN effet visible.
     *
     * On inverse les deux : le tri de l'utilisateur d'abord, « created_at » en
     * dernier pour DÉPARTAGER. Ce départage est remis INCONDITIONNELLEMENT — si un
     * champ de tri ne correspond à aucune colonne (le socle l'ignore alors en
     * silence), on aurait sinon effacé le tri par défaut sans rien mettre à la
     * place, c'est-à-dire une requête sans ORDER BY du tout : le pire des cas pour
     * une liste paginée.
     *
     * ⚠️ Le tri reste ici, et non dans le service : c'est une mécanique du socle
     * rappasoft (« $this->sorts », « getColumn() »), donc une affaire d'écran.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applySorting($query)
    {
        // Aucun tri demandé : celui de la requête de base fait très bien l'affaire.
        if (! count($this->sorts)) {
            return $query;
        }

        // reorder() sans argument retire TOUS les ORDER BY déjà posés.
        $query->reorder();

        $departage = 'desc';

        foreach ($this->sorts as $field => $direction) {
            // La direction vient de l'URL : elle peut être n'importe quoi.
            if (! in_array($direction, ['asc', 'desc'], true)) {
                $direction = 'desc';
            }

            $column = $this->getColumn($field);

            // Champ inconnu : on l'ignore, comme le fait le socle. Surtout ne pas
            // le passer à orderBy() — ce serait un nom de colonne arbitraire
            // envoyé à la base.
            if (is_null($column)) {
                continue;
            }

            if ($column->hasSortCallback()) {
                $query = app()->call($column->getSortCallback(), ['query' => $query, 'direction' => $direction]);
            } else {
                $query->orderBy($field, $direction);
            }

            $departage = $direction;
        }

        return $query->orderBy('agribusinesses.created_at', $departage);
    }
}
