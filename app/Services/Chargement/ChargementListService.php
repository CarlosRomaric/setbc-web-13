<?php

namespace App\Services\Chargement;

use App\Models\Chargement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ============================================================================
 *  LA REQUÊTE DE LA LISTE DES CHARGEMENTS
 * ============================================================================
 *
 * Cette classe répond à une seule question : **quels chargements cet utilisateur
 * a-t-il le droit de voir, une fois ses filtres appliqués ?** Elle rend un
 * « Builder » Eloquent, c'est-à-dire une requête PRÊTE mais PAS ENCORE
 * EXÉCUTÉE : c'est l'appelant qui décide de la paginer, de la trier ou de la
 * parcourir par paquets.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE RATTACHEMENT À UNE COOPÉRATIVE EST INDIRECT
 * ----------------------------------------------------------------------------
 *
 * La table « chargements » ne porte PAS de agribusiness_id. Elle porte un
 * « user_id » : celui du compte qui a demandé le chargement. La coopérative se
 * lit donc sur l'AUTEUR :
 *
 *      chargement -> user_id -> users.agribusiness_id
 *
 * C'est le chemin que suit le cloisonnement, et c'est lui qu'une refactorisation
 * distraite ferait disparaître — sans la moindre erreur, en élargissant
 * simplement ce que l'écran montre.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CETTE CLASSE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * Tout ce dont elle a besoin lui est REMIS à la construction. Ce n'est pas une
 * préférence de style, c'est la correction d'un défaut que ce dépôt a déjà payé
 * ailleurs : un service d'export lisait « session()->get(...) » alors qu'il
 * tourne dans un WORKER DE QUEUE, où il n'y a pas de session. La valeur y était
 * toujours nulle, la restriction tombait, et le fichier envoyé par mail
 * contenait plus de lignes que son destinataire n'en voyait à l'écran.
 *
 * Une classe qui ne peut pas se construire sans ses valeurs ne peut pas commettre
 * cette erreur.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE QUE CETTE CLASSE NE CORRIGE PAS (ENCORE)
 * ----------------------------------------------------------------------------
 *
 * Cette extraction est à comportement CONSTANT : elle déplace la logique, elle
 * ne la répare pas. Trois défauts sont donc reproduits À L'IDENTIQUE, chacun
 * figé par un test de ChargementTableScopeTest :
 *
 *   1. la recherche fait tomber le cloisonnement (voir rechercher()) ;
 *   2. la branche « autres profils » ne pose aucune restriction de périmètre ;
 *   3. et sa recherche vise une colonne inexistante.
 *
 * Les corriger ici, en douce, aurait rendu la refactorisation invérifiable : on
 * n'aurait plus su si un écart venait du déplacement ou de la correction.
 */
class ChargementListService
{
    /**
     * Les relations préchargées.
     *
     * ⚠️ « chargementItems » n'était PAS de la liste, alors que TROIS colonnes de
     * l'écran la lisent (quantité chargée, statut, actions) : c'était une requête
     * par ligne affichée. L'ajouter ne change aucun résultat, seulement le nombre
     * de requêtes — voir ChargementTableQueryCountTest.
     */
    public const RELATIONS = ['speculation', 'storages', 'year', 'chargementItems'];

    /** Les types de compte dont le périmètre est leur seule coopérative. */
    public const TYPES_COOPERATIVE = ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'];

    /**
     * La valeur « aucun filtre » du menu de statut ET du menu de campagne.
     * Les deux menus partagent la même convention, écrite dans leurs gabarits.
     */
    public const AUCUN_FILTRE = 'tout';

    /**
     * La traduction du menu de statut vers ce qui est réellement stocké.
     *
     * ⚠️ CE N'EST PAS UNE ÉGALITÉ. Le menu envoie « en attente » et « terminé »
     * en minuscules, la base stocke « En attente » et « Terminé ». Toute valeur
     * absente de cette table retombe sur STATUT_PAR_DEFAUT — voir plus bas.
     */
    public const STATUTS = [
        'en attente' => 'En attente',
        'terminé' => 'Terminé',
        'Démarré' => 'Démarré',
    ];

    /**
     * ⚠️ LE « SINON » D'ORIGINE, REPRODUIT TEL QUEL.
     *
     * Le code remplacé testait « en attente », puis « terminé », puis
     * « Démarré », et envoyait TOUT LE RESTE sur « En pause ». Le menu n'émet
     * aujourd'hui que « en pause », donc le résultat est juste — par accident.
     * Une valeur inconnue filtrerait silencieusement sur « En pause » au lieu de
     * ne rien filtrer. Comportement figé par un test ; à trancher avec le reste.
     */
    public const STATUT_PAR_DEFAUT = 'En pause';

    /** Le compte qui regarde l'écran. C'est lui qui détermine le périmètre. */
    private User $utilisateur;

    /** Le terme saisi dans la recherche, ou null. */
    private ?string $recherche;

    /** Bornes sur created_at (format Y-m-d), ou null. */
    private ?string $dateDebut;
    private ?string $dateFin;

    /** Valeur du menu de statut (voir STATUTS) — « tout » = aucun filtre. */
    private string $statut;

    /** Identifiant de campagne — « tout » = aucun filtre. */
    private string $campagne;

    public function __construct(
        User $utilisateur,
        ?string $recherche = null,
        ?string $dateDebut = null,
        ?string $dateFin = null,
        string $statut = self::AUCUN_FILTRE,
        string $campagne = self::AUCUN_FILTRE
    ) {
        $this->utilisateur = $utilisateur;
        $this->recherche = $recherche;
        $this->dateDebut = $dateDebut;
        $this->dateFin = $dateFin;
        $this->statut = $statut;
        $this->campagne = $campagne;
    }

    /**
     * La requête complète : périmètre, recherche, puis filtres.
     *
     * ⚠️ L'ORDRE DES APPELS FAIT PARTIE DU COMPORTEMENT. La recherche est posée
     * AVANT le périmètre, comme dans le code d'origine, parce que cet ordre est
     * visible dans le SQL produit (voir rechercher()).
     *
     * 🔴 DÉFAUT REPRODUIT — LES DEUX MENUS NE MARCHENT QUE POUR UNE COOPÉRATIVE.
     * Le code d'origine appliquait le filtre de statut et celui de campagne
     * UNIQUEMENT dans sa branche coopérative : pour tout autre profil, les deux
     * menus déroulants de l'écran sont décoratifs. On choisit, rien ne bouge, et
     * aucune erreur ne le signale. Comportement figé par deux tests ; à corriger
     * avec le périmètre, dans la même tranche.
     */
    public function query(): Builder
    {
        $requete = Chargement::query()
            ->orderByDesc('created_at')
            ->with(self::RELATIONS);

        $this->rechercher($requete);
        $this->limiterAuPerimetre($requete);
        $this->filtrerSurLesDates($requete);

        if ($this->estUnProfilCooperative()) {
            $this->filtrerSurLeStatut($requete);
            $this->filtrerSurLaCampagne($requete);
        }

        return $requete;
    }

    /** Ce compte voit-il par le périmètre « une seule coopérative » ? */
    public function estUnProfilCooperative(): bool
    {
        return in_array($this->utilisateur->type, self::TYPES_COOPERATIVE, true);
    }

    // ------------------------------------------------------------------------
    // LE PÉRIMÈTRE
    // ------------------------------------------------------------------------

    /**
     * Restreindre aux chargements que ce compte a le droit de voir.
     *
     * 🔴 DÉFAUT REPRODUIT — pour tout profil qui n'est PAS coopérative, il n'y a
     * AUCUNE restriction : la totalité des chargements du pays remonte, y compris
     * pour un compte DELEGATION, MAGASINIER ou ADMIN. ACHETEUR. Le périmètre
     * cible est tranché (DELEGATION = sa délégation ; ADMINISTRATEUR, CONSEIL,
     * DEVELOPER, PANELYS = le pays ; les autres = leur coopérative), mais il sera
     * posé dans une tranche dédiée, avec ses propres tests vus rouges d'abord.
     */
    private function limiterAuPerimetre(Builder $requete): void
    {
        if (! $this->estUnProfilCooperative()) {
            return;
        }

        /*
         * ⚠️ UNE SOUS-REQUÊTE, PAS UNE LISTE D'IDENTIFIANTS.
         *
         * Le code d'origine chargeait TOUS les utilisateurs de la coopérative en
         * mémoire (« User::where(...)->get() »), puis les parcourait pour en
         * extraire les identifiants, pour finir par les réinjecter un par un dans
         * un « whereIn ». Trois inconvénients, aucun avantage :
         *
         *   - autant d'objets User construits que la coopérative a de comptes,
         *     et une grosse coopérative en compte des centaines ;
         *   - autant de paramètres liés dans la requête, alors que SQL Server
         *     refuse au-delà de 2100 ;
         *   - la liste est calculée même quand elle ne sert pas.
         *
         * La sous-requête laisse la base faire la jointure, sans rien ramener.
         */
        $requete->whereIn('user_id', User::query()
            ->select('id')
            ->where('agribusiness_id', '=', $this->utilisateur->agribusiness_id));
    }

    // ------------------------------------------------------------------------
    // LA RECHERCHE
    // ------------------------------------------------------------------------

    /**
     * 🔴 DÉFAUT REPRODUIT VOLONTAIREMENT — LA RECHERCHE PERCE LE CLOISONNEMENT.
     *
     * Les conditions ci-dessous ne sont PAS regroupées entre parenthèses, et le
     * périmètre est ajouté APRÈS. Le SQL produit est plat :
     *
     *   where reference like ? or quantity like ? or load_quantity like ?
     *      or exists(spéculation...) or exists(magasin...) and user_id in (...)
     *
     * En SQL, AND lie plus fort que OR : la restriction de périmètre ne porte que
     * sur le DERNIER terme. Un compte coopérative voit donc les chargements des
     * autres coopératives dès qu'il tape quelque chose.
     *
     * 🔧 LA CORRECTION TIENT EN UN MOT — « where(function ($sous) { ... }) »
     * autour du bloc — mais elle CHANGE ce que l'écran affiche. Elle relève donc
     * de la tranche suivante, avec un test retourné en connaissance de cause.
     *
     * 🔴 SECOND DÉFAUT REPRODUIT — pour un profil non-coopérative, la recherche
     * porte sur « delegation_name », colonne que « chargements » n'a pas : la
     * requête est refusée par le moteur et l'écran renvoie une erreur 500.
     */
    private function rechercher(Builder $requete): void
    {
        if ($this->recherche === null || $this->recherche === '') {
            return;
        }

        $terme = '%' . $this->recherche . '%';

        if (! $this->estUnProfilCooperative()) {
            $requete->where('delegation_name', 'like', $terme);

            return;
        }

        $requete->where('reference', 'like', $terme)
            ->orWhere('quantity', 'like', $terme)
            ->orWhere('load_quantity', 'like', $terme)
            ->orWhereHas('speculation', function ($sous) use ($terme) {
                $sous->where('speculation_name', 'like', $terme);
            })
            ->orWhereHas('storages', function ($sous) use ($terme) {
                $sous->where('name', 'like', $terme);
            });
    }

    // ------------------------------------------------------------------------
    // LES FILTRES
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LES BORNES PORTENT SUR « created_at », PAS SUR LA COLONNE « date ».
     *
     * Les deux existent sur la table et leurs noms se ressemblent : « date » est
     * la date d'enlèvement annoncée, « created_at » celle de la saisie. Les
     * confondre décalerait tout le filtrage sans qu'aucun test métier ne bronche.
     */
    private function filtrerSurLesDates(Builder $requete): void
    {
        if ($this->dateDebut) {
            $requete->whereDate('created_at', '>=', $this->dateDebut);
        }

        if ($this->dateFin) {
            $requete->whereDate('created_at', '<=', $this->dateFin);
        }
    }

    private function filtrerSurLeStatut(Builder $requete): void
    {
        if ($this->statut === self::AUCUN_FILTRE) {
            return;
        }

        $requete->where('status', '=', self::STATUTS[$this->statut] ?? self::STATUT_PAR_DEFAUT);
    }

    private function filtrerSurLaCampagne(Builder $requete): void
    {
        if ($this->campagne === self::AUCUN_FILTRE) {
            return;
        }

        $requete->where('year_id', $this->campagne);
    }
}
