<?php

namespace App\Http\Livewire\Agribusiness;

/**
 * ⚠️ « Agribusiness » DOIT être importé explicitement, même s'il porte le nom du
 * dossier courant. Ce fichier vit dans App\Http\Livewire\Agribusiness : sans cet
 * import, « Agribusiness::query() » chercherait une classe
 * App\Http\Livewire\Agribusiness\Agribusiness, qui n'existe pas.
 */
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Speculation;
use App\Models\Year;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

/**
 * ============================================================================
 *  LA LISTE DES COOPÉRATIVES
 * ============================================================================
 *
 * Cet écran liste les coopératives — c'est-à-dire les lignes de la table
 * « agribusinesses » dont la référence commence par « SC ». Le préfixe n'est pas
 * décoratif : la même table héberge aussi les ACHETEURS, listés par un autre
 * écran (Buyer\BuyerTable). Retirer ce filtre les ferait apparaître ici sans la
 * moindre erreur visible.
 *
 * ----------------------------------------------------------------------------
 *  DEUX RÈGLES À NE PAS PERDRE DE VUE EN TOUCHANT À CE FICHIER
 * ----------------------------------------------------------------------------
 *
 * 1. 🔐 **LE CLOISONNEMENT PAR DÉLÉGATION.** Seuls l'administrateur, le
 *    développeur et l'agent Panelys voient toutes les délégations ; tout autre
 *    profil est borné à la sienne. Les conditions de recherche doivent donc vivre
 *    **dans un groupe** (« where(function ($q) { … }) ») : en SQL, AND lie plus
 *    fort que OR, si bien qu'un « orWhere » posé à plat s'échappe du
 *    cloisonnement et fait apparaître les coopératives des autres délégations.
 *    C'est déjà arrivé sur l'écran des producteurs.
 *
 * 2. ⚡ **AUCUNE CELLULE NE DOIT INTERROGER LA BASE.** La quantité achetée est
 *    calculée par la requête de la liste (voir quantiteAcheteeSousRequete()).
 *    Rappeler une méthode de modèle dans un « format() » — même « juste pour une
 *    petite valeur » — réintroduit une requête PAR LIGNE AFFICHÉE, et rien à
 *    l'écran ne le signale. AgribusinessTableTest garde cette porte.
 *
 * Même patron que Farmer\FarmerTable, à une exception assumée près : la
 * recherche y est bornée aux PRÉFIXES (« terme% ») parce que la table des
 * producteurs dépasse le million de lignes. Ici la table est petite (quelques
 * milliers de coopératives) et les noms sont longs — « COOPERATIVE AGRICOLE DE
 * … » —, si bien que chercher un mot au milieu du nom est l'usage normal. On
 * garde donc « %terme% ». Voir applySearchFilters().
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
     * Les campagnes servant au calcul de la quantité achetée, résolues UNE SEULE
     * FOIS par affichage (voir campagnesDeReference()).
     *
     * Privées : Livewire ne sérialise que les propriétés publiques, celles-ci ne
     * polluent donc pas l'état du composant.
     *
     * @var string[]
     */
    private array $campagnes = [];

    private bool $campagnesResolues = false;

    // ------------------------------------------------------------------------
    // L'EXPORT
    // ------------------------------------------------------------------------

    /**
     * Ouvre la fenêtre d'export en transmettant le contexte nécessaire au job
     * (le job n'a ni session ni utilisateur connecté).
     */
    public function exportSelected()
    {
        $queryAgribusiness = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
        ];

        $this->emit('openModal', 'agribusiness.agribusiness-excel', ['queryAgribusiness' => $queryAgribusiness]);
    }

    // ------------------------------------------------------------------------
    // LES FILTRES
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
             * Les deux disparaissent en remontant le nom PAR LA REQUÊTE, sous forme de
             * colonne « delegation_name » (voir delegationSousRequete()) : le tri porte
             * sur une vraie expression, et une absence de délégation donne une chaîne
             * vide au lieu d'un accès sur null.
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
             * requête de la liste (voir quantiteAcheteeSousRequete()).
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
    // LA REQUÊTE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ L'ORDRE DES ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN : le cloisonnement
     * D'ABORD, les critères ensuite — et ces derniers toujours dans un groupe.
     */
    public function query(): Builder
    {
        $query = $this->requeteCloisonnee();

        $this->applySearchFilters($query);
        $this->applyDateFilters($query);

        return $query;
    }

    /**
     * Le socle commun : les coopératives, plus les deux valeurs que la base
     * calcule pour nous (le nom de la délégation et la quantité achetée).
     *
     * ⚠️ On ne précharge plus aucune relation. L'ancienne version faisait
     * « with(['delegation', 'users']) » : « delegation » est remplacée par une
     * sous-requête, et « users » n'était **lue par aucune colonne ni aucune vue**
     * — on chargeait donc en mémoire tous les utilisateurs de chaque coopérative
     * affichée, pour rien.
     */
    private function requeteDeBase(): Builder
    {
        return Agribusiness::query()
            ->where('reference', 'like', 'SC%')
            ->addSelect([
                'delegation_name' => $this->delegationSousRequete(),
                'purchased_weight' => $this->quantiteAcheteeSousRequete(),
            ])
            /**
             * ⚠️ UN TRI EXPLICITE EST OBLIGATOIRE, PAS COSMÉTIQUE. Sans ORDER BY,
             * une base est libre de renvoyer les lignes dans l'ordre qui l'arrange,
             * et cet ordre peut CHANGER d'une requête à l'autre : avec de la
             * pagination par-dessus, la même coopérative apparaît deux fois pendant
             * qu'une autre n'apparaît jamais.
             *
             * Ce tri est le tri PAR DÉFAUT. Quand l'utilisateur clique un en-tête,
             * applySorting() le retire et le repose EN DERNIER — lire cette méthode
             * avant d'ajouter un autre orderBy() ici.
             */
            ->orderByDesc('agribusinesses.created_at');
    }

    /**
     * 🔐 LE CLOISONNEMENT : qui a le droit de voir quelles coopératives.
     *
     * ⚠️ Bien lire la seconde branche : elle borne à une DÉLÉGATION, pas à une
     * coopérative. Un utilisateur de coopérative voit donc toutes les
     * coopératives de sa délégation, pas seulement la sienne. C'est le
     * comportement d'origine, conservé tel quel — le restreindre serait une
     * décision métier, pas un effet de bord de refactorisation.
     */
    private function requeteCloisonnee(): Builder
    {
        $query = $this->requeteDeBase();

        // Une délégation choisie en session prime : elle sert à « consulter » une
        // délégation précise, et referme le périmètre même pour un administrateur.
        $delegationId = session()->get('delegation_id');

        $user = auth()->user();
        $voitToutesLesDelegations = $user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent();

        if ($voitToutesLesDelegations && empty($delegationId)) {
            // Seul cas sans cloisonnement : l'utilisateur peut alors restreindre
            // lui-même la liste avec le filtre « Délégation ».
            return $query->when(
                $this->getFilter('delegation_filter'),
                fn (Builder $q, $id) => $q->where('agribusinesses.delegation_id', $id)
            );
        }

        if (empty($delegationId)) {
            // ⚠️ « optional() » n'est pas de la coquetterie : un compte sans
            // délégation rattachée faisait ici un « property id on null » — une
            // page blanche, pas un message.
            $delegationId = optional($user->delegation)->id;
        }

        if (empty($delegationId)) {
            // Aucun périmètre déterminable : on ne montre RIEN. Jamais « tout » par
            // défaut — un cloisonnement qui échoue doit fermer, pas ouvrir.
            return $query->whereRaw('1 = 0');
        }

        return $query->where('agribusinesses.delegation_id', $delegationId);
    }

    /**
     * ============================================================================
     *  LE TRI CHOISI PAR L'UTILISATEUR — POURQUOI IL FAUT LE REPOSER SOI-MÊME
     * ============================================================================
     *
     * 🐞 SANS CETTE MÉTHODE, CLIQUER UN EN-TÊTE NE FAIT RIEN. Pas d'erreur, pas de
     * message : les lignes ne bougent simplement pas.
     *
     * La raison tient à l'ordre des opérations. requeteDeBase() termine par
     * « orderByDesc('created_at') », et le socle AJOUTE ensuite le tri demandé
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
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applySorting($query)
    {
        // Aucun tri demandé : celui de requeteDeBase() fait très bien l'affaire.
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

    // ------------------------------------------------------------------------
    // LES VALEURS CALCULÉES PAR LA BASE
    // ------------------------------------------------------------------------

    /**
     * Le nom de la délégation, remonté par la requête plutôt que par la relation.
     *
     * Une coopérative appartient à AU PLUS une délégation, d'où le « limit(1) » :
     * une sous-requête scalaire, que la base évalue pour les seules lignes de la
     * page. Une coopérative sans délégation donne NULL, donc une cellule vide —
     * et non l'erreur fatale d'avant.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    private function delegationSousRequete()
    {
        return DB::table('delegations')
            ->select('delegations.delegation_name')
            ->whereColumn('delegations.id', 'agribusinesses.delegation_id')
            ->limit(1);
    }

    /**
     * ============================================================================
     *  LA QUANTITÉ ACHETÉE, CALCULÉE PAR LA BASE
     * ============================================================================
     *
     * Cette sous-requête voyage avec le SELECT principal : la base l'évalue pour
     * les seules lignes de la page, en un aller-retour.
     *
     * ----------------------------------------------------------------------------
     *  CE QU'ON REMPLACE, ET POURQUOI ÇA COÛTAIT SI CHER
     * ----------------------------------------------------------------------------
     *
     * La colonne appelait « Agribusiness::agribusinessBuyQuery($id) » dans son
     * format(), donc UNE FOIS PAR LIGNE AFFICHÉE. Chaque appel enchaînait :
     *
     *     1 requête pour retrouver la campagne de référence (Year, parfois + Speculation)
     *     1 SUM sur agribusinesses -> users -> purchases -> purchase_items
     *
     * Soit, pour une page de dix lignes, une vingtaine de requêtes dont dix
     * agrégats sur « purchase_items » — l'une des plus grosses tables de
     * l'application. Le chemin de jointure est ici RIGOUREUSEMENT le même ; seul
     * change le moment où la base le parcourt.
     *
     * ⚠️ Cette sous-requête ne pèse PAS sur le comptage de la pagination : Laravel
     * retire les colonnes du SELECT avant son « count(*) »
     * (Query\Builder::getCountForPagination).
     *
     * @return \Illuminate\Database\Query\Builder
     */
    private function quantiteAcheteeSousRequete()
    {
        $poids = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->selectRaw('COALESCE(SUM(purchase_items.weight), 0)')
            // C'est l'UTILISATEUR qui rattache l'achat à la coopérative : le
            // délégué qui saisit appartient à la coopérative.
            ->whereColumn('users.agribusiness_id', 'agribusinesses.id');

        $campagnes = $this->campagnesDeReference();

        if (empty($campagnes)) {
            // Aucune campagne de référence : on affiche 0, on n'additionne pas
            // toutes les campagnes confondues. C'est ce que renvoyait la méthode
            // d'origine (« return 0 ») dans le même cas.
            return $poids->whereRaw('1 = 0');
        }

        return $poids->whereIn('purchases.year_id', $campagnes);
    }

    /**
     * Les campagnes servant de référence à la quantité achetée, résolues UNE SEULE
     * FOIS par affichage. L'ancienne colonne refaisait cette résolution à chaque
     * ligne : dix requêtes pour une valeur identique dix fois.
     *
     * La règle est reprise à l'identique de Agribusiness::agribusinessBuyQuery() :
     *
     *   - spéculation « tout » : toutes les campagnes en cours (state = 1) ;
     *   - une campagne explicitement choisie en session : celle-là ;
     *   - sinon : la campagne en cours de la spéculation « Cacao », par défaut.
     *
     * @return string[]
     */
    private function campagnesDeReference(): array
    {
        if ($this->campagnesResolues) {
            return $this->campagnes;
        }

        if (session()->get('speculation_id') === 'tout') {
            $this->campagnes = Year::where('state', 1)->pluck('id')->all();
        } else {
            $yearId = session()->get('year_id');

            // ⚠️ Le « === 0 » est volontaire et vient du code d'origine : la session
            // porte parfois 0 pour dire « aucune campagne choisie », valeur qu'un
            // simple test de nullité laisserait passer comme un identifiant.
            if ($yearId === 0 || is_null($yearId)) {
                $yearId = Year::where('state', 1)
                    ->where('speculation_id', Speculation::where('speculation_name', 'Cacao')->value('id'))
                    ->value('id');
            }

            $this->campagnes = $yearId ? [$yearId] : [];
        }

        $this->campagnesResolues = true;

        return $this->campagnes;
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES
    // ------------------------------------------------------------------------

    /**
     * La recherche générale.
     *
     * ⚠️ **TOUT LE BLOC VIT DANS UN GROUPE** (« where(function … ) »). Sans lui, le
     * premier « orWhere » annule le cloisonnement posé plus haut — AND lie plus
     * fort que OR — et la liste montre les coopératives des autres délégations,
     * sans la moindre erreur visible. AgribusinessTableTest garde cette porte.
     *
     * ----------------------------------------------------------------------------
     *  POURQUOI « %terme% » EST CONSERVÉ ICI, ALORS QU'IL EST PROSCRIT AILLEURS
     * ----------------------------------------------------------------------------
     *
     * Farmer\FarmerTable impose la recherche par PRÉFIXE (« terme% ») : un joker en
     * tête interdit à la base d'utiliser un index, ce qui est rédhibitoire sur une
     * table de plus d'un million de producteurs.
     *
     * Cet écran n'est pas dans ce cas. Les coopératives se comptent en milliers, et
     * leurs noms sont longs et très préfixés — « COOPERATIVE AGRICOLE DE … » —, si
     * bien que chercher un mot au MILIEU du nom est l'usage normal. Passer en
     * préfixe casserait la recherche des utilisateurs pour un gain invisible à
     * cette volumétrie. C'est un arbitrage, pas un oubli.
     *
     * La délégation, elle, est une entité LIÉE : ses identifiants sont résolus en
     * une requête indexée, puis filtrés par clé étrangère. Un « orWhereHas » ici
     * produirait une sous-requête corrélée réévaluée pour CHAQUE coopérative.
     */
    private function applySearchFilters(Builder $query): void
    {
        $search = $this->getFilter('search');

        if (! $search) {
            return;
        }

        $contient = '%' . $search . '%';

        $delegationIds = Delegation::where('delegation_name', 'like', $contient)
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('id');

        $query->where(function (Builder $q) use ($search, $contient, $delegationIds) {
            /**
             * La référence s'affiche « SC000123 ». L'utilisateur tape indifféremment
             * la référence complète ou seulement les chiffres : on recolle le « SC »
             * devant dans le second cas. Recherche par PRÉFIXE dans les deux cas —
             * une référence se lit du début, et la colonne est indexée (unique).
             */
            $reference = str_starts_with($search, 'SC') ? $search : 'SC' . $search;

            $q->where('agribusinesses.reference', 'like', $reference . '%')
                ->orWhere('agribusinesses.name', 'like', $contient)
                ->orWhere('agribusinesses.sigle', 'like', $contient)
                ->orWhere('agribusinesses.city', 'like', $contient)
                ->orWhere('agribusinesses.departement', 'like', $contient)
                ->orWhere('agribusinesses.address', 'like', $contient)
                ->orWhere('agribusinesses.sms_amount', 'like', $contient);

            // Le numéro est comparé sans séparateur : il est stocké ainsi, et
            // « 07 00 00 » ne trouverait jamais rien autrement.
            $telephone = str_replace(' ', '', $search);

            if ($telephone !== '') {
                $q->orWhere('agribusinesses.phone', 'like', $telephone . '%');
            }

            if ($delegationIds->isNotEmpty()) {
                $q->orWhereIn('agribusinesses.delegation_id', $delegationIds);
            }
        });
    }

    /** Les deux filtres de date du socle (« Date de début » / « Date de fin »). */
    private function applyDateFilters(Builder $query): void
    {
        $query->when(
            $this->getFilter('start_date'),
            fn (Builder $q, $debut) => $q->whereDate('agribusinesses.created_at', '>=', $debut)
        )->when(
            $this->getFilter('end_date'),
            fn (Builder $q, $fin) => $q->whereDate('agribusinesses.created_at', '<=', $fin)
        );
    }

    /**
     * Plafond du nombre d'identifiants résolus en amont lors d'une recherche.
     *
     * SQL Server refuse au-delà de 2100 paramètres dans une requête. On reste très
     * en dessous : au-delà de 300 délégations correspondantes, le terme saisi est
     * de toute façon trop vague pour être utile.
     */
    private const PLAFOND_IDS_RECHERCHE = 300;
}
