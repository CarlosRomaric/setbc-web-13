<?php

namespace App\Services\Agribusiness;

use App\Models\Speculation;
use App\Models\Year;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LES VALEURS CALCULÉES D'UNE COOPÉRATIVE
 * ============================================================================
 *
 * Cette classe ne rend jamais un nombre. Elle rend des **SOUS-REQUÊTES** : des
 * morceaux de SQL destinés à voyager dans le SELECT d'une requête sur
 * « agribusinesses ». La base les évalue alors pour les seules lignes
 * demandées, en un aller-retour.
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
     * @param string|null $speculationId La spéculation choisie, ou « tout ».
     * @param mixed       $yearId        La campagne choisie, 0 ou null si aucune.
     */
    public function __construct($speculationId = null, $yearId = null)
    {
        $this->speculationId = $speculationId;
        $this->yearId = $yearId;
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

        if ($this->speculationId === 'tout') {
            $this->campagnes = Year::where('state', 1)->pluck('id')->all();

            return $this->campagnes;
        }

        $yearId = $this->yearId;

        // ⚠️ Le « === 0 » est volontaire et vient du code d'origine : la session
        // porte parfois 0 pour dire « aucune campagne choisie », valeur qu'un
        // simple test de nullité laisserait passer comme un identifiant.
        if ($yearId === 0 || is_null($yearId)) {
            $yearId = Year::where('state', 1)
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
     * La quantité achetée : le poids des sacs des achats de la coopérative, sur
     * la ou les campagnes de référence.
     *
     * Remplace Agribusiness::agribusinessBuyQuery(). Le chemin de jointure est
     * RIGOUREUSEMENT le même — agribusinesses -> users -> purchases ->
     * purchase_items — seul change le moment où la base le parcourt.
     *
     * ⚠️ Contrairement au stock ci-dessous, ce total est BORNÉ À LA CAMPAGNE. Les
     * deux colonnes n'ont donc pas la même assiette, et c'est voulu : c'était
     * déjà le cas avant. Les aligner serait une décision métier.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function purchasedWeight()
    {
        $poids = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->selectRaw('COALESCE(SUM(purchase_items.weight), 0)')
            // C'est l'UTILISATEUR qui rattache l'achat à la coopérative : le
            // délégué qui saisit appartient à la coopérative.
            ->whereColumn('users.agribusiness_id', 'agribusinesses.id');

        $campagnes = $this->campagnes();

        if (empty($campagnes)) {
            // Aucune campagne de référence : on affiche 0, on n'additionne pas
            // toutes les campagnes confondues. C'est ce que renvoyait la méthode
            // d'origine (« return 0 ») dans le même cas.
            return $poids->whereRaw('1 = 0');
        }

        return $poids->whereIn('purchases.year_id', $campagnes);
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
