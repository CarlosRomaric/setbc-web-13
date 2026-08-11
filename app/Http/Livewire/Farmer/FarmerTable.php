<?php

namespace App\Http\Livewire\Farmer;

use Log;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\User;

use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use App\Http\Livewire\ExportExcel\ExportExcelStreaming;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

/**
 * ============================================================================
 *  LA LISTE DES PRODUCTEURS
 * ============================================================================
 *
 * ⚠️ **PLUS D'UN MILLION DE PRODUCTEURS EN PRODUCTION** (SQL Server). Tout ce qui
 * est écrit dans query() s'exécute sur cette volumétrie : une condition mal posée
 * ne rend pas l'écran « un peu lent », elle le rend inutilisable.
 *
 * ----------------------------------------------------------------------------
 *  DEUX RÈGLES À NE JAMAIS PERDRE DE VUE EN TOUCHANT À CE FICHIER
 * ----------------------------------------------------------------------------
 *
 * 1. 🔐 **LE CLOISONNEMENT EST NON NÉGOCIABLE.** Une coopérative ne voit que ses
 *    producteurs, une délégation que ceux de sa délégation. Toute condition de
 *    recherche doit être posée **dans un groupe** (`where(function ($q) { … })`),
 *    jamais à plat : un `orWhere` à plat sort du cloisonnement et fait fuiter les
 *    données des autres coopératives. C'est arrivé — voir
 *    `tests/Feature/Farmer/FarmerTableSearchTest.php`, qui garde cette porte.
 *
 * 2. ⚡ **PAS DE JOKER EN TÊTE DE MOTIF.** On cherche par PRÉFIXE (`terme%`), pas
 *    par `%terme%` : un joker en tête interdit à la base d'utiliser un index et
 *    déclenche un balayage complet de la table à chaque frappe.
 *
 * Même patron que Purchase\PurchaseTable : la case de recherche par défaut est
 * masquée au profit d'un composant de critères nommés (Farmer\AdvancedFarmerFilter),
 * et les entités liées sont résolues EN AMONT puis filtrées par clé étrangère
 * indexée, au lieu de sous-requêtes corrélées évaluées ligne par ligne.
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
     * « public int $perPage = 10 » dans WithPerPagePagination, éventuellement
     * remplacée par la valeur que l'utilisateur a choisie (mémorisée en session,
     * parmi 10 / 25 / 50).
     *
     * L'écran affiche donc **10 lignes**, pas 25. On la laisse en place plutôt que
     * de la supprimer parce qu'elle est écrite à l'identique dans trois autres
     * tableaux : la retirer ici seul laisserait croire que le cas est réglé.
     *
     * Pour vraiment changer la taille de page, il faut redéfinir « $perPage ». Ce
     * n'est PAS un réglage de performance : plus de lignes par page, c'est plus de
     * travail par affichage. C'est un choix d'ergonomie, à trancher côté métier.
     */
    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    /** Les critères nommés reçus du filtre avancé (voir applySearchFilters). */
    public array $advancedFilters = [];

    protected $listeners = [
        'refreshList' => 'query',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetFarmerTable' => 'resetTable',
    ];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        // 'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'farmers';

    /**
     * Plafond du nombre d'ids resolus en amont lors d'une recherche.
     *
     * SQL Server refuse au-dela de 2100 parametres dans une requete. On reste tres
     * en dessous : au-dela de 300 cooperatives correspondantes, le terme saisi est
     * de toute facon trop vague pour etre utile.
     */
    private const SEARCH_ID_CAP = 300;

    /**
     * La campagne de référence, mémorisée le temps d'un affichage (voir
     * selectedYear()). Privées : Livewire ne sérialise que les propriétés
     * publiques, elles ne polluent donc pas l'état du composant.
     */
    private $selectedYear = null;
    private bool $selectedYearResolved = false;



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

        //$queryFarmer = $this->query()->pluck('id');

        $userId = auth()->user()->id;

        $this->emit('openModal', 'farmer.farmer-excel', ['userId' => $userId]);
    }

    /**
     * Les lignes de l'export Excel.
     *
     * Mêmes totaux que l'écran, et donc mêmes sous-requêtes : ils arrivent déjà
     * calculés, sans un seul appel par ligne.
     *
     * ⚠️ On utilise cursor() et non get() : l'export n'est pas paginé, il traverse
     * tout le périmètre de l'utilisateur. Avec get(), la totalité des producteurs
     * est hydratée en mémoire d'un coup — sur le périmètre d'un administrateur, en
     * production, c'est la mémoire de PHP qui lâche. cursor() les fait défiler un
     * par un.
     *
     * 🐞 Bug corrigé au passage : la colonne « Département/Délégation » était
     * entourée de BACKTICKS et non de guillemets. En PHP, les backticks ne sont
     * pas une chaîne — c'est l'opérateur d'exécution shell. La cellule ne contenait
     * donc pas ce qu'on croyait : elle contenait la sortie d'une commande système
     * (vide, en général), et exposait au passage une exécution de shell pilotée par
     * des données de la base.
     */
    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->query()->addSelect($this->exportSubqueries())->cursor() as $row) {
            $amountPush = format_amount($row->push_amount);
            $amountNoPush = format_amount($row->paid_amount - $row->push_amount);

            $data[] = [
                'Matricule' => $row->identifier,
                'Nom et prénoms' => $row->civility . ' ' . $row->lastname . ' ' . $row->firstname . ' ' . $row->phone,
                'Département/Délégation' => $this->departementDelegationLabel($row),
                'Qte vendue /Quota' => ($row->sold_weight + 0) . ' / ' . ($row->quota + 0),
                'Montant réglé (FCFA)' => format_amount($row->paid_amount),
                'Montant réglé en PUSH / CASH (FCFA)' => $amountPush . ' / ' . $amountNoPush,
            ];
        }

        return $data;
    }

    /**
     * La cellule « Département/Délégation » de l'export, avec la MÊME règle que
     * l'écran (backend/farmer/department.blade.php) : le département et la
     * délégation du producteur, la délégation de sa coopérative en repli.
     *
     * ⚠️ Le repli ne lit PAS la relation ($row->agribusiness->delegation) mais la
     * sous-requête `delegation_name` d'exportSubqueries(). C'est la différence
     * entre l'écran et l'export : ici les lignes défilent sur un cursor(), qui
     * n'applique pas le préchargement — toucher à la relation ferait deux requêtes
     * PAR PRODUCTEUR EXPORTÉ, et l'export n'est pas paginé.
     *
     * Deux valeurs identiques ne sont pas répétées : le département et la
     * délégation portent très souvent le même nom.
     */
    private function departementDelegationLabel(Farmer $row): string
    {
        $departement = trim((string) ($row->departement ?? ''));
        $delegation = trim((string) ($row->delegation ?? '')) ?: trim((string) ($row->delegation_name ?? ''));

        if ($delegation !== '' && strcasecmp($delegation, $departement) === 0) {
            $delegation = '';
        }

        $parties = array_filter([$departement, $delegation], fn ($v) => $v !== '');

        // Aucune des deux valeurs : un tiret, comme avant — pas une cellule vide,
        // qui se confondrait avec une colonne oubliée à la lecture du fichier.
        return $parties ? implode(' / ', $parties) : '-';
    }

    /**
     * ============================================================================
     *  LES DEUX COLONNES QUE SEUL L'EXPORT UTILISE
     * ============================================================================
     *
     * ⚠️ ELLES EXISTENT À CAUSE D'UN PIÈGE DE cursor(), ET IL FAUT LE CONNAÎTRE.
     *
     * **cursor() N'APPLIQUE PAS LE PRÉCHARGEMENT DES RELATIONS.** Le « with() »
     * posé dans baseQuery() est simplement ignoré : Eloquent ne peut pas
     * précharger ce qu'il n'a pas encore lu, puisqu'il ne tient jamais la totalité
     * du résultat. Vérifié dans le code du framework
     * (Eloquent\Builder::cursor(), qui ne fait que « map » chaque ligne).
     *
     * Conséquence, l'ancienne boucle déclenchait QUATRE requêtes PAR PRODUCTEUR :
     *
     *     $row->agribusiness->delegation   -> 2 requêtes (relations non préchargées)
     *     $row->getQuotaFarmers()          -> 2 requêtes (la campagne, puis le quota)
     *
     * Sur la page affichée, l'erreur restait invisible : elle ne coûtait que
     * quelques dizaines de requêtes. Mais L'EXPORT N'EST PAS PAGINÉ — il traverse
     * tout le périmètre de l'utilisateur. Pour un administrateur en production,
     * cela faisait des millions de requêtes : l'export ne se terminait pas.
     *
     * ⚠️ Sur SQL Server, le problème n'est même pas seulement la lenteur : lancer
     * une requête pendant qu'un curseur est ouvert sur la même connexion est un
     * échec classique du pilote, pas un simple ralentissement.
     *
     * D'où ces deux valeurs remontées par la requête elle-même. Elles ne sont PAS
     * ajoutées à baseQuery() : l'écran n'en a pas besoin (ses relations, elles,
     * sont bien préchargées par get()), et on ne fait pas payer à chaque affichage
     * ce qui ne sert qu'à l'export.
     *
     * @return array<string, \Illuminate\Database\Query\Builder>
     */
    private function exportSubqueries(): array
    {
        $year = $this->selectedYear();

        // Le nom de la délégation de la COOPÉRATIVE. Ce n'est plus la valeur
        // affichée mais le REPLI de la cellule « Département/Délégation », pour les
        // producteurs dont farmers.delegation est vide (voir
        // departementDelegationLabel()).
        $delegationName = DB::table('agribusinesses')
            ->join('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
            ->select('delegations.delegation_name')
            ->whereColumn('agribusinesses.id', 'farmers.agribusiness_id')
            ->limit(1);

        // Le quota du producteur sur la campagne en cours. getQuotaFarmers()
        // renvoyait 0 quand il n'y avait pas de ligne : COALESCE fait pareil.
        $quota = DB::table('quota_farmers')
            ->selectRaw('COALESCE(MAX(quota_farmers.quota), 0)')
            ->whereColumn('quota_farmers.farmer_id', 'farmers.id');

        if ($year) {
            $quota->where('quota_farmers.year_id', '=', $year->id);
        } else {
            // Pas de campagne en cours : 0, comme avant. Surtout pas le quota
            // d'une campagne passée, qui ne veut rien dire ici.
            $quota->whereRaw('1 = 0');
        }

        return [
            'delegation_name' => $delegationName,
            'quota' => $quota,
        ];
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
            Column::make('Matricule', 'picture')
                ->format(function ($value, $column, $row) {
                    // return view('backend.farmer.picture', compact('row'));
                    return $row->identifier;
                }),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.fullname', compact('row'));
                })
                ->sortable(),
            /**
             * ============================================================================
             *  DÉPARTEMENT / DÉLÉGATION — CE QUE CETTE CELLULE MONTRE VRAIMENT
             * ============================================================================
             *
             * Elle affiche le département du PRODUCTEUR (`farmers.departement`) et sa
             * délégation (`farmers.delegation`). Ces deux valeurs viennent directement
             * de la ligne, sans jointure.
             *
             * 🐞 Elle ne montrait rien avant. La vue lisait
             * `$row->agribusiness->delegation->delegation_name`, c'est-à-dire la
             * délégation de la COOPÉRATIVE. Or `farmers.agribusiness_id` est
             * quasiment jamais renseigné : mesuré sur la base de développement,
             * 3 producteurs sur 248 034 (0,001 %). La relation valait donc `null` et
             * la vue tombait sur son « N/A » pour toutes les lignes. Les colonnes
             * propres au producteur, elles, sont remplies : `departement` à 99,9 %
             * et `delegation` à 86,5 %.
             *
             * La délégation de la coopérative sert désormais de REPLI, pour les
             * producteurs sans délégation propre.
             *
             * ⚠️ Le second argument (« departement ») n'est pas facultatif. Sans lui,
             * le socle déduit le champ du libellé par Str::snake() et obtient
             * « département/_délégation » — un nom de colonne qui n'existe pas. Avec
             * ->sortable(), cliquer l'en-tête produisait alors un
             * `order by "département/_délégation"`, c'est-à-dire une erreur SQL. Le
             * tri porte maintenant sur une vraie colonne, couverte par l'index
             * farmers_departement_created_at_index.
             */
            Column::make('Département/Délégation', 'departement')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.department', compact('row'));
                })
                ->sortable(),
            /**
             * ⚠️ CES TROIS CELLULES NE DOIVENT DÉCLENCHER AUCUNE REQUÊTE.
             *
             * Les totaux arrivent déjà calculés par la base, portés par la requête
             * de la liste (voir totalsSubqueries()). Rappeler ici une méthode du
             * modèle — même « juste pour une petite valeur » — réintroduirait le
             * N+1 qu'on vient de retirer, et rien à l'écran ne le signalerait.
             * FarmerTableAggregatesTest garde cette porte.
             */
            Column::make('Quantité vendue (kg) ')
                ->format(function ($value, $column, $row) {
                    return $row->sold_weight + 0;
                }),
            Column::make('Montant réglé (FCFA)')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->paid_amount);
                }),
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
                    if (Gate::check('PRODUCTEUR EDITION') || Gate::check('PRODUCTEUR DETAIL')) {

                        $nameOne = "";
                        $nameTwo = "";
                        $linkTwo = "";

                        if (Gate::check('PRODUCTEUR EDITION')) {
                            $nameOne = "Modifier";
                        }

                        if (Gate::check('PRODUCTEUR DETAIL')) {
                            $nameTwo = "Détails";
                            $linkTwo = route('backend.farmers.show', ['farmer' => $value]);
                        }

                        // Bouton "Numéro Mobile Money" : réservé à qui peut éditer le producteur,
                        // puisqu'il permet d'activer/désactiver un numéro. On passe l'id du
                        // producteur ; la vue ouvre la modale d'historique des numéros.
                        $mobileMoneyFarmerId = Gate::check('PRODUCTEUR EDITION') ? $row->id : null;

                        return view('backend.farmer.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'mobileMoneyFarmerId', 'row'));
                    }
                    return null;
                })
        ];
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

    // ------------------------------------------------------------------------
    // LA REQUÊTE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ L'ORDRE DES TROIS ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN.
     *
     * On pose D'ABORD le cloisonnement, PUIS les critères — et ces derniers sont
     * toujours enfermés dans un groupe. Inverser, ou oublier le groupe, laisse un
     * « OR » s'échapper du cloisonnement et fait apparaître les producteurs des
     * autres coopératives.
     */
    public function query(): Builder
    {
        $query = $this->scopedQuery();

        $this->applySearchFilters($query);
        $this->applyDateFilters($query);

        return $query;
    }

    /**
     * ============================================================================
     *  LE TRI CHOISI PAR L'UTILISATEUR — POURQUOI IL FAUT LE REPOSER SOI-MÊME
     * ============================================================================
     *
     * 🐞 SANS CETTE MÉTHODE, CLIQUER UN EN-TÊTE NE FAIT RIEN. Pas d'erreur, pas de
     * message : les lignes ne bougent simplement pas.
     *
     * La raison tient à l'ordre des opérations. baseQuery() termine par
     * « orderByDesc('farmers.created_at') », et le socle rappasoft AJOUTE ensuite le
     * tri demandé (DataTableComponent::rowsQuery appelle applySorting sur le
     * résultat de query()). La base reçoit donc :
     *
     *     ORDER BY farmers.created_at DESC, departement ASC
     *
     * Le second critère ne départage que les ex æquo du premier. Or « created_at »
     * est presque unique : il n'y a pratiquement jamais d'ex æquo, et le tri
     * demandé n'a donc AUCUN effet visible. Le défaut valait pour toutes les
     * colonnes triables de cet écran, pas seulement « Département/Délégation ».
     *
     * On inverse donc les deux : le tri de l'utilisateur d'abord, « created_at » en
     * dernier pour DÉPARTAGER.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ POURQUOI « created_at » EST TOUJOURS REMIS, MÊME QUAND ON TRIE
     * ----------------------------------------------------------------------------
     *
     * Ce n'est pas de la coquetterie. Une base est libre de renvoyer les ex æquo
     * dans l'ordre qui l'arrange, et cet ordre peut CHANGER d'une requête à l'autre.
     * Avec de la pagination par-dessus, deux producteurs du même département
     * peuvent alors apparaître deux fois pendant qu'un autre n'apparaît jamais.
     * Trier par département, c'est justement créer des milliers d'ex æquo : le
     * départage devient indispensable au moment précis où l'on trie.
     *
     * C'est aussi pour cela que la remise du départage est INCONDITIONNELLE. Si un
     * champ de tri ne correspond à aucune colonne (le socle l'ignore alors en
     * silence), on aurait sinon effacé le tri par défaut sans rien mettre à la
     * place — une requête sans ORDER BY du tout, le pire des cas.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ LE DÉPARTAGE SUIT LA DIRECTION DU TRI DEMANDÉ. CE N'EST PAS COSMÉTIQUE.
     * ----------------------------------------------------------------------------
     *
     * Un départage ne sert qu'à être DÉTERMINISTE : sa direction est libre. Mais
     * elle décide si la base peut utiliser son index, et l'écart est considérable.
     * Mesuré sur la base de développement (248 034 producteurs) :
     *
     *     ORDER BY departement ASC, created_at DESC  -> 128 ms, « Using filesort »,
     *                                                   245 633 lignes parcourues
     *     ORDER BY departement ASC, created_at ASC   -> 0,7 ms, 10 lignes
     *     ORDER BY departement DESC, created_at DESC -> 0,4 ms, 10 lignes
     *
     * L'index farmers_departement_created_at_index porte (departement, created_at)
     * dans le même sens. Deux directions IDENTIQUES se lisent d'un bout à l'autre
     * de l'index (à l'endroit, ou à l'envers) ; des directions MIXTES obligent la
     * base à tout relire et à trier en mémoire. D'où le suivi de direction.
     *
     * ⚠️ Écrire « orderByDesc » ici, ce qui semblerait plus simple et plus stable,
     * rendrait donc le tri 180 fois plus lent — sur un écran qui compte plus d'un
     * million de lignes en production.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applySorting($query)
    {
        // Aucun tri demandé : celui de baseQuery() fait très bien l'affaire.
        if (! count($this->sorts)) {
            return $query;
        }

        // On efface le tri par défaut pour reprendre la main sur l'ordre des
        // critères. reorder() sans argument retire TOUS les ORDER BY posés.
        $query->reorder();

        // La direction du DÉPARTAGE final. Voir plus bas pourquoi elle suit celle
        // du tri demandé au lieu d'être fixée à « desc ».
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

        return $query->orderBy('farmers.created_at', $departage);
    }

    /**
     * Le socle commun : les seules colonnes affichées, et les relations dont les
     * cellules ont besoin.
     *
     * Le « select » explicite évite de rapatrier toute la fiche producteur (photo,
     * pièces, coordonnées…) pour n'en afficher que quelques champs. Les deux
     * relations restent préchargées parce que la colonne « Département/Délégation »
     * s'en sert EN REPLI, quand le producteur n'a pas de délégation propre : sans
     * préchargement, c'est deux requêtes de plus PAR LIGNE affichée.
     *
     * L'ancienne version préchargeait aussi « purchases » — c'est-à-dire TOUS les
     * achats de chaque producteur listé — sans qu'aucune colonne s'en serve (elles
     * refont leur propre requête). C'était du transfert pur, pour rien.
     */
    private function baseQuery(): Builder
    {
        return Farmer::query()
            ->select([
                'farmers.id',
                'farmers.identifier',
                'farmers.civility',
                'farmers.lastname',
                'farmers.firstname',
                'farmers.phone',
                /**
                 * ⚠️ CES DEUX COLONNES PORTENT LA CELLULE « Département/Délégation ».
                 *
                 * Elles ne sont PAS décoratives : sans elles dans le SELECT, la vue
                 * lit `$row->departement` et reçoit `null` — sans la moindre erreur,
                 * puisqu'un attribut absent d'un modèle Eloquent vaut simplement
                 * `null`. La colonne se viderait en silence.
                 *
                 * `farmers.delegation` stocke le NOM de la délégation, pas une clé :
                 * c'est ce que dit Farmer::delegationRegional(), qui pointe sur
                 * `delegations.delegation_name`. Aucune jointure n'est donc requise
                 * pour l'afficher — la valeur est déjà dans la ligne.
                 */
                'farmers.departement',
                'farmers.delegation',
                'farmers.agribusiness_id',
                'farmers.created_at',
            ])
            ->with([
                'agribusiness:id,name,sigle,delegation_id',
                'agribusiness.delegation:id,delegation_name',
            ])
            ->addSelect($this->totalsSubqueries())
            /**
             * ⚠️ UN TRI EXPLICITE EST OBLIGATOIRE, PAS COSMÉTIQUE.
             *
             * Sans ORDER BY, une base est libre de renvoyer les lignes dans
             * l'ordre qui l'arrange — et cet ordre peut CHANGER d'une requête à
             * l'autre. Avec de la pagination par-dessus, le même producteur
             * apparaît alors deux fois pendant qu'un autre n'apparaît jamais.
             * Invisible sur 50 lignes en local, garanti sur un million en prod.
             *
             * ⚠️ Ce tri est le tri PAR DÉFAUT. Quand l'utilisateur clique un
             * en-tête, applySorting() le retire et le repose EN DERNIER, pour que
             * le tri demandé passe en premier tout en gardant un départage. Ne pas
             * ajouter d'autre orderBy() ici sans relire cette méthode.
             */
            ->orderByDesc('farmers.created_at');
    }

    /**
     * ============================================================================
     *  LES TROIS TOTAUX, CALCULÉS PAR LA BASE
     * ============================================================================
     *
     * Ces sous-requêtes voyagent avec le SELECT principal : la base les évalue
     * pour les seules lignes de la page, en un aller-retour. C'est ce qui remplace
     * les appels PHP ligne par ligne d'avant.
     *
     * ----------------------------------------------------------------------------
     *  CE QU'ON REMPLACE, ET POURQUOI ÇA COÛTAIT SI CHER
     * ----------------------------------------------------------------------------
     *
     * Chaque cellule appelait une méthode du modèle qui repartait de zéro :
     *
     *     totalAmountQuery($id)     -> Farmer::find($id) (le producteur est DÉJÀ là),
     *                                  puis $farmer->purchases (1 requête),
     *                                  puis les sacs de CHAQUE achat (N requêtes)
     *     totalPushAmountQuery($id) -> exactement le même travail, une seconde fois,
     *                                  avec en prime un with('purchaseItems') dont
     *                                  le résultat n'était jamais lu
     *     colonne « Quantité »      -> une requête de plus sur les achats
     *
     * Pour une page de 25 producteurs ayant chacun quelques achats, on dépassait
     * facilement la centaine de requêtes — pour afficher trois nombres.
     *
     * ⚠️ Ces sous-requêtes ne pèsent PAS sur le comptage de la pagination : Laravel
     * retire les colonnes du SELECT avant de faire son « count(*) »
     * (Query\Builder::runPaginationCountQuery). Sans cela, on les évaluerait pour
     * le million de lignes — le remède serait pire que le mal.
     *
     * @return array<string, \Illuminate\Database\Query\Builder>
     */
    private function totalsSubqueries(): array
    {
        $year = $this->selectedYear();

        // Quantité vendue : les sacs des achats de CE producteur, sur la campagne
        // en cours uniquement (c'est ce que filtrait la colonne d'origine).
        $soldWeight = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->selectRaw('COALESCE(SUM(purchase_items.weight), 0)')
            ->whereColumn('purchases.farmer_id', 'farmers.id');

        if ($year) {
            $soldWeight->where('purchases.year_id', '=', $year->id);
        } else {
            // Aucune campagne en cours : on affiche 0, on n'additionne pas tout.
            $soldWeight->whereRaw('1 = 0');
        }

        // Montant réglé : les sacs de TOUS les achats, campagnes confondues.
        // Pas de filtre d'année — c'est le périmètre qu'avait totalAmountQuery(),
        // et le changer serait une décision métier, pas un effet de bord.
        $paidAmount = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->selectRaw('COALESCE(SUM(purchase_items.amount), 0)')
            ->whereColumn('purchases.farmer_id', 'farmers.id');

        // Part réglée sur la carte push : une colonne des achats, pas des sacs.
        $pushAmount = DB::table('purchases')
            ->selectRaw('COALESCE(SUM(purchases.amount_push), 0)')
            ->whereColumn('purchases.farmer_id', 'farmers.id');

        return [
            'sold_weight' => $soldWeight,
            'paid_amount' => $paidAmount,
            'push_amount' => $pushAmount,
        ];
    }

    /**
     * La campagne de référence, résolue UNE SEULE FOIS par affichage.
     *
     * L'ancienne colonne appelait GetSelectedYear à chaque ligne : 25 requêtes
     * pour une valeur identique 25 fois.
     */
    private function selectedYear()
    {
        if (! $this->selectedYearResolved) {
            $this->selectedYear = (new GetSelectedYear())->run();
            $this->selectedYearResolved = true;
        }

        return $this->selectedYear;
    }

    /**
     * 🔐 LE CLOISONNEMENT : qui a le droit de voir quels producteurs.
     *
     * Le lien producteur - coopérative passe par les ACHATS : c'est le délégué qui
     * achète qui rattache le producteur. Toutes les branches passent donc par un
     * « il existe un achat de ce producteur, fait par un utilisateur tel que… ».
     *
     * ⚠️ NE PAS SIMPLIFIER EN LISANT « farmers.agribusiness_id ». Cette colonne
     * existe et paraît dire la même chose, mais ce n'est PAS elle qui fait foi ici :
     * la visibilité découle de l'achat. Les deux peuvent diverger (producteur
     * transféré, saisi par une coopérative et acheté par une autre), et remplacer
     * l'une par l'autre changerait silencieusement qui voit quoi. C'est une
     * décision métier, pas une optimisation.
     */
    private function scopedQuery(): Builder
    {
        $user = auth()->user();

        // Une délégation voit les producteurs des coopératives de SA délégation.
        if ($user->type === 'DELEGATION') {
            return $this->purchasedBy(function ($q) use ($user) {
                $q->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
                    ->where('agribusinesses.delegation_id', '=', $user->delegation_id);
            });
        }

        // Le développeur voit tout : c'est le seul profil sans cloisonnement.
        if ($user->isDeveloper()) {
            return $this->baseQuery();
        }

        // L'administrateur voit les producteurs ayant acheté auprès d'un délégué.
        if ($user->isAdmin()) {
            return $this->purchasedBy(function ($q) {
                $q->where('users.type', '=', 'DELEGUE');
            });
        }

        // Tout le reste : profil coopérative, borné à SA coopérative.
        //
        // On lit la colonne agribusiness_id plutôt que de recharger la relation
        // ($user->agribusiness()->first()->id) : c'est la même valeur, sans la
        // requête — et sans le fatal « property id on null » que provoquait un
        // compte sans coopérative rattachée.
        $agribusinessId = $user->agribusiness_id;

        if (is_null($agribusinessId)) {
            // Aucun périmètre : on ne montre RIEN. Jamais « tout » par défaut —
            // un cloisonnement qui échoue doit fermer, pas ouvrir.
            return $this->baseQuery()->whereRaw('1 = 0');
        }

        return $this->purchasedBy(function ($q) use ($agribusinessId) {
            $q->where('users.agribusiness_id', '=', $agribusinessId);
        });
    }

    /**
     * ============================================================================
     *  « CE PRODUCTEUR A-T-IL UN ACHAT FAIT PAR UN UTILISATEUR TEL QUE… ? »
     * ============================================================================
     *
     * Une seule condition d'existence, avec les jointures posées à l'intérieur.
     *
     * ----------------------------------------------------------------------------
     *  POURQUOI PAS whereHas IMBRIQUÉ, QUI ÉTAIT PLUS COURT À ÉCRIRE
     * ----------------------------------------------------------------------------
     *
     * L'écriture précédente empilait deux à trois « whereHas », ce qui produit des
     * EXISTS emboîtés les uns dans les autres :
     *
     *     EXISTS (SELECT * FROM purchases WHERE purchases.farmer_id = farmers.id
     *             AND EXISTS (SELECT * FROM users WHERE users.id = purchases.user_id
     *                         AND EXISTS (SELECT * FROM agribusinesses WHERE …)))
     *
     * Le résultat est juste, mais la base n'a plus d'angle d'attaque : le seul
     * point d'entrée du bloc extérieur est « purchases », sans critère propre. Le
     * plan mesuré sur la base de développement le dit sans détour :
     *
     *     table=purchases  type=ALL  key=AUCUN   -> BALAYAGE COMPLET de la table
     *
     * Sur la base de développement, « purchases » ne contient que 178 lignes : le
     * balayage ne coûte rien et le problème est INVISIBLE. En production, cette
     * table est l'une des plus grosses de l'application. C'est la raison pour
     * laquelle on lit ici un plan d'exécution plutôt qu'un chronomètre — le
     * chronomètre local dirait « 2 ms » et on passerait à côté.
     *
     * Aplatie en une seule condition avec jointures, la même question se lit :
     *
     *     table=users      type=ref  key=idx_users_agribusiness_id   (7 lignes)
     *     table=purchases  type=ref  key=purchases_user_id_index     (2 lignes)
     *     table=farmers    type=eq_ref key=PRIMARY
     *
     * La base part du critère le plus sélectif — les quelques utilisateurs de la
     * coopérative — et remonte par des index. Plus aucun balayage.
     *
     * ⚠️ Le résultat est IDENTIQUE à l'ancienne écriture : une jointure interne sur
     * une clé étrangère répond exactement à la même question qu'un EXISTS imbriqué.
     * Les tests de cloisonnement de FarmerTableSearchTest couvrent les quatre
     * profils et le vérifient — c'est la seule preuve qui compte ici.
     *
     * @param callable $constrainUsers reçoit la sous-requête, déjà jointe à « users »
     */
    private function purchasedBy(callable $constrainUsers): Builder
    {
        return $this->baseQuery()->whereExists(function ($q) use ($constrainUsers) {
            $q->selectRaw('1')
                ->from('purchases')
                ->join('users', 'users.id', '=', 'purchases.user_id')
                ->whereColumn('purchases.farmer_id', 'farmers.id');

            $constrainUsers($q);
        });
    }

    /**
     * La recherche générale + les critères nommés.
     *
     * ⚠️ DEUX RÈGLES, RAPPELÉES ICI PARCE QUE C'EST ICI QU'ON LES CASSE :
     *
     * 1. **Tout le bloc de recherche vit dans UN groupe** (« where(function … ) »).
     *    Sans lui, le premier « orWhere » annule le cloisonnement posé plus haut —
     *    AND lie plus fort que OR — et la liste se met à montrer les producteurs
     *    des autres coopératives, sans la moindre erreur visible.
     *
     * 2. **Recherche par PRÉFIXE** (« terme% »), jamais « %terme% ». Un joker en
     *    tête interdit l'usage des index : sur un million de lignes, c'est un
     *    balayage complet de la table à chaque frappe.
     *
     * ----------------------------------------------------------------------------
     *  LE « OR » N'EST PAS UN PROBLÈME ICI — MESURÉ, CONTRE L'INTUITION
     * ----------------------------------------------------------------------------
     *
     * On lit souvent qu'un OR sur plusieurs colonnes empêche la base d'utiliser ses
     * index, et qu'il faudrait éclater la recherche en plusieurs requêtes réunies
     * par UNION. Ce n'est pas ce qui se passe ici, et le plan d'exécution le montre.
     *
     * Pour un terme SÉLECTIF — c'est-à-dire l'usage réel : on cherche UN producteur
     * par son matricule, son nom ou son numéro — la base fusionne les index :
     *
     *     type=index_merge
     *     key=farmers_identifier_index, idx_farmers_lastname,
     *         idx_farmers_firstname, idx_farmers_phone
     *     Using sort_union(...)   -> 1 à 4 ms, comptage de pagination compris
     *
     * Pour un terme très large (« KO », qui correspond à un quart de la table), elle
     * bascule sur l'index de tri et filtre au fil de l'eau. C'est le bon choix : il
     * n'y a pas de façon rapide de compter 60 000 correspondances, quelle que soit
     * l'écriture de la requête.
     *
     * ⚠️ Donc : ne pas réécrire cette recherche en UNION « pour la rendre plus
     * rapide ». On y perdrait la lisibilité et le groupe qui tient le cloisonnement,
     * sans rien gagner. Si quelqu'un veut malgré tout s'y attaquer, qu'il commence
     * par mesurer un EXPLAIN — pas par supposer.
     */
    private function applySearchFilters($query): void
    {
        $search = $this->getFilter('search');

        if ($search) {
            $like = $search . '%';
            $phone = preg_replace('/[^0-9]/', '', $search);

            // La coopérative est une entité LIÉE : on résout ses ids en une requête
            // indexée, puis on filtre sur la clé étrangère. Un « orWhereHas » ici
            // produirait une sous-requête corrélée réévaluée pour CHAQUE ligne de
            // farmers — le patron que PurchaseTable a déjà abandonné.
            $agribusinessIds = Agribusiness::query()
                ->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)
                        ->orWhere('sigle', 'like', $like);
                })
                ->limit(self::SEARCH_ID_CAP)
                ->pluck('id');

            $query->where(function ($q) use ($like, $phone, $agribusinessIds) {
                $q->where('farmers.identifier', 'like', $like)
                    ->orWhere('farmers.lastname', 'like', $like)
                    ->orWhere('farmers.firstname', 'like', $like);

                // Le numéro est stocké sans séparateur : on compare des chiffres à
                // des chiffres, sinon « 07 00 00 » ne trouve jamais rien.
                if ($phone !== '') {
                    $q->orWhere('farmers.phone', 'like', $phone . '%');
                }

                if ($agribusinessIds->isNotEmpty()) {
                    $q->orWhereIn('farmers.agribusiness_id', $agribusinessIds);
                }
            });
        }

        // Les critères nommés s'ajoutent en ET : chacun restreint davantage.
        foreach ($this->advancedFilters as $filter => $value) {
            // Un critère ajouté puis laissé vide ne doit rien restreindre, sinon la
            // liste se viderait sans que l'utilisateur comprenne pourquoi.
            if (is_string($value) && trim($value) === '') {
                continue;
            }

            if (empty($value)) {
                continue;
            }

            switch ($filter) {
                case 'matricule':
                    $query->where('farmers.identifier', 'like', $value . '%');
                    break;

                case 'nom':
                    $query->where('farmers.lastname', 'like', $value . '%');
                    break;

                case 'prenom':
                    $query->where('farmers.firstname', 'like', $value . '%');
                    break;

                case 'telephone':
                    // On renettoie ici : le composant le fait déjà pour le confort
                    // de saisie, mais une requête Livewire peut être forgée à la
                    // main. Ce qui garde une règle, c'est toujours le serveur.
                    $digits = preg_replace('/[^0-9]/', '', $value);
                    if ($digits !== '') {
                        $query->where('farmers.phone', 'like', $digits . '%');
                    }
                    break;

                case 'departement':
                    /**
                     * ⚠️ LE DÉPARTEMENT DU PRODUCTEUR — PAS LA DÉLÉGATION.
                     *
                     * `farmers.departement` dit où se trouve LE PRODUCTEUR. Ne pas
                     * le confondre avec la délégation de sa COOPÉRATIVE, qui est une
                     * autre notion, présente sur le même écran en repli d'affichage
                     * (backend/farmer/department.blade.php).
                     *
                     * Les intervertir donnerait des résultats faux sans lever la
                     * moindre erreur. FarmerTableSearchTest fige le bon champ.
                     *
                     * La colonne affichée montre désormais ce même
                     * `farmers.departement` : ce qu'on cherche et ce qu'on lit à
                     * l'écran désignent enfin la même chose.
                     */
                    $query->where('farmers.departement', 'like', $value . '%');
                    break;

                    // ⚠️ Les critères « cooperative » et « periode » ont été RETIRÉS
                    // de cet écran. Un critère émis mais non traité ici est ignoré
                    // sans erreur : si l'un des deux devait revenir, il faudrait le
                    // rajouter DANS ce switch autant que dans AdvancedFarmerFilter,
                    // sans quoi le champ s'afficherait et ne filtrerait rien.
            }
        }
    }

    /** Les deux filtres de date du socle (« Date de début » / « Date de fin »). */
    private function applyDateFilters($query): void
    {
        if ($start = $this->getFilter('start_date')) {
            $query->where('farmers.created_at', '>=', $start . ' 00:00:00');
        }

        if ($end = $this->getFilter('end_date')) {
            $query->where('farmers.created_at', '<=', $end . ' 23:59:59');
        }
    }
}
