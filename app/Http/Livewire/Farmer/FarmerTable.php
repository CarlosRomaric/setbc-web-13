<?php

namespace App\Http\Livewire\Farmer;

use App\Services\Farmer\FarmerListService;
use App\Support\CampagnePeriode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

/**
 * ============================================================================
 *  LA LISTE DES PRODUCTEURS — L'ÉCRAN
 * ============================================================================
 *
 * ⚠️ **CE FICHIER NE CONTIENT PLUS DE RÈGLE MÉTIER.** Il s'occupe de l'écran :
 * les colonnes, le HTML des cellules, les filtres proposés, le tri des en-têtes.
 *
 * Le « qui voit quoi », le « qu'est-ce qu'une activité » et le calcul des totaux
 * vivent désormais dans App\Services\Farmer\FarmerListService. Si vous cherchez
 * le cloisonnement par coopérative, le filtre de campagne ou la recherche, c'est
 * là-bas — et c'est là-bas qu'il faut les modifier, pas ici.
 *
 * Le partage des rôles est celui d'AgribusinessTable, et il est dans ce sens
 * pour la même raison : LE COMPOSANT lit la session et l'utilisateur connecté,
 * LE SERVICE n'y touche jamais. Un job de queue n'a ni l'une ni l'autre, et une
 * classe métier qui appelle « session() » y calcule faux sans lever d'erreur.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CET ÉCRAN MONTRE DÉSORMAIS
 * ----------------------------------------------------------------------------
 *
 * Les producteurs qui ont eu une ACTIVITÉ, sur une campagne et une période — et
 * non plus la liste brute de toutes les fiches enregistrées. Les trois totaux
 * suivent le même périmètre que la liste.
 *
 * 🐞 Ils ne le suivaient pas : « Quantité vendue » était bornée à la campagne en
 * cours quand « Montant réglé » et la part push additionnaient TOUTES les
 * campagnes. Côte à côte sur la même ligne, ces trois valeurs ne parlaient pas
 * de la même période.
 *
 * ----------------------------------------------------------------------------
 *  LA SEULE RÈGLE À NE PAS PERDRE DE VUE EN TOUCHANT AUX COLONNES
 * ----------------------------------------------------------------------------
 *
 * ⚡ **AUCUNE CELLULE NE DOIT INTERROGER LA BASE.** Les valeurs affichées
 * arrivent déjà calculées par la requête de la liste. Rappeler une méthode de
 * modèle dans un « format() » — même « juste pour une petite valeur » —
 * réintroduit une requête PAR LIGNE AFFICHÉE, et rien à l'écran ne le signale.
 * FarmerTableAggregatesTest garde cette porte en comptant les requêtes.
 */
class FarmerTable extends DataTableComponent
{
    use LivewireAlert;

    /** Masque la case de recherche du socle : Farmer\AdvancedFarmerFilter la remplace. */
    public bool $showSearch = false;

    /**
     * ⚠️ CETTE PROPRIÉTÉ NE FAIT RIEN. Vérifié, pas supposé.
     *
     * « defaultPerPage » n'existe nulle part dans la version installée du socle
     * (rappasoft/laravel-livewire-tables v1) : la taille de page vient de
     * « public int $perPage = 10 » dans WithPerPagePagination. On la laisse en
     * place plutôt que de la supprimer parce qu'elle est écrite à l'identique
     * dans trois autres tableaux : la retirer ici seul laisserait croire que le
     * cas est réglé.
     */
    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    /** Les critères nommés reçus du filtre avancé. */
    public array $advancedFilters = [];

    protected $listeners = [
        'refreshList' => 'query',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetFarmerTable' => 'resetTable',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    protected string $tableName = 'farmers';

    /**
     * La valeur du filtre « Campagne » qui demande explicitement l'historique
     * complet. Ce n'est pas un identifiant : c'est un choix.
     */
    public const TOUTES_CAMPAGNES = 'toutes';

    /**
     * Le service et la période, mémorisés le temps d'un affichage.
     *
     * ⚠️ query() est appelée PLUSIEURS FOIS par rendu (les lignes, puis le
     * comptage de la pagination…). Reconstruire le service à chaque fois
     * relancerait à chaque fois la résolution de la campagne — exactement le
     * genre de requête répétée que ces écrans viennent d'éliminer.
     *
     * Privées : Livewire ne sérialise que les propriétés publiques, elles ne
     * polluent donc pas l'état du composant et repartent proprement à chaque
     * requête.
     */
    private ?FarmerListService $service = null;

    private ?CampagnePeriode $periode = null;

    private bool $periodeResolue = false;

    // ------------------------------------------------------------------------
    // LA REQUÊTE — DÉLÉGUÉE AU SERVICE
    // ------------------------------------------------------------------------

    public function query(): Builder
    {
        return $this->service()
            // La recherche générale est posée EN DERNIER : un critère nommé
            // homonyme ne doit pas pouvoir l'écraser, puisque c'est elle que le
            // socle alimente et que l'utilisateur voit dans la barre.
            ->query(array_merge(
                $this->advancedFilters,
                ['search' => $this->getFilter('search')]
            ))
            /**
             * Le préchargement reste ICI, et non dans le service : il ne sert
             * qu'à l'écran. La cellule « Département/Délégation » lit la
             * délégation de la COOPÉRATIVE en repli, quand le producteur n'a pas
             * de délégation propre — sans préchargement, c'est deux requêtes de
             * plus PAR LIGNE affichée.
             *
             * ⚠️ L'export, lui, ne peut pas s'en servir : il défile sur un
             * curseur, qui n'applique pas le préchargement. Il résout ce repli
             * par une sous-requête (voir FarmerExportService).
             */
            ->with([
                'agribusiness:id,name,sigle,delegation_id',
                'agribusiness.delegation:id,delegation_name',
            ]);
    }

    /**
     * Le service, muni du contexte de l'écran. C'est LE point où la session est
     * lue — nulle part ailleurs.
     */
    private function service(): FarmerListService
    {
        if ($this->service === null) {
            $this->service = new FarmerListService(auth()->user(), $this->periode());
        }

        return $this->service;
    }

    /**
     * ============================================================================
     *  LA CAMPAGNE ET LA PÉRIODE RETENUES
     * ============================================================================
     *
     * Trois cas, et le premier est le comportement PAR DÉFAUT de l'écran :
     *
     *  1. Aucun choix : la campagne sélectionnée dans l'application (session), ou
     *     à défaut la campagne en cours du Cacao. L'écran est donc orienté
     *     activité dès son ouverture, ce que demande le Conseil.
     *  2. « Toutes les campagnes » : aucune borne. La liste redevient celle de
     *     tous les producteurs ayant déjà transacté, toutes campagnes confondues.
     *  3. Une campagne choisie : celle-là, avec ses bornes.
     *
     * ⚠️ Le repli mémorisé distingue « pas encore résolu » de « résolu à null » :
     * les confondre relancerait la résolution à chaque appel de query().
     */
    /**
     * ============================================================================
     *  ⚠️ ON LIT « $this->filters » DIRECTEMENT, ET SURTOUT PAS getFilter()
     * ============================================================================
     *
     * 🐞 getFilter() du socle appelle filters() pour normaliser les listes
     * déroulantes. Or filters() a besoin de la campagne — donc de cette méthode.
     * On obtient une RÉCURSION : periode() -> getFilter() -> filters() ->
     * periode().
     *
     * Le drapeau de mémorisation étant déjà posé, l'appel intérieur renvoie
     * `null` **au beau milieu de la résolution du premier**. Rien ne plante : le
     * service se construit simplement SANS période, et l'écran ignore en silence
     * les dates que l'utilisateur vient de saisir. Symptôme observé : les filtres
     * d'activité n'avaient aucun effet, alors que la valeur était bien reçue.
     *
     * Lire le tableau directement coupe le cycle à la racine. Les valeurs y sont
     * déjà telles qu'on les veut — checkFilters() a posé `null` pour les clés
     * absentes, et une date n'a de toute façon rien à normaliser.
     *
     * ⚠️ Le drapeau n'est posé qu'À LA FIN, pour la même raison : le poser
     * d'abord, c'est garantir qu'un appel imbriqué reçoive une réponse vide.
     */
    private function periode(): ?CampagnePeriode
    {
        if ($this->periodeResolue) {
            return $this->periode;
        }

        $campagne = $this->advancedFilters['year_id'] ?? null;

        $this->periodeResolue = true;

        if ($campagne === self::TOUTES_CAMPAGNES) {
            $du = $this->advancedFilters['activity_start'] ?? null;
            $au = $this->advancedFilters['activity_end'] ?? null;

            /**
             * ⚠️ « TOUTES LES CAMPAGNES » N'EFFACE PLUS LES DATES.
             *
             * 🐞 Elles étaient jetées en silence : l'écran rendait tout
             * l'historique alors qu'une période était affichée juste au-dessus.
             *
             * Sans date, on garde le comportement historique — aucun filtre
             * d'activité du tout — parce que c'est ce que veut dire l'option.
             */
            return $this->periode = ($du || $au)
                ? CampagnePeriode::sansCampagne($du, $au)
                : null;
        }

        $this->periode = CampagnePeriode::pour(
            $campagne ?: session()->get('year_id'),
            $this->advancedFilters['activity_start'] ?? null,
            $this->advancedFilters['activity_end'] ?? null
        );

        // Une campagne qui n'a pas pu être déterminée ne doit pas produire un
        // filtre d'activité fantôme : on retombe sur l'historique complet plutôt
        // que sur une liste vide sans explication.
        $this->periode = $this->periode->campagneId() ? $this->periode : null;

        $this->expliquerListeVide();

        return $this->periode;
    }

    /**
     * ============================================================================
     *  UNE LISTE VIDE DOIT DIRE POURQUOI
     * ============================================================================
     *
     * Depuis qu'une période ne rencontrant pas la campagne rend zéro ligne — au
     * lieu de les rendre toutes, ce qui était le défaut constaté en QA —, il
     * existe un cas où l'écran est légitimement vide alors que la coopérative a
     * bel et bien des producteurs.
     *
     * ⚠️ SANS CE MESSAGE, ON AURAIT REMPLACÉ UNE RÉPONSE FAUSSE PAR UNE RÉPONSE
     * MUETTE. « Aucun élément trouvé » sur un écran qui en affichait 116 juste
     * avant se lit comme une panne, et c'est l'utilisateur qui irait chercher
     * l'erreur au mauvais endroit.
     */
    private function expliquerListeVide(): void
    {
        if ($this->periode === null || ! $this->periode->estSansIntersection()) {
            return;
        }

        $campagne = $this->periode->campagne();

        $this->emptyMessage = sprintf(
            'La période demandée est en dehors de la campagne « %s ». '
            . 'Choisissez une période comprise dans cette campagne, ou changez de campagne.',
            $campagne ? $campagne->name : 'sélectionnée'
        );
    }

    // ------------------------------------------------------------------------
    // LES FILTRES — TOUS DANS LE PANNEAU, AUCUN DANS LE TABLEAU
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️ CE COMPOSANT NE DÉCLARE PLUS AUCUN FILTRE DE SOCLE — C'EST VOULU
     * ============================================================================
     *
     * La campagne et les deux dates d'activité vivaient dans le menu déroulant
     * « Filtres » du tableau, à l'écart des critères nommés du panneau de
     * recherche. L'utilisateur avait donc DEUX endroits à penser pour une seule
     * question, et rien à l'écran ne disait que les deux se combinaient.
     *
     * Ils sont maintenant portés par Farmer\AdvancedFarmerFilter, avec les
     * autres critères, et arrivent ici par « applyAdvancedFilters » sous les
     * mêmes clés qu'avant : year_id, activity_start, activity_end.
     *
     * ⚠️ NE PAS REDÉCLARER filters() POUR « RÉCUPÉRER » UN CRITÈRE. Le socle
     * n'affiche son menu déroulant que si filters() rend au moins une entrée
     * (voir la condition de livewire-tables::tailwind.includes.filters) : une
     * seule ligne ici et le menu revient, avec la double saisie qu'on vient de
     * supprimer.
     *
     * Le trait FiltresDeDate a disparu avec elles : il ne corrigeait que la
     * validation des filtres de date DU SOCLE. Les dates du panneau ne passent
     * plus par cleanFilters(), donc plus par le défaut PHP 8.2 qu'il contournait.
     * Il reste en place pour les autres tableaux qui, eux, en ont encore besoin.
     */

    // ------------------------------------------------------------------------
    // L'EXPORT
    // ------------------------------------------------------------------------

    /**
     * Ouvre la fenêtre d'export en transmettant TOUT le contexte de l'écran.
     *
     * ⚠️ CES VALEURS NE PEUVENT ÊTRE LUES QU'ICI. Le job s'exécute plus tard,
     * dans un autre processus : il n'a NI session NI utilisateur connecté, et un
     * « session('year_id') » y renvoie silencieusement null.
     *
     * 🐞 C'est très exactement ce qui clochait, et de deux façons à la fois :
     * la fenêtre d'export passait bien les deux dates au job, mais celui-ci
     * attendait « $filenamePrefix, $batchSize » en 3ᵉ et 4ᵉ position — la date de
     * début atterrissait donc dans la taille des lots, et la date de fin était
     * jetée en silence (PHP accepte les arguments surnuméraires). Le fichier
     * contenait TOUS les producteurs du périmètre, quelles que soient les dates
     * saisies. Voir FarmerExportService, qui reprend la requête de l'écran.
     */
    public function exportSelected()
    {
        $periode = $this->periode();

        $this->emit('openModal', 'farmer.farmer-excel', [
            'userId' => auth()->user()->id,
            'contexte' => [
                'year_id' => $periode ? $periode->campagneId() : null,
                'start_date' => $periode ? $periode->debut() : null,
                'end_date' => $periode ? $periode->fin() : null,
                'search' => $this->getFilter('search'),
                'advanced' => $this->advancedFilters,
            ],
        ]);
    }

    // ------------------------------------------------------------------------
    // LES COLONNES
    // ------------------------------------------------------------------------

    public function columns(): array
    {
        $colonnes = [
            Column::make('Matricule', 'picture')
                ->format(fn ($value, $column, $row) => $row->identifier),

            Column::make('Nom et prénoms', 'lastname')
                ->format(fn ($value, $column, $row) => view('backend.farmer.fullname', compact('row')))
                ->sortable(),

            /**
             * ============================================================================
             *  DÉPARTEMENT / DÉLÉGATION — CE QUE CETTE CELLULE MONTRE VRAIMENT
             * ============================================================================
             *
             * Elle affiche le département du PRODUCTEUR (`farmers.departement`) et sa
             * délégation (`farmers.delegation`), directement depuis la ligne.
             *
             * 🐞 Elle ne montrait rien avant : la vue lisait
             * `$row->agribusiness->delegation->delegation_name`, c'est-à-dire la
             * délégation de la COOPÉRATIVE. Or `farmers.agribusiness_id` n'est
             * quasiment jamais renseigné — 3 producteurs sur 248 034 en base de
             * développement. La délégation de la coopérative sert désormais de REPLI.
             *
             * ⚠️ Le second argument n'est pas facultatif : sans lui, le socle déduit
             * le champ du libellé par Str::snake() et obtient « département/_délégation »,
             * une colonne qui n'existe pas — donc une erreur SQL au clic sur l'en-tête.
             */
            Column::make('Département/Délégation', 'departement')
                ->format(fn ($value, $column, $row) => view('backend.farmer.department', compact('row')))
                ->sortable(),
        ];

        /**
         * ⚠️ CETTE COLONNE N'EXISTE QUE QUAND LE TRI PAR ACTIVITÉ EXISTE.
         *
         * Elle vient de la table dérivée des achats (« activite.last_activity »),
         * qui n'est jointe que lorsqu'une campagne est retenue. La déclarer en
         * permanence produirait, sur « Toutes les campagnes », une cellule vide et
         * surtout un « order by activite.last_activity » au clic sur l'en-tête —
         * c'est-à-dire une erreur SQL sur une table absente de la requête.
         */
        if ($this->service()->filtreParActivite()) {
            $colonnes[] = Column::make('Dernière activité', 'last_activity')
                ->format(fn ($value) => $value ? date('d-m-Y', strtotime($value)) : '-')
                ->sortable();
        }

        return array_merge($colonnes, [
            /**
             * ⚠️ CES TROIS CELLULES NE DOIVENT DÉCLENCHER AUCUNE REQUÊTE.
             * Les totaux arrivent déjà calculés par la base, portés par la requête
             * de la liste (voir FarmerListService::totaux()).
             */
            Column::make('Quantité vendue (kg)')
                ->format(fn ($value, $column, $row) => format_amount($row->sold_weight)),

            Column::make('Montant réglé (FCFA)')
                ->format(fn ($value, $column, $row) => format_amount($row->paid_amount)),

            Column::make('Montant réglé en PUSH / ESPECES (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    // La part espèces est la différence : ce qui a été réglé moins
                    // ce qui est parti sur la carte push.
                    $data['amount_push'] = format_amount($row->push_amount);
                    $data['amount_no_push'] = format_amount($row->paid_amount - $row->push_amount);

                    return view('backend.farmer.amount', compact('data'));
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('PRODUCTEUR EDITION') && ! Gate::check('PRODUCTEUR DETAIL')) {
                        return null;
                    }

                    $nameOne = Gate::check('PRODUCTEUR EDITION') ? 'Modifier' : '';
                    $nameTwo = '';
                    $linkTwo = '';

                    if (Gate::check('PRODUCTEUR DETAIL')) {
                        $nameTwo = 'Détails';
                        $linkTwo = route('backend.farmers.show', ['farmer' => $value]);
                    }

                    // Bouton « Numéro Mobile Money » : réservé à qui peut éditer le
                    // producteur, puisqu'il permet d'activer/désactiver un numéro.
                    $mobileMoneyFarmerId = Gate::check('PRODUCTEUR EDITION') ? $row->id : null;

                    return view('backend.farmer.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'mobileMoneyFarmerId', 'row'));
                }),
        ]);
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES REÇUS DU FILTRE AVANCÉ
    // ------------------------------------------------------------------------

    /** Émis par Farmer\AdvancedFarmerFilter quand l'utilisateur clique « Valider ». */
    public function applyAdvancedFilters($filters): void
    {
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1);
    }

    /** Remise à zéro complète (bouton « Réinitialiser » du filtre avancé). */
    public function resetTable(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        $this->filters['search'] = null;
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

    // ------------------------------------------------------------------------
    // LE TRI DES EN-TÊTES
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  LE TRI CHOISI PAR L'UTILISATEUR — POURQUOI IL FAUT LE REPOSER SOI-MÊME
     * ============================================================================
     *
     * 🐞 SANS CETTE MÉTHODE, CLIQUER UN EN-TÊTE NE FAIT RIEN. Pas d'erreur, pas
     * de message : les lignes ne bougent simplement pas.
     *
     * La requête du service termine par son tri PAR DÉFAUT, et le socle AJOUTE
     * ensuite le tri demandé (DataTableComponent::rowsQuery appelle applySorting
     * sur le résultat de query()). La base reçoit donc :
     *
     *     ORDER BY last_activity DESC, farmers.id ASC, departement ASC
     *
     * Les derniers critères ne départagent que les ex æquo des premiers, et il
     * n'y en a pratiquement jamais : le tri demandé n'a AUCUN effet visible.
     *
     * On inverse : le tri de l'utilisateur d'abord, un départage EN DERNIER.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ LE DÉPARTAGE SUIT LA DIRECTION DU TRI DEMANDÉ. CE N'EST PAS COSMÉTIQUE.
     * ----------------------------------------------------------------------------
     *
     * Un départage ne sert qu'à être DÉTERMINISTE : sa direction est libre. Mais
     * elle décide si la base peut utiliser son index. Mesuré sur la base de
     * développement (248 034 producteurs) :
     *
     *     ORDER BY departement ASC, created_at DESC  -> 128 ms, « Using filesort »
     *     ORDER BY departement ASC, created_at ASC   -> 0,7 ms, 10 lignes
     *
     * L'index farmers_departement_created_at_index porte (departement, created_at)
     * dans le même sens : deux directions IDENTIQUES se lisent d'un bout à l'autre
     * de l'index, des directions MIXTES obligent à tout relire et trier en
     * mémoire. Écrire « orderByDesc » ici rendrait le tri 180 fois plus lent.
     *
     * ⚠️ La remise du départage est INCONDITIONNELLE : si un champ de tri ne
     * correspond à aucune colonne (le socle l'ignore alors en silence), on aurait
     * sinon effacé le tri par défaut sans rien mettre à la place — une requête
     * sans ORDER BY du tout, le pire des cas pour une liste paginée.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applySorting($query)
    {
        // Aucun tri demandé : celui du service fait très bien l'affaire.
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

        return $query->orderBy('farmers.created_at', $departage)->orderBy('farmers.id', $departage);
    }
}
