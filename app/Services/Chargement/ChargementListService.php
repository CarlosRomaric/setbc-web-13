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
 *  LE PÉRIMÈTRE, EN UN TABLEAU
 * ----------------------------------------------------------------------------
 *
 *   profil                                        périmètre
 *   -------------------------------------------   -------------------------
 *   type DELEGATION                               sa seule délégation
 *   type CONSEIL, rôle ADMINISTRATEUR,            le pays entier
 *      rôle DEVELOPER, rôle PANELYS
 *   tout autre compte rattaché à une coopérative  sa seule coopérative
 *   tout autre compte SANS coopérative            rien
 *
 * ⚠️ L'ORDRE EST DU COMPORTEMENT. DELEGATION est évalué EN PREMIER : un compte
 * régional qui porterait aussi un rôle d'administration reste borné à sa
 * délégation. Le profil le plus restrictif l'emporte. Déplacer ce test après
 * celui des profils nationaux ouvrirait le pays à ce compte sans qu'aucune
 * règle n'ait été réécrite — un test le garde.
 *
 * ⚠️ CE QUI N'A PAS ÉTÉ REPRIS DE L'ÉCRAN DES ACHATS. Là-bas, le périmètre se
 * calcule en DEUX temps : quelle organisation, puis quels AGENTS de cette
 * organisation — et seuls les achats saisis par un DÉLÉGUÉ comptent. Cette
 * seconde règle ne se transpose PAS ici : un chargement est demandé par un ADG
 * ou un compte coopérative, jamais par un délégué. La recopier aurait vidé tous
 * les écrans. Ne pas déduire une règle de cloisonnement du comportement d'un
 * autre écran : ce dépôt a déjà payé cette erreur sur le profil CONSEIL.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE RATTACHEMENT À UNE COOPÉRATIVE EST INDIRECT
 * ----------------------------------------------------------------------------
 *
 * La table « chargements » ne porte PAS de agribusiness_id. Elle porte un
 * « user_id » : celui du compte qui a demandé le chargement. La coopérative, et
 * au-delà la délégation, se lisent donc sur l'AUTEUR :
 *
 *      chargement -> user_id -> users.agribusiness_id -> agribusinesses.delegation_id
 *
 * ⚠️ La délégation se lit sur la COOPÉRATIVE de l'auteur, PAS sur la colonne
 * delegation_id de l'auteur lui-même. Les deux colonnes existent et ne disent
 * pas la même chose.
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
 */
class ChargementListService
{
    /**
     * Les relations préchargées.
     *
     * ⚠️ « chargementItems » est indispensable : TROIS colonnes de l'écran la
     * lisent (quantité chargée, statut, actions). Sans elle, c'est une requête
     * par ligne affichée — voir ChargementTableQueryCountTest.
     */
    public const RELATIONS = ['speculation', 'storages', 'year', 'chargementItems'];

    /** Le seul profil borné à un TERRITOIRE. Évalué en premier. */
    public const TYPE_DELEGATION = 'DELEGATION';

    /**
     * Le profil national identifié par son « type » et non par un rôle.
     *
     * ⚠️ Les trois autres profils nationaux (ADMINISTRATEUR, DEVELOPER,
     * PANELYS) sont reconnus par leur RÔLE. Mélanger « type » et rôles n'est pas
     * élégant, mais c'est ainsi que le reste de l'application identifie CONSEIL
     * — voir AgribusinessController, qui écrit à quatre reprises
     * in_array(type, ['CONSEIL', 'DEVELOPER', 'PANELYS', 'ADMIN']).
     */
    public const TYPE_CONSEIL = 'CONSEIL';

    /**
     * Les rôles qui valent périmètre national.
     *
     * Ce sont les noms exacts de la table « roles » : isAdmin() correspond à
     * ADMINISTRATEUR, pas à « ADMIN ». Une faute de frappe ne produirait aucune
     * erreur — seulement un compte silencieusement borné à sa coopérative.
     */
    public const ROLES_NATIONAUX = ['ADMINISTRATEUR', 'DEVELOPER', 'PANELYS'];

    /**
     * La valeur « aucun filtre » du menu de statut ET du menu de campagne.
     * Les deux menus partagent la même convention, écrite dans leurs gabarits.
     */
    public const AUCUN_FILTRE = 'tout';

    /**
     * La traduction du menu de statut vers ce qui est réellement stocké.
     *
     * ⚠️ CE N'EST PAS UNE ÉGALITÉ. Le menu envoie « en attente », « terminé » et
     * « en pause » en minuscules, la base stocke « En attente », « Terminé » et
     * « En pause ». Une valeur absente de cette table ne restreint RIEN.
     *
     * Le code remplacé avait ici un « sinon » sans garde qui envoyait toute
     * valeur inconnue sur « En pause ». Le menu n'émettant que des valeurs
     * connues, le résultat était juste par accident ; un menu enrichi ou un
     * paramètre forgé filtrait silencieusement sur un statut que personne
     * n'avait demandé.
     */
    public const STATUTS = [
        'en attente' => 'En attente',
        'terminé' => 'Terminé',
        'Démarré' => 'Démarré',
        'en pause' => 'En pause',
    ];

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
     * La requête de l'écran : cloisonnée, puis filtrée.
     *
     * ⚠️ L'ORDRE DES DEUX ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN. Le cloisonnement
     * D'ABORD, les critères ensuite — et la recherche toujours enfermée dans un
     * groupe (voir rechercher()).
     */
    public function query(): Builder
    {
        $requete = Chargement::query()
            ->orderByDesc('created_at')
            ->with(self::RELATIONS);

        $this->limiterAuPerimetre($requete);

        $this->rechercher($requete);
        $this->filtrerSurLesDates($requete);
        $this->filtrerSurLeStatut($requete);
        $this->filtrerSurLaCampagne($requete);

        return $requete;
    }

    /**
     * Ce chargement fait-il partie de ce que ce compte a le droit de voir ?
     *
     * Une requête « exists » sur la liste cloisonnée — SANS les filtres de
     * l'écran (recherche, dates, statut, campagne) : la question est un DROIT,
     * pas ce que les filtres du moment affichent. C'est pourquoi on n'appelle
     * pas query(), qui les applique.
     *
     * Sert aux exports du détail d'un chargement : la fenêtre la pose AVANT
     * d'annoncer un fichier, le job la repose avant de l'écrire.
     */
    public function contient($chargementId): bool
    {
        if (empty($chargementId)) {
            return false;
        }

        $requete = Chargement::query()->whereKey($chargementId);

        $this->limiterAuPerimetre($requete);

        return $requete->exists();
    }

    // ------------------------------------------------------------------------
    // LE PÉRIMÈTRE
    // ------------------------------------------------------------------------

    /**
     * Restreindre aux chargements que ce compte a le droit de voir.
     *
     * ⚠️ NE PAS RÉORDONNER CES TROIS BRANCHES — voir l'avertissement en tête de
     * classe. Le plus restrictif passe en premier.
     */
    private function limiterAuPerimetre(Builder $requete): void
    {
        if ($this->utilisateur->type === self::TYPE_DELEGATION) {
            $this->bornerALaDelegation($requete, $this->utilisateur->delegation_id);

            return;
        }

        if ($this->estUnProfilNational()) {
            return;
        }

        $this->bornerALaCooperative($requete, $this->utilisateur->agribusiness_id);
    }

    /**
     * Les profils dont le périmètre est le pays entier.
     *
     * ⚠️ ADMINISTRATEUR, CONSEIL, DEVELOPER ET PANELYS SONT ÉQUIVALENTS ICI. Le
     * seul profil borné à un territoire, c'est DELEGATION. La confusion entre
     * les deux a déjà coûté cher dans ce dépôt : rangé par erreur parmi les
     * profils régionaux, le Conseil s'était retrouvé privé de la quasi-totalité
     * de son export.
     *
     * ⚠️ ON LIT LA RELATION, PAS isAdmin() / isDeveloper() / isPanelysAgent().
     *
     * Ces trois aides passent par « hasRole() », qui interroge la base À CHAQUE
     * APPEL (« roles()->pluck('name') », la forme constructeur de requête, qui
     * ignore la relation déjà chargée). Les enchaîner coûtait donc TROIS
     * requêtes par appel — et le socle rappasoft appelle query() plusieurs fois
     * par rendu.
     *
     * Ce n'est pas une optimisation théorique : c'est exactement ce que le test
     * de coût a attrapé quand cette méthode a été écrite avec les trois aides.
     * Lire « ->roles » (la PROPRIÉTÉ, pas la méthode) charge une fois et garde
     * le résultat sur le modèle pour toute la requête HTTP.
     */
    private function estUnProfilNational(): bool
    {
        if ($this->utilisateur->type === self::TYPE_CONSEIL) {
            return true;
        }

        return $this->utilisateur->roles
            ->pluck('name')
            ->intersect(self::ROLES_NATIONAUX)
            ->isNotEmpty();
    }

    /**
     * Les chargements demandés depuis les coopératives de cette délégation.
     *
     * 🔐 PORTE FERMÉE SI LA DÉLÉGATION EST INCONNUE. Un périmètre qu'on ne sait
     * pas calculer ne doit jamais se traduire par « alors tout » : c'est ainsi
     * que ce dépôt s'est déjà retrouvé avec des restrictions qui DISPARAISSENT
     * au lieu de s'appliquer. Un écran vide se remarque et se signale ; un écran
     * trop plein, non.
     */
    private function bornerALaDelegation(Builder $requete, $delegationId): void
    {
        if (empty($delegationId)) {
            $requete->whereRaw('1 = 0');

            return;
        }

        $requete->whereIn('user_id', function ($sous) use ($delegationId) {
            $sous->select('users.id')
                ->from('users')
                ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
                ->where('agribusinesses.delegation_id', $delegationId);
        });
    }

    /**
     * Les chargements demandés depuis cette coopérative.
     *
     * ⚠️ UNE SOUS-REQUÊTE, PAS UNE LISTE D'IDENTIFIANTS. Le code d'origine
     * chargeait TOUS les comptes de la coopérative en mémoire, les parcourait
     * pour en extraire les identifiants, puis les réinjectait un par un dans un
     * « whereIn ». Autant d'objets construits que la coopérative a de comptes,
     * autant de paramètres liés — et SQL Server en refuse au-delà de 2100.
     *
     * 🔐 Porte fermée, là aussi, si le compte n'a pas de coopérative.
     */
    private function bornerALaCooperative(Builder $requete, $agribusinessId): void
    {
        if (empty($agribusinessId)) {
            $requete->whereRaw('1 = 0');

            return;
        }

        $requete->whereIn('user_id', User::query()
            ->select('id')
            ->where('agribusiness_id', '=', $agribusinessId));
    }

    // ------------------------------------------------------------------------
    // LA RECHERCHE
    // ------------------------------------------------------------------------

    /**
     * 🔐 TOUTES LES CONDITIONS DE RECHERCHE SONT DANS UN SEUL GROUPE.
     *
     * Le « where(function ($sous) { ... }) » ouvre une PARENTHÈSE dans le SQL.
     * C'est ce qui empêche la recherche de percer le cloisonnement, et ce n'est
     * pas une précaution théorique :
     *
     * Le code d'origine enchaînait « ->when(recherche, ...) » puis
     * « ->whereIn('user_id', ...) ». Le « when » de Laravel n'ouvre AUCUNE
     * parenthèse — il exécute simplement la fonction sur le même constructeur.
     * Le SQL produit était donc plat :
     *
     *   where reference like ? or quantity like ? or load_quantity like ?
     *      or exists(spéculation...) or exists(magasin...) and user_id in (...)
     *
     * Or en SQL, AND lie plus fort que OR : la restriction de périmètre ne
     * portait que sur le DERNIER terme. Un compte coopérative qui cherchait la
     * référence d'un chargement d'une autre coopérative le voyait — et ne voyait
     * que lui.
     *
     * ⚠️ NE JAMAIS SORTIR UN « orWhere » DE CE GROUPE, quelle que soit la
     * raison. Un test le vérifie en cherchant explicitement la référence d'un
     * chargement hors périmètre.
     *
     * ⚠️ La branche « autres profils » cherchait auparavant dans une colonne
     * « delegation_name » que « chargements » ne possède pas : la requête était
     * refusée par le moteur, et l'écran renvoyait une erreur 500 dès qu'un
     * administrateur ou une délégation tapait quoi que ce soit. Il n'y a plus
     * qu'une seule recherche, la même pour tous.
     */
    private function rechercher(Builder $requete): void
    {
        if ($this->recherche === null || $this->recherche === '') {
            return;
        }

        $terme = '%' . $this->recherche . '%';

        $requete->where(function ($sous) use ($terme) {
            $sous->where('reference', 'like', $terme)
                ->orWhere('quantity', 'like', $terme)
                ->orWhere('load_quantity', 'like', $terme)
                ->orWhereHas('speculation', function ($speculation) use ($terme) {
                    $speculation->where('speculation_name', 'like', $terme);
                })
                ->orWhereHas('storages', function ($magasin) use ($terme) {
                    $magasin->where('name', 'like', $terme);
                });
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

    /** Une valeur inconnue ne restreint RIEN — voir la note de STATUTS. */
    private function filtrerSurLeStatut(Builder $requete): void
    {
        if (! isset(self::STATUTS[$this->statut])) {
            return;
        }

        $requete->where('status', '=', self::STATUTS[$this->statut]);
    }

    private function filtrerSurLaCampagne(Builder $requete): void
    {
        if ($this->campagne === self::AUCUN_FILTRE || $this->campagne === '') {
            return;
        }

        $requete->where('year_id', $this->campagne);
    }
}
