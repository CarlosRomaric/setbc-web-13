<?php

namespace App\Services\Delegation;

use App\Models\Delegation;
use App\Models\User;
use App\Support\CampagnePeriode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LA LISTE DES DÉLÉGATIONS RÉGIONALES, ORIENTÉE ACTIVITÉ
 * ============================================================================
 *
 * Elle rend les délégations avec leurs quatre indicateurs métier : quantité
 * achetée, quantité chargée, coopératives actives, producteurs actifs — tous
 * bornés à la campagne et à la période choisies.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ IL Y A TREIZE DÉLÉGATIONS. CE N'EST PAS UN DÉTAIL D'ÉCHELLE.
 * ----------------------------------------------------------------------------
 *
 * C'est ce qui justifie deux choix qui seraient déraisonnables ailleurs :
 *
 *  - **aucune pagination** : la liste tient sur un écran, et la découper
 *    obligerait à cliquer pour voir la treizième ;
 *  - **un tri par CODIFICATION OFFICIELLE** (`delegations.identifier` : 01, 02,
 *    03…) et non par volume. Le Conseil lit cette liste comme un annuaire : il
 *    cherche une délégation qu'il connaît, il ne découvre pas un classement.
 *    C'est l'inverse de l'écran des coopératives, et c'est voulu.
 *
 * ⚠️ Le code n'est PAS affiché — il ne sert qu'à l'ordre. L'afficher ajouterait
 * une colonne que personne ne lit sur un écran qui doit en perdre.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ ELLE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * Tout lui est REMIS, comme à AgribusinessListService et FarmerListService. Un
 * job de queue n'a ni session ni utilisateur connecté : un « session() » y
 * renvoie silencieusement null et calcule faux.
 */
class DelegationListService
{
    /** L'utilisateur dont on calcule le périmètre. */
    private User $user;

    /** La campagne et la période d'activité, ou null. */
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

    // ------------------------------------------------------------------------
    // LE POINT D'ENTRÉE
    // ------------------------------------------------------------------------

    /**
     * @param array $criteres Clé reconnue : « search ».
     */
    public function query(array $criteres = []): Builder
    {
        $query = $this->requeteCloisonnee();

        $this->appliquerRecherche($query, $criteres['search'] ?? null);

        return $query;
    }

    /**
     * 🔐 QUI VOIT QUELLES DÉLÉGATIONS.
     *
     * Les profils NATIONAUX — Conseil, administrateur, développeur, agent
     * Panelys — les voient toutes. C'est la même liste que
     * AgribusinessListService::voitToutesLesDelegations(), et le Conseil en fait
     * partie : son périmètre est le pays entier.
     *
     * Tout autre profil est borné à SA délégation.
     *
     * ⚠️ La dernière branche FERME. Un cloisonnement qui échoue ne doit jamais
     * s'ouvrir « par défaut » : mieux vaut une liste vide, qu'on remarque,
     * qu'une liste complète, qu'on ne remarque pas.
     */
    private function requeteCloisonnee(): Builder
    {
        $query = $this->requeteDeBase();

        if ($this->voitToutesLesDelegations()) {
            return $query;
        }

        $delegationId = $this->user->delegation_id;

        if (empty($delegationId)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('delegations.id', $delegationId);
    }

    private function voitToutesLesDelegations(): bool
    {
        return $this->user->isAdmin()
            || $this->user->isDeveloper()
            || $this->user->isPanelysAgent()
            || $this->user->type === 'CONSEIL';
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE ET SES QUATRE INDICATEURS
    // ------------------------------------------------------------------------

    private function requeteDeBase(): Builder
    {
        return Delegation::query()
            ->select('delegations.*')
            /**
             * ⚠️ LEFT JOIN, ET SURTOUT PAS INNER JOIN. Une délégation sans la
             * moindre activité sur la période doit RESTER dans la liste, à zéro :
             * « toutes les DR s'affichent » est une exigence explicite, et une
             * délégation qui disparaît se remarque beaucoup moins qu'une
             * délégation à zéro.
             *
             * D'où le COALESCE sur chaque colonne : l'absence de ligne jointe
             * donne NULL, et une cellule vide se confond avec une colonne oubliée.
             */
            ->leftJoinSub($this->achatsParDelegation(), 'activite', function ($jointure) {
                $jointure->on('activite.delegation_id', '=', 'delegations.id');
            })
            ->leftJoinSub($this->chargementsParDelegation(), 'chargement', function ($jointure) {
                $jointure->on('chargement.delegation_id', '=', 'delegations.id');
            })
            ->selectRaw('COALESCE(activite.purchased_weight, 0) AS purchased_weight')
            ->selectRaw('COALESCE(activite.active_cooperatives, 0) AS active_cooperatives')
            ->selectRaw('COALESCE(activite.active_farmers, 0) AS active_farmers')
            ->selectRaw('COALESCE(chargement.loaded_weight, 0) AS loaded_weight')
            /**
             * ⚠️ **LE TRI EST LA CODIFICATION OFFICIELLE, PAS LE VOLUME.**
             * Explicitement demandé, et explicitement différent de l'écran des
             * coopératives. `identifier` porte « 01 », « 02 »… — une CHAÎNE, donc
             * un tri lexicographique, ce qui tombe juste tant que les codes sont
             * sur deux chiffres avec un zéro de tête (vérifié : 01 à 13).
             *
             * Le départage par nom n'est pas cosmétique : une délégation sans
             * code — ou deux qui partagent le même — laisserait sinon un ordre que
             * la base est libre de changer d'une requête à l'autre.
             */
            ->orderBy('delegations.identifier')
            ->orderBy('delegations.delegation_name');
    }

    /**
     * ============================================================================
     *  LES ACHATS, AGRÉGÉS PAR DÉLÉGATION
     * ============================================================================
     *
     * Trois indicateurs en UN passage : le poids acheté, les coopératives qui
     * ont acheté, et les producteurs qui ont vendu.
     *
     * ⚠️ Le chemin de rattachement est celui de tout le reste de l'application :
     * achat -> utilisateur qui l'a saisi -> sa coopérative -> sa délégation. Il
     * n'existe PAS de colonne « delegation_id » sur l'achat, et
     * `farmers.delegation` (un NOM, pas une clé) ne dit pas la même chose.
     *
     * ⚠️ COUNT(DISTINCT …) pour les deux comptes : une coopérative qui fait mille
     * achats reste UNE coopérative, un producteur qui vend vingt fois reste UN
     * producteur. C'est l'erreur la plus facile à commettre ici, et la plus
     * difficile à repérer — le chiffre reste plausible.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    private function achatsParDelegation()
    {
        $achats = DB::table('purchases')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->join('purchase_items', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->select('agribusinesses.delegation_id')
            ->selectRaw('COALESCE(SUM(purchase_items.weight), 0) AS purchased_weight')
            ->selectRaw('COUNT(DISTINCT agribusinesses.id) AS active_cooperatives')
            ->selectRaw('COUNT(DISTINCT purchases.farmer_id) AS active_farmers')
            ->whereNotNull('agribusinesses.delegation_id')
            ->groupBy('agribusinesses.delegation_id');

        return $this->borner($achats, 'purchases');
    }

    /**
     * Les chargements, agrégés par délégation.
     *
     * ⚠️ **ON SOMME `chargement_items.weight`, PAS `chargements.load_quantity`.**
     * Cette colonne dénormalisée n'est tenue à jour que par le chemin mobile : le
     * back-office l'initialise à zéro et ne la met jamais à jour. S'en servir
     * ferait apparaître à zéro toute délégation dont les chargements ont été
     * saisis depuis le site. Même règle que AgribusinessMetrics — et que les
     * écrans de chargement, qui l'avaient comprise avant nous.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    private function chargementsParDelegation()
    {
        $chargements = DB::table('chargements')
            ->join('users', 'users.id', '=', 'chargements.user_id')
            ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->join('chargement_items', 'chargement_items.chargement_id', '=', 'chargements.id')
            ->select('agribusinesses.delegation_id')
            ->selectRaw('COALESCE(SUM(chargement_items.weight), 0) AS loaded_weight')
            ->whereNotNull('agribusinesses.delegation_id')
            ->groupBy('agribusinesses.delegation_id');

        return $this->borner($chargements, 'chargements');
    }

    /**
     * La campagne et la période, posées sur la table donnée.
     *
     * ⚠️ Sans campagne, on ne borne RIEN plutôt que de tout mettre à zéro : la
     * liste des délégations doit rester lisible même si la campagne n'a pas pu
     * être déterminée.
     *
     * ⚠️ Les bornes portent sur `created_at`, jamais sur `chargements.date` —
     * même convention que ChargementListService et AgribusinessMetrics. « date »
     * est la date d'enlèvement ANNONCÉE, « created_at » celle de la saisie. En
     * choisir une autre ici donnerait deux écrans qui ne comptent pas la même
     * chose pour la même période.
     *
     * @param \Illuminate\Database\Query\Builder $query
     * @return \Illuminate\Database\Query\Builder
     */
    private function borner($query, string $table)
    {
        if (! $this->periode || ! $this->periode->campagneId()) {
            return $query;
        }

        $query->where($table . '.year_id', '=', $this->periode->campagneId());

        // ⚠️ La période peut ne poser AUCUNE borne, et ce n'est pas un oubli :
        // quand elle couvre toute la campagne, les achats que l'horloge des
        // terminaux a antidatés doivent rester comptés. Voir CampagnePeriode.
        $this->periode->appliquerA($query, $table . '.created_at');

        return $query;
    }

    /** La recherche, sur le nom de la délégation. */
    private function appliquerRecherche(Builder $query, $recherche): void
    {
        if (! $recherche) {
            return;
        }

        /**
         * ⚠️ TOUT LE BLOC VIT DANS UN GROUPE. Sans lui, le premier « orWhere »
         * annulerait le cloisonnement posé plus haut — en SQL, AND lie plus fort
         * que OR — et un profil borné à sa délégation verrait toutes les autres
         * dès qu'il tape une lettre.
         *
         * 🐞 La version précédente enchaînait quatre « where » (et non
         * « orWhere ») sur le nom, le prénom du responsable et son téléphone : la
         * recherche ne trouvait donc QUE les délégations dont les quatre champs
         * contiennent le terme, c'est-à-dire aucune. Elle était inopérante.
         */
        $contient = '%' . $recherche . '%';

        $query->where(function (Builder $q) use ($contient) {
            $q->where('delegations.delegation_name', 'like', $contient)
                ->orWhere('delegations.city', 'like', $contient)
                ->orWhere('delegations.identifier', 'like', $contient);
        });
    }
}
