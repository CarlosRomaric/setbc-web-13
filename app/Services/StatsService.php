<?php

namespace App\Services;

use App\Actions\GetSelectedYear;
use App\Models\Agribusiness;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Support\CampagneVisible;
use App\Support\SpeculationScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Calculs de statistiques d'administration.
 *
 * Extrait progressivement la logique de StatsController (god-class) vers un
 * service testable. Les méthodes reçoivent explicitement l'utilisateur et la
 * spéculation (pas de couplage session/auth) : le contrôleur reste mince et
 * se contente de lire session/auth puis d'emballer le résultat en réponse.
 */
class StatsService
{
    /**
     * Spéculation effective : par défaut la première si aucune n'est fournie.
     *
     * @param mixed $speculationId Id de spéculation, la chaîne 'tout', ou null.
     * @return mixed
     */
    private function resolveSpeculationId($speculationId)
    {
        return SpeculationScope::resolve($speculationId);
    }

    /**
     * Ids des campagnes en cours (state=1) pour la spéculation ('tout' = toutes).
     *
     * La règle vit désormais dans App\Support\SpeculationScope, partagée avec le
     * graphe « Évolution des types d'Achats » du tableau de bord. Elle était ici,
     * en privé ; le graphe ne la connaissait pas et additionnait toutes les
     * spéculations quel que soit le produit sélectionné. Deux copies d'une règle
     * subtile finissent toujours par diverger — une seule, donc.
     */
    private function currentYearIds($speculationId): array
    {
        return SpeculationScope::activeYearIds($speculationId);
    }

    /**
     * Nombre de coopératives créées et actives dans le périmètre de l'utilisateur.
     *
     * @return array{created:int, active:int}
     */
    public function cooperativeCounts(User $user, $speculationId): array
    {
        $scope = Agribusiness::query();
        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            // toutes les coopératives : aucun filtre
        } elseif ($user->type === 'DELEGATION') {
            $scope->where('delegation_id', $user->delegation_id);
        } elseif (!is_null($user->agribusiness)) {
            $scope->where('id', $user->agribusiness->id);
        } else {
            return ['created' => 0, 'active' => 0];
        }

        // Nombre total de coopératives (chaque coopérative comptée une seule fois).
        $created = (clone $scope)->count();

        $currentYearIds = $this->currentYearIds($this->resolveSpeculationId($speculationId));

        // Coopérative active = au moins un achat (via ses utilisateurs) sur ces
        // campagnes ; comptée une seule fois grâce au whereExists.
        $active = 0;
        if (!empty($currentYearIds)) {
            $active = (clone $scope)
                ->whereExists(function ($q) use ($currentYearIds) {
                    $q->select(DB::raw(1))
                        ->from('users')
                        ->join('purchases', 'purchases.user_id', '=', 'users.id')
                        ->whereColumn('users.agribusiness_id', 'agribusinesses.id')
                        ->whereIn('purchases.year_id', $currentYearIds);
                })
                ->count();
        }

        return ['created' => $created, 'active' => $active];
    }

    /**
     * Producteurs impactés sur la/les campagne(s) ciblée(s), ventilés par statut kyc.
     *
     * kyc (varchar) : -1/0/1 (+ NULL/'') => « avec carte » ; -2 => « pré-enregistré ».
     * Comptage DISTINCT par producteur. Rôle DELEGATION => restreint à sa délégation.
     *
     * @return array{unique_transacted:int, with_card:int, pre_registered:int}
     */
    public function impactedFarmerCounts(User $user, $speculationId): array
    {
        $yearIds = $this->currentYearIds($this->resolveSpeculationId($speculationId));

        $baseQuery = Purchase::whereIn('purchases.year_id', $yearIds)
            ->join('farmers', 'farmers.id', '=', 'purchases.farmer_id');

        if ($user->type === 'DELEGATION') {
            $baseQuery->whereHas('user', function ($q) use ($user) {
                $q->whereHas('agribusiness', function ($q) use ($user) {
                    $q->where('delegation_id', $user->delegation_id);
                });
            });
        }

        // kyc NULL ou vide est assimilé à kyc 0 → compté dans « avec carte ».
        $withCard = (clone $baseQuery)
            ->where(function ($q) {
                $q->whereIn('farmers.kyc', ['-1', '0', '1'])
                    ->orWhereNull('farmers.kyc')
                    ->orWhere('farmers.kyc', '=', '');
            })
            ->distinct('purchases.farmer_id')
            ->count('purchases.farmer_id');

        $preRegistered = (clone $baseQuery)
            ->where('farmers.kyc', '-2')
            ->distinct('purchases.farmer_id')
            ->count('purchases.farmer_id');

        return [
            'unique_transacted' => $withCard + $preRegistered,
            'with_card'         => $withCard,
            'pre_registered'    => $preRegistered,
        ];
    }

    /**
     * Nombre de sacs (codes distincts de purchase_items) pour la card « Nombre de sacs ».
     *
     * Trois périmètres, selon le profil :
     *  - ADMIN / ADG / SUPERVISEUR coopérative : sacs de sa coopérative sur la
     *    CAMPAGNE EN COURS, MOINS les sacs déjà chargés (chargement_items de
     *    chargements « Terminé ») sur la même campagne, borné à 0 ;
     *  - profil consultant une coopérative précise (session agribusiness_id) :
     *    codes distincts de cette coopérative sur la CAMPAGNE EN COURS ;
     *  - autres profils (délégation) : codes distincts sur son périmètre délégation.
     *
     * ⚠️ Les deux premiers périmètres ne mesurent PAS la même chose : le profil
     * coopérative voit un solde (acheté − chargé), le profil qui consulte une
     * coopérative voit un brut (acheté). Même libellé de card, deux définitions.
     * C'est le comportement existant, laissé tel quel ; seul le périmètre de
     * campagne a été aligné.
     *
     * Le filtre spéculation vient de session('speculation_id') : 'tout' = pas de filtre.
     *
     * @param mixed $sessionAgribusinessId Coopérative consultée (session), ou null.
     * @param mixed $speculationId         Id de spéculation, la chaîne 'tout', ou null.
     * @param mixed $selectedYearId        Campagne sélectionnée (année en cours).
     */
    public function bagsCount(User $user, $sessionAgribusinessId, $speculationId, $selectedYearId): int
    {
        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdg() || $user->isAgribusinessAdminSupervieur()) {
            // Un seul appel exprime les DEUX règles attendues : la campagne en cours
            // et le produit sélectionné. SpeculationScope rend les campagnes state = 1
            // de la spéculation choisie ('tout' => toutes). On filtre donc directement
            // sur year_id, ce qui rend la jointure sur `years` inutile — et évite au
            // passage d'écarter silencieusement une ligne dont le year_id ne
            // résoudrait pas, ce qu'un INNER JOIN aurait fait.
            //
            // Liste vide (aucune campagne ouverte) => whereIn ne ramène rien => 0 sac.
            // C'est la réponse juste : sans campagne en cours, il n'y a rien à compter.
            $activeYearIds = $this->currentYearIds($speculationId);

            $total_bags = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', $user->agribusiness_id)
                ->whereIn('purchases.year_id', $activeYearIds)
                ->count(DB::raw('DISTINCT purchase_items.code'));

            // Les deux termes se soustraient : ils doivent porter sur EXACTEMENT le
            // même périmètre de campagnes, sinon la différence n'a aucun sens et le
            // max(0, ...) final la masquerait en affichant simplement 0.
            $total_bags_chargements = DB::table('chargement_items')
                ->join('chargements', 'chargement_items.chargement_id', '=', 'chargements.id')
                ->join('users', 'chargements.user_id', '=', 'users.id')
                ->where('chargements.status', 'Terminé')
                ->where('users.agribusiness_id', $user->agribusiness_id)
                ->whereIn('chargements.year_id', $activeYearIds)
                ->count();

            // If negative, return 0 instead
            return max(0, $total_bags - $total_bags_chargements);
        }

        if (!is_null($sessionAgribusinessId)) {
            // Utilisateur (CONSEIL ou DELEGATION) consultant une coopérative précise.
            // Même périmètre de campagnes que la branche coopérative ci-dessus : un
            // CONSEIL qui ouvre la fiche d'une coopérative doit y lire le chiffre de
            // la campagne en cours, pas le cumul de tous les exercices.
            return DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', $sessionAgribusinessId)
                ->whereIn('purchases.year_id', $this->currentYearIds($speculationId))
                ->count(DB::raw('DISTINCT purchase_items.code'));
        }

        $delegationId = trim($user->delegation_id);

        $query = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('years', 'purchases.year_id', '=', 'years.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

        if ($delegationId !== '') {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }

        if ($speculationId !== 'tout') {
            $query->where('purchases.year_id', $selectedYearId);
        } else {
            CampagneVisible::contraindre($query);
        }

        return $query->count(DB::raw('DISTINCT purchase_items.code'));
    }

    /**
     * Nombre de sacs (codes distincts) sur la/les campagne(s) active(s), pour la
     * card « Nombre de sacs (campagne en cours) ».
     *
     * Périmètre : $agribusinessId (query param ou session) prioritaire ; sinon la
     * coopérative de l'admin/adg/superviseur ; sinon la délégation du profil.
     * Filtre campagne : spéculation != 'tout' => campagne sélectionnée
     * (purchases.year_id = $selectedYearId) ; 'tout' => toutes les campagnes actives
     * (years.state = 1).
     *
     * @param mixed $agribusinessId Coopérative ciblée (param/session), ou null.
     * @param mixed $speculationId  Id de spéculation, la chaîne 'tout', ou null.
     * @param mixed $selectedYearId Campagne sélectionnée (année en cours).
     */
    public function bagsCountCurrentYear(User $user, $agribusinessId, $speculationId, $selectedYearId): int
    {
        $isCoopManager = $user->isAgribusinessAdmin()
            || $user->isAgribusinessAdg()
            || $user->isAgribusinessAdminSupervieur();

        return DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('years', 'purchases.year_id', '=', 'years.id')
            ->when(!is_null($agribusinessId), function ($query) use ($agribusinessId) {
                return $query->where('users.agribusiness_id', $agribusinessId);
            })
            ->when(is_null($agribusinessId) && $isCoopManager, function ($query) use ($user) {
                return $query->where('users.agribusiness_id', $user->agribusiness->id);
            })
            ->when(is_null($agribusinessId) && !$isCoopManager, function ($query) use ($user) {
                $delegationId = trim($user->delegation_id);
                if ($delegationId !== '') {
                    return $query->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                                 ->where('agribusinesses.delegation_id', $delegationId);
                }
                return $query;
            })
            ->when($speculationId !== 'tout', function ($query) use ($selectedYearId) {
                return $query->where('purchases.year_id', $selectedYearId);
            }, function ($query) {
                return CampagneVisible::contraindre($query);
            })
            ->count(DB::raw('DISTINCT purchase_items.code'));
    }

    /**
     * Nombre de sacs (codes distincts) pour une campagne passée précise ($yearId),
     * pour la card « Nombre de sacs » d'une campagne archivée.
     *
     * Périmètre : admin/adg/superviseur => sa coopérative ; profil CONSEIL consultant
     * une coopérative (session agribusiness_id) => cette coopérative ; autres profils
     * => filtre délégation si renseigné, sinon toutes les coopératives. Toujours borné
     * à years.id = $yearId.
     *
     * @param mixed $sessionAgribusinessId Coopérative consultée (session), ou null.
     * @param mixed $speculationId         Id de spéculation, la chaîne 'tout', ou null.
     * @param mixed $yearId                Campagne (passée) ciblée.
     */
    public function bagsCountForYear(User $user, $sessionAgribusinessId, $speculationId, $yearId): int
    {
        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdg() || $user->isAgribusinessAdminSupervieur()) {
            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('users.agribusiness_id', $user->agribusiness->id)
                ->where('years.id', $yearId);

            if ($speculationId !== 'tout') {
                $query->where('years.speculation_id', $this->resolveSpeculationId($speculationId));
            }

            return $query->count(DB::raw('DISTINCT purchase_items.code'));
        }

        if (!is_null($sessionAgribusinessId) && $user->type == 'CONSEIL') {
            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('years', 'purchases.year_id', '=', 'years.id')
                ->where('users.agribusiness_id', $sessionAgribusinessId)
                ->where('years.id', $yearId);

            if ($speculationId !== 'tout') {
                $query->where('years.speculation_id', $this->resolveSpeculationId($speculationId));
            }

            return $query->count(DB::raw('DISTINCT purchase_items.code'));
        }

        $delegationId = trim($user->delegation_id);

        $query = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('years', 'purchases.year_id', '=', 'years.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->where('years.id', $yearId);

        if ($delegationId !== '') {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }

        if ($speculationId !== 'tout') {
            $query->where('purchases.year_id', $yearId);
        } else {
            CampagneVisible::contraindre($query);
        }

        return $query->count(DB::raw('DISTINCT purchase_items.code'));
    }

    /**
     * Poids total des achats (purchase_items.weight, en grammes) restitué en tonnes
     * arrondies à 3 décimales, pour la card « Poids total des achats ».
     *
     * Ne compte que les achats des délégués (users.type = 'delegue') sur la/les
     * campagne(s) active(s). Périmètre : coopérative consultée (session) prioritaire ;
     * sinon DELEGATION => sa délégation ; admin/dev/panelys => global ; autres
     * (coopérative) => sa coopérative. 'tout' = toutes les campagnes actives.
     *
     * Renvoie la chaîne '0.000' si aucune campagne active n'est résolue.
     *
     * @param mixed $sessionAgribusinessId Coopérative consultée (session), ou null.
     * @param mixed $speculationId         Id de spéculation, la chaîne 'tout', ou null.
     * @return string|float
     */
    public function totalPurchaseWeightTons(User $user, $sessionAgribusinessId, $speculationId)
    {
        $total_purchases_weight = 0;
        $speculationCondition = '';
        $params = [];

        if ($speculationId !== 'tout') {
            $activeYear = Year::enCours()->where('speculation_id', $speculationId)->first();

            if (!$activeYear) {
                // Repli : campagne Cacao par défaut.
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $activeYear = Year::enCours()->where('speculation_id', $cacaoSpeculation->id)->first();
                }

                if (!$activeYear) {
                    return '0.000';
                }
            }

            $speculationCondition = 'AND years.speculation_id = ? and year_id = ?';
            $params[] = $activeYear->speculation_id;
            $params[] = $activeYear->id;
        } else {
            $activeYears = Year::enCours()->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Repli : campagne Cacao.
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::enCours()->where('speculation_id', $cacaoSpeculation->id)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return '0.000';
                }
            }

            $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
            $speculationCondition = "AND purchases.year_id IN ($yearPlaceholders)";
            $params = array_merge($params, $activeYears);
        }

        if (!is_null($sessionAgribusinessId)) {
            // Coopérative consultée (profils CONSEIL ou DELEGATION).
            $params = array_merge([$sessionAgribusinessId], $params);
            $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                    $speculationCondition
                ", $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        } elseif ($user->type == 'DELEGATION') {
            $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN delegations ON agribusinesses.delegation_id = delegations.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE users.type = 'delegue'
                    AND delegations.id = '" . $user->delegation->id . "'
                    $speculationCondition
                ", $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        } elseif ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN years ON purchases.year_id = years.id
                WHERE 1=1
                $speculationCondition
                ", $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        } else {
            $params = array_merge([$user->agribusiness->id], $params);
            $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                    $speculationCondition
                ", $params);
            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        }

        return round($total_purchases_weight / 1000, 3);
    }

    /**
     * Nombre d'achats (lignes de la table purchases) sur la/les campagne(s) active(s),
     * pour la card « Nombre d'achats ».
     *
     * Périmètre : agribusiness_id explicite (param/session) => cette coopérative ;
     * DELEGATION => sa délégation ; admin/dev/panelys => global ; autres (coopérative)
     * => achats des délégués de sa coopérative. 'tout' = toutes les campagnes actives.
     *
     * @param mixed $agribusinessId  Coopérative ciblée (param/session), ou null.
     * @param mixed $speculationId   Id de spéculation, la chaîne 'tout', ou null.
     * @param mixed $selectedYearId  Campagne sélectionnée (année en cours).
     * @return int
     */
    public function totalPurchaseCount(User $user, $agribusinessId, $speculationId, $selectedYearId)
    {
        $total_purchases = 0;

        // Résolution des campagnes ciblées : 'tout' => tableau d'ids actifs ;
        // spéculation précise / null (=> Cacao) => id unique.
        if (!is_null($speculationId)) {
            if ($speculationId == 'tout') {
                $years = Year::enCours()->pluck('id')->toArray();
            } else {
                $years = Year::enCours()->where('speculation_id', $speculationId)->get()->first()->id;
            }
        } else {
            $cacaoId = Speculation::where('speculation_name', 'Cacao')->get()->first()->id;
            $years = Year::enCours()->where('speculation_id', $cacaoId)->get()->first()->id;
        }

        if (!is_null($agribusinessId)) {
            if (is_array($years)) {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('years', 'purchases.year_id', '=', 'years.id')
                    ->where('users.agribusiness_id', $agribusinessId)
                    ->tap(function ($q) { CampagneVisible::contraindre($q); })
                    ->count();
            } else {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->where('users.agribusiness_id', $agribusinessId)
                    ->where('purchases.year_id', $years)
                    ->count();
            }
        } elseif ($user->type == 'DELEGATION') {
            if ($speculationId != 'tout') {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
                    ->where('delegations.id', $user->delegation->id)
                    ->where('purchases.year_id', $selectedYearId)
                    ->count();
            } else {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
                    ->join('years', 'purchases.year_id', '=', 'years.id')
                    ->where('delegations.id', $user->delegation->id)
                    ->tap(function ($q) { CampagneVisible::contraindre($q); })
                    ->count();
            }
        } elseif ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            if (is_array($years)) {
                $total_purchases = Purchase::whereHas('year', function ($query) {
                        $query->enCours();
                    })
                    ->count();
            } else {
                $total_purchases = Purchase::where('year_id', $years)
                    ->count();
            }
        } else {
            // Utilisateurs coopérative consultant leurs propres données.
            $coopSpeculation = $speculationId ?? 'tout';
            $ownAgribusinessId = $user->agribusiness->id;
            $type = 'delegue';

            if ($coopSpeculation !== 'tout') {
                $yearId = Year::enCours()->where('speculation_id', $coopSpeculation)->get()->first()->id;

                $query = "
                    SELECT COUNT(*) AS total_count
                    FROM purchases p
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND year_id = ?
                ";

                $params = [$ownAgribusinessId, $type, $yearId];
            } else {
                $query = "
                    SELECT COUNT(*) AS total_count
                    FROM purchases p
                    INNER JOIN years y ON p.year_id = y.id
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    AND y.state = 1
                ";

                $params = [$ownAgribusinessId, $type];
            }

            $result = DB::select($query, $params);

            $total_purchases = $result[0]->total_count ?? 0;
        }

        return $total_purchases;
    }

    /**
     * Nombre d'achats pour une campagne passée précise ($targetYearId).
     *
     * Périmètre : CONSEIL/AUTRES => coopérative consultée (session) ou global ;
     * DELEGATION => sa délégation ; autres (coopérative) => délégués de sa coop.
     * Toutes les branches filtrent bien sur la campagne demandée ($targetYearId).
     *
     * @param mixed $sessionAgribusinessId Coopérative consultée (session), ou null.
     * @param mixed $targetYearId          Campagne passée ciblée (route).
     * @return int
     */
    public function totalPurchaseCountForYear(User $user, $sessionAgribusinessId, $targetYearId)
    {
        $total_purchases = 0;

        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {
            if (!is_null($sessionAgribusinessId)) {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->where('users.agribusiness_id', $sessionAgribusinessId)
                    ->where('purchases.year_id', $targetYearId)
                    ->count();
            } else {
                $total_purchases = DB::table('purchases')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->where('purchases.year_id', $targetYearId)
                    ->count();
            }
        } elseif ($user->type == 'DELEGATION') {
            $total_purchases = DB::table('purchases')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
                ->where('delegations.id', $user->delegation->id)
                ->where('purchases.year_id', $targetYearId)
                ->count();
        } else {
            $speculationCondition = " And year_id = '" . $targetYearId . "'";

            $ownAgribusinessId = $user->agribusiness->id;
            $type = 'delegue';

            $query = "
                    SELECT COUNT(*) AS total_count
                    FROM purchases p
                    WHERE p.user_id IN (
                        SELECT u.id
                        FROM users u
                        WHERE u.agribusiness_id = ? AND u.type = ?
                    )
                    $speculationCondition
                ";

            $params = [$ownAgribusinessId, $type];

            $result = DB::select($query, $params);

            $total_purchases = $result[0]->total_count ?? 0;
        }

        return $total_purchases;
    }

    /**
     * Poids des achats du JOUR (purchase_items.weight, grammes) sur la/les campagne(s)
     * active(s), restitué en /1000 après cast (int), pour la card « Poids du jour ».
     *
     * Périmètre (celui de limiterAuPerimetre(), sans filtre sur le type
     * d'acheteur) : profils NATIONAUX (admin, dev, panelys, CONSEIL, AUTRES) =>
     * tout le pays ; DELEGATION => sa délégation ; autres => tous les
     * utilisateurs de sa coopérative, rien s'il n'en a pas.
     *
     * @param mixed $speculationId Id de spéculation, la chaîne 'tout', ou null.
     * @return int|float
     */
    public function totalPurchaseWeightDayTons(User $user, $speculationId)
    {
        $total_purchases_weight_day = 0;

        // Résolution des campagnes actives ciblées.
        if ($speculationId == 'tout') {
            $activeYears = Year::enCours()->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Repli : campagne Cacao.
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::enCours()->where('speculation_id', $cacaoSpeculation->id)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return 0;
                }
            }
        } else {
            $activeYear = Year::enCours()->where('speculation_id', $speculationId)->first();
            if (!$activeYear) {
                return 0;
            }
            $activeYears = [$activeYear->id];
        }

        /**
         * ⚠️ UN SEUL SUM EN BASE, ET NON PLUS UNE ADDITION EN PHP.
         *
         * L'ancienne version chargeait en mémoire TOUS les achats du jour, puis
         * lançait une requête PAR ACHAT pour lire ses sacs (le fameux « N+1 »).
         * Pour une délégation, c'était pire : une boucle coopérative → utilisateur
         * → requête. Un jour de forte activité, la carte « Poids du jour »
         * déclenchait ainsi des milliers de requêtes à chaque ouverture du tableau
         * de bord.
         *
         * Le périmètre est celui de limiterAuPerimetre(), écrit une seule fois pour
         * toutes les cartes, sans filtre sur le type d'acheteur :
         *  - profils NATIONAUX (admin, dev, panelys, CONSEIL, AUTRES) : tout le pays ;
         *  - DELEGATION : tous les utilisateurs des coopératives de sa délégation ;
         *  - autres : tous les utilisateurs de sa coopérative, RIEN s'il n'en a pas.
         *
         * 🐞 CONSEIL et AUTRES n'ont pas de coopérative : l'ancien code les envoyait
         * dans la branche « coopérative », qui lisait `$user->agribusiness->id` sur
         * null → erreur 500, et la carte tournait sans fin. Même défaut que celui
         * déjà corrigé sur la carte du mois.
         *
         * Le filtre « du jour » est un intervalle [aujourd'hui 00:00, demain 00:00)
         * et non plus whereDate() : whereDate applique DATE()/CAST() à la colonne,
         * ce qui interdit à la base d'utiliser l'index sur created_at.
         */
        $query = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->whereIn('purchases.year_id', $activeYears)
            // now() et non date() : now() suit l'horloge de Laravel, que les tests
            // peuvent figer (Carbon::setTestNow / travelTo). date() lit l'horloge
            // du système et rend tout test à une date précise impossible.
            ->where('purchases.created_at', '>=', $this->borne(now()->toDateString(), '00:00:00'))
            ->where('purchases.created_at', '<', $this->borne(now()->addDay()->toDateString(), '00:00:00'));

        // ⚠️ « users » n'est joint QUE si le profil a un périmètre à restreindre.
        // Pour un profil national, aucun filtre ne s'applique : la jointure ne
        // servirait à rien, sur le plus gros agrégat du tableau de bord.
        // voitToutLePays() n'est évalué qu'UNE fois : restreindreAuPerimetreLocal()
        // ne le refait pas (voir son en-tête).
        //
        // Pas de coopérative de session : l'endpoint de cette carte n'en a jamais
        // transmis, on garde ce comportement.
        if (! $this->voitToutLePays($user)) {
            $query->join('users', 'purchases.user_id', '=', 'users.id');
            $this->restreindreAuPerimetreLocal($query, $user);
        }

        $total_purchases_weight_day = $query->sum('purchase_items.weight');

        return (int) $total_purchases_weight_day / 1000;
    }

    /**
     * Poids des achats du MOIS courant (purchase_items.weight, grammes) sur la/les
     * campagne(s) active(s), en tonnes arrondies à 3 décimales, pour la card
     * « Total acheté du mois ».
     *
     * Le mois est l'intervalle [1er du mois 00:00, 1er du mois suivant 00:00),
     * bornes ISO 8601 qui laissent la base utiliser l'index sur created_at.
     *
     * Périmètre (celui de limiterAuPerimetre()) : profils NATIONAUX (admin, dev,
     * panelys, CONSEIL, AUTRES) => tout le pays ; DELEGATION => les achats des
     * DÉLÉGUÉS de sa délégation ; profils coopérative => 0, sans requête. Chemin
     * non exposé par le dashboard aux rôles coopérative (card masquée pour eux).
     *
     * @param mixed $speculationId Id de spéculation, la chaîne 'tout', ou null.
     * @return int|float
     */
    public function totalPurchaseWeightMonthTons(User $user, $speculationId)
    {
        // Bornes du mois en ISO 8601, intervalle semi-ouvert [1er du mois, 1er du
        // mois suivant). Elles remplacent « YEAR(created_at) = ? AND
        // MONTH(created_at) = ? » : appliquer une fonction à la colonne empêche la
        // base d'utiliser l'index sur created_at et l'oblige à examiner TOUS les
        // achats des campagnes en cours, ligne par ligne.
        // now() et non date(), pour la même raison que la carte du jour : les
        // tests peuvent figer l'horloge de Laravel, pas celle du système.
        // addMonthNoOverflow() : partant d'un 1er du mois, le mois suivant ne peut
        // pas « déborder » (le 31 janvier + 1 mois ne devient pas le 3 mars).
        $debutDuMois = $this->borne(now()->startOfMonth()->toDateString(), '00:00:00');
        $debutDuMoisSuivant = $this->borne(now()->startOfMonth()->addMonthNoOverflow()->toDateString(), '00:00:00');
        $total_purchases_weight_month = 0;

        // Résolution des campagnes actives ciblées.
        if ($speculationId == 'tout') {
            $activeYears = Year::enCours()->pluck('id')->toArray();

            if (empty($activeYears)) {
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::enCours()->where('speculation_id', $cacaoSpeculation->id)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return 0;
                }
            }
        } else {
            $activeYear = Year::enCours()->where('speculation_id', $speculationId)->first();
            if (!$activeYear) {
                return 0;
            }
            $activeYears = [$activeYear->id];
        }

        // Le profil n'est évalué qu'UNE fois : chaque test de rôle interroge la
        // table des rôles (voir restreindreAuPerimetreLocal()).
        $national = $this->voitToutLePays($user);

        // Profils COOPÉRATIVE (admin coop, ADG, superviseur) : le dashboard ne leur
        // présente PAS la card « Total acheté du mois ». Comportement conservé :
        // le total reste 0, sans aucune requête. À reprendre le jour où la card
        // leur sera exposée.
        if (! $national && $user->type !== 'DELEGATION') {
            return round($total_purchases_weight_month, 3);
        }

        $query = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->whereIn('purchases.year_id', $activeYears)
            ->where('purchases.created_at', '>=', $debutDuMois)
            ->where('purchases.created_at', '<', $debutDuMoisSuivant);

        /**
         * Le périmètre est celui de limiterAuPerimetre(), comme la carte du jour :
         *  - profils NATIONAUX (admin, dev, panelys, CONSEIL, AUTRES) : tout le
         *    pays, sans filtre sur le type d'acheteur et sans jointure « users » ;
         *  - DELEGATION : sa délégation, et SEULS les achats des DÉLÉGUÉS.
         *
         * ⚠️ LE FILTRE « délégué » DE LA DELEGATION EST CONSERVÉ, ET CE N'EST PAS UN
         * OUBLI. Il existait dans l'ancienne requête ; le retirer ferait augmenter le
         * total lu par chaque délégation du jour au lendemain. C'est une décision
         * métier, distincte de cette réécriture. Il rend en revanche cette carte
         * différente de « Poids du jour », qui compte tous les acheteurs.
         */
        if (! $national) {
            $query->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.type', '=', 'delegue');
            $this->restreindreAuPerimetreLocal($query, $user);
        }

        $total_purchases_weight_month = $query->sum('purchase_items.weight') / 1000;

        return round($total_purchases_weight_month, 3);
    }

    /**
     * Poids total des achats des délégués (purchase_items.weight, grammes) restitué
     * en tonnes formatées à 3 décimales (number_format => chaîne).
     *
     * Le flag $withoutYear retire le filtre campagne (toutes campagnes confondues).
     * Périmètre : developer/panelys => global ; DELEGATION => sa délégation ;
     * autres (coopérative) => sa coopérative.
     *
     * @param mixed $speculationId Id de spéculation, la chaîne 'tout', ou null.
     * @param mixed $withoutYear   Si vrai, ignore le filtre campagne.
     * @return string|int
     */
    public function totalPurchaseWeightByAgribusiness(User $user, $speculationId, $withoutYear = null)
    {
        $total_purchases_weight = 0;

        // Résolution des campagnes actives ciblées (sauf si $withoutYear).
        if ($speculationId == 'tout' && !$withoutYear) {
            $activeYears = Year::enCours()->pluck('id')->toArray();

            if (empty($activeYears)) {
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::enCours()->where('speculation_id', $cacaoSpeculation->id)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }

                if (empty($activeYears)) {
                    return 0;
                }
            }
        } elseif (!$withoutYear) {
            $activeYear = Year::enCours()->where('speculation_id', $speculationId)->first();
            if (!$activeYear) {
                return 0;
            }
            $activeYears = [$activeYear->id];
        } else {
            $activeYears = []; // Utilisation du paramètre without_year.
        }

        if ($user->isDeveloper() || $user->isPanelysAgent()) {
            if ($withoutYear) {
                $yearCondition = '';
                $params = [];
            } else {
                $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
                $yearCondition = "AND purchases.year_id IN ($yearPlaceholders)";
                $params = $activeYears;
            }

            $result = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE 1 = 1
                $yearCondition
            ", $params);

            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        } elseif ($user->type == 'DELEGATION') {
            if ($withoutYear) {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    WHERE agribusinesses.delegation_id = ?
                    AND users.type = 'delegue'
                ", [$user->delegation->id]);
            } else {
                $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    WHERE agribusinesses.delegation_id = ?
                    AND users.type = 'delegue'
                    AND purchases.year_id IN ($yearPlaceholders)
                ", array_merge([$user->delegation->id], $activeYears));
            }

            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        } else {
            if ($withoutYear) {
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                ", [$user->agribusiness->id]);
            } else {
                $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));
                $result = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND users.type = 'delegue'
                    AND purchases.year_id IN ($yearPlaceholders)
                ", array_merge([$user->agribusiness->id], $activeYears));
            }

            $total_purchases_weight = $result[0]->TotalWeight ?? 0;
        }

        return number_format($total_purchases_weight / 1000, 3);
    }

    /**
     * Poids des achats en dépôt-vente NON soldés (depotventes.status = 0) sur la/les
     * campagne(s) active(s), en tonnes arrondies à 3 décimales, pour la card
     * « Total dépôt-vente ».
     *
     * Périmètre : coopérative de l'utilisateur si présente ; sinon coopérative
     * consultée (session) ; DELEGATION => sa délégation ; CONSEIL => coop consultée ;
     * sinon global. Peut lever une exception si l'agrégat n'est pas numérique
     * (le contrôleur la capte et renvoie 500).
     *
     * @param mixed $sessionAgribusinessId Coopérative consultée (session), ou null.
     * @param mixed $speculationId         Id de spéculation, la chaîne 'tout', ou null.
     * @return int|float
     */
    public function totalDepotVenteWeightTons(User $user, $sessionAgribusinessId, $speculationId)
    {
        if (isset($user->agribusiness->id)) {
            $agribusinessId = $user->agribusiness->id;

            if ($speculationId !== 'tout') {
                $yearId = Year::enCours()->where('speculation_id', $speculationId)->get()->first()->id;

                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.agribusiness_id = ?
                    AND depotventes.status = 0
                    AND years.speculation_id = ?
                    AND year_id = ?
                ";

                $params = [$agribusinessId, $speculationId, $yearId];
            } else {
                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.agribusiness_id = ?
                    AND depotventes.status = 0
                    AND years.state = 1
                ";

                $params = [$agribusinessId];
            }

            $result = DB::select($sql, $params);
        } elseif (!is_null($sessionAgribusinessId)) {
            // Utilisateur (CONSEIL ou DELEGATION) consultant une coopérative précise.
            $sql = "
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.agribusiness_id = ?
                AND depotventes.status = 0
            ";

            $params = [$sessionAgribusinessId];

            if ($speculationId !== 'tout') {
                $sql .= " AND years.speculation_id = ?";
                $params[] = $speculationId;
            }

            $result = DB::select($sql, $params);
        } elseif ($user->type == 'DELEGATION') {
            if ($speculationId !== 'tout') {
                $activeYear = Year::enCours()->where('speculation_id', $speculationId)->first();
                if (!$activeYear) {
                    return 0;
                }

                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.status = 0
                    AND agribusinesses.delegation_id = ?
                    AND years.speculation_id = ?
                    AND years.state = 1
                ";
                $params = [$user->delegation_id, $speculationId];
            } else {
                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN users ON purchases.user_id = users.id
                    JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.status = 0
                    AND agribusinesses.delegation_id = ?
                    AND years.state = 1
                ";
                $params = [$user->delegation_id];
            }

            $result = DB::select($sql, $params);
        } elseif ($user->type == "CONSEIL") {
            $sql = "
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.agribusiness_id = ?
                AND depotventes.status = 0
            ";

            $params = [$sessionAgribusinessId];

            if ($speculationId !== 'tout') {
                $sql .= " AND years.speculation_id = ?";
                $params[] = $speculationId;
            }

            $result = DB::select($sql, $params);
        } else {
            if ($speculationId !== 'tout') {
                $activeYear = Year::enCours()->where('speculation_id', $speculationId)->first();
                if (!$activeYear) {
                    return 0;
                }

                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.status = 0
                    AND years.speculation_id = ?
                    AND years.state = 1
                ";
                $params = [$speculationId];
            } else {
                $sql = "
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN depotventes ON purchases.id = depotventes.purchase_id
                    JOIN years ON purchases.year_id = years.id
                    WHERE depotventes.status = 0
                    AND years.state = 1
                ";
                $params = [];
            }

            $result = DB::select($sql, $params);
        }

        $totalWeight = $result[0]->TotalWeight ?? 0;
        if (!is_numeric($totalWeight)) {
            throw new \Exception("TotalWeight is not numeric: " . var_export($totalWeight, true));
        }

        return round(($totalWeight / 1000), 3);
    }

    /**
     * Agribusiness « vue » pour les statistiques de stock/chargement.
     *
     * Pour les rôles hors [DELEGATION, CONSEIL, AUTRES] : la coopérative de
     * l'utilisateur ; sinon la coopérative sélectionnée en session.
     */
    private function viewedAgribusinessId(User $user, $sessionAgribusinessId)
    {
        if (!in_array($user->type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            return optional($user->agribusiness)->id;
        }

        return $sessionAgribusinessId;
    }

    /**
     * Fragment SQL + paramètres pour filtrer par spéculation ('tout' = pas de
     * filtre). Le fragment référence l'alias `y` (table years).
     *
     * @return array{0:string, 1:array}
     */
    private function yearSpeculationFilter($agribusinessId, $speculationId): array
    {
        $condition = '';
        $params = [$agribusinessId];

        if ($speculationId !== 'tout') {
            $condition = 'AND y.speculation_id = ?';
            $params[] = $speculationId;
        }

        return [$condition, $params];
    }

    /**
     * Poids total chargé (tonnes) sur la campagne en cours.
     *
     * Seuls les chargements « Terminé » comptent : un chargement encore
     * « Démarré », « En attente » ou « En pause » n'est pas parti, sa
     * marchandise est toujours au magasin. Même clause que les deux méthodes
     * voisines `chargementsCount()` et `totalChargementWeightTons()`, qui
     * décrivent le même objet sur d'autres écrans — sans elle, la carte
     * « Stock chargé » annonçait un tonnage supérieur au nombre de
     * chargements affiché juste à côté.
     */
    public function totalStockLoadedTons(User $user, $sessionAgribusinessId, $speculationId)
    {
        if (!(new GetSelectedYear())->run()) {
            return '0.000';
        }

        $agribusinessId = $this->viewedAgribusinessId($user, $sessionAgribusinessId);
        if (!$agribusinessId) {
            return '0.000';
        }

        [$speculationCondition, $params] = $this->yearSpeculationFilter($agribusinessId, $speculationId);

        $result = DB::select("
            SELECT SUM(ci.weight) as TotalWeight
            FROM chargement_items ci
            JOIN chargements c ON ci.chargement_id = c.id
            JOIN users u ON c.user_id = u.id
            JOIN years y ON c.year_id = y.id
            WHERE y.state = 1
            AND u.agribusiness_id = ?
            AND c.status = 'Terminé'
            $speculationCondition
        ", $params);

        $totalWeight = $result[0]->TotalWeight ?? 0;

        return round($totalWeight / 1000, 3);
    }

    /**
     * Nombre de chargements « Terminé » sur la campagne en cours.
     */
    public function chargementsCount(User $user, $sessionAgribusinessId, $speculationId)
    {
        if (!(new GetSelectedYear())->run()) {
            return '0';
        }

        $agribusinessId = $this->viewedAgribusinessId($user, $sessionAgribusinessId);
        if (!$agribusinessId) {
            return '0';
        }

        [$speculationCondition, $params] = $this->yearSpeculationFilter($agribusinessId, $speculationId);

        $result = DB::select("
            SELECT COUNT(DISTINCT c.id) as TotalChargements
            FROM chargements c
            JOIN users u ON c.user_id = u.id
            JOIN years y ON c.year_id = y.id
            WHERE y.state = 1
            AND u.agribusiness_id = ?
            AND c.status = 'Terminé'
            $speculationCondition
        ", $params);

        return $result[0]->TotalChargements ?? 0;
    }

    /**
     * Volume total chargé « Terminé » (tonnes, formaté) sur la campagne en cours.
     */
    public function totalChargementWeightTons(User $user, $sessionAgribusinessId, $speculationId)
    {
        if (!(new GetSelectedYear())->run()) {
            return '0';
        }

        $agribusinessId = $this->viewedAgribusinessId($user, $sessionAgribusinessId);
        if (!$agribusinessId) {
            return '0';
        }

        [$speculationCondition, $params] = $this->yearSpeculationFilter($agribusinessId, $speculationId);

        $result = DB::select("
            SELECT SUM(ci.weight) as TotalWeight
            FROM chargement_items ci
            JOIN chargements c ON ci.chargement_id = c.id
            JOIN users u ON c.user_id = u.id
            JOIN years y ON c.year_id = y.id
            WHERE y.state = 1
            AND u.agribusiness_id = ?
            AND c.status = 'Terminé'
            $speculationCondition
        ", $params);

        $totalWeightGrams = $result[0]->TotalWeight ?? 0;
        $totalWeightTons = $totalWeightGrams ? $totalWeightGrams / 1000 : 0;

        return number_format($totalWeightTons, 3, '.', ' ');
    }

    /**
     * Poids chargé de la coopérative à retrancher du stock réel.
     *
     * Ce terme se soustrait au terme « achats » de actualStockTons() : il doit
     * donc couvrir EXACTEMENT les mêmes sacs, ni plus ni moins. Deux règles :
     *
     *  - CAMPAGNE DE L'ACHAT, pas du chargement. Un scellé chargé compte s'il a
     *    été ACHETÉ sur la campagne en cours (`years.state = 1` lue via
     *    purchases.year_id). Le chemin est celui du module chargement :
     *    chargement_items.sealed_id → sealeds.code → purchase_items.code.
     *    Filtrer sur la campagne du chargement (chargements.year_id) était faux :
     *    le premier camion d'une campagne emporte le reliquat de la précédente,
     *    et ce reliquat venait se retrancher d'achats qui ne le contenaient pas.
     *    Le stock tombait à 0 (masqué par le `max(0, …)`) alors que le magasin
     *    était plein — cas SC080983, 26,7 T de 2025-2026 chargées le 11/09/2026.
     *  - STATUT : seuls les « Terminé ». Un chargement « Démarré », « En attente »
     *    ou « En pause » n'est pas parti, sa marchandise est encore au magasin.
     *
     * L'achat d'origine est cherché avec les mêmes restrictions que le terme
     * « achats » (délégué de la même coopérative, campagne active, spéculation)
     * pour que les deux périmètres coïncident. La recherche est un EXISTS et non
     * une jointure : purchase_items.code n'est pas unique (plus de 21 000 codes
     * portés par plusieurs lignes en prod), une jointure compterait un sac
     * plusieurs fois.
     *
     * Une ligne de chargement sans scellé rattaché (sealed_id nul) ne peut pas
     * être datée et n'est pas retranchée ; en prod, toutes les lignes des
     * chargements de la campagne en cours portent un scellé.
     *
     * Résolution « variante A » : la coopérative sélectionnée en session si présente,
     * sinon celle de l'utilisateur.
     */
    public function totalStockLoadingWeight(User $user, $sessionAgribusinessId, $speculationId)
    {
        $agribusinessId = !is_null($sessionAgribusinessId) ? $sessionAgribusinessId : $user->agribusiness_id;

        $speculationCondition = '';
        $params = [$agribusinessId, $agribusinessId];

        if ($speculationId !== 'tout') {
            $speculationCondition = 'AND years.speculation_id = ?';
            $params[] = $speculationId;
        }

        $result = DB::select("
            SELECT SUM(chargement_items.weight) as TotalWeight
            FROM chargement_items
            JOIN chargements ON chargement_items.chargement_id = chargements.id
            JOIN users ON chargements.user_id = users.id
            JOIN sealeds ON sealeds.id = chargement_items.sealed_id
            WHERE users.agribusiness_id = ?
            AND chargements.status = 'Terminé'
            AND EXISTS (
                SELECT 1
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users acheteurs ON purchases.user_id = acheteurs.id
                JOIN years ON years.id = purchases.year_id
                WHERE purchase_items.code = sealeds.code
                AND acheteurs.agribusiness_id = ?
                AND acheteurs.type = 'delegue'
                AND years.state = 1
                $speculationCondition
            )
        ", $params);

        return $result[0]->TotalWeight ?? 0;
    }

    /**
     * Stock réel (tonnes, formaté) : poids acheté − poids chargé, borné à 0.
     *
     * Les DEUX termes portent sur les ACHATS DE LA CAMPAGNE EN COURS (`years.state = 1`
     * lue sur purchases.year_id) et sur la spéculation sélectionnée : les sacs achetés
     * cette campagne, moins ceux de ces mêmes sacs qui sont partis en chargement
     * « Terminé ». Auparavant cette carte cumulait tout l'historique : à l'ouverture
     * d'une nouvelle campagne elle continuait d'afficher les chiffres des exercices
     * précédents au lieu de repartir de zéro.
     *
     * Attention si l'on touche à l'un des deux termes : ils doivent rester filtrés à
     * l'identique, et la campagne se lit sur l'ACHAT des deux côtés (voir
     * totalStockLoadingWeight()). Un sac compté d'un seul côté produit une
     * soustraction entre deux périmètres différents, donc un stock faux — et le
     * `max(0, ...)` final le masquerait en affichant simplement 0.
     *
     * Poids acheté = somme des purchase_items des achats des délégués (type 'delegue')
     * de la coopérative. Résolution « variante B » (coopérative de l'utilisateur hors
     * rôles [DELEGATION, CONSEIL, AUTRES], sinon celle de la session).
     */
    public function actualStockTons(User $user, $sessionAgribusinessId, $speculationId)
    {
        if (!in_array($user->type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusinessId = $user->agribusiness->id;
        } else {
            $agribusinessId = $sessionAgribusinessId;
        }

        $speculationCondition = '';
        $params = [$agribusinessId];

        if ($speculationId !== 'tout') {
            $speculationCondition = 'AND years.speculation_id = ?';
            $params[] = $speculationId;
        }

        $result = DB::select("
            SELECT SUM(purchase_items.weight) as TotalWeight
            FROM purchase_items
            JOIN purchases ON purchase_items.purchase_id = purchases.id
            JOIN users ON purchases.user_id = users.id
            JOIN years ON years.id = purchases.year_id
            WHERE users.agribusiness_id = ?
            AND years.state = 1
            AND users.type = 'delegue'
            $speculationCondition
        ", $params);

        $totalPurchasesWeight = $result[0]->TotalWeight ?? 0;

        $actualStock = ($totalPurchasesWeight - $this->totalStockLoadingWeight($user, $sessionAgribusinessId, $speculationId)) / 1000;
        $actualStock = max(0, $actualStock);

        return number_format($actualStock, 3);
    }

    /**
     * Montant total des paiements « EN ATTENTE » (formaté) sur la campagne en cours.
     */
    public function pendingPaymentAmount(User $user, $sessionAgribusinessId, $speculationId)
    {
        try {
            $agribusinessId = $this->viewedAgribusinessId($user, $sessionAgribusinessId);
            if (!$agribusinessId) {
                return '0';
            }

            [$speculationCondition, $params] = $this->yearSpeculationFilter($agribusinessId, $speculationId);

            $result = DB::select("
                SELECT SUM(ps.amount_push) as TotalPendingAmount
                FROM purchase_sms ps
                JOIN users u ON ps.user_id = u.id
                JOIN years y ON ps.year_id = y.id
                WHERE y.state = 1
                AND u.agribusiness_id = ?
                AND ps.status = 'EN ATTENTE'
                $speculationCondition
            ", $params);

            $totalAmount = $result[0]->TotalPendingAmount ?? 0;

            return number_format($totalAmount, 0, ',', ' ');
        } catch (\Exception $e) {
            Log::error('Erreur pendingPaymentAmount: ' . $e->getMessage());
            return '0';
        }
    }

    /**
     * ============================================================================
     *  MONTANT DES DÉPÔTS-VENTE NON RÉGLÉS, TOUTES CAMPAGNES CONFONDUES
     * ============================================================================
     *
     * Carte « Montants (FCFA) » du tableau de bord, troisième ligne.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ TOUTES LES CAMPAGNES, ET NON LA SEULE CAMPAGNE EN COURS
     * ----------------------------------------------------------------------------
     *
     * Un dépôt-vente non réglé reste dû quand la campagne se ferme. Le borner à
     * `years.state = 1` faisait donc disparaître de l'écran une dette qui existe
     * toujours — et le montant retombait à zéro à chaque ouverture de campagne,
     * sans que rien n'ait été payé.
     *
     * C'est la seule carte du tableau de bord dans ce cas, et c'est assumé : les
     * autres répondent à « combien sur cette campagne ? », celle-ci à « combien
     * reste-t-il dû ? ».
     *
     * ⚠️ CONSÉQUENCE SUR L'ÉGALITÉ DES CARTES. « Montant total acheté » porte sur
     * la campagne sélectionnée ; cette carte porte sur toutes. La somme
     * Espèces + Push + Dépôt-vente ne peut donc pas égaler le total acheté — et
     * elle ne l'égalait déjà pas, pour d'autres raisons encore (voir la note de
     * `cashPaidAmount()` et le quatrième cas manquant : les impayés SANS
     * dépôt-vente).
     *
     * ----------------------------------------------------------------------------
     *  🐞 CE QU'ELLE AFFICHAIT AVANT : ZÉRO, POUR TOUT LE MONDE OU PRESQUE
     * ----------------------------------------------------------------------------
     *
     * La méthode commençait par exiger une coopérative :
     *
     *     $agribusinessId = $this->viewedAgribusinessId(...);
     *     if (! $agribusinessId) { return '0'; }
     *
     * Or `viewedAgribusinessId()` ne rend une valeur que si l'utilisateur EST
     * rattaché à une coopérative, ou s'il en CONSULTE une précise. Un profil
     * national — ADMIN, DEVELOPER, PANELYS, CONSEIL — n'a ni l'un ni l'autre :
     * il recevait donc `'0'` écrit en dur, **sans qu'aucune requête ne soit
     * exécutée**.
     *
     * ⚠️ ET LA CARTE SE CONTREDISAIT ELLE-MÊME. Ses deux autres lignes,
     * « Espèces » et « Push », ont chacune une branche nationale et affichaient
     * bien des montants pour le pays entier. Seule celle-ci restait à zéro. Un
     * zéro entouré de deux montants réels ne se lit pas comme un défaut : il se
     * lit comme une information.
     *
     * ----------------------------------------------------------------------------
     *  CE QUE « NON RÉGLÉ » VEUT DIRE ICI — CELUI DE L'ÉCRAN DES ACHATS
     * ----------------------------------------------------------------------------
     *
     * Un achat est un dépôt-vente NON RÉGLÉ quand il porte une ligne dans
     * `depotventes` ET que son paiement n'a pas eu lieu — `purchases.status` à
     * « IMPAYE », NULL ou vide.
     *
     * C'est mot pour mot la règle qu'applique l'écran des achats, dans
     * `backend/purchase/origin.blade.php` : sur « IMPAYE » ou NULL avec un
     * dépôt-vente, il affiche « PAIEMENT NON EFFECTUÉ » + « DEPOT VENTE » ; sur
     * « PAYE » avec un dépôt-vente, il affiche « PAIEMENT EFFECTUÉ ». **Le
     * tableau de bord doit totaliser ce que cette liste montre**, sinon les deux
     * écrans se contredisent sur la même question.
     *
     * ⚠️ POURQUOI PAS `depotventes.status = '0'`, QUI EXISTE POURTANT. C'est le
     * marqueur du dépôt-vente lui-même, et il sert ailleurs — la liste des
     * dépôts-vente à régler, la carte POIDS voisine, la relance par courriel.
     * Les deux marqueurs sont écrits ENSEMBLE au règlement
     * (PaiementDepotVente::regler() pose `depotvente->status = 1` puis
     * `purchase->status = 'PAYE'`), donc ils disent normalement la même chose.
     *
     * Mais ce sont **deux écritures séparées, sans transaction** : si la seconde
     * échoue, ils divergent. Cette carte est une carte de MONTANTS — elle répond
     * à « combien reste-t-il dû ? », à côté d'« Espèces » et « Push » qui disent
     * ce qui a été payé. C'est donc le statut du PAIEMENT qui fait foi ici.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ UNE ERREUR NE REND PLUS « 0 »
     * ----------------------------------------------------------------------------
     *
     * L'ancien `catch` journalisait puis rendait `'0'`. Une panne et une absence
     * de dépôt-vente s'affichaient donc à l'identique, et c'est la pire des deux
     * situations : le lecteur croit avoir une mesure. La méthode rend maintenant un
     * tiret, que `formatNombre()` laisse passer tel quel — la fonction rend la
     * valeur d'origine quand ce n'est pas un nombre, précisément « pour que ça se
     * voie ».
     *
     * @return string Le montant formaté, ou « — » si le calcul a échoué.
     */
    public function unpaidDepotVenteAmount(User $user, $sessionAgribusinessId, $speculationId)
    {
        try {
            /**
             * ⚠️ ON PART DE « purchase_items », ET LE DÉPÔT-VENTE EST UN whereExists
             * — PAS UNE JOINTURE. C'est un vrai défaut corrigé au passage.
             *
             * 🐞 Un achat peut porter PLUSIEURS lignes dans `depotventes` : deux
             * achats en comptent 5 et 7 rien qu'en base de développement. Joindre
             * la table multipliait donc chaque montant par ce nombre — l'achat aux
             * 7 lignes était compté SEPT FOIS. L'ancienne requête faisait
             * exactement cela ; le zéro écrit en dur pour les profils nationaux
             * l'a longtemps masqué, mais les profils coopérative, eux, lisaient
             * déjà un total gonflé.
             *
             * `whereExists` répond « cet achat a-t-il un dépôt-vente ? » par oui ou
             * non, sans dupliquer une seule ligne.
             */
            /**
             * ⚠️ NI « users » NI « years » NE SONT JOINTES D'OFFICE.
             *
             * La demande est explicite : cette requête ne doit pas alourdir
             * l'affichage du back-office. Or elle porte désormais sur TOUTES les
             * campagnes, donc sur tout l'historique — chaque jointure inutile y
             * coûte un balayage de plus.
             *
             *   - « users » n'est jointe que si le périmètre l'exige : un profil
             *     national n'en a aucun besoin, et c'est lui qui regarde le total
             *     du pays (voir bornerLesDepotsVenteAuPerimetre()) ;
             *   - « years » n'est jointe que si une spéculation est choisie. Sur
             *     « Tout », il n'y a rien à filtrer.
             *
             * Le prédicat le plus sélectif reste l'EXISTS sur « depotventes » :
             * les dépôts-vente sont une petite minorité des achats.
             */
            $query = DB::table('purchase_items')
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->whereExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('depotventes')
                        ->whereColumn('depotventes.purchase_id', 'purchases.id');
                });

            /**
             * ⚠️ LE GROUPE DE « OU » EST OBLIGATOIREMENT IMBRIQUÉ.
             *
             * À plat, ces trois conditions s'échapperaient du cloisonnement posé
             * juste après : en SQL, AND lie plus fort que OR, et « périmètre AND
             * statut=IMPAYE OR statut IS NULL » rendrait les achats NULL de TOUTES
             * les coopératives. C'est la fuite classique de ce projet, déjà vue
             * sur la recherche des producteurs.
             */
            $query->where(function ($q) {
                $q->where('purchases.status', '=', 'IMPAYE')
                    ->orWhereNull('purchases.status')
                    ->orWhere('purchases.status', '=', '');
            });

            /**
             * La carte suit le sélecteur de produit : une spéculation choisie
             * borne à ses campagnes, « Tout » ne borne rien.
             *
             * ⚠️ UNE JOINTURE, PAS UN « IN » SUR DES IDENTIFIANTS. Toutes les
             * campagnes d'une spéculation, cela fait une liste qui grandit chaque
             * année ; « years » est une table minuscule, et la joindre laisse le
             * moteur choisir son plan au lieu de lui imposer des centaines de
             * paramètres liés — la limite de 2 100 de SQL Server n'est jamais loin.
             */
            if ($speculationId !== 'tout' && ! is_null($speculationId)) {
                $query->join('years', 'purchases.year_id', '=', 'years.id')
                    ->where('years.speculation_id', '=', $speculationId);
            }

            $this->bornerLesDepotsVenteAuPerimetre($query, $user, $sessionAgribusinessId);

            // `sum()` rend 0 — et non null — quand aucune ligne ne répond : un
            // zéro légitime reste donc un zéro, et se distingue du tiret d'erreur.
            $total = $query->sum('purchase_items.amount');

            return number_format((float) $total, 0, ',', ' ');
        } catch (\Throwable $e) {
            // ⚠️ \Throwable ET NON \Exception : une \Error — type incompatible,
            // propriété sur null — passait à travers l'ancien catch et remontait en
            // 500 sur l'appel AJAX, cassant la carte entière.
            Log::error('Erreur unpaidDepotVenteAmount: ' . $e->getMessage());

            return '—';
        }
    }

    /**
     * ============================================================================
     *  LE PÉRIMÈTRE DE LA CARTE « DÉPÔT-VENTE (NON RÉGLÉ) »
     * ============================================================================
     *
     * L'ordre des branches est le sujet, et il n'est pas interchangeable :
     *
     *  1. **une coopérative consultée l'emporte sur tout.** C'est « Consulter »
     *     depuis la liste des coopératives : le tableau de bord parle alors de
     *     CETTE coopérative, quel que soit le profil qui regarde ;
     *  2. une délégation régionale voit les coopératives de sa délégation ;
     *  3. un profil national voit le pays entier — aucune restriction ajoutée ;
     *  4. tout le reste est un profil rattaché à une coopérative, borné à la sienne ;
     *  5. et la dernière branche FERME.
     *
     * ⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL.** C'est le Conseil du
     * Café-Cacao : son périmètre est le pays. Il est testé ici par son `type`, et
     * non par `isAdmin()/isDeveloper()/isPanelysAgent()`, car AUCUNE de ces trois
     * aides ne le couvre — c'est ce qui l'a déjà fait tomber dans la branche
     * « coopérative » ailleurs dans ce service, avec un écran vide à la clé.
     *
     * ⚠️ LA DERNIÈRE BRANCHE FERME, ET C'EST DÉLIBÉRÉ. Un cloisonnement qui échoue
     * ne doit jamais s'ouvrir « par défaut » : mieux vaut un zéro, qu'on remarque
     * en le recoupant, qu'un montant national servi à un gérant de coopérative.
     *
     * ⚠️ C'EST CETTE MÉTHODE QUI JOINT « users », ET SEULEMENT QUAND ELLE EN A
     * BESOIN. L'appelant ne la joint pas : un profil national n'a aucun périmètre
     * à poser, et la requête porte sur tout l'historique — une jointure de trop y
     * coûte un balayage complet pour rien.
     *
     * @param \Illuminate\Database\Query\Builder $query jointe à « purchases »
     */
    private function bornerLesDepotsVenteAuPerimetre($query, User $user, $sessionAgribusinessId): void
    {
        if (! empty($sessionAgribusinessId)) {
            $query->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', '=', $sessionAgribusinessId);

            return;
        }

        if ($user->type === 'DELEGATION') {
            if (empty($user->delegation_id)) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->where('agribusinesses.delegation_id', '=', $user->delegation_id);

            return;
        }

        $national = $user->isAdmin()
            || $user->isDeveloper()
            || $user->isPanelysAgent()
            || in_array($user->type, ['CONSEIL', 'AUTRES'], true);

        if ($national) {
            // La somme porte sur TOUTES les coopératives, sans filtre — et sans
            // jointure : c'est le cas le plus fréquent et le plus lourd.
            return;
        }

        if (! empty($user->agribusiness_id)) {
            $query->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', '=', $user->agribusiness_id);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * Montant total des paiements échoués au statut IMPAYE (formaté).
     *
     * Lien paiement_failed → purchase via `reference`. Non-admin : restreint à sa
     * coopérative (purchase.user.agribusiness_id). Filtre spéculation via
     * purchase.year.speculation_id ('tout' = pas de filtre).
     */
    public function failedPaymentTotalAmount(User $user, $speculationId)
    {
        $query = PaiementFailed::query()->where('status', '=', 'IMPAYE');

        if (!$user->isAdmin()) {
            $query->whereHas('purchase.user', function ($q) use ($user) {
                $q->where('agribusiness_id', '=', $user->agribusiness_id);
            });
        }

        $query->whereHas('purchase.year', function ($q) use ($speculationId) {
            if ($speculationId !== 'tout') {
                $q->where('speculation_id', '=', $speculationId);
            }
        });

        return format_amount($query->sum('amount'));
    }

    /**
     * Montant total des dépôts-vente non soldés (status 0), formaté.
     *
     * Coopérative « vue » = session sinon celle de l'utilisateur ; à défaut
     * (aucune coopérative), on borne à la campagne sélectionnée ($selectedYearId).
     * Filtre spéculation via years.speculation_id ('tout' = pas de filtre).
     */
    public function depositSaleTotalAmount(User $user, $sessionAgribusinessId, $speculationId, $selectedYearId)
    {
        $agribusinessId = $sessionAgribusinessId ?? optional($user->agribusiness)->id;

        // Filtre spéculation (alias `years`), partagé par les deux branches.
        $speculationCondition = '';
        $speculationParam = [];
        if ($speculationId !== 'tout') {
            $speculationCondition = 'AND years.speculation_id = ?';
            $speculationParam = [$speculationId];
        }

        if ($agribusinessId) {
            $params = array_merge([$agribusinessId], $speculationParam);
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.agribusiness_id = ?
                AND depotventes.status = 0
                $speculationCondition
            ", $params);
        } else {
            $params = array_merge([$selectedYearId], $speculationParam);
            $result = DB::select("
                SELECT SUM(purchase_items.amount) as TotalAmount
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN depotventes ON purchases.id = depotventes.purchase_id
                JOIN years ON purchases.year_id = years.id
                WHERE depotventes.status = 0
                AND purchases.year_id = ?
                $speculationCondition
            ", $params);
        }

        return format_amount($result[0]->TotalAmount ?? 0);
    }

    /**
     * Montant total des paiements Push sur la campagne sélectionnée.
     *
     * Admin coopérative (ou superviseur) : restreint à sa coopérative ;
     * sinon toutes les coopératives. Retourne un nombre brut (0 par défaut).
     */
    public function delegateCardPushAmount(User $user, $selectedYearId)
    {
        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                JOIN users ON purchases.user_id = users.id
                WHERE purchases.year_id = ?
                AND users.agribusiness_id = ?
            ", [$selectedYearId, $user->agribusiness->id]);
        } else {
            $result = DB::select("
                SELECT SUM(amount_push) as TotalAmount
                FROM purchases
                WHERE year_id = ?
            ", [$selectedYearId]);
        }

        return $result[0]->TotalAmount ?? 0;
    }

    /**
     * ============================================================================
     *  LE MONTANT RÉGLÉ VIA « PUSH », EN FCFA — LA DEUXIÈME LIGNE DE LA CARTE
     * ============================================================================
     *
     * Somme des `purchases.amount_push` des achats PAYÉS. C'est le pendant de
     * « Espèces » : les deux montrent COMMENT l'achat a été réglé, quand
     * « Montant total acheté » montre CE QUI a été acheté.
     *
     * ----------------------------------------------------------------------------
     *  🐞 CE QUE CETTE RÉÉCRITURE RÉPARE
     * ----------------------------------------------------------------------------
     *
     * La méthode était une cascade de quatre requêtes en SQL brut, chacune avec
     * sa propre idée de la période — et elles ne disaient pas la même chose :
     *
     *   - un administrateur de coopérative sur « Tout » obtenait TOUTES les
     *     campagnes actives (`y.state = 1`), donc le cacao ET le café ;
     *   - un profil national sur « Tout » obtenait `purchases.year_id = ?`, une
     *     campagne UNIQUE — et comme le tableau de bord retombe alors sur la
     *     campagne cacao, LE CAFÉ MANQUAIT, sans le moindre signe.
     *
     * Deux profils, deux périmètres, sur la même carte et le même filtre. La
     * forme ci-dessous est celle de purchasedAmount() et de cashPaidAmount() :
     * une campagne imposée, ou toutes celles en cours, puis UN seul
     * cloisonnement écrit une seule fois.
     *
     * ⚠️ LE FILTRE « users.type = delegue » EST CONSERVÉ POUR LES SEULS
     * ADMINISTRATEURS DE COOPÉRATIVE, comme sur « Espèces », et pour la même
     * raison : le retirer ferait AUGMENTER le montant lu par chaque coopérative
     * du jour au lendemain. C'est une décision métier, pas un effet de bord
     * d'une correction de période.
     *
     * @param mixed $sessionAgribusinessId Coop consultée en session (ou null).
     * @param mixed $speculationId         Id de spéculation ou 'tout'.
     * @param mixed $selectedYearId        Campagne imposée, ou null pour toutes
     *                                     les campagnes en cours.
     * @return int|float Somme brute des amount_push (0 si aucun).
     */
    public function delegateCardPaidAmount(User $user, $sessionAgribusinessId, $speculationId, $selectedYearId)
    {
        $campagnes = $selectedYearId ? [$selectedYearId] : $this->campagnesDuTableauDeBord($speculationId);

        if (empty($campagnes)) {
            return 0;
        }

        $query = DB::table('purchases')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->whereIn('purchases.year_id', $campagnes)
            // ⚠️ « PAYE » et non « tout ce qui porte un amount_push » : un achat
            // dont le paiement a échoué garde son montant en base, et le compter
            // ferait apparaître comme réglé de l'argent qui n'est jamais parti.
            ->where('purchases.status', '=', 'PAYE');

        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {
            $query->where('users.type', '=', 'delegue');
        }

        $this->limiterAuPerimetre($query, $user, $sessionAgribusinessId);

        return $query->sum('purchases.amount_push');
    }

    /**
     * Poids total (grammes) des achats saisis HORS LIGNE (origin = 'OFFLINE')
     * par les DÉLÉGUÉS (users.type = 'delegue') de la coopérative consultée, sur
     * la/les campagne(s) active(s) : spéculation ciblée => la campagne active de
     * cette spéculation ; 'tout' => toutes les campagnes actives (years.state = 1).
     *
     * @param mixed $sessionAgribusinessId Coop consultée en session (ou null).
     * @param mixed $speculationId         Id de spéculation ou 'tout'.
     * @return int|float Poids brut en grammes (0 si aucun).
     */
    public function offlinePurchasesWeight(User $user, $sessionAgribusinessId, $speculationId)
    {
        $agribusinessId = $this->viewedAgribusinessId($user, $sessionAgribusinessId);
        $type = 'delegue';
        $origin = 'OFFLINE';

        if ($speculationId !== 'tout') {
            $yearId = Year::enCours()->where('speculation_id', $speculationId)->get()->first()->id;

            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = ?
                ),
                purchases_with_user_ids AS (
                    SELECT id
                    FROM purchases
                    WHERE user_id IN (SELECT id FROM user_ids) AND origin = ? AND year_id = ?
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_user_ids pwui ON pi.purchase_id = pwui.id;
            ";

            $params = [$agribusinessId, $type, $origin, $yearId];
        } else {
            // SQL Server-safe : JOIN sur years plutôt qu'un IN (limite de 2100 paramètres)
            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = ?
                ),
                purchases_with_user_ids AS (
                    SELECT p.id
                    FROM purchases p
                    INNER JOIN years y ON p.year_id = y.id
                    WHERE p.user_id IN (SELECT id FROM user_ids) AND p.origin = ? AND y.state = 1
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_user_ids pwui ON pi.purchase_id = pwui.id;
            ";

            $params = [$agribusinessId, $type, $origin];
        }

        $result = DB::select($query, $params);

        return $result[0]->total_weight ?? 0;
    }

    /**
     * ============================================================================
     *  MONTANT RÉGLÉ EN ESPÈCES — MÊME FLUX QUE « MONTANT TOTAL ACHETÉ »
     * ============================================================================
     *
     * Ligne « Espèces » de la carte « Montants (FCFA) ».
     *
     * ----------------------------------------------------------------------------
     *  🐞 ELLE NE PARLAIT PAS DE LA MÊME PÉRIODE QUE LES CARTES VOISINES
     * ----------------------------------------------------------------------------
     *
     * Pour un profil sans coopérative, l'ancienne version sommait TOUTES les
     * campagnes actives de la spéculation (`years.state = 1`), pendant que
     * « Montant total acheté » et « Push » se bornaient à la campagne
     * SÉLECTIONNÉE. Deux campagnes cacao peuvent être actives en même temps — la
     * principale et l'intermédiaire — et l'écart devenait alors spectaculaire :
     * observé en QA, 4 556 500 FCFA d'espèces sous un total acheté de
     * 2 325 600 FCFA. Une ligne qui dépasse le total dont elle est censée être
     * une part.
     *
     * Elle suit désormais exactement la même résolution de campagnes que
     * purchasedAmount() : la campagne sélectionnée si l'écran en impose une,
     * sinon les campagnes du tableau de bord pour la spéculation choisie — et
     * toutes les campagnes en cours sur « Tout ».
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ CE QUE CETTE RÉÉCRITURE CHANGE POUR LES PROFILS COOPÉRATIVE
     * ----------------------------------------------------------------------------
     *
     * L'ancienne cascade comptait, pour un administrateur de coopérative, les
     * seuls achats des DÉLÉGUÉS (`users.type = 'delegue'`). « Montant total
     * acheté », lui, ne filtre pas le type d'acheteur. Les deux cartes ne
     * pouvaient donc pas se comparer, et c'est un des écarts relevés dans
     * l'analyse du tableau de bord.
     *
     * ⚠️ CE FILTRE EST CONSERVÉ, et la correction de période ne le touche pas.
     * Le retirer ferait augmenter le montant lu par chaque coopérative du jour au
     * lendemain : c'est une décision métier, distincte de celle qu'on applique
     * ici. Tant qu'il est là, « Espèces » n'est pas une part du total affiché
     * au-dessus pour ces profils — c'est le dernier écart connu de cette carte.
     *
     * ⚠️ LE CLOISONNEMENT EST CELUI DE limiterAuPerimetre(), écrit une seule
     * fois — celui-là même qu'utilise « Montant total acheté ». Les branches
     * « CONSEIL » recopiées à la main comparaient un identifiant de coopérative à
     * NULL et rendaient 0 sans rien signaler ; elles disparaissent avec le reste.
     *
     * @param mixed $sessionAgribusinessId Coop consultée en session (ou null).
     * @param mixed $speculationId         Id de spéculation ou 'tout'.
     * @param mixed $selectedYearId        Campagne sélectionnée (this->year_id).
     * @return int|float Somme brute des cash_amount (0 si aucun).
     */
    public function cashPaidAmount(User $user, $sessionAgribusinessId, $speculationId, $selectedYearId)
    {
        $campagnes = $selectedYearId ? [$selectedYearId] : $this->campagnesDuTableauDeBord($speculationId);

        if (empty($campagnes)) {
            return 0;
        }

        $query = DB::table('purchases')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->whereIn('purchases.year_id', $campagnes);

        /**
         * ⚠️ LE FILTRE SUR LE TYPE D'ACHETEUR EST CONSERVÉ POUR LES SEULS
         * ADMINISTRATEURS DE COOPÉRATIVE, ET CE N'EST PAS UN OUBLI.
         *
         * Il ne comptait chez eux que les achats des DÉLÉGUÉS. « Montant total
         * acheté », lui, n'a jamais filtré le type : pour ces profils, la ligne
         * « Espèces » n'est donc pas une part du total affiché au-dessus.
         *
         * ⚠️ NE PAS « HARMONISER » SANS DÉCISION. Retirer ce filtre ferait
         * AUGMENTER le montant lu par chaque coopérative, du jour au lendemain, et
         * c'est un changement métier — pas un effet de bord d'une correction de
         * période. CashPaidStatsTest le documente comme voulu.
         */
        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {
            $query->where('users.type', '=', 'delegue');
        }

        $this->limiterAuPerimetre($query, $user, $sessionAgribusinessId);

        return $query->sum('purchases.cash_amount');
    }

    // ========================================================================
    //  LES INDICATEURS DU TABLEAU DE BORD DU CONSEIL
    // ========================================================================

    /**
     * ============================================================================
     *  🔐 LE PÉRIMÈTRE D'UN AGRÉGAT, POSÉ SUR UNE REQUÊTE
     * ============================================================================
     *
     * ⚠️ **ÉCRIT UNE SEULE FOIS, ET PAS RECOPIÉ DANS CHAQUE MÉTHODE.** Les
     * agrégats historiques de ce service répètent chacun leur propre cascade de
     * `if` sur le profil, en SQL brut — d'où les deux branches « CONSEIL » qui
     * comparaient un identifiant de coopérative à NULL et rendaient 0 sans que
     * rien ne le signale.
     *
     * Trois cas, et la dernière FERME :
     *
     *   1. une coopérative est consultée (session) : elle, et elle seule ;
     *   2. profil NATIONAL (Conseil, administrateur, développeur, Panelys,
     *      AUTRES) : aucune restriction — c'est le pays ;
     *   3. profil DELEGATION : sa délégation ;
     *   4. tout le reste : sa coopérative, ou RIEN s'il n'en a pas.
     *
     * ⚠️ La requête doit déjà être jointe à « users » sous l'alias donné. On ne
     * joint pas « agribusinesses » d'office : la plupart des cas n'en ont pas
     * besoin, et une jointure inutile sur un agrégat national se paie.
     *
     * @param \Illuminate\Database\Query\Builder $query
     */
    private function limiterAuPerimetre($query, User $user, $sessionAgribusinessId, string $aliasUsers = 'users'): void
    {
        if (! is_null($sessionAgribusinessId)) {
            $query->where($aliasUsers . '.agribusiness_id', '=', $sessionAgribusinessId);

            return;
        }

        if ($this->voitToutLePays($user)) {
            return;
        }

        $this->restreindreAuPerimetreLocal($query, $user, $aliasUsers);
    }

    /**
     * Les cas 3 et 4 de limiterAuPerimetre() : DELEGATION, sinon la coopérative
     * de l'utilisateur, sinon RIEN.
     *
     * ⚠️ À N'APPELER QU'APRÈS AVOIR ÉCARTÉ LES PROFILS NATIONAUX. Ce découpage
     * existe pour les cartes qui doivent savoir AVANT de construire la requête si
     * le profil est national : elles ne joignent « users » que s'il ne l'est pas
     * (une jointure inutile sur l'agrégat national se paie). Sans ce découpage,
     * elles appelaient voitToutLePays() elles-mêmes, puis limiterAuPerimetre() le
     * rappelait — et chaque appel interroge la table des rôles jusqu'à trois fois
     * (isAdmin, isDeveloper, isPanelysAgent font chacun leur requête).
     *
     * @param \Illuminate\Database\Query\Builder $query
     */
    private function restreindreAuPerimetreLocal($query, User $user, string $aliasUsers = 'users'): void
    {
        if ($user->type === 'DELEGATION') {
            $query->join('agribusinesses', 'agribusinesses.id', '=', $aliasUsers . '.agribusiness_id')
                ->where('agribusinesses.delegation_id', '=', $user->delegation_id);

            return;
        }

        $agribusinessId = $user->agribusiness_id;

        if (is_null($agribusinessId)) {
            // Aucun périmètre calculable : on ferme. Jamais « tout » par défaut —
            // c'est ainsi qu'un chiffre national se retrouve sur l'écran d'une
            // coopérative.
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where($aliasUsers . '.agribusiness_id', '=', $agribusinessId);
    }

    /**
     * Les profils dont le périmètre est le pays entier.
     *
     * ⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL.** C'est le Conseil du
     * Café-Cacao. Le profil borné à une seule délégation, c'est DELEGATION. Les
     * deux se ressemblent dans le code et ont déjà été confondus — c'est la
     * source des cartes financières à zéro.
     */
    private function voitToutLePays(User $user): bool
    {
        return in_array($user->type, ['CONSEIL', 'AUTRES'], true)
            || $user->isAdmin()
            || $user->isDeveloper()
            || $user->isPanelysAgent();
    }

    /**
     * Les campagnes de référence d'un indicateur du tableau de bord.
     *
     * « tout » = toutes les campagnes en cours ; sinon la campagne en cours de la
     * spéculation choisie. Même règle que les indicateurs existants.
     *
     * @return string[] vide si aucune campagne ne correspond
     */
    private function campagnesDuTableauDeBord($speculationId): array
    {
        if ($speculationId === 'tout' || is_null($speculationId)) {
            return Year::enCours()->pluck('id')->all();
        }

        return Year::enCours()->where('speculation_id', $speculationId)->pluck('id')->all();
    }

    /**
     * ============================================================================
     *  LE POIDS CHARGÉ SUR UNE PÉRIODE — « TOTAL CHARGÉ DU JOUR / DU MOIS »
     * ============================================================================
     *
     * ⚠️ **ON SOMME `chargement_items.weight`, PAS `chargements.load_quantity`.**
     * Cette colonne dénormalisée n'est tenue à jour que par le chemin mobile : le
     * back-office l'initialise à zéro et ne la met jamais à jour quand on ajoute
     * des sacs. S'en servir ferait apparaître à zéro tout ce qui a été chargé
     * depuis le site — sans la moindre erreur visible.
     *
     * ⚠️ Un SUM en base, et non une réduction PHP. Les indicateurs « du jour » et
     * « du mois » des achats, eux, hydratent TOUS les achats de la période puis
     * additionnent en mémoire. C'est tenable pour une coopérative, pas pour le
     * périmètre national du Conseil — c'est précisément ce que la demande
     * interdit (« ne pas charger des centaines de milliers de lignes en
     * mémoire »). On ne recopie donc pas ce patron.
     *
     * @param string $debut Date incluse (Y-m-d).
     * @param string $fin   Date incluse (Y-m-d).
     * @return float Le poids en TONNES, arrondi à 3 décimales.
     */
    public function loadedWeightBetweenTons(User $user, $sessionAgribusinessId, $speculationId, string $debut, string $fin): float
    {
        $campagnes = $this->campagnesDuTableauDeBord($speculationId);

        if (empty($campagnes)) {
            return 0.0;
        }

        $query = DB::table('chargement_items')
            ->join('chargements', 'chargements.id', '=', 'chargement_items.chargement_id')
            ->join('users', 'users.id', '=', 'chargements.user_id')
            ->whereIn('chargements.year_id', $campagnes)
            // ⚠️ Les bornes portent sur « created_at », jamais sur
            // « chargements.date » : même convention que ChargementListService et
            // AgribusinessMetrics. « date » est la date d'enlèvement ANNONCÉE.
            ->where('chargements.created_at', '>=', $this->borne($debut, '00:00:00'))
            ->where('chargements.created_at', '<=', $this->borne($fin, '23:59:59'));

        $this->limiterAuPerimetre($query, $user, $sessionAgribusinessId);

        $poids = (float) $query->sum('chargement_items.weight');

        return round($poids / 1000, 3);
    }

    /**
     * Une borne de date-heure que SQL Server lit toujours de la même façon.
     *
     * ATTENTION : NE PAS REMPLACER PAR « $jour . ' 00:00:00' ». C'est exactement
     * ce qui plantait ici en recette, avec ce message :
     *
     *     SQLSTATE[22007] ... La conversion d'un type de données nvarchar en
     *     type de données datetime a créé une valeur hors limites.
     *
     * Explication. Une borne part vers SQL Server sous forme de texte, qu'il
     * convertit ensuite en datetime EN SUIVANT LA LANGUE DE LA SESSION. Nos
     * serveurs de recette et de production sont en français, donc en ordre
     * jour-mois-année : « 2026-09-17 00:00:00 » y est lu comme le jour 2026 du
     * mois 09, un jour qui n'existe pas. D'où la « valeur hors limites ».
     *
     * Le format ISO 8601, avec un « T » à la place de l'espace, est le seul que
     * la documentation Microsoft garantisse indépendant de la langue. MySQL, en
     * local, l'accepte aussi : la même borne convient aux deux moteurs.
     *
     * Pourquoi pas whereDate(), comme ailleurs dans le projet ? Parce qu'il
     * compare « CAST(created_at AS date) », ce qui interdit à SQL Server de se
     * servir de l'index sur created_at. Acceptable sur le périmètre d'une
     * coopérative, pas sur le périmètre national du Conseil. Une borne ISO
     * donne le même résultat sans renoncer à l'index.
     *
     * @param string $jour  Une date au format Y-m-d.
     * @param string $heure Une heure au format H:i:s.
     */
    private function borne(string $jour, string $heure): string
    {
        return $jour . 'T' . $heure;
    }

    /** Le poids chargé aujourd'hui, en tonnes. */
    public function loadedWeightDayTons(User $user, $sessionAgribusinessId, $speculationId): float
    {
        $aujourdhui = date('Y-m-d');

        return $this->loadedWeightBetweenTons($user, $sessionAgribusinessId, $speculationId, $aujourdhui, $aujourdhui);
    }

    /** Le poids chargé depuis le premier du mois, en tonnes. */
    public function loadedWeightMonthTons(User $user, $sessionAgribusinessId, $speculationId): float
    {
        return $this->loadedWeightBetweenTons(
            $user,
            $sessionAgribusinessId,
            $speculationId,
            date('Y-m-01'),
            date('Y-m-t')
        );
    }

    /**
     * ============================================================================
     *  LE MONTANT TOTAL ACHETÉ, EN FCFA — ESPÈCES + PUSH, ET RIEN D'AUTRE
     * ============================================================================
     *
     * ⚠️ **CETTE CARTE EST, PAR DÉFINITION, LA SOMME DES DEUX LIGNES AFFICHÉES
     * SOUS ELLE.** Règle métier posée le 30/09/2026 : « Montant total acheté »
     * vaut « Espèces » + « Push », sur la campagne en cours de la spéculation
     * choisie — « Tout » additionnant les deux spéculations. LES ACHATS NON
     * RÉGLÉS N'Y ENTRENT PAS.
     *
     * ----------------------------------------------------------------------------
     *  CE QUE CELA CHANGE, ET POURQUOI C'EST VOULU
     * ----------------------------------------------------------------------------
     *
     * La carte sommait auparavant `purchase_items.amount` SANS AUCUN FILTRE DE
     * STATUT : elle contenait donc aussi ce qui restait dû — les dépôts-vente
     * non réglés ET les impayés ordinaires. D'où l'égalité impossible relevée
     * dans le rapport d'analyse (« Espèces + Push + Dépôt-vente ≠ total »), la
     * différence étant une quatrième catégorie que la carte n'affichait nulle
     * part. En ramenant le total au règlement, cette catégorie fantôme
     * disparaît de l'écran : ce qui reste dû se lit sur la ligne
     * « Dépôt-vente (Non réglé) », et nulle part ailleurs.
     *
     * ⚠️ **ON NE RECOPIE PAS LES DEUX REQUÊTES ICI : ON APPELLE LES MÉTHODES.**
     * C'est ce qui garantit l'égalité à l'écran. Toute divergence future — un
     * filtre de profil, une règle de statut — s'applique alors aux trois cartes
     * d'un coup, au lieu de rouvrir l'écart qu'on referme ici. En particulier,
     * le filtre `users.type = 'delegue'` propre aux administrateurs de
     * coopérative est hérité des deux méthodes, donc identique en haut et en
     * bas de la carte.
     *
     * ⚠️ Le cloisonnement et la résolution de campagne ne sont pas non plus
     * refaits ici : ils vivent dans les deux méthodes appelées. Ajouter une
     * borne supplémentaire à ce niveau la ferait diverger silencieusement.
     *
     * @param mixed $sessionAgribusinessId Coop consultée en session (ou null).
     * @param mixed $speculationId         Id de spéculation ou 'tout'.
     * @param mixed $selectedYearId        Campagne imposée, ou null pour toutes
     *                                     les campagnes en cours.
     * @return int|float Espèces + Push (0 si aucune campagne ne correspond).
     */
    public function purchasedAmount(User $user, $sessionAgribusinessId, $speculationId, $selectedYearId)
    {
        $especes = $this->cashPaidAmount($user, $sessionAgribusinessId, $speculationId, $selectedYearId);
        $push = $this->delegateCardPaidAmount($user, $sessionAgribusinessId, $speculationId, $selectedYearId);

        return $especes + $push;
    }

    /**
     * Poids total (grammes) des purchase_items dont l'achat porte une `reference`
     * présente dans `paiement_failed` (paiements échoués des DÉLÉGUÉS,
     * users.type = 'delegue'). Le périmètre est piloté par les paramètres :
     *  - $yearId fourni       : campagne précise (spéculation ciblée) ;
     *  - $yearId null + coop  : coop donnée, toutes les campagnes actives ;
     *  - $yearId null + null  : TOUS les délégués, toutes les campagnes actives.
     *
     * @param mixed $agribusinessId Coop ciblée, ou null pour l'agrégat global.
     * @param mixed $yearId         Campagne ciblée, ou null pour les campagnes actives.
     * @return int|float Poids brut en grammes (0 si aucun).
     */
    public function failedPaymentWeight($agribusinessId, $yearId)
    {
        if (!is_null($yearId)) {
            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = 'delegue'
                ),
                failed_references AS (
                    SELECT reference
                    FROM paiement_failed
                    WHERE user_id IN (SELECT id FROM user_ids)
                ),
                purchases_with_references AS (
                    SELECT id
                    FROM purchases
                    WHERE reference IN (SELECT reference FROM failed_references)
                    AND year_id = ?
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_references pwr ON pi.purchase_id = pwr.id;
            ";

            $params = [$agribusinessId, $yearId];
        } elseif (!is_null($agribusinessId)) {
            // SQL Server-safe : JOIN sur years plutôt qu'un IN (limite de 2100 paramètres)
            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE agribusiness_id = ? AND type = 'delegue'
                ),
                failed_references AS (
                    SELECT reference
                    FROM paiement_failed
                    WHERE user_id IN (SELECT id FROM user_ids)
                ),
                active_years AS (
                    SELECT id
                    FROM years
                    WHERE state = 1
                ),
                purchases_with_references AS (
                    SELECT p.id
                    FROM purchases p
                    INNER JOIN active_years ay ON p.year_id = ay.id
                    WHERE p.reference IN (SELECT reference FROM failed_references)
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_references pwr ON pi.purchase_id = pwr.id;
            ";

            $params = [$agribusinessId];
        } else {
            // Agrégat global : tous les délégués, toutes les campagnes actives.
            $query = "
                WITH user_ids AS (
                    SELECT id
                    FROM users
                    WHERE type = 'delegue'
                ),
                failed_references AS (
                    SELECT reference
                    FROM paiement_failed
                    WHERE user_id IN (SELECT id FROM user_ids)
                ),
                active_years AS (
                    SELECT id
                    FROM years
                    WHERE state = 1
                ),
                purchases_with_references AS (
                    SELECT p.id
                    FROM purchases p
                    INNER JOIN active_years ay ON p.year_id = ay.id
                    WHERE p.reference IN (SELECT reference FROM failed_references)
                )
                SELECT SUM(pi.weight) AS total_weight
                FROM purchase_items pi
                JOIN purchases_with_references pwr ON pi.purchase_id = pwr.id;
            ";

            $params = [];
        }

        $result = DB::select($query, $params);

        return $result[0]->total_weight ?? 0;
    }

    /**
     * Campagnes actives (ids) prises en compte pour le taux d'achat attendu :
     *  - 'tout' : toutes les campagnes state=1 ; à défaut, repli sur la campagne
     *    active de la spéculation « Cacao » ; sinon tableau vide ;
     *  - spéculation ciblée : la campagne active de cette spéculation (ou vide).
     */
    private function expectedRateActiveYears($speculationId): array
    {
        if ($speculationId == 'tout') {
            $activeYears = Year::enCours()->pluck('id')->toArray();

            if (empty($activeYears)) {
                // Repli : campagne active de la spéculation Cacao.
                $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
                if ($cacaoSpeculation) {
                    $cacaoYear = Year::enCours()->where('speculation_id', $cacaoSpeculation->id)->first();
                    if ($cacaoYear) {
                        $activeYears = [$cacaoYear->id];
                    }
                }
            }

            return $activeYears;
        }

        $activeYear = Year::enCours()->where('speculation_id', $speculationId)->first();

        return $activeYear ? [$activeYear->id] : [];
    }

    /**
     * Taux d'achat attendu (%) = poids acheté / quota attendu * 100, sur la/les
     * campagne(s) active(s). Quota = SUM(quota_farmers.quota), achat =
     * SUM(purchase_items.weight), tous deux dans le périmètre du rôle :
     *  - ADMIN / DEVELOPER / PANELYS : global ;
     *  - DELEGATION : coops de la délégation ;
     *  - autres rôles : leur propre coopérative (0 si aucune coop).
     * Renvoie 0 si aucune campagne active ou si le quota attendu vaut 0.
     *
     * @param mixed $speculationId Id de spéculation ou 'tout'.
     * @return int|float Pourcentage (0 si non calculable).
     */
    public function expectedPurchaseRate(User $user, $speculationId)
    {
        $activeYears = $this->expectedRateActiveYears($speculationId);
        if (empty($activeYears)) {
            return 0;
        }

        $attendue = 0;
        $achat = 0;
        $yearPlaceholders = implode(',', array_fill(0, count($activeYears), '?'));

        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            $quotas = DB::select("
                SELECT SUM(quota) as TotalQuota
                FROM quota_farmers
                WHERE year_id IN ($yearPlaceholders)
            ", $activeYears);

            $attendue = $quotas[0]->TotalQuota ?? 0;

            $purchases = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                WHERE purchases.year_id IN ($yearPlaceholders)
            ", $activeYears);

            $achat = $purchases[0]->TotalWeight ?? 0;
        } elseif ($user->type == "DELEGATION") {
            $quotas = DB::select("
                SELECT SUM(quota_farmers.quota) as TotalQuota
                FROM quota_farmers
                JOIN farmers ON quota_farmers.farmer_id = farmers.id
                JOIN agribusinesses ON farmers.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND quota_farmers.year_id IN ($yearPlaceholders)
            ", array_merge([$user->delegation_id], $activeYears));

            $attendue = $quotas[0]->TotalQuota ?? 0;

            $purchases = DB::select("
                SELECT SUM(purchase_items.weight) as TotalWeight
                FROM purchase_items
                JOIN purchases ON purchase_items.purchase_id = purchases.id
                JOIN users ON purchases.user_id = users.id
                JOIN agribusinesses ON users.agribusiness_id = agribusinesses.id
                WHERE agribusinesses.delegation_id = ?
                AND purchases.year_id IN ($yearPlaceholders)
            ", array_merge([$user->delegation_id], $activeYears));

            $achat = $purchases[0]->TotalWeight ?? 0;
        } else {
            if (!is_null($user->agribusiness)) {
                $quotas = DB::select("
                    SELECT SUM(quota_farmers.quota) as TotalQuota
                    FROM quota_farmers
                    JOIN farmers ON quota_farmers.farmer_id = farmers.id
                    WHERE farmers.agribusiness_id = ?
                    AND quota_farmers.year_id IN ($yearPlaceholders)
                ", array_merge([$user->agribusiness->id], $activeYears));

                $attendue = $quotas[0]->TotalQuota ?? 0;

                $purchases = DB::select("
                    SELECT SUM(purchase_items.weight) as TotalWeight
                    FROM purchase_items
                    JOIN purchases ON purchase_items.purchase_id = purchases.id
                    JOIN users ON purchases.user_id = users.id
                    WHERE users.agribusiness_id = ?
                    AND purchases.year_id IN ($yearPlaceholders)
                ", array_merge([$user->agribusiness->id], $activeYears));

                $achat = $purchases[0]->TotalWeight ?? 0;
            }
        }

        return $attendue == 0 ? 0 : ($achat / $attendue) * 100;
    }

    /**
     * Diagnostic : codes de sacs (purchase_items.code) partagés entre AU MOINS
     * deux spéculations sur les campagnes actives (years.state = 1), avec le
     * détail (spéculation, campagne, référence d'achat) groupé par code.
     *
     * @return array{total:int, details:\Illuminate\Support\Collection}
     */
    public function sharedBagCodes(): array
    {
        // 1) Codes partagés entre au moins deux spéculations (campagnes actives).
        $sharedCodes = DB::table('purchase_items as pi')
            ->join('purchases as p', 'pi.purchase_id', '=', 'p.id')
            ->join('years as y', 'p.year_id', '=', 'y.id')
            ->where('y.state', 1)
            ->whereNotNull('pi.code')
            ->groupBy('pi.code')
            ->havingRaw('COUNT(DISTINCT y.speculation_id) > 1')
            ->pluck('pi.code')
            ->toArray();

        // 2) Détail (spéculation, campagne, référence d'achat) pour ces codes.
        $details = collect();
        if (!empty($sharedCodes)) {
            $details = DB::table('purchase_items as pi')
                ->join('purchases as p', 'pi.purchase_id', '=', 'p.id')
                ->join('years as y', 'p.year_id', '=', 'y.id')
                ->join('speculations as s', 'y.speculation_id', '=', 's.id')
                ->where('y.state', 1)
                ->whereIn('pi.code', $sharedCodes)
                ->orderBy('pi.code')
                ->select('pi.code', 's.speculation_name', 'y.name as year_name', 'p.reference as purchase_reference')
                ->get()
                ->groupBy('code');
        }

        return ['total' => count($sharedCodes), 'details' => $details];
    }
}
