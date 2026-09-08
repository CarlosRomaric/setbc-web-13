<?php

namespace App\Services\Purchase;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\FarmerPayout;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Database\Eloquent\Builder;

/**
 * ============================================================================
 *  LA REQUÊTE DE L'HISTORIQUE DES ACHATS
 * ============================================================================
 *
 * Cette classe répond à une seule question : **quels achats cet utilisateur a-t-il
 * le droit de voir ?** Elle rend un « Builder » Eloquent, c'est-à-dire une requête
 * PRÊTE mais PAS ENCORE EXÉCUTÉE : c'est l'appelant qui décide de la paginer, de
 * la trier ou de la parcourir par paquets.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'ELLE REMPLACE
 * ----------------------------------------------------------------------------
 *
 * Huit méthodes de PurchaseTable — handleDelegationType, handleConseilType,
 * handleAdminWithYear… — qui étaient des copies quasi conformes les unes des
 * autres : même « select » de dix-huit colonnes, même « with » de six relations,
 * répétés huit fois, pour environ 350 lignes. Seul le « where » changeait.
 *
 * La divergence avait d'ailleurs commencé : deux de ces copies portaient un
 * commentaire expliquant pourquoi « cash_amount » est indispensable, les six
 * autres non. C'est ainsi que ce genre de duplication finit toujours — une copie
 * est corrigée, les sept autres restent en arrière.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CETTE CLASSE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * Tout ce dont elle a besoin lui est REMIS à la construction. Ce n'est pas une
 * préférence de style : c'est la correction d'un défaut réel.
 *
 * L'ancien service d'export lisait « session()->get('agribusiness_id') » alors
 * qu'il s'exécutait dans un WORKER DE QUEUE, où il n'y a pas de session. La
 * valeur y était toujours nulle, la restriction tombait, et le fichier envoyé par
 * mail contenait plus de lignes que son destinataire n'en voyait à l'écran.
 *
 * Une classe qui ne peut pas se construire sans ses valeurs ne peut pas faire
 * cette erreur.
 */
class PurchaseListService
{
    /**
     * Les colonnes lues sur « purchases ».
     *
     * ⚠️ ON NE FAIT PAS « select * ». La table porte beaucoup plus de colonnes que
     * l'écran n'en montre, et chacune voyage jusqu'en PHP pour chaque ligne
     * affichée. Retirer une colonne d'ici, en revanche, casse silencieusement une
     * cellule : « cash_amount » porte la part espèces des DEUX parcours de
     * paiement, Mobile Money comme achat direct.
     */
    public const COLONNES = [
        'purchases.id',
        'purchases.reference',
        /**
         * Necessaire au rapprochement du versement Mobile Money : purchases.reference
         * est REMPLACEE par la reference de depot des que Panelys repond, alors que
         * setbc_reference garde l'originale — celle qui a servi a batir le motif de
         * l'operation. Sans elle, un achat regle perdrait son propre versement.
         */
        'purchases.setbc_reference',
        'purchases.type',
        'purchases.origin',
        'purchases.status',
        'purchases.certifications',
        'purchases.amount_push',
        'purchases.cash_amount',
        'purchases.gateway',
        'purchases.mobile_money_phone',
        'purchases.deposit_amount',
        'purchases.total_amount_purchase',
        'purchases.created_at',
        'purchases.date_paiement',
        'purchases.year_id',
        'purchases.user_id',
        'purchases.farmer_id',
        'purchases.reference_synchro',
    ];

    /**
     * Les relations préchargées, avec leurs colonnes.
     *
     * Préciser les colonnes n'est pas cosmétique : « with('user') » ramènerait
     * toute la ligne utilisateur — mot de passe haché compris — pour chaque achat.
     */
    public const RELATIONS = [
        'user:id,firstname,lastname,phone',
        'farmer:id,firstname,lastname,phone',
        'year:id,name,speculation_id',
        'year.speculation:id,speculation_name',
        'purchaseItems:id,purchase_id,weight,amount,code',
        'depotventes:id,purchase_id,due_date,status',
    ];

    /**
     * Plafond du nombre d'identifiants résolus en amont lors d'une recherche.
     *
     * SQL Server refuse au-delà de 2100 paramètres dans une requête. On reste très
     * en dessous : au-delà de 300 correspondances, le terme saisi est de toute
     * façon trop vague pour être utile.
     */
    private const PLAFOND_IDS_RECHERCHE = 300;

    /** Les profils dont le périmètre n'est jamais celui d'une seule coopérative. */
    private const PROFILS_SANS_COOPERATIVE = ['DELEGATION', 'CONSEIL', 'AUTRES'];

    /** Les profils dont le périmètre est le pays entier. */
    private const PROFILS_GLOBAUX = ['ADMIN', 'DEVELOPER', 'PANELYS'];

    /**
     * ============================================================================
     *  QUI SAISIT LES ACHATS QU'ON REGARDE
     * ============================================================================
     *
     * Un achat n'est PAS rattaché directement à une coopérative : il l'est à
     * l'UTILISATEUR qui l'a saisi (purchases.user_id). Le périmètre d'un écran se
     * calcule donc toujours en deux temps — quelle organisation, puis quels
     * comptes DE cette organisation.
     *
     * Le second temps n'est pas un détail : la table « users » contient aussi bien
     * les agents de terrain que les comptes de gestion, et TOUS peuvent techniquement
     * enregistrer un achat.
     *
     * ⚠️ RÈGLE MÉTIER : côté coopérative, seuls les achats saisis par un DÉLÉGUÉ
     * comptent. Ceux enregistrés par un compte de gestion (COOPERATIVE,
     * COOPERATIVE-SUPERVISEUR, MAGASINIER, ADG) n'apparaissent pas — ils existent
     * en base, ce ne sont pas des ventes bord champ.
     */
    private const TYPE_DELEGUE = 'DELEGUE';

    /** Côté acheteur, ce sont les PISTEURS qui collectent. */
    private const TYPE_PISTEUR = 'PISTEUR';

    /**
     * ⚠️ LE PRÉFIXE QUI DISTINGUE UN ACHETEUR D'UNE COOPÉRATIVE.
     *
     * Les deux vivent dans la MÊME table « agribusinesses » et ne se distinguent
     * que par la première lettre de leur référence : « A… » pour un acheteur,
     * « S… » (SC) pour une coopérative. C'est la convention qu'appliquent déjà
     * Buyer\BuyerTable et Pisteur\PisteurTable.
     */
    private const PREFIXE_ACHETEUR = 'A';

    private User $user;

    /** La coopérative consultée : paramètre d'URL, ou session, selon l'appelant. */
    private $agribusinessId;

    /** La spéculation choisie, ou la chaîne « tout ». */
    private $speculationId;

    /**
     * La campagne imposée par l'appelant, ou null.
     *
     * ⚠️ Voir l'avertissement du constructeur : renseignée, elle l'emporte sur
     * TOUT calcul par spéculation.
     */
    private $campagneImposee;

    /** Mémoire de estUnAcheteur() : identifiant d'organisation -> vrai/faux. */
    private array $acheteursConnus = [];

    /**
     * ============================================================================
     *  ⚠️⚠️ LA CAMPAGNE IMPOSÉE — LE PARAMÈTRE LE PLUS DANGEREUX DE CETTE CLASSE
     * ============================================================================
     *
     * Renseigné, il BORNE la requête à CETTE campagne et à aucune autre, quelle
     * que soit la spéculation en session. C'est ce dont a besoin l'écran
     * « historique d'une campagne » (Year\PurchaseTable), qu'on ouvre pour
     * consulter une campagne PASSÉE.
     *
     * ----------------------------------------------------------------------------
     *  POURQUOI CE PARAMÈTRE MÉRITE UN AVERTISSEMENT
     * ----------------------------------------------------------------------------
     *
     * Se tromper de campagne ne produit AUCUNE erreur. L'écran s'affiche, les
     * chiffres sont plausibles, les totaux s'additionnent — ils décrivent
     * simplement une autre année. C'est le pire des défauts : silencieux et faux.
     *
     * ⚠️ CELA S'EST DÉJÀ PRODUIT DANS CE DÉPÔT. Une méthode de statistiques
     * filtrait sur une propriété renseignée avec la campagne EN COURS alors qu'on
     * lui demandait une campagne passée. Elle a compté la mauvaise année pendant
     * des mois, sans que rien ne le signale, et il a fallu un correctif dédié.
     *
     * ----------------------------------------------------------------------------
     *  LES DEUX RÈGLES À NE PAS ENFREINDRE
     * ----------------------------------------------------------------------------
     *
     *  1. **Une campagne imposée l'emporte TOUJOURS** sur le calcul par
     *     spéculation. Voir campagnes() : c'est le tout premier test, et il doit
     *     le rester.
     *  2. **Elle ne se lit JAMAIS depuis la session.** Elle vient de la route,
     *     remise par l'appelant. La session porte une valeur « year_purchase_id »
     *     qui n'a rien à voir et ne doit pas servir ici.
     *
     * @param mixed $campagneImposee Identifiant de campagne, ou null pour laisser
     *                               la spéculation décider.
     */
    public function __construct(User $user, $agribusinessId = null, $speculationId = null, $campagneImposee = null)
    {
        $this->user = $user;
        $this->agribusinessId = $agribusinessId;
        $this->speculationId = $speculationId;
        $this->campagneImposee = $campagneImposee;
    }

    // ------------------------------------------------------------------------
    // LE POINT D'ENTRÉE
    // ------------------------------------------------------------------------

    /**
     * La requête de l'historique : cloisonnée, puis filtrée.
     *
     * ⚠️ L'ORDRE DES DEUX ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN. Le cloisonnement
     * D'ABORD, les critères ensuite — et ces derniers toujours enfermés dans un
     * groupe (voir appliquerRecherche()).
     *
     * @param array $criteres Clés reconnues : « search », « purchase_type »,
     *                        « advanced_filters », « start_date », « end_date ».
     *                        Une clé absente ou vide ne restreint rien.
     */
    public function query(array $criteres = []): Builder
    {
        $query = $this->requeteCloisonnee();

        $this->appliquerCampagnes($query);
        $this->appliquerRecherche($query, $criteres['search'] ?? null);
        $this->appliquerTypeAchat($query, $criteres['purchase_type'] ?? 'TOUT');
        $this->appliquerFiltresAvances($query, $criteres['advanced_filters'] ?? []);
        $this->appliquerDates($query, $criteres['start_date'] ?? null, $criteres['end_date'] ?? null);

        return $query;
    }

    // ------------------------------------------------------------------------
    // 🔐 LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /**
     * 🔐 QUI A LE DROIT DE VOIR QUELS ACHATS.
     *
     * ⚠️ LE PÉRIMÈTRE SE CALCULE EN DEUX TEMPS, et les confondre est la principale
     * source d'erreur de cet écran :
     *
     *   1. **QUELLE ORGANISATION** — toute une délégation, une coopérative précise,
     *      un acheteur, ou le pays entier. C'est ce que décide cette méthode.
     *   2. **QUELS AGENTS DE CETTE ORGANISATION** — les délégués pour une
     *      coopérative, les pisteurs pour un acheteur. C'est ce que décide
     *      bornerAuxAgentsDe(), et cela s'applique à TOUS les profils sans
     *      exception. Un achat enregistré par un compte de gestion n'apparaît
     *      jamais, pour personne.
     *
     * Les cas sont évalués DANS CET ORDRE, et l'ordre fait partie du
     * comportement : un compte peut satisfaire plusieurs conditions à la fois, et
     * c'est la première vraie qui gagne.
     *
     *   1. DELEGATION -> les coopératives de sa délégation, ou l'organisation
     *      consultée si l'écran en désigne une ;
     *   2. profil NATIONAL -> le pays entier, ou l'organisation consultée ;
     *   3. une organisation est déterminée -> elle seule ;
     *   4. aucun des cas ci-dessus -> RIEN.
     *
     * ⚠️ DELEGATION EST TESTÉ EN PREMIER, ET C'EST VOULU. Un compte régional qui
     * porterait aussi un rôle d'administration reste borné à sa délégation : le
     * profil le plus restrictif l'emporte. L'inverse ouvrirait un périmètre
     * national à quelqu'un dont ce n'est pas le métier.
     *
     * ⚠️ Le dernier cas FERME. Un cloisonnement qui échoue ne doit jamais s'ouvrir
     * « par défaut » : mieux vaut une liste vide, qu'on remarque, qu'une liste
     * complète, qu'on ne remarque pas. L'ancien code, lui, plantait ici sur un
     * « property id on null » pour un compte sans coopérative rattachée.
     */
    private function requeteCloisonnee(): Builder
    {
        $query = $this->requeteDeBase();
        $organisation = $this->cooperativeCiblee();

        if ($this->user->type === 'DELEGATION') {
            return $organisation
                ? $this->bornerAuxAgentsDe($query, $organisation)
                : $this->bornerALaDelegation($query, $this->user->delegation_id);
        }

        if ($this->estProfilNational()) {
            return $organisation
                ? $this->bornerAuxAgentsDe($query, $organisation)
                : $this->bornerAuxDelegues($query);
        }

        if ($organisation) {
            return $this->bornerAuxAgentsDe($query, $organisation);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * ============================================================================
     *  LES PROFILS NATIONAUX — CEUX DONT LE PÉRIMÈTRE EST LE PAYS
     * ============================================================================
     *
     * ⚠️ **ADMINISTRATEUR, CONSEIL, DEVELOPER ET PANELYS SONT ÉQUIVALENTS ICI.**
     * Le seul profil borné à un territoire, c'est DELEGATION.
     *
     * ----------------------------------------------------------------------------
     *  🐞 CE QUE CETTE MÉTHODE A REMPLACÉ
     * ----------------------------------------------------------------------------
     *
     * Il y avait avant DEUX branches réservées au rôle administrateur, placées
     * AVANT le test des profils globaux. La seconde se déclenchait dès qu'une
     * campagne était en cours — c'est-à-dire presque toujours — et bornait aux
     * délégués de la coopérative consultée. Sans coopérative consultée, elle
     * bornait donc… à rien.
     *
     * Résultat : **un administrateur qui ouvrait l'historique sans avoir d'abord
     * choisi une coopérative voyait une page VIDE**, tandis qu'un DEVELOPER ou un
     * PANELYS, qui échappaient à ce test, voyaient tout. Deux profils de même
     * étendue, deux écrans opposés — personne n'avait décidé cela : c'était un
     * accident d'enchaînement hérité d'une liste d'identifiants vide passée à
     * « whereIn(…, []) ».
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ POURQUOI ON MÉLANGE ICI UN « type » ET DES RÔLES
     * ----------------------------------------------------------------------------
     *
     * Les trois derniers appels interrogent les RÔLES (table role_user), le premier
     * la COLONNE « type ». Ce sont deux mécanismes distincts, et les mélanger n'est
     * pas élégant.
     *
     * On le fait quand même parce que c'est ainsi que le profil CONSEIL est
     * identifié PARTOUT ailleurs dans l'application : par son « type ». Le reste du
     * code dit la même chose — voir AgribusinessController, qui écrit à quatre
     * reprises :
     *
     *     in_array($user->type, ['CONSEIL', 'DEVELOPER', 'PANELYS', 'ADMIN'])
     *
     * c'est-à-dire ces quatre profils ensemble, jamais avec DELEGATION.
     */
    private function estProfilNational(): bool
    {
        return $this->user->type === 'CONSEIL'
            || $this->user->isAdmin()
            || $this->user->isDeveloper()
            || $this->user->isPanelysAgent();
    }

    /**
     * La coopérative à laquelle borner, ou null.
     *
     * ⚠️ « optional() » n'est pas de la coquetterie : l'ancien code écrivait
     * « auth()->user()->agribusiness->id » sans garde, ce qui produisait une page
     * blanche — et non un message — pour tout compte sans coopérative rattachée.
     *
     * ⚠️ UN PROFIL NATIONAL NE RETOMBE JAMAIS SUR SA PROPRE COOPÉRATIVE. Sans ce
     * garde-fou, un administrateur qui se trouverait rattaché à une coopérative —
     * cela existe — verrait son périmètre national se refermer sur elle, en
     * silence.
     */
    private function cooperativeCiblee()
    {
        if (! empty($this->agribusinessId)) {
            return $this->agribusinessId;
        }

        if (in_array($this->user->type, self::PROFILS_SANS_COOPERATIVE, true)) {
            return null;
        }

        if (in_array($this->user->type, self::PROFILS_GLOBAUX, true)) {
            return null;
        }

        if ($this->estProfilNational()) {
            return null;
        }

        return optional($this->user->agribusiness)->id;
    }

    /**
     * ============================================================================
     *  BORNE AUX ACHATS SAISIS PAR LES AGENTS DE TERRAIN D'UNE ORGANISATION
     * ============================================================================
     *
     * ⚠️ **LE TYPE D'AGENT DÉPEND DE CE QU'ON REGARDE, PAS DE QUI REGARDE.**
     *
     *      une COOPÉRATIVE (réf. « S… ») -> ses DÉLÉGUÉS
     *      un ACHETEUR      (réf. « A… ») -> ses PISTEURS
     *
     * C'est une seule règle, et elle se lit dans les deux sens : un compte
     * ACHETEUR regarde son propre acheteur, donc voit des pisteurs ; un
     * administrateur qui consulte ce même acheteur voit exactement la même chose.
     *
     * On aurait pu décider du type d'agent d'après le PROFIL DU VISITEUR — c'était
     * la formulation spontanée de la règle. Elle produit une incohérence : un
     * administrateur consultant un acheteur aurait alors cherché des délégués chez
     * un acheteur qui n'en a pas, et lu une page presque vide sans comprendre
     * pourquoi.
     */
    private function bornerAuxAgentsDe(Builder $query, $organisationId): Builder
    {
        if (empty($organisationId)) {
            return $query->whereRaw('1 = 0');
        }

        if ($this->estUnAcheteur($organisationId)) {
            return $this->bornerAuxPisteursDe($query, $organisationId);
        }

        return $query->whereIn('purchases.user_id', function ($sous) use ($organisationId) {
            $sous->select('id')
                ->from('users')
                ->where('agribusiness_id', $organisationId)
                ->where('type', self::TYPE_DELEGUE);
        });
    }

    /**
     * Borne aux achats saisis par les PISTEURS d'un acheteur.
     *
     * ⚠️ LA POPULATION « PISTEUR » EST HÉTÉROGÈNE, ET IL FAUT LES DEUX FORMES.
     *
     * Certains comptes portent le type « PISTEUR ». D'autres, plus anciens, ont été
     * enregistrés comme « DELEGUE » alors qu'ils sont rattachés à un acheteur —
     * c'est-à-dire à une agribusiness dont la référence commence par « A ».
     *
     * Ne retenir que le type « PISTEUR » ferait disparaître les transactions de ces
     * comptes historiques, sans aucun signal. C'est exactement la définition
     * qu'encode déjà Pisteur\PisteurTable : on la reprend telle quelle plutôt que
     * d'en inventer une seconde qui s'en écarterait avec le temps.
     */
    private function bornerAuxPisteursDe(Builder $query, $acheteurId): Builder
    {
        return $query->whereIn('purchases.user_id', function ($sous) use ($acheteurId) {
            $sous->select('users.id')
                ->from('users')
                ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
                ->where('users.agribusiness_id', $acheteurId)
                ->where(function ($q) {
                    $q->where('users.type', self::TYPE_PISTEUR)
                        ->orWhere(function ($ancien) {
                            $ancien->where('users.type', self::TYPE_DELEGUE)
                                ->where('agribusinesses.reference', 'like', self::PREFIXE_ACHETEUR . '%');
                        });
                });
        });
    }

    /**
     * Cette organisation est-elle un acheteur ?
     *
     * ⚠️ Le résultat est MÉMORISÉ : query() est appelée plusieurs fois par rendu
     * (une fois pour la page, une fois pour le comptage), et cette question ne
     * change pas entre deux appels.
     */
    private function estUnAcheteur($organisationId): bool
    {
        /**
         * ⚠️ LA CONVERSION EN CHAÎNE N'EST PAS DÉCORATIVE.
         *
         * Un identifiant venu de Livewire ou d'une session est souvent un OBJET
         * (LazyUuidFromString), pas une chaîne. Une clé de tableau PHP ne peut être
         * qu'un entier ou une chaîne : sans cette conversion, array_key_exists()
         * lève « must be a valid array offset type » — rencontré ici même. Le
         * dépôt connaît déjà ce piège ailleurs, avec des symptômes différents à
         * chaque fois.
         */
        $cle = (string) $organisationId;

        if (! array_key_exists($cle, $this->acheteursConnus)) {
            $reference = Agribusiness::where('id', $cle)->value('reference');

            $this->acheteursConnus[$cle] = is_string($reference)
                && strncasecmp($reference, self::PREFIXE_ACHETEUR, 1) === 0;
        }

        return $this->acheteursConnus[$cle];
    }

    /**
     * Borne aux achats saisis par un DÉLÉGUÉ, sans restriction d'organisation.
     *
     * C'est le périmètre d'un profil national : tout le pays, mais les ventes bord
     * champ seulement.
     */
    private function bornerAuxDelegues(Builder $query): Builder
    {
        return $query->whereIn('purchases.user_id', function ($sous) {
            $sous->select('id')
                ->from('users')
                ->where('type', self::TYPE_DELEGUE);
        });
    }

    /**
     * Borne aux achats des coopératives d'une délégation.
     *
     * ⚠️ Le chemin est indirect et mérite d'être lu : achat -> utilisateur qui l'a
     * saisi -> sa coopérative -> la délégation de cette coopérative. Ce n'est PAS
     * la délégation portée par l'utilisateur lui-même, qui peut différer.
     */
    private function bornerALaDelegation(Builder $query, $delegationId): Builder
    {
        if (empty($delegationId)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('purchases.user_id', function ($sous) use ($delegationId) {
            $sous->select('users.id')
                ->from('users')
                ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
                ->where('agribusinesses.delegation_id', $delegationId)
                ->where('users.type', self::TYPE_DELEGUE);
        });
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE DE BASE
    // ------------------------------------------------------------------------

    private function requeteDeBase(): Builder
    {
        return Purchase::query()
            ->select(self::COLONNES)
            ->addSelect(['etat_versement' => $this->sousRequeteEtatVersement()])
            ->with(self::RELATIONS)
            ->orderByDesc('purchases.created_at')
            /**
             * ⚠️ LE DÉPARTAGE PAR IDENTIFIANT N'EST PAS DÉCORATIF.
             *
             * L'écran pagine et l'export parcourt par paquets ; dans les deux cas
             * la découpe se fait par DÉCALAGE. Quand plusieurs achats partagent la
             * même date de création — ce que les synchronisations en masse
             * produisent constamment — la base est libre de les rendre dans un
             * ordre différent d'une page à l'autre : une ligne est alors SAUTÉE et
             * une autre DUPLIQUÉE, sans que rien ne le signale.
             *
             * L'identifiant, unique, supprime cette ambiguïté.
             */
            ->orderBy('purchases.id');
    }

    /**
     * ========================================================================
     *  L'ETAT DU VERSEMENT MOBILE MONEY, EN UNE SEULE REQUETE
     * ========================================================================
     *
     * La colonne « Etat » de la liste doit dire si l'argent est arrive chez le
     * producteur. Pour un achat Mobile Money, cette reponse ne se lit pas sur
     * l'achat : elle se lit sur l'operation Panelys correspondante, dans
     * farmer_payouts.
     *
     * ------------------------------------------------------------------------
     *  POURQUOI UNE SOUS-REQUETE, ET PAS LA RELATION DU MODELE
     * ------------------------------------------------------------------------
     *
     * Purchase::farmerPayout() sait deja faire ce rapprochement, mais son propre
     * commentaire l'interdit ici : elle refait une requete a CHAQUE appel, sans
     * cache. Vingt-cinq lignes affichees, ce sont vingt-cinq requetes de plus.
     *
     * Une sous-requete correlee placee dans le SELECT donne le meme resultat en
     * UNE requete. Elle est evaluee ligne par ligne par le moteur, mais uniquement
     * sur les lignes de la page — et l'index farmer_payouts_farmer_id_index la
     * borne aux quelques operations du producteur concerne.
     *
     * ------------------------------------------------------------------------
     *  LES TROIS REPERES DE RAPPROCHEMENT
     * ------------------------------------------------------------------------
     *
     * Il n'existe AUCUNE cle etrangere entre les deux tables, et ce n'est pas un
     * oubli : farmer_payouts sert aussi des versements lances hors achat. On
     * reprend donc mot pour mot les reperes de Purchase::farmerPayout() :
     *
     *   1. le motif « Achat <setbc_reference> » — la reference d'origine ;
     *   2. le motif « Achat <reference> » — utile tant que Panelys n'a pas encore
     *      remplace la reference de l'achat ;
     *   3. la reference de depot, qui DEVIENT purchases.reference une fois le
     *      depot abouti. Elle rattrape les achats dont le motif serait absent.
     *
     * Le tout borne au PRODUCTEUR de l'achat : sans cela, deux operations de meme
     * montant se ressembleraient assez pour se confondre, et on afficherait le
     * versement d'un producteur sur l'achat d'un autre.
     *
     * ------------------------------------------------------------------------
     *  PORTABILITE
     * ------------------------------------------------------------------------
     *
     * La requete est batie avec le constructeur, jamais en SQL brut : « limit(1) »
     * devient « LIMIT 1 » sur MySQL et « TOP 1 » sur SQL Server, que la production
     * utilise. Un « LIMIT 1 » ecrit a la main aurait fonctionne en local et casse
     * en production.
     */
    private function sousRequeteEtatVersement()
    {
        $prefixe = Purchase::PAYOUT_REASON_PREFIX;

        return FarmerPayout::query()
            ->select('farmer_payouts.state')
            ->whereColumn('farmer_payouts.farmer_id', 'purchases.farmer_id')
            ->where(function ($sous) use ($prefixe) {
                $sous->whereRaw('farmer_payouts.transaction_reason = CONCAT(?, purchases.setbc_reference)', [$prefixe])
                    ->orWhereRaw('farmer_payouts.transaction_reason = CONCAT(?, purchases.reference)', [$prefixe])
                    ->orWhereColumn('farmer_payouts.deposit_reference', 'purchases.reference');
            })
            /**
             * La plus RECENTE. Un achat dont le depot a echoue puis ete relance
             * porte deux operations ; seule la derniere decrit l'etat actuel.
             */
            ->orderByDesc('farmer_payouts.id')
            ->limit(1);
    }

    // ------------------------------------------------------------------------
    // LES CAMPAGNES
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️⚠️ QUELLE(S) CAMPAGNE(S) — LA DÉCISION LA PLUS SILENCIEUSE DE LA CLASSE
     * ============================================================================
     *
     * Deux cas, dans CET ORDRE, et l'ordre est la règle elle-même :
     *
     *   1. **Une campagne a été IMPOSÉE par l'appelant** -> c'est elle, un point
     *      c'est tout. La spéculation en session n'a AUCUNE prise.
     *   2. Sinon, on déduit de la spéculation choisie :
     *        - « tout »        -> toutes les campagnes EN COURS ;
     *        - une spéculation -> sa campagne en cours ;
     *        - aucune en cours -> null, et l'écran ne montre RIEN.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ NE JAMAIS INVERSER CES DEUX CAS
     * ----------------------------------------------------------------------------
     *
     * L'écran « historique d'une campagne » sert à consulter une campagne PASSÉE.
     * Si le calcul par spéculation passait en premier, cet écran afficherait la
     * campagne EN COURS — sans erreur, sans message, avec des chiffres plausibles
     * qui décrivent simplement une autre année.
     *
     * Le dépôt a déjà connu exactement ce défaut : une statistique filtrait sur la
     * campagne en cours alors qu'on lui demandait une campagne passée, et a compté
     * la mauvaise année pendant des mois. YearPurchaseTableScopeTest garde cette
     * porte, profil par profil, en plaçant volontairement une campagne en cours
     * comme leurre dans chaque test.
     *
     * @return string|string[]|null
     */
    public function campagnes()
    {
        if (! empty($this->campagneImposee)) {
            return $this->campagneImposee;
        }

        $speculationId = $this->speculationId ?: optional(Speculation::first())->id;

        if ($speculationId === 'tout') {
            return Year::where('state', 1)->pluck('id')->toArray();
        }

        return Year::where('speculation_id', $speculationId)->where('state', 1)->value('id');
    }

    /**
     * ⚠️ AUCUNE CAMPAGNE EN COURS -> AUCUN ACHAT.
     *
     * On pose « 1 = 0 » plutôt que de laisser passer. Une spéculation sans
     * campagne active n'a pas d'achats à montrer, et ne rien filtrer reviendrait
     * à montrer TOUT l'historique de toutes les campagnes.
     */
    private function appliquerCampagnes(Builder $query): void
    {
        $campagnes = $this->campagnes();

        if (is_array($campagnes)) {
            $query->whereIn('purchases.year_id', $campagnes);
        } elseif (! is_null($campagnes)) {
            $query->where('purchases.year_id', $campagnes);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES
    // ------------------------------------------------------------------------

    /**
     * La recherche générale.
     *
     * ⚠️ **TOUT LE BLOC VIT DANS UN GROUPE** (« where(function … ) »). Sans lui, le
     * premier « orWhere » annule le cloisonnement posé plus haut — en SQL, AND lie
     * plus fort que OR — et l'écran montre les achats des autres délégations, sans
     * la moindre erreur visible. Deux tests gardent cette porte, un pour l'écran et
     * un pour le fichier.
     *
     * ----------------------------------------------------------------------------
     *  POURQUOI LA RECHERCHE EST PAR PRÉFIXE, ET NON « %terme% »
     * ----------------------------------------------------------------------------
     *
     * Un joker EN TÊTE interdit à la base d'utiliser un index : elle doit alors
     * lire la table entière. Sur « purchases » et « purchase_items », qui comptent
     * déjà des dizaines de milliers de lignes et grandissent chaque jour, c'est
     * rédhibitoire.
     *
     * Les entités liées (producteur, délégué, campagne, sacs) sont résolues EN
     * AMONT, en une requête indexée chacune, puis filtrées par clé étrangère. Un
     * « orWhereHas » produirait au contraire une sous-requête corrélée réévaluée
     * pour CHAQUE achat examiné.
     */
    private function appliquerRecherche(Builder $query, $recherche): void
    {
        if (! $recherche) {
            return;
        }

        $prefixe = $recherche . '%';

        // Le numéro est comparé sans séparateur : il est stocké ainsi, et
        // « 07 00 00 » ne trouverait jamais rien autrement.
        $telephone = preg_replace('/[^0-9]/', '', $recherche);

        $farmerIds = Farmer::query()
            ->where(function (Builder $q) use ($prefixe, $telephone) {
                $q->where('lastname', 'like', $prefixe)
                    ->orWhere('firstname', 'like', $prefixe)
                    ->orWhere('residence', 'like', $prefixe)
                    ->orWhere('delegation', 'like', $prefixe);

                if ($telephone !== '') {
                    $q->orWhere('phone', 'like', $telephone . '%');
                }
            })
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('id');

        $userIds = User::query()
            ->where(function (Builder $q) use ($prefixe, $telephone) {
                $q->where('lastname', 'like', $prefixe)
                    ->orWhere('firstname', 'like', $prefixe)
                    ->orWhere('email', 'like', $prefixe)
                    ->orWhere('username', 'like', $prefixe);

                if ($telephone !== '') {
                    $q->orWhere('phone', 'like', $telephone . '%');
                }
            })
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('id');

        $achatsParCode = PurchaseItem::where('code', 'like', $prefixe)
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('purchase_id');

        $campagneIds = Year::where('name', 'like', $prefixe)
            ->orWhere('price', 'like', $prefixe)
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('id');

        $query->where(function (Builder $q) use ($prefixe, $farmerIds, $userIds, $achatsParCode, $campagneIds) {
            $q->where('purchases.reference', 'like', $prefixe)
                ->orWhere('purchases.type', 'like', $prefixe)
                ->orWhere('purchases.origin', 'like', $prefixe)
                ->orWhere('purchases.status', 'like', $prefixe)
                ->orWhere('purchases.certifications', 'like', $prefixe);

            if ($farmerIds->isNotEmpty()) {
                $q->orWhereIn('purchases.farmer_id', $farmerIds);
            }

            if ($userIds->isNotEmpty()) {
                $q->orWhereIn('purchases.user_id', $userIds);
            }

            if ($achatsParCode->isNotEmpty()) {
                $q->orWhereIn('purchases.id', $achatsParCode);
            }

            if ($campagneIds->isNotEmpty()) {
                $q->orWhereIn('purchases.year_id', $campagneIds);
            }
        });
    }

    /**
     * Le sélecteur « type d'achat » de l'écran.
     *
     * ⚠️ Les cinq valeurs mélangent deux notions distinctes : la nature de la
     * vente (directe ou en dépôt) et l'état du paiement. C'est ainsi que l'écran
     * les présente à l'utilisateur, dans une seule liste déroulante.
     */
    private function appliquerTypeAchat(Builder $query, $type): void
    {
        switch ($type) {
            case 'VENTE DIRECTE':
                $query->whereDoesntHave('depotventes');
                break;
            case 'DEPOT VENTE':
                $query->whereHas('depotventes');
                break;
            case 'PAIEMENT EN ATTENTE':
                $query->where('purchases.status', 'IMPAYE');
                break;
            case 'PAIEMENT EFFECTUÉ':
                $query->where('purchases.status', 'PAYE');
                break;
            case 'PAIEMENT NON EFFECTUÉ':
                $query->whereNull('purchases.status');
                break;
        }
    }

    /** Les critères du panneau « recherche multicritère ». */
    private function appliquerFiltresAvances(Builder $query, array $filtres): void
    {
        foreach ($filtres as $critere => $valeur) {
            if (empty($valeur)) {
                continue;
            }

            switch ($critere) {
                case 'reference':
                    $query->where('purchases.reference', 'like', '%' . $valeur . '%');
                    break;

                case 'type_achat':
                    $this->appliquerTypeAchat($query, $valeur);
                    break;

                case 'canal_paiement':
                    // Mobile Money = gateway « MOBILE MONEY ». PUSH = tout le reste
                    // (gateway NULL des achats classiques, ou toute autre valeur).
                    if ($valeur === 'MOBILE_MONEY') {
                        $query->paidByMobileMoney();
                    } elseif ($valeur === 'PUSH') {
                        $query->paidByPush();
                    }
                    break;

                case 'periode':
                    if (is_array($valeur)) {
                        $this->appliquerDates($query, $valeur['start'] ?? null, $valeur['end'] ?? null);
                    }
                    break;

                case 'delegue_nom':
                    $this->filtrerRelation($query, 'user', 'users.lastname', $valeur);
                    break;
                case 'delegue_prenom':
                    $this->filtrerRelation($query, 'user', 'users.firstname', $valeur);
                    break;
                case 'delegue_telephone':
                    $this->filtrerTelephone($query, 'user', 'users.phone', $valeur);
                    break;

                case 'producteur_nom':
                    $this->filtrerRelation($query, 'farmer', 'farmers.lastname', $valeur);
                    break;
                case 'producteur_prenom':
                    $this->filtrerRelation($query, 'farmer', 'farmers.firstname', $valeur);
                    break;
                case 'producteur_telephone':
                    $this->filtrerTelephone($query, 'farmer', 'farmers.phone', $valeur);
                    break;
            }
        }
    }

    private function filtrerRelation(Builder $query, string $relation, string $colonne, $valeur): void
    {
        $query->whereHas($relation, function (Builder $q) use ($colonne, $valeur) {
            $q->where($colonne, 'like', '%' . $valeur . '%');
        });
    }

    /** Le numéro est comparé par préfixe, sans séparateur. */
    private function filtrerTelephone(Builder $query, string $relation, string $colonne, $valeur): void
    {
        $numero = preg_replace('/[^0-9]/', '', $valeur);

        $query->whereHas($relation, function (Builder $q) use ($colonne, $numero) {
            $q->where($colonne, 'like', $numero . '%');
        });
    }

    /**
     * Les deux bornes de date.
     *
     * ⚠️ On compare des DATES-HEURES bornées, et non « whereDate() ». Appliquer une
     * fonction à la colonne empêcherait la base d'utiliser son index sur
     * created_at — sur une table qui dépasse 54 000 lignes, la différence est celle
     * entre une lecture d'index et une lecture complète de la table.
     */
    private function appliquerDates(Builder $query, $debut, $fin): void
    {
        if ($debut) {
            $query->where('purchases.created_at', '>=', $debut . ' 00:00:00');
        }

        if ($fin) {
            $query->where('purchases.created_at', '<=', $fin . ' 23:59:59');
        }
    }
}
