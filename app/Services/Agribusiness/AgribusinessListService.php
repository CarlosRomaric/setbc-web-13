<?php

namespace App\Services\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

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

    /**
     * Les valeurs que la base calcule pour nous.
     *
     * ⚠️ PARTAGÉES AVEC L'EXPORT (AgribusinessExportService). C'est délibéré et
     * c'est même l'essentiel : tant que l'écran et le fichier passent par la même
     * classe, ils ne peuvent pas afficher deux chiffres différents pour la même
     * coopérative. Chacun refaisant sa propre requête, ils divergeaient.
     *
     * @var AgribusinessMetrics
     */
    private $metrics;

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
        $this->metrics = new AgribusinessMetrics($speculationId, $yearId);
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
     *   1. Profil NATIONAL (Conseil, administrateur, développeur, agent Panelys)
     *      ET aucune délégation imposée : il voit tout, et peut restreindre
     *      lui-même avec le filtre « Délégation ». Voir voitToutesLesDelegations().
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

    /**
     * ============================================================================
     *  LES PROFILS NATIONAUX — CEUX QUI VOIENT AU-DELÀ D'UNE DÉLÉGATION
     * ============================================================================
     *
     * ⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL.** C'est le Conseil du
     * Café-Cacao : son périmètre est le pays entier. Le profil borné à une seule
     * délégation, c'est DELEGATION.
     *
     * Les deux se ressemblent beaucoup — mêmes allures de profils de supervision,
     * et AgribusinessTable::columns() les traite d'ailleurs ENSEMBLE pour proposer
     * le lien « Consulter le tableau de bord ». Cette proximité rend la confusion
     * facile, et elle a déjà eu lieu : il ne faut PAS déduire de ce voisinage
     * qu'ils ont la même étendue.
     *
     * Le reste de l'application dit la même chose — voir
     * AgribusinessController, qui écrit à quatre reprises :
     *
     *     in_array($user->type, ['CONSEIL', 'DEVELOPER', 'PANELYS', 'ADMIN'])
     *
     * c'est-à-dire CONSEIL rangé avec les administrateurs, jamais avec DELEGATION.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ POURQUOI ON MÉLANGE ICI UN « type » ET DES RÔLES
     * ----------------------------------------------------------------------------
     *
     * Les trois premiers appels interrogent les RÔLES (table role_user), le
     * quatrième la COLONNE « type » de l'utilisateur. Ce sont deux mécanismes
     * distincts, et les mélanger n'est pas élégant.
     *
     * On le fait quand même parce que c'est ainsi que le profil CONSEIL est
     * identifié PARTOUT ailleurs dans l'application : par son « type ». Inventer
     * ici un rôle « CONSEIL » qui n'existe nulle part ailleurs donnerait un écran
     * qui se comporte différemment de tous les autres.
     */
    private function voitToutesLesDelegations(): bool
    {
        return $this->user->isAdmin()
            || $this->user->isDeveloper()
            || $this->user->isPanelysAgent()
            || $this->user->type === 'CONSEIL';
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
                'delegation_name' => $this->metrics->delegationName(),
                'purchased_weight' => $this->metrics->purchasedWeight(),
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
     * Les campagnes servant de référence à la quantité achetée : « tout » = toutes
     * les campagnes en cours, une campagne explicitement choisie prime, sinon le
     * Cacao en cours par défaut.
     *
     * Publique parce que c'est la règle qui décide QUELS ACHATS COMPTENT, et
     * qu'elle mérite d'être lisible — et vérifiable — sans dérouler une requête
     * SQL. Le calcul lui-même vit dans AgribusinessMetrics, partagé avec l'export
     * pour que l'écran et le fichier ne puissent pas diverger.
     *
     * @return string[]
     */
    public function campagnes(): array
    {
        return $this->metrics->campagnes();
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
