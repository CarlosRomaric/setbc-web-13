<?php

namespace App\Http\Livewire\Delegation;

use App\Http\Livewire\Tables\FiltresDeDate;
use App\Services\Delegation\DelegationListService;
use App\Support\CampagnePeriode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

/**
 * ============================================================================
 *  LA LISTE DES DÉLÉGATIONS RÉGIONALES — L'ÉCRAN
 * ============================================================================
 *
 * ⚠️ **CE FICHIER NE CONTIENT PLUS DE RÈGLE MÉTIER.** Le « qui voit quoi » et le
 * calcul des quatre indicateurs vivent dans
 * App\Services\Delegation\DelegationListService.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CET ÉCRAN MONTRE DÉSORMAIS
 * ----------------------------------------------------------------------------
 *
 * Des INFORMATIONS MÉTIER : quantité achetée, quantité chargée, coopératives
 * actives, producteurs actifs — sur la campagne et la période choisies.
 *
 * Il montrait le nom, le prénom et le téléphone du responsable de délégation.
 * Ces trois colonnes ne servent pas au Conseil, qui regarde cet écran pour
 * piloter une campagne, pas pour appeler quelqu'un. Elles restent visibles pour
 * les profils qui administrent les délégations (droit « COOPERATIVE EDITION »),
 * lesquels en ont l'usage.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ PAS DE PAGINATION — C'EST DÉLIBÉRÉ
 * ----------------------------------------------------------------------------
 *
 * Il y a TREIZE délégations. Les découper en pages obligerait à cliquer pour
 * voir la dernière, sur une liste qui tient sur un écran. C'est aussi ce qui
 * rend acceptable le calcul de quatre agrégats sans cache : treize lignes.
 */
class DelegationTable extends DataTableComponent
{
    use LivewireAlert;

    /**
     * ⚠️ Sans ce correctif, une date valide fait planter la page à partir de
     * PHP 8.2 — voir le détail dans le trait.
     */
    use FiltresDeDate;

    /**
     * ⚠️ **LA PAGINATION EST COUPÉE.** Treize délégations : il n'y a rien à
     * paginer, et la découpe cacherait la moitié de la liste derrière un clic.
     *
     * Conséquence à connaître avant de la rallumer : le socle exécute alors
     * « rowsQuery()->get() » sans limite (DataTableComponent::getRowsProperty).
     * C'est sans danger ICI et nulle part ailleurs — ne pas recopier ce réglage
     * sur un écran adossé à une grande table.
     */
    public bool $paginationEnabled = false;

    protected string $tableName = 'delegations';

    protected $listeners = [
        'refreshList' => 'query',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'delegation_name' => 'Délégation',
    ];

    public array $bulkActions = [];

    private ?DelegationListService $service = null;

    private ?CampagnePeriode $periode = null;

    private bool $periodeResolue = false;

    // ------------------------------------------------------------------------
    // LA REQUÊTE — DÉLÉGUÉE AU SERVICE
    // ------------------------------------------------------------------------

    public function query(): Builder
    {
        return $this->service()->query([
            'search' => $this->getFilter('search'),
        ]);
    }

    private function service(): DelegationListService
    {
        if ($this->service === null) {
            $this->service = new DelegationListService(auth()->user(), $this->periode());
        }

        return $this->service;
    }

    /**
     * ============================================================================
     *  ⚠️ ON LIT « $this->filters » DIRECTEMENT, ET SURTOUT PAS getFilter()
     * ============================================================================
     *
     * getFilter() du socle appelle filters(), qui a besoin de la campagne — donc
     * de cette méthode. On obtient une RÉCURSION dont l'appel intérieur renvoie
     * `null` au beau milieu de la résolution du premier : rien ne plante, mais
     * l'écran ignore en silence les dates que l'utilisateur vient de saisir.
     *
     * Lire le tableau directement coupe le cycle à la racine.
     */
    private function periode(): ?CampagnePeriode
    {
        if ($this->periodeResolue) {
            return $this->periode;
        }

        $this->periodeResolue = true;

        $this->periode = CampagnePeriode::pour(
            $this->filters['year_id'] ?? null ?: session()->get('year_id'),
            $this->filters['activity_start'] ?? null,
            $this->filters['activity_end'] ?? null
        );

        return $this->periode = $this->periode->campagneId() ? $this->periode : null;
    }

    // ------------------------------------------------------------------------
    // LES FILTRES
    // ------------------------------------------------------------------------

    public function filters(): array
    {
        $periode = $this->periode();
        $bornes = array_filter([
            'min' => $periode ? $periode->debutCampagne() : null,
            'max' => $periode ? $periode->finCampagne() : null,
        ]);

        return [
            'year_id' => Filter::make('Campagne')->select($this->optionsCampagnes()),
            // ⚠️ Les dates portent sur l'ACTIVITÉ, pas sur la date de création de
            // la délégation — d'où des libellés qui le disent.
            'activity_start' => Filter::make('Activité — du')->date($bornes),
            'activity_end' => Filter::make('Activité — au')->date($bornes),
        ];
    }

    /**
     * ⚠️ L'option VIDE porte le nom de la campagne réellement appliquée par
     * défaut : le socle rend les options telles quelles, sans placeholder, et
     * sans ce libellé l'utilisateur ne saurait pas sur quelle campagne il lit ses
     * chiffres.
     *
     * @return array<string, string>
     */
    private function optionsCampagnes(): array
    {
        $campagne = CampagnePeriode::pour(session()->get('year_id'))->campagne();

        return ['' => $campagne ? $campagne->name . ' (par défaut)' : 'Campagne en cours']
            + CampagnePeriode::options();
    }

    // ------------------------------------------------------------------------
    // LES COLONNES
    // ------------------------------------------------------------------------

    public function columns(): array
    {
        $colonnes = [
            Column::make('Délégation régionale', 'delegation_name')
                ->format(fn ($value) => $this->cellule('<b>' . e($value) . '</b>'))
                ->sortable(),
        ];

        /**
         * ⚠️ LES COORDONNÉES DU RESPONSABLE NE SONT PLUS MONTRÉES AU CONSEIL.
         *
         * Nom, prénom et téléphone occupaient trois colonnes sur quatre d'un
         * écran censé piloter une campagne. Elles restent pour les profils qui
         * ADMINISTRENT les délégations — eux les utilisent.
         *
         * ⚠️ Ce n'est PAS une mesure de confidentialité : ces coordonnées
         * restent accessibles ailleurs. C'est un choix d'affichage. Une donnée
         * qu'il faudrait vraiment cacher au Conseil devrait l'être côté requête,
         * pas côté colonne.
         */
        if (Gate::check('COOPERATIVE EDITION')) {
            $colonnes[] = Column::make('Responsable', 'manager_lastname')
                ->format(fn ($value, $column, $row) => $this->cellule(
                    '<b>' . e(trim($row->manager_lastname . ' ' . $row->manager_firstname)) . '</b>'
                ));

            $colonnes[] = Column::make('Contact', 'manager_phone')
                ->format(fn ($value) => $this->cellule('<b>' . e(format_phone($value)) . '</b>'));
        }

        return array_merge($colonnes, [
            /**
             * ⚠️ CES QUATRE CELLULES NE DOIVENT DÉCLENCHER AUCUNE REQUÊTE. Les
             * valeurs arrivent par les tables dérivées jointes à la requête (voir
             * DelegationListService).
             *
             * Unité : le KILOGRAMME, comme sur l'écran des coopératives, et comme
             * la colonne en base. Aucune conversion, donc aucune occasion de se
             * tromper de facteur 1000 — ce qui est déjà arrivé dans ce tableau de
             * bord.
             */
            Column::make('Qté achetée (Kg)', 'purchased_weight')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>'))
                ->sortable(),

            Column::make('Qté chargée (Kg)', 'loaded_weight')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>'))
                ->sortable(),

            Column::make('Coopératives actives', 'active_cooperatives')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>'))
                ->sortable(),

            Column::make('Producteurs actifs', 'active_farmers')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>'))
                ->sortable(),

            Column::make('Action(s)', 'id')
                ->format(fn ($value, $column, $row) => view('backend.delegation.actions', [
                    'row' => $row,
                    /**
                     * ============================================================================
                     *  « CONSULTER LES COOPÉRATIVES » MÈNE AU MENU COOPÉRATIVES
                     * ============================================================================
                     *
                     * ⚠️ **ET NON PLUS À UNE VUE COOPÉRATIVES PROPRE AU MODULE DR.**
                     *
                     * L'ancien lien posait la délégation EN SESSION
                     * (AgribusinessController::index), ce qui avait deux effets
                     * fâcheux : l'utilisateur restait ensuite collé à cette
                     * délégation sur tous ses écrans jusqu'à ce qu'il change, sans
                     * comprendre pourquoi ; et le Conseil, qui n'a pas de délégation
                     * rattachée, tombait sur un « property id on null ».
                     *
                     * Le lien passe désormais la délégation comme un FILTRE de
                     * l'écran des coopératives. L'utilisateur y retrouve donc toutes
                     * les fonctionnalités standard — campagne, période, agrément,
                     * tri, extraction, pagination — et peut retirer le filtre d'un
                     * clic. Une seule logique de liste des coopératives dans le
                     * système, c'était l'objectif.
                     */
                    'nameTwo' => 'Consulter les coopératives',
                    // ⚠️ (string) : « $value » peut arriver en objet Uuid selon le
                    // pilote, et le générateur d'URL écarte en silence les
                    // paramètres supplémentaires non scalaires — le lien perdrait
                    // sa délégation sans la moindre erreur.
                    'linkTwo' => route('backend.agribusinesses.index', ['delegation' => (string) $value]),
                    'nameOne' => '',
                    'linkOne' => '',
                    /**
                     * ⚠️ SIMBOX N'EST PLUS PROPOSÉ AU CONSEIL. Ce sont des
                     * informations techniques sur les cartes SIM des terminaux :
                     * elles n'ont aucun usage métier pour lui.
                     *
                     * ⚠️ **CE MASQUAGE NE SUFFIT PAS À LUI SEUL** — il ne fait que
                     * retirer un lien. La porte réelle est le `authorize()` du
                     * SimboxController, qui n'en avait AUCUN : l'écran était
                     * accessible à tout utilisateur connecté qui en devinait
                     * l'adresse. Ne jamais retirer l'un en croyant que l'autre
                     * existe.
                     */
                    'nameThree' => Gate::check('SIMBOX LISTE') ? 'informations simbox' : '',
                    'linkThree' => Gate::check('SIMBOX LISTE')
                        ? route('backend.simbox.index', ['delegation' => $value])
                        : '',
                ]))
                ->addClass('text-center'),
        ]);
    }

    /**
     * L'habillage commun des cellules simples.
     *
     * ⚠️ La vue « backend.actions.html » affiche son contenu avec « {!! !!} »,
     * c'est-à-dire SANS échappement : tout ce qu'on lui passe est interprété
     * comme du HTML. Les valeurs venant de la base sont donc passées par « e() »
     * aux points d'appel — sans quoi un nom contenant une balise s'exécuterait
     * dans le navigateur des autres utilisateurs.
     */
    private function cellule(string $html)
    {
        $data = '<div class="flex flex-row text-cent"><div class="flex flex-col px">'
            . '<div class="text-md font-bolder">' . $html . '</div>'
            . '</div></div>';

        return view('backend.actions.html', compact('data'));
    }

    // ------------------------------------------------------------------------
    // L'EXPORT
    // ------------------------------------------------------------------------

    /**
     * Ouvre la fenêtre d'export en transmettant le contexte de l'écran.
     *
     * ⚠️ Ces valeurs ne peuvent être lues qu'ICI : le job s'exécute plus tard,
     * dans un autre processus, où « session() » et « auth() » ne répondent plus.
     */
    public function exportSelected()
    {
        $periode = $this->periode();

        $this->emit('openModal', 'delegation.delegation-excel', [
            'queryDelegation' => [
                'userId' => auth()->id(),
                'search' => $this->getFilter('search'),
                'campagne_activite' => $periode ? $periode->campagneId() : null,
                'debut_activite' => $periode ? $periode->debut() : null,
                'fin_activite' => $periode ? $periode->fin() : null,
            ],
        ]);
    }

    /**
     * Les lignes de l'export.
     *
     * ⚠️ Elles partent de LA MÊME requête que l'écran : c'est ce qui rend
     * impossible qu'un fichier contienne autre chose que ce que l'utilisateur
     * voyait. Treize lignes — on peut ici se permettre un « get() », ce qui
     * serait inacceptable sur les coopératives ou les producteurs.
     */
    public function getDataForExcel(): array
    {
        $data = [];

        foreach ($this->query()->get() as $row) {
            $data[] = [
                'Délégation régionale' => $row->delegation_name,
                'Qté achetée (Kg)' => format_amount($row->purchased_weight),
                'Qté chargée (Kg)' => format_amount($row->loaded_weight),
                'Coopératives actives' => format_amount($row->active_cooperatives),
                'Producteurs actifs' => format_amount($row->active_farmers),
            ];
        }

        return $data;
    }

    /**
     * ⚠️ LE TRI DEMANDÉ PASSE DEVANT, LA CODIFICATION DÉPARTAGE.
     *
     * Sans cette méthode, cliquer un en-tête ne fait RIEN : le socle ajoute le
     * tri demandé APRÈS celui de la requête de base, où il ne départage que des
     * ex æquo qui n'existent pas. Ici, en prime, le tri par défaut est la
     * codification officielle — et c'est elle qu'il faut pouvoir repousser en
     * second rang quand l'utilisateur demande autre chose.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applySorting($query)
    {
        if (! count($this->sorts)) {
            return $query;
        }

        $query->reorder();

        foreach ($this->sorts as $field => $direction) {
            // La direction vient de l'URL : elle peut être n'importe quoi.
            if (! in_array($direction, ['asc', 'desc'], true)) {
                $direction = 'desc';
            }

            // Champ inconnu : on l'ignore, comme le fait le socle. Surtout ne pas
            // le passer à orderBy() — ce serait un nom de colonne arbitraire
            // envoyé à la base.
            if (is_null($this->getColumn($field))) {
                continue;
            }

            $query->orderBy($field, $direction);
        }

        return $query->orderBy('delegations.identifier');
    }
}
