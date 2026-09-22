<?php

namespace App\Services\Farmer;

use App\Models\Agribusiness;
use App\Models\Departement;
use App\Models\Farmer;
use App\Models\User;
use App\Support\CampagnePeriode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LA REQUÊTE DE LA LISTE DES PRODUCTEURS
 * ============================================================================
 *
 * Elle répond à une seule question : **quels producteurs cet utilisateur a-t-il
 * le droit de voir, et lesquels ont eu une activité sur le périmètre choisi ?**
 * Elle rend un « Builder » Eloquent, c'est-à-dire une requête PRÊTE mais PAS
 * ENCORE EXÉCUTÉE : c'est l'appelant qui la pagine ou la parcourt.
 *
 * Elle sort de Http\Livewire\Farmer\FarmerTable pour la raison qui a déjà fait
 * sortir celle des coopératives : **l'export refaisait sa propre requête**, à la
 * main, dans ExportFarmerDataJob — avec un cloisonnement différent, des totaux
 * différents, et aucune reprise des filtres de l'écran. Le fichier ne pouvait
 * pas correspondre à ce que l'utilisateur voyait. Une seule source de vérité
 * supprime ce risque au lieu de le surveiller.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ PLUS D'UN MILLION DE PRODUCTEURS EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Tout ce qui est écrit ici s'exécute sur cette volumétrie. Deux règles héritées
 * de FarmerTable, et qui n'ont rien perdu de leur actualité :
 *
 * 1. 🔐 **LE CLOISONNEMENT EST NON NÉGOCIABLE.** Toute condition de recherche
 *    doit être posée DANS UN GROUPE (`where(function ($q) { … })`), jamais à
 *    plat : un `orWhere` à plat sort du cloisonnement et fait fuiter les données
 *    des autres coopératives. C'est arrivé.
 *
 * 2. ⚡ **PAS DE JOKER EN TÊTE DE MOTIF.** On cherche par PRÉFIXE (`terme%`) :
 *    un joker en tête interdit à la base d'utiliser un index et déclenche un
 *    balayage complet de la table à chaque frappe.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ ELLE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * Tout lui est REMIS. Un job de queue n'a NI session NI utilisateur connecté :
 * une classe qui y appelle « session() » reçoit silencieusement null et calcule
 * faux. C'est la convention de StatsService et d'AgribusinessListService.
 */
class FarmerListService
{
    /**
     * Plafond du nombre d'identifiants résolus en amont lors d'une recherche.
     *
     * SQL Server refuse au-delà de 2100 paramètres dans une requête. On reste
     * très en dessous : au-delà de 300 coopératives correspondantes, le terme
     * saisi est de toute façon trop vague pour être utile.
     */
    private const PLAFOND_IDS_RECHERCHE = 300;

    /** L'utilisateur dont on calcule le périmètre. */
    private User $user;

    /**
     * La campagne et la période d'activité, ou null pour « toutes campagnes ».
     *
     * ⚠️ null N'EST PAS « la campagne en cours ». C'est le choix explicite de ne
     * PAS filtrer sur l'activité, qui rend la liste brute de tous les
     * producteurs enregistrés — le comportement historique de l'écran, conservé
     * derrière une option de la liste déroulante.
     */
    private ?CampagnePeriode $periode;

    public function __construct(User $user, ?CampagnePeriode $periode = null)
    {
        $this->user = $user;
        $this->periode = $periode;
    }

    public function periode(): ?CampagnePeriode
    {
        return $this->periode;
    }

    /**
     * Le filtre d'activité est-il réellement posé ?
     *
     * ⚠️ UNE PÉRIODE SANS CAMPAGNE EN EST UN AUSSI. « Toutes les campagnes »
     * avec deux dates ne pose pas de « year_id », mais borne bel et bien
     * l'activité — et c'est ce cas que cette méthode oubliait, ce qui faisait
     * rendre l'historique complet.
     */
    public function filtreParActivite(): bool
    {
        if ($this->periode === null) {
            return false;
        }

        return $this->periode->campagneId() !== null || $this->periode->estRestreinte();
    }

    // ------------------------------------------------------------------------
    // LE POINT D'ENTRÉE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ L'ORDRE DES ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN.
     *
     * On pose D'ABORD le périmètre et l'activité, PUIS les critères — et ces
     * derniers sont toujours enfermés dans un groupe. Inverser, ou oublier le
     * groupe, laisse un « OR » s'échapper du cloisonnement et fait apparaître
     * les producteurs des autres coopératives.
     *
     * @param array $criteres « search », et les critères nommés du filtre avancé
     *                        (« matricule », « nom », « prenom », « telephone »,
     *                        « departement »).
     */
    public function query(array $criteres = []): Builder
    {
        $query = $this->requeteCloisonnee();

        $this->appliquerRecherche($query, $criteres['search'] ?? null);
        $this->appliquerCriteresNommes($query, $criteres);

        return $query;
    }

    // ------------------------------------------------------------------------
    // 🔐 LE CLOISONNEMENT, ET L'ACTIVITÉ
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  DEUX CHEMINS, SELON QU'ON FILTRE SUR L'ACTIVITÉ OU NON
     * ============================================================================
     *
     * **Avec une campagne** — le cas du Conseil, et le nouveau cas par défaut :
     * on part des ACHATS, agrégés par producteur, et on joint les producteurs
     * ensuite. Voir activiteParProducteur() pour le pourquoi détaillé.
     *
     * **Sans campagne** — « toutes campagnes », le comportement historique : on
     * part des producteurs, avec une simple condition d'existence d'achat pour
     * le cloisonnement.
     *
     * ⚠️ Les deux chemins appliquent LE MÊME cloisonnement, écrit une seule fois
     * dans contraindreLesUtilisateurs().
     */
    private function requeteCloisonnee(): Builder
    {
        if (! $this->filtreParActivite()) {
            return $this->requeteSansActivite();
        }

        $activite = $this->activiteParProducteur();

        return $this->requeteDeBase()
            ->joinSub($activite, 'activite', 'activite.farmer_id', '=', 'farmers.id')
            ->addSelect('activite.last_activity')
            /**
             * ⚠️ LE TRI PAR DÉFAUT EST « L'ACTIVITÉ LA PLUS RÉCENTE D'ABORD »,
             * comme demandé — mais il ne coûte RIEN de plus : la colonne vient de
             * la table dérivée, déjà calculée. Une sous-requête corrélée
             * `(SELECT MAX(created_at) …)` dans le ORDER BY aurait été réévaluée
             * pour chacun des producteurs candidats.
             *
             * Le départage par identifiant n'est pas cosmétique : sans ordre
             * total, deux producteurs actifs le même jour peuvent apparaître deux
             * fois pendant qu'un troisième n'apparaît jamais, la pagination
             * découpant un ordre que la base est libre de changer d'une requête à
             * l'autre.
             */
            ->orderByDesc('activite.last_activity')
            ->orderBy('farmers.id');
    }

    /**
     * ============================================================================
     *  L'ACTIVITÉ, AGRÉGÉE PAR PRODUCTEUR — POURQUOI UNE TABLE DÉRIVÉE
     * ============================================================================
     *
     * Cette sous-requête rend une ligne par producteur ayant acheté sur le
     * périmètre, avec la date de sa dernière transaction. Elle sert À LA FOIS de
     * filtre (la jointure élimine les inactifs) et de colonne de tri.
     *
     * ⚠️ **ELLE NE TOUCHE PAS À `purchase_items`, ET C'EST DÉLIBÉRÉ.** Les
     * montants et les poids sont calculés ailleurs, par des sous-requêtes du
     * SELECT évaluées pour les SEULES lignes affichées (voir totaux()). Joindre
     * ici les sacs ferait passer l'agrégat de 305 000 achats à plus d'un million
     * de lignes, pour des colonnes dont la page n'affiche que vingt-cinq valeurs.
     *
     * Le filtre porte sur `purchases.year_id` ET sur la période, dans cet ordre :
     * c'est exactement ce que couvre l'index `purchases_year_created_at_index`.
     *
     * ⚠️ La période peut ne poser AUCUNE borne, et ce n'est pas un oubli : quand
     * elle couvre toute la campagne, les achats que l'horloge des terminaux a
     * antidatés doivent rester comptés. Voir Support\CampagnePeriode.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    private function activiteParProducteur()
    {
        $activite = DB::table('purchases')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->select('purchases.farmer_id')
            ->selectRaw('MAX(purchases.created_at) AS last_activity')
            ->whereNotNull('purchases.farmer_id')
            ->groupBy('purchases.farmer_id');

        // Sans campagne retenue, aucun « year_id » : la période porte alors sur
        // toutes les campagnes à la fois. Poser « = null » ne filtrerait pas,
        // il ne ramènerait RIEN.
        if ($campagne = $this->periode->campagneId()) {
            $activite->where('purchases.year_id', '=', $campagne);
        }

        $this->periode->appliquerA($activite, 'purchases.created_at');
        $this->contraindreLesUtilisateurs($activite);

        return $activite;
    }

    /**
     * Le chemin « toutes campagnes » : le comportement historique de l'écran.
     *
     * Le lien producteur - coopérative passe par les ACHATS — c'est le délégué
     * qui achète qui rattache le producteur — d'où la condition d'existence.
     * Elle vaut cloisonnement POUR les profils bornés, et exigence d'activité
     * POUR TOUS : même sans campagne choisie, un producteur qui n'a jamais rien
     * vendu n'a pas sa place dans une liste d'activité (c'est très exactement la
     * « liste brute de tous les producteurs enregistrés » qu'on ne veut plus).
     *
     * ⚠️ NE PAS SIMPLIFIER EN LISANT « farmers.agribusiness_id ». Cette colonne
     * existe et paraît dire la même chose, mais ce n'est PAS elle qui fait foi :
     * la visibilité découle de l'achat. Les deux peuvent diverger (producteur
     * transféré, saisi par une coopérative et acheté par une autre), et remplacer
     * l'une par l'autre changerait silencieusement qui voit quoi.
     *
     * ⚠️ **SEUL LE DÉVELOPPEUR ÉCHAPPE À LA CONDITION D'EXISTENCE.** C'est le
     * profil de diagnostic : il doit pouvoir retrouver une fiche producteur même
     * sans le moindre achat, précisément quand quelque chose ne va pas.
     */
    private function requeteSansActivite(): Builder
    {
        $query = $this->requeteDeBase()->orderByDesc('farmers.created_at');

        if ($this->user->isDeveloper()) {
            return $query;
        }

        return $query->whereExists(function ($q) {
            $q->selectRaw('1')
                ->from('purchases')
                ->join('users', 'users.id', '=', 'purchases.user_id')
                ->whereColumn('purchases.farmer_id', 'farmers.id');

            $this->contraindreLesUtilisateurs($q);
        });
    }

    /**
     * ============================================================================
     *  🔐 QUI VOIT QUELS PRODUCTEURS — LA SEULE ÉCRITURE DE LA RÈGLE
     * ============================================================================
     *
     * Elle contraint les UTILISATEURS qui ont saisi l'achat, la sous-requête
     * étant déjà jointe à « users ».
     *
     * ⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL.** C'est le Conseil du
     * Café-Cacao : son périmètre est le pays entier. Le profil borné à une seule
     * délégation, c'est DELEGATION. C'est déjà ce qu'écrit
     * AgribusinessListService::voitToutesLesDelegations(), et ce que répète
     * AgribusinessController à quatre reprises.
     *
     * 🐞 Il n'était PAS traité dans la version d'origine de FarmerTable, qui le
     * faisait retomber dans la branche « profil coopérative » — sans coopérative
     * rattachée, donc sur un `whereRaw('1 = 0')` : l'écran des producteurs était
     * VIDE pour le Conseil, à moins que son compte ne porte par ailleurs le rôle
     * ADMINISTRATEUR. Un accès qui dépend d'un rôle attribué par accident n'est
     * pas un accès : on l'écrit.
     *
     * ⚠️ La branche finale FERME. Un cloisonnement qui échoue ne doit jamais
     * s'ouvrir « par défaut » : mieux vaut une liste vide, qu'on remarque,
     * qu'une liste complète, qu'on ne remarque pas.
     *
     * @param \Illuminate\Database\Query\Builder $query déjà jointe à « users »
     */
    private function contraindreLesUtilisateurs($query): void
    {
        if ($this->voitTousLesProducteurs()) {
            /**
             * ⚠️ L'ADMINISTRATEUR EST UN CAS À PART, ET CE N'EST PAS UN OUBLI.
             * Il ne voyait historiquement que les achats saisis par un DÉLÉGUÉ,
             * ce qui écarte les saisies de comptes techniques. On conserve cette
             * restriction : l'élargir serait une décision métier, pas un effet de
             * bord d'extraction de service.
             *
             * Le Conseil, le développeur et l'agent Panelys n'en ont aucune : la
             * jointure sur « users » ne sert alors qu'à écarter les achats dont
             * l'utilisateur a disparu.
             */
            if ($this->user->isAdmin()) {
                $query->where('users.type', '=', 'DELEGUE');
            }

            return;
        }

        // Une délégation voit les producteurs des coopératives de SA délégation.
        if ($this->user->type === 'DELEGATION') {
            $query->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
                ->where('agribusinesses.delegation_id', '=', $this->user->delegation_id);

            return;
        }

        // Tout le reste : profil coopérative, borné à SA coopérative.
        //
        // On lit la colonne plutôt que de recharger la relation : c'est la même
        // valeur, sans la requête — et sans le fatal « property id on null »
        // qu'un compte sans coopérative rattachée provoquait.
        $agribusinessId = $this->user->agribusiness_id;

        if (is_null($agribusinessId)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('users.agribusiness_id', '=', $agribusinessId);
    }

    /** Les profils dont le périmètre est le pays entier. */
    private function voitTousLesProducteurs(): bool
    {
        return $this->user->isDeveloper()
            || $this->user->isAdmin()
            || $this->user->isPanelysAgent()
            || $this->user->type === 'CONSEIL';
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE DE BASE ET SES TOTAUX
    // ------------------------------------------------------------------------

    /**
     * Les seules colonnes affichées, et les totaux calculés par la base.
     *
     * Le « select » explicite évite de rapatrier toute la fiche producteur
     * (photo, pièces, coordonnées…) pour n'en afficher que quelques champs.
     */
    private function requeteDeBase(): Builder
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
                 * Sans elles dans le SELECT, la vue lit `$row->departement` et
                 * reçoit `null` — sans la moindre erreur, puisqu'un attribut absent
                 * d'un modèle Eloquent vaut simplement `null`. La colonne se
                 * viderait en silence.
                 *
                 * `farmers.delegation` stocke le NOM de la délégation, pas une clé.
                 */
                'farmers.departement',
                'farmers.delegation',
                'farmers.agribusiness_id',
                'farmers.created_at',
            ])
            ->addSelect($this->totaux());
    }

    /**
     * ============================================================================
     *  LES TROIS TOTAUX, CALCULÉS PAR LA BASE ET BORNÉS AU PÉRIMÈTRE
     * ============================================================================
     *
     * Ces sous-requêtes voyagent avec le SELECT principal : la base les évalue
     * pour les seules lignes de la page, en un aller-retour.
     *
     * ⚠️ Elles ne pèsent PAS sur le comptage de la pagination : Laravel retire
     * les colonnes du SELECT avant de faire son « count(*) »
     * (Query\Builder::runPaginationCountQuery). Sans cela, on les évaluerait pour
     * le million de lignes — le remède serait pire que le mal.
     *
     * 🐞 **LES TROIS TOTAUX N'AVAIENT PAS LA MÊME ASSIETTE.** « Quantité vendue »
     * était bornée à la campagne en cours, tandis que « Montant réglé » et la
     * part push additionnaient TOUTES les campagnes confondues. Sur la même
     * ligne, à côté l'une de l'autre, ces trois valeurs ne parlaient donc pas de
     * la même période — et aucune ne suivait le filtre de l'écran. Elles sont
     * désormais bornées au MÊME périmètre que la liste.
     *
     * @return array<string, \Illuminate\Database\Query\Builder>
     */
    private function totaux(): array
    {
        $poidsVendu = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->selectRaw('COALESCE(SUM(purchase_items.weight), 0)')
            ->whereColumn('purchases.farmer_id', 'farmers.id');

        $montantRegle = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->selectRaw('COALESCE(SUM(purchase_items.amount), 0)')
            ->whereColumn('purchases.farmer_id', 'farmers.id');

        // La part réglée sur la carte push : une colonne des ACHATS, pas des sacs.
        $montantPush = DB::table('purchases')
            ->selectRaw('COALESCE(SUM(purchases.amount_push), 0)')
            ->whereColumn('purchases.farmer_id', 'farmers.id');

        foreach ([$poidsVendu, $montantRegle, $montantPush] as $total) {
            $this->bornerAuPerimetre($total);
        }

        return [
            'sold_weight' => $poidsVendu,
            'paid_amount' => $montantRegle,
            'push_amount' => $montantPush,
        ];
    }

    /**
     * Borne un total à la campagne et à la période retenues.
     *
     * Sans campagne (« toutes campagnes »), aucune borne : le total porte sur
     * l'historique complet, ce que l'écran annonce alors explicitement.
     *
     * @param \Illuminate\Database\Query\Builder $query
     */
    private function bornerAuPerimetre($query): void
    {
        if (! $this->filtreParActivite()) {
            return;
        }

        // Même prudence qu'activiteParProducteur() : « = null » ne filtre pas,
        // il vide.
        if ($campagne = $this->periode->campagneId()) {
            $query->where('purchases.year_id', '=', $campagne);
        }

        $this->periode->appliquerA($query, 'purchases.created_at');
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES
    // ------------------------------------------------------------------------

    /**
     * La recherche générale.
     *
     * ⚠️ **TOUT LE BLOC VIT DANS UN GROUPE.** Sans lui, le premier « orWhere »
     * annule le cloisonnement posé plus haut — en SQL, AND lie plus fort que OR —
     * et la liste montre les producteurs des autres coopératives, sans la moindre
     * erreur visible.
     *
     * ----------------------------------------------------------------------------
     *  LE « OR » N'EST PAS UN PROBLÈME ICI — MESURÉ, CONTRE L'INTUITION
     * ----------------------------------------------------------------------------
     *
     * Pour un terme SÉLECTIF — l'usage réel : on cherche UN producteur par son
     * matricule, son nom ou son numéro — la base fusionne les index
     * (index_merge / sort_union sur identifier, lastname, firstname, phone) :
     * 1 à 4 ms, comptage de pagination compris. Ne pas réécrire cette recherche
     * en UNION « pour la rendre plus rapide » sans avoir lu un EXPLAIN.
     */
    private function appliquerRecherche(Builder $query, $recherche): void
    {
        if (! $recherche) {
            return;
        }

        $prefixe = $recherche . '%';
        $telephone = preg_replace('/[^0-9]/', '', $recherche);

        // La coopérative est une entité LIÉE : ses identifiants sont résolus en
        // une requête indexée, puis filtrés par clé étrangère. Un « orWhereHas »
        // ici produirait une sous-requête corrélée réévaluée pour CHAQUE ligne.
        $agribusinessIds = Agribusiness::query()
            ->where(function ($q) use ($prefixe) {
                $q->where('name', 'like', $prefixe)
                    ->orWhere('sigle', 'like', $prefixe);
            })
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('id');

        $query->where(function (Builder $q) use ($prefixe, $telephone, $agribusinessIds) {
            $q->where('farmers.identifier', 'like', $prefixe)
                ->orWhere('farmers.lastname', 'like', $prefixe)
                ->orWhere('farmers.firstname', 'like', $prefixe);

            // Le numéro est stocké sans séparateur : on compare des chiffres à
            // des chiffres, sinon « 07 00 00 » ne trouve jamais rien.
            if ($telephone !== '') {
                $q->orWhere('farmers.phone', 'like', $telephone . '%');
            }

            if ($agribusinessIds->isNotEmpty()) {
                $q->orWhereIn('farmers.agribusiness_id', $agribusinessIds);
            }
        });
    }

    /**
     * Les critères nommés du filtre avancé. Ils s'ajoutent en ET : chacun
     * restreint davantage.
     */
    private function appliquerCriteresNommes(Builder $query, array $criteres): void
    {
        $champs = [
            'matricule' => 'farmers.identifier',
            'nom' => 'farmers.lastname',
            'prenom' => 'farmers.firstname',
        ];

        foreach ($champs as $critere => $colonne) {
            $valeur = $criteres[$critere] ?? null;

            if (! is_string($valeur) || trim($valeur) === '') {
                continue;
            }

            $query->where($colonne, 'like', trim($valeur) . '%');
        }

        // Le numéro est renettoyé ici : le composant le fait déjà pour le confort
        // de saisie, mais une requête Livewire se forge à la main. Ce qui garde
        // une règle, c'est toujours le serveur.
        $telephone = preg_replace('/[^0-9]/', '', (string) ($criteres['telephone'] ?? ''));

        if ($telephone !== '') {
            $query->where('farmers.phone', 'like', $telephone . '%');
        }

        /**
         * ⚠️ LE DÉPARTEMENT SE COMPARE À L'IDENTIQUE, PAS EN « COMMENCE PAR ».
         *
         * Il était traité comme les champs de texte libre ci-dessus, parce qu'il
         * se saisissait au clavier. C'est maintenant une liste déroulante
         * alimentée par le référentiel : la valeur reçue est un nom exact, et un
         * « like BOUNA% » ramènerait aussi BOUNAKRO — un département voisin que
         * personne n'a demandé, sans que rien ne le signale.
         *
         * ⚠️ C'EST LE DÉPARTEMENT DU PRODUCTEUR, pas la délégation de sa
         * coopérative. Les intervertir donnerait des résultats faux sans lever la
         * moindre erreur.
         */
        $departement = $criteres['departement'] ?? null;

        if (is_string($departement) && trim($departement) !== '') {
            $query->where('farmers.departement', '=', trim($departement));
        }

        $this->appliquerDelegationChoisie($query, $criteres['delegation'] ?? null);
    }

    /**
     * ============================================================================
     *  LE CRITERE « DELEGATION REGIONALE »
     * ============================================================================
     *
     * Il retient les producteurs dont le DEPARTEMENT appartient a cette
     * delegation, en s'appuyant sur le referentiel « departements ».
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ POURQUOI PAS « farmers.delegation », QUI EXISTE POURTANT
     * ----------------------------------------------------------------------------
     *
     * Parce que cette colonne est incomplete. Mesure en base de developpement :
     * 33 386 producteurs sur 248 034 l'ont a NULL — et pour la seule delegation
     * de DIVO, filtrer dessus rend 19 641 producteurs la ou le referentiel en
     * rattache 22 994. Plus de trois mille producteurs, pourtant bien pourvus
     * d'un departement, disparaitraient d'une liste censee montrer leur
     * delegation.
     *
     * Passer par les departements donne en outre la MEME definition que la liste
     * deroulante de l'ecran, qui propose les departements de la delegation
     * choisie. Deux definitions concurrentes de « appartenir a une delegation »
     * finiraient immanquablement par diverger.
     *
     * ⚠️ CE CRITERE NE PEUT QUE RESTREINDRE. Il s'ajoute en ET au cloisonnement
     * pose plus haut : un « delegation » forge a la main par un profil borne a sa
     * delegation ne lui ouvre rien, il lui rend une liste vide.
     *
     * ⚠️ LA BRANCHE FINALE FERME. Une delegation inconnue ne rend aucun
     * departement : plutot qu'ignorer le critere — ce qui afficherait la liste
     * entiere sous un filtre que l'utilisateur croit applique — on ne rend rien.
     */
    private function appliquerDelegationChoisie(Builder $query, $delegation): void
    {
        /**
         * ⚠️ ON N'EXIGE PAS UNE CHAINE, ET CE N'EST PAS DE LA COMPLAISANCE.
         *
         * Un « is_string() » ici ecarterait SILENCIEUSEMENT un identifiant recu
         * sous une autre forme — typiquement l'objet Uuid que rend un modele
         * fraichement cree, ou un entier pour les delegations les plus anciennes,
         * dont l'id est numerique. Le critere serait alors ignore et la liste
         * rendue PLUS LARGE que demandee, sans la moindre erreur.
         *
         * On refuse donc seulement ce qui ne peut pas etre un identifiant.
         */
        if (empty($delegation) || is_array($delegation)) {
            return;
        }

        $departements = Departement::nomsDeLaDelegation((string) $delegation);

        if ($departements === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('farmers.departement', $departements);
    }
}
