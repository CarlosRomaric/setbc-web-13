<?php

namespace App\Http\Livewire\Agribusiness;

use App\Services\Agribusiness\AgribusinessListService;
use App\Support\CampagnePeriode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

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
    /**
     * ⚠️ La case de recherche du socle est masquée : Agribusiness\AdvancedAgribusinessFilter
     * la remplace, comme sur l'écran des producteurs.
     *
     * Elle balayait huit colonnes d'un coup (référence, nom, sigle, ville,
     * département, adresse, téléphone, nom de délégation). Les quatre critères
     * nommés qui la remplacent ne visent qu'une colonne chacun : plus rapide à
     * exécuter, et surtout plus prévisible pour celui qui cherche.
     */
    public bool $showSearch = false;

    protected string $pageName = 'agribusinesses';

    protected string $tableName = 'agribusinesses';

    /** Les critères nommés reçus du panneau de recherche. */
    public array $advancedFilters = [];

    protected $listeners = [
        'refreshList' => 'query',
        'triggerExport' => 'exportSelected',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetAgribusinessTable' => 'resetTable',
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

    private ?CampagnePeriode $periode = null;

    private bool $periodeResolue = false;

    /**
     * ============================================================================
     *  LA DÉLÉGATION PRÉSÉLECTIONNÉE — « CONSULTER LES COOPÉRATIVES » D'UNE DR
     * ============================================================================
     *
     * ⚠️ Elle n'est lue QU'AU MONTAGE, et posée comme VALEUR INITIALE du filtre.
     * Ensuite, c'est un filtre comme un autre : l'utilisateur le change ou le
     * retire, et l'écran redevient la liste nationale.
     *
     * C'est toute la différence avec l'ancien dispositif, qui posait la
     * délégation EN SESSION : elle restait alors collée à l'utilisateur sur tous
     * ses écrans, sans moyen de s'en défaire ni indication de ce qui se passait.
     */
    public $delegationPreselectionnee = null;

    /**
     * ============================================================================
     *  ⚠️ LE TABLEAU SÈME LUI AUSSI LA DÉLÉGATION — SINON LE PREMIER RENDU MENT
     * ============================================================================
     *
     * 🐞 Mesuré : sans cette graine, l'arrivée depuis « Consulter les
     * coopératives » affichait 714 coopératives, puis 57. Le panneau émet son
     * critère depuis son propre mount(), et un événement Livewire émis au montage
     * n'atteint le tableau QU'APRÈS le premier rendu, au premier échange avec le
     * navigateur. L'utilisateur voyait donc la liste nationale entière avant
     * qu'elle ne se réduise — et, si le JavaScript tarde ou échoue, il restait
     * dessus.
     *
     * ⚠️ SEMER ICI NE REND PAS LE FILTRE INAMOVIBLE, contrairement à ce que ce
     * commentaire a affirmé un temps. mount() ne s'exécute qu'au PREMIER
     * affichage : aux requêtes suivantes, le composant est reconstitué depuis son
     * état, et la première émission du panneau REMPLACE le tableau de critères en
     * entier. Retirer la carte et valider suffit donc à s'en défaire.
     *
     * C'est l'ancienne délégation « de session » qui était inamovible, parce
     * qu'elle était relue à chaque écran, pas posée une fois.
     */
    public function mount($delegationPreselectionnee = null)
    {
        $this->delegationPreselectionnee = $delegationPreselectionnee;

        if ($delegationPreselectionnee) {
            $this->advancedFilters['delegation_filter'] = (string) $delegationPreselectionnee;
        }
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES REÇUS DU PANNEAU
    // ------------------------------------------------------------------------

    /** Émis par Agribusiness\AdvancedAgribusinessFilter au clic sur « Valider ». */
    public function applyAdvancedFilters($filters): void
    {
        $this->advancedFilters = $filters;
        $this->setPage(1, $this->pageName);
    }

    public function resetAdvancedFilters(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1, $this->pageName);
    }

    /** Remise à zéro complète (bouton « Réinitialiser » du panneau). */
    public function resetTable(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1, $this->pageName);
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE — DÉLÉGUÉE AU SERVICE
    // ------------------------------------------------------------------------

    public function query(): Builder
    {
        return $this->service()->query($this->criteres());
    }

    /**
     * Les critères de l'écran, rassemblés EN UN SEUL ENDROIT.
     *
     * ⚠️ C'est volontaire, et c'est ce qui tient l'exigence « l'extraction
     * correspond exactement aux filtres appliqués » : la liste et la fenêtre
     * d'export lisent la même méthode. Deux listes de critères recopiées
     * finissent toujours par diverger d'une clé — celle qu'on oublie d'ajouter
     * au second endroit.
     */
    private function criteres(): array
    {
        /**
         * ⚠️ TOUT VIENT DU PANNEAU, PLUS DU MENU DÉROULANT DU SOCLE.
         *
         * Les CLÉS n'ont pas changé — delegation_filter, activity_status,
         * agrement_status — pour que le service et l'export n'aient rien à
         * apprendre. Ce sont les quatre critères nommés qui s'y ajoutent :
         * matricule, nom, sigle, departement.
         *
         * On recopie le tableau tel quel plutôt que d'énumérer les clés : une
         * clé oubliée ici serait ignorée en silence, et l'écran montrerait un
         * périmètre plus large que celui demandé. Le service ignore de son côté
         * ce qu'il ne connaît pas.
         */
        return $this->advancedFilters;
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
                session()->get('year_id'),
                $this->periode()
            );
        }

        return $this->service;
    }

    /**
     * La campagne et la période d'activité retenues.
     *
     * Par défaut, la campagne sélectionnée dans l'application (session) : l'écran
     * est donc orienté activité dès son ouverture, ce que demande le Conseil.
     *
     * ⚠️ Le repli mémorisé distingue « pas encore résolu » de « résolu à null » :
     * les confondre relancerait la résolution à chaque appel de query(), laquelle
     * est appelée plusieurs fois par rendu (les lignes, puis le comptage de la
     * pagination).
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

        $this->periodeResolue = true;

        $this->periode = CampagnePeriode::pour(
            $this->advancedFilters['year_id'] ?? null ?: session()->get('year_id'),
            $this->advancedFilters['activity_start'] ?? null,
            $this->advancedFilters['activity_end'] ?? null
        );

        return $this->periode = $this->periode->campagneId() ? $this->periode : null;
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
        $periode = $this->periode();

        $queryAgribusiness = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
            'speculation_id' => session()->get('speculation_id'),
            'year_id' => session()->get('year_id'),
            /**
             * ⚠️ LE PÉRIMÈTRE COMPLET DE L'ÉCRAN VOYAGE AVEC LE JOB — campagne,
             * période, statut d'activité, agrément, délégation.
             *
             * Sans lui, le fichier ne correspondrait pas à ce que l'utilisateur
             * avait sous les yeux, et rien ne le signalerait. Ces valeurs ne
             * peuvent être lues qu'ICI : le job s'exécute plus tard, dans un autre
             * processus, où « session() » et « auth() » ne répondent plus.
             */
            'campagne_activite' => $periode ? $periode->campagneId() : null,
            'debut_activite' => $periode ? $periode->debut() : null,
            'fin_activite' => $periode ? $periode->fin() : null,
            'criteres' => $this->criteres(),
        ];

        $this->emit('openModal', 'agribusiness.agribusiness-excel', ['queryAgribusiness' => $queryAgribusiness]);
    }

    // ------------------------------------------------------------------------
    // LES FILTRES — TOUS DANS LE PANNEAU, AUCUN DANS LE TABLEAU
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️ CE COMPOSANT NE DÉCLARE PLUS AUCUN FILTRE DE SOCLE — C'EST VOULU
     * ============================================================================
     *
     * Les six filtres — campagne, les deux dates d'activité, activité, agrément,
     * délégation régionale — vivaient dans le menu déroulant « Filtres » du
     * tableau, et la recherche générale dans sa propre case, à côté. L'utilisateur
     * avait donc DEUX endroits à penser pour une seule question, et rien à l'écran
     * ne disait que les deux se combinaient.
     *
     * Ils sont maintenant portés par Agribusiness\AdvancedAgribusinessFilter,
     * avec quatre critères nommés qui remplacent la recherche générale
     * (matricule, nom, sigle, département), et arrivent ici par
     * « applyAdvancedFilters » sous les MÊMES clés qu'avant : year_id,
     * activity_start, activity_end, activity_status, agrement_status,
     * delegation_filter. Le service et l'export n'ont donc rien à apprendre.
     *
     * ⚠️ NE PAS REDÉCLARER filters() POUR « RÉCUPÉRER » UN CRITÈRE. Le socle
     * n'affiche son menu déroulant que si filters() rend au moins une entrée
     * (voir la condition de livewire-tables::tailwind.includes.filters) : une
     * seule ligne ici et le menu revient, avec la double saisie qu'on vient de
     * supprimer.
     *
     * ⚠️ LES DEUX CRITÈRES CONDITIONNELS LE RESTENT, et c'est le panneau qui en
     * décide désormais (voir criteresProposes()) : « Délégation régionale » n'est
     * proposée qu'aux profils nationaux, et « Agrément » que si le miroir CCC
     * répond pour la campagne. Un miroir vide veut dire « l'import n'a pas
     * tourné », jamais « personne n'est agréé ».
     *
     * Le trait FiltresDeDate a disparu avec les filtres de date : il ne corrigeait
     * que la validation des dates DU SOCLE. Celles du panneau ne passent plus par
     * cleanFilters(), donc plus par le défaut PHP 8.2 qu'il contournait. Il reste
     * en place pour DelegationTable, qui en a encore besoin.
     */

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
             * ⚠️ « Agrément » n'est affichée QUE si le référentiel du Conseil
             * répond pour cette campagne. Un miroir vide veut dire « l'import n'a
             * pas tourné », pas « personne n'est agréé » : afficher « Non agréée »
             * sur toutes les lignes serait une affirmation fausse, et que rien ne
             * signalerait. La colonne absente, elle, se remarque.
             */
            ...($this->service()->agrementConnu() ? [
                Column::make('Agrément', 'agreed')
                    ->format(fn ($value) => $this->cellule(
                        ((int) $value) > 0
                            ? '<span class="text-green-700 font-semibold">Agréée</span>'
                            : '<span class="text-gray-500">Non agréée</span>'
                    )),
            ] : []),

            /**
             * ⚠️ CETTE CELLULE NE DOIT DÉCLENCHER AUCUNE REQUÊTE.
             *
             * Elle appelait « Agribusiness::agribusinessBuyQuery($id) », soit, POUR
             * CHAQUE LIGNE AFFICHÉE : une requête pour retrouver la campagne, puis un
             * SUM sur une jointure de quatre tables dont « purchase_items », l'une des
             * plus grosses de l'application. La valeur arrive désormais avec la
             * requête de la liste.
             */
            /**
             * ⚠️ CES QUATRE CELLULES NE DOIVENT DÉCLENCHER AUCUNE REQUÊTE. Les
             * valeurs arrivent par les tables dérivées jointes à la requête de la
             * liste (voir AgribusinessMetrics). Rappeler une méthode de modèle
             * dans un « format() » — même « juste pour une petite valeur » —
             * réintroduirait une requête PAR LIGNE AFFICHÉE.
             *
             * ⚠️ Unité : le KILOGRAMME, pour les deux volumes. C'est ce que
             * demande cette vue de détail, et c'est l'unité de stockage
             * (`purchase_items.weight`, `chargement_items.weight`) : aucune
             * conversion, donc aucune occasion de se tromper de facteur 1000 —
             * ce qui est déjà arrivé ailleurs dans ce tableau de bord.
             */
            Column::make('Qté achetée (Kg)', 'purchased_weight')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>'))
                ->sortable(),

            Column::make('Qté chargée (Kg)', 'loaded_weight')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>'))
                ->sortable(),

            Column::make('Producteurs actifs', 'active_farmers')
                ->format(fn ($value) => $this->cellule('<b>' . format_amount($value) . '</b>'))
                ->sortable(),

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
