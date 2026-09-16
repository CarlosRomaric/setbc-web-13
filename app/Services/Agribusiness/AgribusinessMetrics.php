<?php

namespace App\Services\Agribusiness;

use App\Models\Speculation;
use App\Models\Year;
use App\Support\CampagnePeriode;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LES VALEURS CALCULÉES D'UNE COOPÉRATIVE
 * ============================================================================
 *
 * Cette classe ne rend jamais un nombre. Elle rend des **MORCEAUX DE REQUÊTE**,
 * de deux sortes, et la distinction commande tout ce fichier :
 *
 *  - des **SOUS-REQUÊTES DE SELECT** (delegationName, agreementFlag, les deux
 *    moitiés du stock), que la base n'évalue que pour les lignes affichées ;
 *
 *  - des **TABLES DÉRIVÉES** (achatsParCooperative, chargementsParCooperative),
 *    agrégées une fois puis JOINTES par l'appelant.
 *
 * ⚠️ **ON NE CHOISIT PAS L'UNE OU L'AUTRE PAR GOÛT.** Une sous-requête corrélée
 * n'est évaluée que pour la page — parfait tant qu'on se contente de l'AFFICHER.
 * Mais dès qu'on TRIE ou qu'on FILTRE dessus, la base doit l'évaluer pour toutes
 * les coopératives avant d'ordonner : sur plusieurs milliers de lignes, c'est
 * autant de parcours de `purchases` + `purchase_items`. Le tri « quantité
 * achetée décroissante » et le filtre « Active / Inactive » sont précisément dans
 * ce cas — d'où la table dérivée.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DES SOUS-REQUÊTES, ET PAS DE BONNES VIEILLES FONCTIONS
 * ----------------------------------------------------------------------------
 *
 * Parce qu'une fonction qui rend un nombre doit être appelée UNE FOIS PAR
 * COOPÉRATIVE. C'est ce que faisaient Agribusiness::agribusinessBuyQuery() et
 * Stock::agribusinessVerifiedStockQuery(), et cela coûtait à peu près huit
 * requêtes par ligne :
 *
 *      agribusinessBuyQuery()            -> la spéculation, la campagne, puis le SUM
 *      agribusinessVerifiedStockQuery()  -> la coopérative (déjà connue !), les
 *                                           délégués, leur SUM, les ADG, leur SUM
 *
 * Sur l'écran, borné à dix lignes, cela restait invisible. **L'export, lui,
 * n'est pas paginé** : il traverse tout le périmètre de l'utilisateur. Sur
 * quelques milliers de coopératives, on parlait de dizaines de milliers de
 * requêtes pour un seul fichier.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CETTE CLASSE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * On lui REMET la spéculation et la campagne. C'est ce qui permet de s'en servir
 * depuis un job de queue — lequel n'a ni session ni utilisateur connecté, si
 * bien qu'un « session() » y renvoie silencieusement null et fausse le calcul
 * sans lever la moindre erreur. C'est très exactement le défaut qu'avait
 * l'export : il retombait toujours sur le Cacao, quelle que soit la spéculation
 * choisie à l'écran.
 *
 * Les deux appelants sont AgribusinessListService (l'écran) et
 * AgribusinessExportService (le fichier). Qu'ils partagent cette classe est le
 * seul moyen d'assurer que l'écran et le fichier affichent le MÊME chiffre.
 */
class AgribusinessMetrics
{
    /** La spéculation choisie : un identifiant, la chaîne « tout », ou null. */
    private $speculationId;

    /** La campagne explicitement choisie, si l'utilisateur en a fixé une. */
    private $yearId;

    /**
     * Les campagnes de référence, résolues UNE SEULE FOIS (voir campagnes()).
     *
     * null = pas encore résolues. Un tableau vide est une réponse légitime et
     * différente : « aucune campagne ne correspond ». Les confondre relancerait
     * la résolution à chaque appel, ce qui est précisément ce qu'on évite ici.
     *
     * @var string[]|null
     */
    private $campagnes = null;

    /**
     * ============================================================================
     *  LA CAMPAGNE ET LA PÉRIODE CHOISIES À L'ÉCRAN — QUAND IL Y EN A UNE
     * ============================================================================
     *
     * ⚠️ **ELLE PRIME SUR TOUT LE RESTE.** Quand elle est donnée, c'est elle qui
     * décide des campagnes de référence, et elle ajoute des bornes de DATE que
     * les métriques d'origine n'avaient pas.
     *
     * Elle est FACULTATIVE, et ce n'est pas une commodité : les appelants
     * historiques (l'export des coopératives, les écrans qui ne proposent pas
     * encore de campagne) passent toujours par « speculationId / yearId », avec
     * la règle « tout = toutes les campagnes en cours ». Leur imposer une
     * campagne unique changerait leurs chiffres sans que personne l'ait demandé.
     *
     * @var CampagnePeriode|null
     */
    private $periode;

    /**
     * @param string|null          $speculationId La spéculation choisie, ou « tout ».
     * @param mixed                $yearId        La campagne choisie, 0 ou null si aucune.
     * @param CampagnePeriode|null $periode       La campagne ET la période de l'écran.
     */
    public function __construct($speculationId = null, $yearId = null, ?CampagnePeriode $periode = null)
    {
        $this->speculationId = $speculationId;
        $this->yearId = $yearId;
        $this->periode = $periode;
    }

    /**
     * Les campagnes servant de référence à la quantité achetée, résolues UNE
     * SEULE FOIS.
     *
     * La règle est reprise à l'identique de Agribusiness::agribusinessBuyQuery() :
     *
     *   - spéculation « tout » : toutes les campagnes en cours (state = 1) ;
     *   - une campagne explicitement choisie : celle-là ;
     *   - sinon : la campagne en cours de la spéculation « Cacao », par défaut.
     *
     * @return string[]
     */
    public function campagnes(): array
    {
        if ($this->campagnes !== null) {
            return $this->campagnes;
        }

        // ⚠️ La campagne explicitement choisie à l'écran prime sur la règle
        // historique « tout = toutes les campagnes en cours ». Sans cela, le
        // filtre « Campagne » du menu Coopératives n'aurait aucun effet sur les
        // chiffres, seulement sur la liste — l'écart le plus insidieux qui soit.
        if ($this->periode && $this->periode->campagneId()) {
            return $this->campagnes = [$this->periode->campagneId()];
        }

        if ($this->speculationId === 'tout') {
            $this->campagnes = Year::enCours()->pluck('id')->all();

            return $this->campagnes;
        }

        $yearId = $this->yearId;

        // ⚠️ Le « === 0 » est volontaire et vient du code d'origine : la session
        // porte parfois 0 pour dire « aucune campagne choisie », valeur qu'un
        // simple test de nullité laisserait passer comme un identifiant.
        if ($yearId === 0 || is_null($yearId)) {
            $yearId = Year::enCours()
                ->where('speculation_id', Speculation::where('speculation_name', 'Cacao')->value('id'))
                ->value('id');
        }

        $this->campagnes = $yearId ? [$yearId] : [];

        return $this->campagnes;
    }

    /**
     * Le nom de la délégation de la coopérative.
     *
     * Une coopérative appartient à AU PLUS une délégation, d'où le « limit(1) ».
     *
     * ⚠️ C'est ce qui remplace « $row->delegation->delegation_name ». Cette
     * écriture-là n'était pas seulement coûteuse, elle était FATALE :
     * « agribusinesses.delegation_id » est nullable en base, et une seule
     * coopérative sans délégation faisait échouer le rendu de l'écran entier
     * comme l'exécution du job d'export. Ici, l'absence donne simplement NULL.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function delegationName()
    {
        return DB::table('delegations')
            ->select('delegations.delegation_name')
            ->whereColumn('delegations.id', 'agribusinesses.delegation_id')
            ->limit(1);
    }

    /**
     * ============================================================================
     *  LES ACHATS, AGRÉGÉS PAR COOPÉRATIVE — UNE TABLE DÉRIVÉE, PAS UNE
     *  SOUS-REQUÊTE PAR LIGNE
     * ============================================================================
     *
     * Elle rend UNE ligne par coopérative ayant acheté sur le périmètre, avec sa
     * quantité achetée et son nombre de producteurs actifs. L'appelant la joint
     * (LEFT JOIN) à « agribusinesses ».
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ POURQUOI PAS UNE SOUS-REQUÊTE CORRÉLÉE, COMME AVANT
     * ----------------------------------------------------------------------------
     *
     * Parce que l'écran doit maintenant TRIER PAR QUANTITÉ ACHETÉE DÉCROISSANTE.
     * Une sous-requête corrélée dans le SELECT n'est évaluée que pour les lignes
     * rendues — dix, sur une page. Mais dès qu'on trie dessus, **la base doit
     * l'évaluer pour TOUTES les coopératives avant de pouvoir ordonner** : sur
     * plusieurs milliers de coopératives, c'est autant de parcours de
     * `purchases` + `purchase_items` que de lignes.
     *
     * Agrégée une fois et jointe, la même information coûte UN passage sur les
     * achats de la campagne (305 000 en production), regroupés en quelques
     * milliers de lignes. Le tri porte ensuite sur une colonne déjà calculée.
     *
     * ⚠️ Et c'est la MÊME table dérivée qui sert au filtre « Active / Inactive » :
     * « active » n'est pas un statut du compte mais « a acheté sur le périmètre ».
     * Une seule définition, un seul calcul, aucun moyen qu'ils divergent.
     *
     * ----------------------------------------------------------------------------
     *  LES DEUX VALEURS
     * ----------------------------------------------------------------------------
     *
     * - `purchased_weight` : le poids des sacs, en KILOGRAMMES
     *   (`purchase_items.weight` est stocké en kg).
     * - `active_farmers` : les producteurs DISTINCTS ayant vendu.
     *
     * ⚠️ COUNT(DISTINCT …) et non COUNT(*) : un producteur qui vend vingt fois
     * reste UN producteur. C'est l'erreur la plus facile à commettre ici, et la
     * plus difficile à repérer — le chiffre reste plausible.
     *
     * ⚠️ Le chemin de jointure est celui d'origine : agribusinesses -> users ->
     * purchases -> purchase_items. C'est l'UTILISATEUR qui rattache l'achat à la
     * coopérative — le délégué qui saisit appartient à la coopérative. Ne pas le
     * remplacer par une colonne « agribusiness_id » sur l'achat : il n'y en a pas.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function achatsParCooperative()
    {
        $achats = DB::table('purchases')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->join('purchase_items', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->select('users.agribusiness_id')
            ->selectRaw('COALESCE(SUM(purchase_items.weight), 0) AS purchased_weight')
            ->selectRaw('COUNT(DISTINCT purchases.farmer_id) AS active_farmers')
            ->whereNotNull('users.agribusiness_id')
            ->groupBy('users.agribusiness_id');

        return $this->bornerAuxAchats($achats);
    }

    /**
     * ============================================================================
     *  LES CHARGEMENTS, AGRÉGÉS PAR COOPÉRATIVE
     * ============================================================================
     *
     * ⚠️ **ELLE SOMME `chargement_items.weight`, ET SURTOUT PAS
     * `chargements.load_quantity`.** Cette dernière colonne est un total
     * dénormalisé qui n'est tenu à jour QUE par le chemin mobile
     * (Jobs\StoreChargementJob) : le back-office l'initialise à zéro
     * (Livewire\Chargement\CreateChargement) et **ne la met jamais à jour** quand
     * on ajoute des sacs (Livewire\ChargementItem\CreateChargementItem se
     * contente d'enregistrer la ligne). Il existe même une commande de
     * rattrapage, updateChargementLoadQuantity, écrite pour recoller un cas à la
     * main.
     *
     * S'en servir ferait donc apparaître à zéro toute coopérative dont les
     * chargements ont été saisis depuis le site — sans la moindre erreur
     * visible. Les écrans de chargement l'ont d'ailleurs compris avant nous :
     * ils affichent tous « $chargement->chargementItems->sum('weight') », et
     * l'export des chargements fait de même.
     *
     * ⚠️ Ne pas confondre avec loadedWeight(), plus bas, qui sert au calcul du
     * STOCK de l'export et garde `load_quantity` pour ne pas changer un chiffre
     * déjà diffusé. Les deux coexistent volontairement.
     *
     * Unité : le KILOGRAMME, comme `purchase_items.weight`.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function chargementsParCooperative()
    {
        $chargements = DB::table('chargements')
            ->join('users', 'users.id', '=', 'chargements.user_id')
            ->join('chargement_items', 'chargement_items.chargement_id', '=', 'chargements.id')
            ->select('users.agribusiness_id')
            ->selectRaw('COALESCE(SUM(chargement_items.weight), 0) AS loaded_weight')
            ->whereNotNull('users.agribusiness_id')
            ->groupBy('users.agribusiness_id');

        return $this->bornerAuxChargements($chargements);
    }

    /**
     * ============================================================================
     *  L'AGRÉMENT DU CONSEIL, POUR LA CAMPAGNE CHOISIE
     * ============================================================================
     *
     * Rend 1 si la coopérative est agréée pour cette campagne, 0 sinon.
     *
     * ⚠️ **PRÉSENTE DANS SETBC ≠ AGRÉÉE.** Une coopérative peut exister depuis
     * des années, avoir été agréée en 2024-2025 et ne plus l'être en 2025-2026.
     * La question se pose donc TOUJOURS par campagne.
     *
     * ⚠️ Le critère est `date_agrement` RENSEIGNÉE, et rien d'autre. Surtout PAS
     * `validation_agrement` malgré son nom : il vaut 1 dès le DÉPÔT de la
     * demande, et compterait donc comme agréées les coopératives qui attendent
     * encore une décision. C'est la même définition qu'AgrementMiroir, et il n'y
     * en a qu'une.
     *
     * ⚠️ `cam_code` est l'ANNÉE COMPLÈTE du Conseil (2025 pour la campagne
     * 2025-2026), quand `years.ccc_id` vaut 25 : la correspondance est
     * `cam_code = 2000 + ccc_id`. Se tromper de sens ferait chercher une campagne
     * inexistante et déclarerait TOUT LE MONDE non agréé, sans erreur.
     *
     * ⚠️ **UN MIROIR VIDE N'EST PAS « PERSONNE N'EST AGRÉÉ ».** C'est
     * « l'import n'a pas tourné ». L'appelant doit le vérifier avant de tirer
     * la moindre conséquence d'un 0 — voir AgribusinessListService, qui refuse
     * alors de proposer le filtre.
     *
     * @return \Illuminate\Database\Query\Builder|null null si la campagne du
     *         Conseil n'est pas connue.
     */
    public function agreementFlag()
    {
        $campagneCcc = $this->periode ? $this->periode->campagneCcc() : null;

        if (! $campagneCcc) {
            return null;
        }

        return DB::table('ccc_agrement_states')
            ->selectRaw('COUNT(*)')
            ->whereColumn('ccc_agrement_states.code_op', 'agribusinesses.reference')
            ->where('ccc_agrement_states.cam_code', '=', $campagneCcc)
            ->whereNotNull('ccc_agrement_states.date_agrement');
    }

    // ------------------------------------------------------------------------
    // LE BORNAGE COMMUN
    // ------------------------------------------------------------------------

    /**
     * Borne une sous-requête sur « purchases » à la campagne et à la période.
     *
     * ⚠️ Écrit UNE SEULE FOIS pour les trois métriques qui en dépendent. Trois
     * copies d'une règle de dates finissent toujours par diverger, et c'est
     * celle qu'on oublie qui ment.
     *
     * @param \Illuminate\Database\Query\Builder $query
     * @return \Illuminate\Database\Query\Builder
     */
    private function bornerAuxAchats($query)
    {
        $campagnes = $this->campagnes();

        if (empty($campagnes)) {
            // Aucune campagne de référence : on affiche 0, on n'additionne pas
            // toutes les campagnes confondues. C'est ce que renvoyait la méthode
            // d'origine (« return 0 ») dans le même cas.
            return $query->whereRaw('1 = 0');
        }

        $query->whereIn('purchases.year_id', $campagnes);

        // ⚠️ La période peut ne poser AUCUNE borne, et ce n'est pas un oubli :
        // quand elle couvre toute la campagne, les achats que l'horloge des
        // terminaux a antidatés doivent rester comptés. Voir CampagnePeriode.
        if ($this->periode) {
            $this->periode->appliquerA($query, 'purchases.created_at');
        }

        return $query;
    }

    /**
     * Le même bornage, pour une sous-requête sur « chargements ».
     *
     * ⚠️ LES BORNES PORTENT SUR « created_at », PAS SUR LA COLONNE « date ».
     * C'est la convention déjà retenue par ChargementListService : « date » est
     * la date d'enlèvement ANNONCÉE, « created_at » celle de la saisie. En
     * choisir une autre ici donnerait deux écrans qui ne comptent pas la même
     * chose pour la même période.
     *
     * @param \Illuminate\Database\Query\Builder $query
     * @return \Illuminate\Database\Query\Builder
     */
    private function bornerAuxChargements($query)
    {
        $campagnes = $this->campagnes();

        if (empty($campagnes)) {
            return $query->whereRaw('1 = 0');
        }

        $query->whereIn('chargements.year_id', $campagnes);

        if ($this->periode) {
            $this->periode->appliquerA($query, 'chargements.created_at');
        }

        return $query;
    }

    /**
     * ============================================================================
     *  LES DEUX MOITIÉS DU STOCK
     * ============================================================================
     *
     * Le stock affiché par l'export est une SOUSTRACTION :
     *
     *      stock = ce que les DÉLÉGUÉS ont acheté  −  ce que les ADG ont chargé
     *
     * Elle se fait en PHP, à partir de ces deux colonnes, plutôt qu'en SQL. Deux
     * raisons : une soustraction de deux sous-requêtes dans un même SELECT est
     * pénible à écrire correctement avec les paramètres liés, et surtout les deux
     * moitiés sont plus faciles à vérifier séparément quand un chiffre surprend.
     *
     * ⚠️ CE TOTAL N'EST BORNÉ PAR AUCUNE CAMPAGNE. C'est le comportement de
     * Stock::agribusinessVerifiedStockQuery(), reproduit tel quel : le stock est
     * un cumul depuis toujours, là où la quantité achetée porte sur la campagne.
     * C'est déroutant, mais c'est ce que le fichier contenait déjà — le changer
     * serait une décision métier, pas un effet de bord de refactorisation.
     *
     * ⚠️ Le type est comparé en minuscules (« delegue ») d'un côté et en
     * majuscules (« ADG ») de l'autre. C'est écrit ainsi dans le code d'origine et
     * on n'y touche pas : les bases du projet comparent les chaînes sans tenir
     * compte de la casse, mais une collation sensible à la casse ferait de cette
     * « harmonisation » un changement de résultat.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function boughtWeight()
    {
        return DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->selectRaw('COALESCE(SUM(purchase_items.weight), 0)')
            ->where('users.type', 'delegue')
            ->whereColumn('users.agribusiness_id', 'agribusinesses.id');
    }

    /**
     * La seconde moitié du stock : ce que les ADG de la coopérative ont chargé.
     * Voir boughtWeight() pour la règle complète.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function loadedWeight()
    {
        return DB::table('chargements')
            ->join('users', 'users.id', '=', 'chargements.user_id')
            ->selectRaw('COALESCE(SUM(chargements.load_quantity), 0)')
            ->where('users.type', 'ADG')
            ->whereColumn('users.agribusiness_id', 'agribusinesses.id');
    }
}
