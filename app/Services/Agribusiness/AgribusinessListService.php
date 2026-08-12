<?php

namespace App\Services\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LA REQUÊTE DE LA LISTE DES COOPÉRATIVES
 * ============================================================================
 *
 * Cette classe répond à une seule question : **quelles coopératives cet
 * utilisateur a-t-il le droit de voir, et avec quelles valeurs ?** Elle rend un
 * « Builder » Eloquent, c'est-à-dire une requête PRÊTE mais PAS ENCORE EXÉCUTÉE :
 * c'est l'appelant qui décide de la paginer, de la trier ou de la parcourir.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE LOGIQUE N'EST PLUS DANS LE COMPOSANT LIVEWIRE
 * ----------------------------------------------------------------------------
 *
 * Elle vivait dans Http\Livewire\Agribusiness\AgribusinessTable, mêlée à
 * l'affichage — les colonnes, le HTML des cellules, les filtres de l'écran.
 * Trois inconvénients concrets, pas théoriques :
 *
 *  1. **On ne pouvait pas s'en servir ailleurs.** Les exports Excel des
 *     coopératives refont aujourd'hui leur propre requête, à la main, dans les
 *     jobs — d'où des écarts entre ce que l'écran montre et ce que le fichier
 *     contient. Avec une source de vérité unique, ce risque disparaît.
 *
 *  2. **On ne pouvait pas la tester sans Livewire.** Il fallait monter un
 *     composant, donc une session, donc un utilisateur connecté, pour vérifier
 *     une règle de cloisonnement. Voir AgribusinessListServiceTest : la même
 *     règle s'y vérifie en trois lignes.
 *
 *  3. **On ne voyait plus les règles métier.** Elles étaient noyées entre deux
 *     blocs de HTML.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CETTE CLASSE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * Tout ce dont elle a besoin lui est REMIS à la construction. C'est délibéré, et
 * c'est la convention déjà suivie par StatsService dans ce dépôt : l'appelant
 * (le composant, un job, une commande) lit la session et l'authentification, le
 * service ne connaît que des valeurs.
 *
 * Ce que ça change, très concrètement : un job de queue n'a NI session NI
 * utilisateur connecté. Une classe qui appelle « session() » ou « auth() » y
 * renvoie silencieusement null et produit des résultats faux. Celle-ci ne peut
 * pas : sans valeurs, elle ne se construit pas.
 */
class AgribusinessListService
{
    /**
     * Le préfixe des références de coopérative.
     *
     * ⚠️ Il n'est PAS décoratif. La table « agribusinesses » héberge aussi les
     * ACHETEURS, listés par un autre écran (Buyer\BuyerTable) : c'est ce préfixe,
     * et lui seul, qui sépare les deux populations. Le retirer ferait apparaître
     * les acheteurs parmi les coopératives sans la moindre erreur visible.
     */
    public const PREFIXE_REFERENCE = 'SC';

    /**
     * Plafond du nombre d'identifiants résolus en amont lors d'une recherche.
     *
     * SQL Server refuse au-delà de 2100 paramètres dans une requête. On reste très
     * en dessous : au-delà de 300 délégations correspondantes, le terme saisi est
     * de toute façon trop vague pour être utile.
     */
    private const PLAFOND_IDS_RECHERCHE = 300;

    /** L'utilisateur dont on calcule le périmètre. */
    private $user;

    /** La délégation « consultée », si l'application en impose une. */
    private $delegationId;

    /** La spéculation choisie : un identifiant, la chaîne « tout », ou null. */
    private $speculationId;

    /** La campagne explicitement choisie, si l'utilisateur en a fixé une. */
    private $yearId;

    /**
     * Les campagnes de référence, résolues UNE SEULE FOIS (voir campagnes()).
     *
     * null = pas encore résolues. Un tableau vide est une réponse légitime et
     * différente : « aucune campagne ne correspond ». Les confondre relancerait la
     * résolution à chaque appel, ce qui est précisément ce qu'on évite ici.
     *
     * @var string[]|null
     */
    private $campagnes = null;

    /**
     * @param User        $user          L'utilisateur dont on calcule le périmètre.
     * @param string|null $delegationId  La délégation consultée (session « delegation_id »).
     * @param string|null $speculationId La spéculation choisie (session « speculation_id »), ou « tout ».
     * @param mixed       $yearId        La campagne choisie (session « year_id »), 0 ou null si aucune.
     */
    public function __construct(User $user, $delegationId = null, $speculationId = null, $yearId = null)
    {
        $this->user = $user;
        $this->delegationId = $delegationId;
        $this->speculationId = $speculationId;
        $this->yearId = $yearId;
    }

    // ------------------------------------------------------------------------
    // LE POINT D'ENTRÉE
    // ------------------------------------------------------------------------

    /**
     * La requête de la liste : cloisonnée, puis filtrée.
     *
     * ⚠️ L'ORDRE DES DEUX ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN. Le cloisonnement
     * D'ABORD, les critères ensuite — et ces derniers toujours enfermés dans un
     * groupe (voir appliquerRecherche()).
     *
     * @param array $criteres Clés reconnues : « search », « start_date »,
     *                        « end_date », « delegation_filter ». Une clé absente
     *                        ou vide ne restreint rien.
     */
    public function query(array $criteres = []): Builder
    {
        $query = $this->requeteCloisonnee($criteres['delegation_filter'] ?? null);

        $this->appliquerRecherche($query, $criteres['search'] ?? null);
        $this->appliquerDates($query, $criteres['start_date'] ?? null, $criteres['end_date'] ?? null);

        return $query;
    }

    // ------------------------------------------------------------------------
    // 🔐 LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /**
     * 🔐 QUI A LE DROIT DE VOIR QUELLES COOPÉRATIVES.
     *
     * Trois cas, dans cet ordre :
     *
     *   1. Profil global (administrateur, développeur, agent Panelys) ET aucune
     *      délégation imposée : il voit tout, et peut restreindre lui-même avec le
     *      filtre « Délégation ».
     *   2. Une délégation est déterminable : il ne voit qu'elle.
     *   3. Aucune délégation déterminable : il ne voit RIEN.
     *
     * ⚠️ Bien lire le cas 2 : il borne à une DÉLÉGATION, pas à une coopérative. Un
     * utilisateur de coopérative voit donc toutes les coopératives de sa
     * délégation, pas seulement la sienne. C'est le comportement d'origine,
     * conservé tel quel — le restreindre serait une décision métier, pas un effet
     * de bord de refactorisation.
     *
     * ⚠️ Le cas 3 FERME. Un cloisonnement qui échoue ne doit jamais s'ouvrir « par
     * défaut » : mieux vaut une liste vide, qu'on remarque, qu'une liste complète,
     * qu'on ne remarque pas.
     */
    private function requeteCloisonnee($delegationChoisie = null): Builder
    {
        $query = $this->requeteDeBase();

        $delegationId = $this->delegationId;

        if ($this->voitToutesLesDelegations() && empty($delegationId)) {
            return $query->when(
                $delegationChoisie,
                function (Builder $q, $id) {
                    return $q->where('agribusinesses.delegation_id', $id);
                }
            );
        }

        if (empty($delegationId)) {
            // ⚠️ « optional() » n'est pas de la coquetterie : un compte sans
            // délégation rattachée provoquait ici un « property id on null », donc
            // une page blanche plutôt qu'un message.
            $delegationId = optional($this->user->delegation)->id;
        }

        if (empty($delegationId)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('agribusinesses.delegation_id', $delegationId);
    }

    /** Les trois profils qui voient au-delà de leur propre délégation. */
    private function voitToutesLesDelegations(): bool
    {
        return $this->user->isAdmin()
            || $this->user->isDeveloper()
            || $this->user->isPanelysAgent();
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE DE BASE ET SES VALEURS CALCULÉES
    // ------------------------------------------------------------------------

    /**
     * Les coopératives, plus les deux valeurs que la base calcule pour nous.
     *
     * ⚠️ ON NE PRÉCHARGE AUCUNE RELATION, ET C'EST VOULU. La version d'origine
     * faisait « with(['delegation', 'users']) » : « delegation » est remplacée par
     * une sous-requête, et « users » n'était lue par aucune colonne ni aucune vue
     * — on chargeait donc en mémoire tous les utilisateurs de chaque coopérative
     * affichée, pour rien.
     */
    private function requeteDeBase(): Builder
    {
        return Agribusiness::query()
            ->where('reference', 'like', self::PREFIXE_REFERENCE . '%')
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
             * c'est AgribusinessTable::applySorting() qui le retire et le repose EN
             * DERNIER, pour que le tri demandé passe en premier tout en gardant un
             * départage. Lire cette méthode avant d'ajouter un orderBy() ici.
             */
            ->orderByDesc('agribusinesses.created_at');
    }

    /**
     * Le nom de la délégation, remonté par la requête plutôt que par la relation.
     *
     * Une coopérative appartient à AU PLUS une délégation, d'où le « limit(1) » :
     * une sous-requête scalaire, que la base évalue pour les seules lignes
     * demandées. Une coopérative sans délégation donne NULL, donc une cellule
     * vide — et non l'erreur fatale que produisait « $row->delegation->… ».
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
     * les seules lignes demandées, en un aller-retour.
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
     * Les campagnes servant de référence à la quantité achetée, résolues UNE SEULE
     * FOIS. La colonne d'origine refaisait cette résolution à chaque ligne : dix
     * requêtes pour une valeur identique dix fois.
     *
     * La règle est reprise à l'identique de Agribusiness::agribusinessBuyQuery() :
     *
     *   - spéculation « tout » : toutes les campagnes en cours (state = 1) ;
     *   - une campagne explicitement choisie : celle-là ;
     *   - sinon : la campagne en cours de la spéculation « Cacao », par défaut.
     *
     * Publique parce qu'elle se vérifie et se réutilise seule : c'est la règle qui
     * décide QUELS ACHATS COMPTENT, et elle mérite d'être lisible sans dérouler
     * une requête SQL.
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

    // ------------------------------------------------------------------------
    // LES CRITÈRES
    // ------------------------------------------------------------------------

    /**
     * La recherche générale.
     *
     * ⚠️ **TOUT LE BLOC VIT DANS UN GROUPE** (« where(function … ) »). Sans lui, le
     * premier « orWhere » annule le cloisonnement posé plus haut — en SQL, AND lie
     * plus fort que OR — et la liste montre les coopératives des autres
     * délégations, sans la moindre erreur visible. AgribusinessTableTest et
     * AgribusinessListServiceTest gardent tous deux cette porte.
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
     */
    private function appliquerRecherche(Builder $query, $recherche): void
    {
        if (! $recherche) {
            return;
        }

        $contient = '%' . $recherche . '%';

        // La délégation est une entité LIÉE : ses identifiants sont résolus en une
        // requête indexée, puis filtrés par clé étrangère. Un « orWhereHas » ici
        // produirait une sous-requête corrélée réévaluée pour CHAQUE coopérative.
        $delegationIds = Delegation::where('delegation_name', 'like', $contient)
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('id');

        $query->where(function (Builder $q) use ($recherche, $contient, $delegationIds) {
            /**
             * La référence s'affiche « SC000123 ». L'utilisateur tape indifféremment
             * la référence complète ou seulement les chiffres : on recolle le
             * préfixe dans le second cas. Recherche par PRÉFIXE dans les deux cas —
             * une référence se lit du début, et la colonne est indexée (unique).
             */
            $reference = strpos($recherche, self::PREFIXE_REFERENCE) === 0
                ? $recherche
                : self::PREFIXE_REFERENCE . $recherche;

            $q->where('agribusinesses.reference', 'like', $reference . '%')
                ->orWhere('agribusinesses.name', 'like', $contient)
                ->orWhere('agribusinesses.sigle', 'like', $contient)
                ->orWhere('agribusinesses.city', 'like', $contient)
                ->orWhere('agribusinesses.departement', 'like', $contient)
                ->orWhere('agribusinesses.address', 'like', $contient)
                ->orWhere('agribusinesses.sms_amount', 'like', $contient);

            // Le numéro est comparé sans séparateur : il est stocké ainsi, et
            // « 07 00 00 » ne trouverait jamais rien autrement.
            $telephone = str_replace(' ', '', $recherche);

            if ($telephone !== '') {
                $q->orWhere('agribusinesses.phone', 'like', $telephone . '%');
            }

            if ($delegationIds->isNotEmpty()) {
                $q->orWhereIn('agribusinesses.delegation_id', $delegationIds);
            }
        });
    }

    /** Les deux bornes de date, sur la date de création de la coopérative. */
    private function appliquerDates(Builder $query, $debut, $fin): void
    {
        if ($debut) {
            $query->whereDate('agribusinesses.created_at', '>=', $debut);
        }

        if ($fin) {
            $query->whereDate('agribusinesses.created_at', '<=', $fin);
        }
    }
}
