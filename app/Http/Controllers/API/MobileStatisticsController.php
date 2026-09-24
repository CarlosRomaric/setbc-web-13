<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Rechargement;
use App\Models\PurchaseItem;
use App\Models\Delegation;
use App\Models\Year;
use App\Models\Depotvente;
use App\Models\DailyStatisticsCache;
use App\Services\Statistics\CurrentCampaign;
use App\Services\Statistics\KpiStatisticsWarmer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class MobileStatisticsController extends Controller
{
    public function timeSeries(Request $request)
    {
        $delegationId = $request->get('delegation_id');
        $cooperativeCodes = $request->get('cooperative_codes') ? json_decode($request->get('cooperative_codes'), true) : null;

        // Début de la campagne principale en cours (table years)
        $campaignStartDate = CurrentCampaign::startDate();
        $today = Carbon::now()->endOfDay();

        $data = [];
        $currentDate = $campaignStartDate->copy();

        // Précharge en UNE seule requête toutes les lignes de cache de la période,
        // indexées par date (Y-m-d), pour éviter une requête par jour dans la boucle.
        // Le cache est ignoré si un filtre coopérative est appliqué.
        $cachedByDate = collect();
        if (!$cooperativeCodes) {
            $cachedByDate = DailyStatisticsCache::whereBetween('date', [
                    $campaignStartDate->format('Y-m-d'),
                    $today->format('Y-m-d'),
                ])
                ->where(function($query) use ($delegationId) {
                    if ($delegationId) {
                        $query->where('delegation_id', $delegationId);
                    } else {
                        $query->whereNull('delegation_id');
                    }
                })
                ->get()
                ->keyBy(function($row) {
                    return Carbon::parse($row->date)->format('Y-m-d');
                });
        }

        while ($currentDate <= $today) {
            $dateString = $currentDate->format('Y-m-d');

            // Lecture depuis la map préchargée : aucune requête SQL ici.
            $cachedDay = $cooperativeCodes ? null : $cachedByDate->get($dateString);

            // If cached, use it
            if ($cachedDay) {
                $data[] = [
                    'date' => $dateString,
                    'purchases_count' => $cachedDay->purchases_count,
                    'total_amount' => $cachedDay->total_amount,
                    'push_amount' => $cachedDay->push_amount,
                    'cash_amount' => $cachedDay->cash_amount,
                    'unique_farmers' => $cachedDay->unique_farmers,
                    'total_rechargement' => $cachedDay->total_rechargement,
                    'pos_rechargement' => $cachedDay->pos_rechargement,
                    'bank_rechargement' => $cachedDay->bank_rechargement,
                    'depot_vente_push_amount' => $cachedDay->depot_vente_push_amount ?? 0
                ];
            } else {
                // Calculate and cache if not found
                $dayStart = $currentDate->copy()->startOfDay();
                $dayEnd = $currentDate->copy()->endOfDay();

                $purchases = $this->getPurchaseStats($dayStart, $dayEnd, $delegationId, $cooperativeCodes);
                $payments = $this->getPaymentStats($dayStart, $dayEnd, $delegationId, $cooperativeCodes);
                $farmers = $this->getFarmerStats($dayStart, $dayEnd, $delegationId, $cooperativeCodes);
                $rechargements = $this->getRechargementStats($dayStart, $dayEnd, $delegationId, $cooperativeCodes);

                $dayData = [
                    'date' => $dateString,
                    'delegation_id' => $delegationId,
                    'purchases_count' => $purchases['total_count'],
                    'total_amount' => $payments['total_amount'],
                    'push_amount' => $payments['push_amount'],
                    'cash_amount' => $payments['cash_amount'],
                    'unique_farmers' => $farmers['unique_transacted'],
                    'total_rechargement' => $rechargements['total_amount'],
                    'pos_rechargement' => $rechargements['pos_amount'],
                    'bank_rechargement' => $rechargements['bank_amount'],
                    'depot_vente_push_amount' => $payments['depot_vente_push_amount']
                ];

                // Store in database cache (only if not today - today's data changes, and no cooperative filter)
                if ($currentDate->format('Y-m-d') < Carbon::now()->format('Y-m-d') && !$cooperativeCodes) {
                    DailyStatisticsCache::updateOrCreate(
                        [
                            'date' => $dateString,
                            'delegation_id' => $delegationId
                        ],
                        $dayData
                    );
                }

                $data[] = $dayData;
            }

            $currentDate->addDay();
        }

        $cachedAt = Carbon::now()->format('Y-m-d H:i:s');

        return response()->json([
            'status' => true,
            'data' => $data,
            'cached_at' => $cachedAt,
            'from_cache' => false
        ]);
    }

    public function index(Request $request)
    {
        $input = [
            'period' => $request->get('period', 'today'),
            'start_date' => $request->get('start_date'),
            'end_date' => $request->get('end_date'),
            'delegation_id' => $request->get('delegation_id'), // Optional delegation filter
            'cooperative_codes' => $request->get('cooperative_codes'),
        ];
        [$period, $customStartDate, $customEndDate, $delegationId, $cooperativeCodes] = $this->parseStatisticsParams($input);

        // Generate cache key based on request parameters
        $cacheKey = $this->generateCacheKey($period, $customStartDate, $customEndDate, $delegationId, $cooperativeCodes);

        // Vue consultée : le rafraîchissement de fond (kpi:warm-statistics) la
        // recalculera tant qu'on continue de la demander.
        app(KpiStatisticsWarmer::class)->track($cacheKey, $input);

        // Try to get data from cache
        $cachedData = Cache::get($cacheKey);

        if ($cachedData) {
            return response()->json([
                'status' => true,
                'data' => $cachedData['data'],
                'cached_at' => $cachedData['cached_at'],
                'from_cache' => true
            ]);
        }

        $cachedData = $this->computeAndCache($period, $customStartDate, $customEndDate, $delegationId, $cooperativeCodes);

        return response()->json([
            'status' => true,
            'data' => $cachedData['data'],
            'cached_at' => $cachedData['cached_at'],
            'from_cache' => false
        ]);
    }

    /**
     * Paramètres bruts d'une vue (tels que reçus en query string) →
     * [période, début, fin, délégation, codes coopératives décodés].
     * Partagé avec le rafraîchissement de fond pour qu'il recalcule
     * exactement ce que l'écran demande.
     */
    public function parseStatisticsParams(array $input): array
    {
        $cooperativeCodes = $input['cooperative_codes'] ?? null;

        return [
            $input['period'] ?? 'today',
            $input['start_date'] ?? null,
            $input['end_date'] ?? null,
            $input['delegation_id'] ?? null,
            $cooperativeCodes ? json_decode($cooperativeCodes, true) : null,
        ];
    }

    /**
     * Calcule les statistiques d'une vue et les met en cache. Appelé par
     * index() quand le cache est vide, et par le rafraîchissement de fond
     * avec sa propre durée de vie.
     *
     * @return array{data: array, cached_at: string}
     */
    public function computeAndCache($period, $customStartDate, $customEndDate, $delegationId, $cooperativeCodes, ?int $cacheDuration = null): array
    {
        $cacheKey = $this->generateCacheKey($period, $customStartDate, $customEndDate, $delegationId, $cooperativeCodes);

        [$startDate, $endDate] = $this->getDateRange($period, $customStartDate, $customEndDate);
        [$prevStartDate, $prevEndDate] = $this->getPreviousPeriodRange($startDate, $endDate);

        /**
         * ⚠️ L'ALIGNEMENT SUR LA CAMPAGNE NE VAUT QUE POUR LA PÉRIODE COURANTE.
         * Voir la documentation de $campagneAlignee : l'appliquer à la période de
         * COMPARAISON, qui tombe dans la campagne précédente, ramènerait zéro et
         * afficherait « +100 % » sur toutes les flèches d'évolution.
         */
        $this->campagneAlignee = $this->campagneDeLaPeriode($period);

        // Current period stats
        $purchases = $this->getPurchaseStats($startDate, $endDate, $delegationId, $cooperativeCodes);
        $cooperatives = $this->getCooperativeStats($startDate, $endDate, $delegationId, $cooperativeCodes);
        $farmers = $this->getFarmerStats($startDate, $endDate, $delegationId, $cooperativeCodes);
        $payments = $this->getPaymentStats($startDate, $endDate, $delegationId, $cooperativeCodes);
        $rechargements = $this->getRechargementStats($startDate, $endDate, $delegationId, $cooperativeCodes);
        $topCooperatives = $this->getTopCooperatives($startDate, $endDate, $delegationId, $cooperativeCodes);

        // ⚠️ Remis à null AVANT la période de comparaison, et pas après : les
        // méthodes ci-dessous sont les mêmes, et c'est cette propriété qui décide.
        $this->campagneAlignee = null;

        // Previous period stats
        $prevPurchases = $this->getPurchaseStats($prevStartDate, $prevEndDate, $delegationId, $cooperativeCodes);
        $prevCooperatives = $this->getCooperativeStats($prevStartDate, $prevEndDate, $delegationId, $cooperativeCodes);
        $prevFarmers = $this->getFarmerStats($prevStartDate, $prevEndDate, $delegationId, $cooperativeCodes);
        $prevPayments = $this->getPaymentStats($prevStartDate, $prevEndDate, $delegationId, $cooperativeCodes);
        $prevRechargements = $this->getRechargementStats($prevStartDate, $prevEndDate, $delegationId, $cooperativeCodes);

        $data = [
            'period' => $period,
            'date_range' => [
                'start' => $startDate->format('Y-m-d H:i:s'),
                'end' => $endDate->format('Y-m-d H:i:s')
            ],
            'comparison_date_range' => [
                'start' => $prevStartDate->format('Y-m-d H:i:s'),
                'end' => $prevEndDate->format('Y-m-d H:i:s')
            ],
            'purchases' => $this->addComparison($purchases, $prevPurchases),
            'cooperatives' => $this->addComparison($cooperatives, $prevCooperatives),
            'farmers' => $this->addComparison($farmers, $prevFarmers),
            'payments' => $this->addComparison($payments, $prevPayments),
            'rechargements' => $this->addComparison($rechargements, $prevRechargements),
            // Calculé plus haut, tant que l'alignement sur la campagne est actif.
            'top_cooperatives' => $topCooperatives,
            'top_pos_delegations' => $this->getTopPosDelegations($startDate, $endDate, $delegationId, $cooperativeCodes),
            'top_bank_delegations' => $this->getTopBankDelegations($startDate, $endDate, $delegationId, $cooperativeCodes),
            'top_total_rechargement_delegations' => $this->getTopTotalRechargementDelegations($startDate, $endDate, $delegationId, $cooperativeCodes)
        ];

        /**
         * ====================================================================
         *  LA DURÉE DE VIE DU CACHE — 300 s POUR TOUS LES ONGLETS
         * ====================================================================
         *
         * 🐞 « campaign_start » recevait 15 552 000 s, SOIT SIX MOIS, quand tous
         * les autres onglets avaient 300 s. Constaté en production : deux
         * captures prises le 21 septembre, et l'écran annonçait la période
         * 01/09 – 14/09. La borne de fin de cet onglet étant « aujourd'hui
         * 23:59:59 », calculée à l'exécution, une fin au 14/09 ne pouvait venir
         * que d'une chose — la réponse avait été calculée sept jours plus tôt et
         * resservie telle quelle, bornes comprises.
         *
         * ⚠️ CE N'ÉTAIT PAS UN ÉCRAN LENT, C'ÉTAIT UN ÉCRAN QUI MENTAIT. Une
         * durée de vie longue parie sur un mécanisme extérieur qui maintient
         * l'entrée à jour — ici KpiStatisticsWarmer. Quand ce pari est perdu, six
         * mois ne coûtent pas un temps de chargement : ils affichent des chiffres
         * périmés comme s'ils étaient du jour. À 300 s, la même panne ne coûte
         * qu'une attente.
         *
         * ⚠️ NE PAS RÉTABLIR L'EXCEPTION « POUR SOULAGER LA BASE ». Le calcul de
         * cet onglet est long, c'est vrai — c'est précisément le travail du
         * rafraîchissement de fond, qui réécrit l'entrée avant qu'elle n'expire.
         * S'il ne tourne pas, le bon symptôme est la lenteur, pas le mensonge.
         */
        $cacheDuration = $cacheDuration ?? 300;
        $cachedData = [
            'data' => $data,
            'cached_at' => Carbon::now()->format('Y-m-d H:i:s')
        ];
        Cache::put($cacheKey, $cachedData, $cacheDuration);

        return $cachedData;
    }

    /**
     * ============================================================================
     *  ⚠️ LA VERSION DE LA CLÉ — À INCRÉMENTER À CHAQUE CHANGEMENT DE CALCUL
     * ============================================================================
     *
     * L'onglet « Campagne Principale » est mis en cache **six mois**
     * (15 552 000 s). Sans changement de clé, une correction de calcul mise en
     * production continuerait donc de servir les ANCIENS chiffres jusqu'à la
     * campagne suivante — et personne ne comprendrait pourquoi le correctif « n'a
     * rien changé ».
     *
     * v2 : alignement des onglets de campagne sur `purchases.year_id`, pour que
     * cet écran et le tableau de bord mesurent enfin la même chose.
     */
    public const VERSION_CACHE = 'v2';

    public function generateCacheKey($period, $startDate, $endDate, $delegationId, $cooperativeCodes = null)
    {
        $key = "mobile_statistics_" . self::VERSION_CACHE . "_{$period}";

        if ($period === 'custom' && $startDate && $endDate) {
            $key .= "_{$startDate}_{$endDate}";
        }

        // La période suit la campagne en cours : une nouvelle campagne prend
        // une nouvelle clé au lieu de resservir les chiffres de l'ancienne.
        //
        // ⚠️ CETTE CLÉ NE PROTÈGE PAS DU VIEILLISSEMENT À L'INTÉRIEUR D'UNE
        // CAMPAGNE : la date de DÉBUT ne bouge pas de la saison. C'est la durée
        // de vie qui s'en charge — voir computeAndCache(), et le défaut qu'elle
        // documente.
        if ($period === 'campaign_start') {
            $key .= '_' . CurrentCampaign::startDate()->format('Y-m-d');
        }

        if ($delegationId) {
            $key .= "_delegation_{$delegationId}";
        }

        if ($cooperativeCodes && is_array($cooperativeCodes)) {
            $key .= "_coop_" . md5(json_encode($cooperativeCodes));
        }

        return $key;
    }

    /**
     * ============================================================================
     *  ⚠️ L'ÉCART ENTRE CET ÉCRAN ET LE TABLEAU DE BORD
     * ============================================================================
     *
     * Les deux mesuraient « la campagne en cours » avec DEUX DÉFINITIONS
     * DIFFÉRENTES :
     *
     *   tableau de bord  ->  WHERE purchases.year_id = <campagne>
     *   écran KPI        ->  WHERE purchases.created_at BETWEEN <début> AND <fin>
     *
     * Elles ne donnent pas le même résultat, et l'écart a deux sources :
     *
     *  1. **Les achats synchronisés tardivement.** Un achat de la campagne
     *     PRÉCÉDENTE remonté en novembre porte un `created_at` de novembre : il
     *     tombait donc dans la fenêtre de la campagne EN COURS et gonflait cet
     *     écran, sans figurer au tableau de bord.
     *
     *  2. **Les achats antidatés par l'horloge des terminaux.** À la
     *     synchronisation hors ligne, `created_at` vient de l'horloge du TPE, et
     *     les V2s qui perdent l'heure au redémarrage repartent d'une date
     *     d'usine. Mesuré en production le 2026-09-15 : 68 achats (27,6 T) de la
     *     campagne en cours portaient une date de 2023 ou 2024. Le tableau de
     *     bord les compte — leur `year_id` est juste — cet écran non.
     *
     * Le `year_id` est posé à l'insertion depuis la campagne active CÔTÉ
     * SERVEUR : c'est lui qui fait foi, et c'est donc lui qu'on ajoute ici.
     * Combiné à la fenêtre qui part du premier jour de campagne, il règle les
     * deux cas d'un coup — le premier par exclusion, le second parce qu'aucune
     * borne basse ne vient plus écarter un achat mal daté.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ CE QUE CETTE CORRECTION NE COUVRE PAS, ET POURQUOI
     * ----------------------------------------------------------------------------
     *
     * Elle ne s'applique QU'AUX ONGLETS DE CAMPAGNE. Les onglets courts
     * (aujourd'hui, hier, semaine dernière…) mesurent une fenêtre de temps, pas
     * une campagne : deux campagnes peuvent être ouvertes simultanément (cacao et
     * café), et leur imposer une campagne unique changerait leur sens.
     *
     * Elle ne s'applique pas non plus à la PÉRIODE DE COMPARAISON. Pour un onglet
     * de campagne, la période précédente tombe dans la campagne précédente :
     * l'y contraindre avec l'identifiant de la campagne COURANTE ramènerait zéro,
     * et toutes les flèches d'évolution afficheraient « +100 % ». Définir « la
     * campagne précédente » est une décision métier qui n'a pas été prise.
     *
     * @var string|null
     */
    private $campagneAlignee = null;

    /**
     * L'identifiant de campagne à imposer pour cette période, ou null.
     *
     * ⚠️ `where('state', 1)` et non Year::enCours() : on est côté API, où la
     * campagne en cours doit être la vraie (voir la note de Year::scopeEnCours()).
     */
    private function campagneDeLaPeriode($period): ?string
    {
        if (! in_array($period, ['campaign_start', 'mid_campaign'], true)) {
            return null;
        }

        $campagne = Year::where('state', 1)
            ->whereHas('speculation', fn ($q) => $q->where('speculation_name', '=', 'Cacao'))
            ->orderByDesc('year_start_at')
            ->first();

        return $campagne ? (string) $campagne->id : null;
    }

    /**
     * Pose la campagne alignée sur une requête déjà jointe à « purchases ».
     *
     * ⚠️ Sans campagne alignée, elle ne fait RIEN : le comportement des onglets
     * courts est strictement inchangé.
     *
     * @param mixed $query
     * @return mixed
     */
    private function alignerSurLaCampagne($query)
    {
        if ($this->campagneAlignee !== null) {
            $query->where('purchases.year_id', '=', $this->campagneAlignee);
        }

        return $query;
    }

    private function getDateRange($period, $customStartDate = null, $customEndDate = null)
    {
        $now = Carbon::now();

        // Handle custom date range
        if ($period === 'custom' && $customStartDate && $customEndDate) {
            try {
                $start = Carbon::parse($customStartDate)->startOfDay();
                $end = Carbon::parse($customEndDate)->endOfDay();
                return [$start, $end];
            } catch (\Exception $e) {
                // If parsing fails, default to today
                return [$now->copy()->startOfDay(), $now->copy()->endOfDay()];
            }
        }

        switch ($period) {
            case 'today':
                return [$now->copy()->startOfDay(), $now->copy()->endOfDay()];
            case 'yesterday':
                $yesterday = $now->copy()->subDay();
                return [$yesterday->copy()->startOfDay(), $yesterday->copy()->endOfDay()];
            case 'last_week':
                $lastWeekStart = $now->copy()->subWeek()->startOfWeek();
                $lastWeekEnd = $now->copy()->subWeek()->endOfWeek();
                return [$lastWeekStart, $lastWeekEnd];
            case 'last_month':
                $lastMonthStart = $now->copy()->subMonth()->startOfMonth();
                $lastMonthEnd = $now->copy()->subMonth()->endOfMonth();
                return [$lastMonthStart, $lastMonthEnd];
            case 'campaign_start':
                // Début de la campagne principale en cours (table years)
                return [CurrentCampaign::startDate(), $now->copy()->endOfDay()];
            case 'mid_campaign':
                $midCampaignStart = Carbon::create(2026, 3, 1)->startOfDay();
                return [$midCampaignStart, $now->copy()->endOfDay()];
            case 'year_to_date':
                return [$now->copy()->startOfYear(), $now->copy()->endOfDay()];
            default:
                return [$now->copy()->startOfDay(), $now->copy()->endOfDay()];
        }
    }

    private function getPurchaseStats($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = $this->alignerSurLaCampagne(
            Purchase::whereBetween('purchases.created_at', [$startDate, $endDate])
        );

        if ($delegationId || $cooperativeCodes) {
            $query->join('users', 'purchases.user_id', '=', 'users.id')
                  ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $query->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $query->whereIn('agribusinesses.reference', $cooperativeCodes);
            }
        }

        // Un seul passage sur les achats au lieu de trois COUNT : les CASE
        // reprennent à l'identique les anciens filtres (un amount_push négatif
        // ne tombe, comme avant, ni dans cash_only ni dans with_push).
        $counts = $query->toBase()
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('SUM(CASE WHEN purchases.amount_push = 0 OR purchases.amount_push IS NULL THEN 1 ELSE 0 END) as cash_only')
            ->selectRaw('SUM(CASE WHEN purchases.amount_push > 0 THEN 1 ELSE 0 END) as with_push')
            ->first();

        return [
            'total_count' => (int) $counts->total_count,
            'cash_only' => (int) $counts->cash_only, // 100% espèces
            'with_push' => (int) $counts->with_push // Contains amount_push > 0
        ];
    }

    private function getCooperativeStats($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = $this->alignerSurLaCampagne(Purchase::whereBetween('purchases.created_at', [$startDate, $endDate]))
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

        if ($delegationId) {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }

        if ($cooperativeCodes && is_array($cooperativeCodes)) {
            $query->whereIn('agribusinesses.reference', $cooperativeCodes);
        }

        $uniqueCooperatives = $query->distinct()->count('agribusinesses.id');

        return [
            'unique_transacted' => $uniqueCooperatives
        ];
    }

    private function getFarmerStats($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = $this->alignerSurLaCampagne(
            Purchase::whereBetween('purchases.created_at', [$startDate, $endDate])
        );

        if ($delegationId || $cooperativeCodes) {
            $query->join('users', 'purchases.user_id', '=', 'users.id')
                  ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $query->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $query->whereIn('agribusinesses.reference', $cooperativeCodes);
            }
        }

        $uniqueFarmers = $query->distinct()->count('purchases.farmer_id');

        // Get breakdown by KYC status - Pre-registered (kyc = -2)
        //
        // ⚠️ Le -2 est comparé en CHAINE, jamais en entier. `farmers.kyc` est une
        // colonne texte (varchar en local, nvarchar en prod) et la prod contient
        // des lignes valant litteralement '(NULL)'. Comparer a l'entier -2 fait
        // convertir TOUTE la colonne en int cote SQL Server (l'int l'emporte sur
        // le nvarchar) et l'ecran KPI tombe en 500 :
        //   SQLSTATE[22018] Conversion failed when converting the nvarchar value
        //   '(NULL)' to data type int.
        // Le reste du code compare deja '-2' en chaine (FarmerPreRegisterTable,
        // FarmerController, FarmerSyncJob) : on s'aligne dessus.
        $preRegisteredQuery = DB::table('purchases')
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->where('farmers.kyc', '=', '-2');

        if ($delegationId || $cooperativeCodes) {
            $preRegisteredQuery->join('users', 'purchases.user_id', '=', 'users.id')
                  ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $preRegisteredQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $preRegisteredQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }
        }

        $preRegistered = $preRegisteredQuery->select(DB::raw('COUNT(DISTINCT farmers.id) as count'))->value('count') ?? 0;

        // Get breakdown by KYC status - Registered (kyc <> -2 or kyc is null)
        $registeredQuery = DB::table('purchases')
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->where(function($q) {
                $q->where('farmers.kyc', '<>', '-2')
                  ->orWhereNull('farmers.kyc');
            });

        if ($delegationId || $cooperativeCodes) {
            $registeredQuery->join('users', 'purchases.user_id', '=', 'users.id')
                  ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $registeredQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $registeredQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }
        }

        $registered = $registeredQuery->select(DB::raw('COUNT(DISTINCT farmers.id) as count'))->value('count') ?? 0;

        // Get delegations distribution
        $delegationsQuery = DB::table('purchases')
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->whereNotNull('farmers.delegation');

        if ($delegationId || $cooperativeCodes) {
            $delegationsQuery->join('users', 'purchases.user_id', '=', 'users.id')
                  ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $delegationsQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $delegationsQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }
        }

        $delegations = $delegationsQuery
            ->select('farmers.delegation', DB::raw('COUNT(DISTINCT farmers.id) as count'))
            ->groupBy('farmers.delegation')
            ->orderBy('count', 'desc')
            ->get()
            ->map(function($item) {
                return [
                    'delegation' => $item->delegation,
                    'count' => $item->count
                ];
            })
            ->toArray();

        return [
            'unique_transacted' => $uniqueFarmers,
            'pre_registered' => $preRegistered, // kyc = -2
            'registered' => $registered, // kyc <> -2
            'delegations' => $delegations
        ];
    }

    private function getPaymentStats($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $totalAmountQuery = $this->alignerSurLaCampagne(
            PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->whereBetween('purchases.created_at', [$startDate, $endDate])
        );

        $pushQuery = $this->alignerSurLaCampagne(
            Purchase::whereBetween('purchases.created_at', [$startDate, $endDate])
        );

        // Query for depot vente amount (existing: based on purchase created_at)
        $depotVenteQuery = $this->alignerSurLaCampagne(
            PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('depotventes', 'purchases.id', '=', 'depotventes.purchase_id')
                ->whereBetween('purchases.created_at', [$startDate, $endDate])
        );

        // Query for depot vente PUSH amount - sum of amount_push for purchases with regulated depot vente
        // These are purchases with depot vente where status changed from 0 to 1 (regulated)
        // We filter by depot vente updated_at to match the filter date
        $depotVentePushQuery = Purchase::join('depotventes', 'purchases.id', '=', 'depotventes.purchase_id')
            ->where('depotventes.status', '1') // Regulated depot ventes
            ->whereBetween('depotventes.updated_at', [$startDate, $endDate]); // Filter by regulation date

        // Query for unique farmers affected by push payments (amount_push > 0 in regular purchases)
        $regularPushFarmersQuery = $this->alignerSurLaCampagne(
            Purchase::whereBetween('purchases.created_at', [$startDate, $endDate])
                ->where('purchases.amount_push', '>', 0)
        );

        // Query for unique farmers affected by depot vente push payments (regulated depot ventes)
        $depotVentePushFarmersQuery = Purchase::join('depotventes', 'purchases.id', '=', 'depotventes.purchase_id')
            ->where('depotventes.status', '1') // Regulated depot ventes
            ->where('purchases.amount_push', '>', 0) // Must have push amount
            ->whereBetween('depotventes.updated_at', [$startDate, $endDate]); // Filter by regulation date

        if ($delegationId || $cooperativeCodes) {
            $totalAmountQuery->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $totalAmountQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $totalAmountQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }

            $pushQuery->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $pushQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $pushQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }

            $depotVenteQuery->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $depotVenteQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $depotVenteQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }

            $depotVentePushQuery->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $depotVentePushQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $depotVentePushQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }

            $regularPushFarmersQuery->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $regularPushFarmersQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $regularPushFarmersQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }

            $depotVentePushFarmersQuery->join('users', 'purchases.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $depotVentePushFarmersQuery->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $depotVentePushFarmersQuery->whereIn('agribusinesses.reference', $cooperativeCodes);
            }
        }

        /**
         * ====================================================================
         *  LE MONTANT **ET** LE POIDS, EN UN SEUL PASSAGE
         * ====================================================================
         *
         * 🐞 LA CARTE « CACAO TRACE » N'A JAMAIS LU DE POIDS. Elle affichait des
         * tonnes obtenues en divisant ce montant par 2 800 FCFA/kg, un prix écrit
         * EN DUR dans le JavaScript de la vue. Vérifiable sur les captures de
         * production : 32 001 360 376 ÷ 2 800 ÷ 1 000 = 11 429,06 — exactement le
         * nombre affiché.
         *
         * Cette carte devenait donc fausse dès que le prix campagne s'écartait de
         * 2 800, et elle était structurellement fausse pour le café. Le poids est
         * pourtant là, dans la colonne d'à côté de la table déjà jointe.
         *
         * ⚠️ UNE SEULE REQUÊTE POUR LES DEUX. Sommer le poids dans un second
         * appel doublerait un balayage qui porte, sur la campagne entière, sur
         * des millions de lignes — pour une valeur que la première requête a déjà
         * sous la main.
         *
         * `?: 0` reproduit le retour de Builder::sum() quand aucune ligne ne
         * répond : sans lui, une période vide rendrait null au lieu de zéro.
         */
        $totaux = $totalAmountQuery->toBase()
            ->selectRaw('SUM(purchase_items.amount) as total_amount')
            ->selectRaw('SUM(purchase_items.weight) as total_weight')
            ->first();

        $totalAmount = $totaux->total_amount ?: 0;
        $totalWeightKg = $totaux->total_weight ?: 0;

        // Push et espèces portent sur les mêmes achats : une seule requête.
        // `?: 0` reproduit le retour de Builder::sum() quand il n'y a aucune ligne.
        $pushCash = $pushQuery->toBase()
            ->selectRaw('SUM(amount_push) as push_amount')
            ->selectRaw('SUM(cash_amount) as cash_amount')
            ->first();
        $pushAmount = $pushCash->push_amount ?: 0;
        $cashAmount = $pushCash->cash_amount ?: 0;

        $depotVenteAmount = $depotVenteQuery->sum('purchase_items.amount');
        $depotVentePushAmount = $depotVentePushQuery->sum('purchases.amount_push');

        // Unique farmers across regular push purchases and depot vente push.
        // Le UNION dédoublonne côté base, comme merge()->unique() le faisait en
        // PHP après avoir rapatrié tous les identifiants (un NULL compte une fois
        // dans les deux cas).
        $pushFarmersUnion = $regularPushFarmersQuery->toBase()->select('purchases.farmer_id')
            ->union($depotVentePushFarmersQuery->toBase()->select('purchases.farmer_id'));
        $uniquePushFarmers = DB::query()->fromSub($pushFarmersUnion, 'push_farmers')->count();

        // Get delegations distribution for push farmers
        // SQL Server-safe: Use JOIN with original queries instead of whereIn to avoid 2100 parameter limit
        $pushFarmersDelegations = [];
        if ($uniquePushFarmers > 0) {
            // Build query that recreates the farmer ID selection without using whereIn
            $pushFarmersQuery = DB::table('farmers')
                ->whereExists(function($query) use ($startDate, $endDate, $delegationId, $cooperativeCodes) {
                    $query->select(DB::raw('1'))
                        ->from('purchases')
                        ->whereColumn('purchases.farmer_id', 'farmers.id')
                        ->whereBetween('purchases.created_at', [$startDate, $endDate])
                        ->where(function($q) {
                            $q->where('purchases.amount_push', '>', 0)
                              ->orWhereExists(function($subq) {
                                  $subq->select(DB::raw('1'))
                                      ->from('depotventes')
                                      ->whereColumn('depotventes.purchase_id', 'purchases.id')
                                      ->where('depotventes.status', '1');
                              });
                        });

                    if ($delegationId || $cooperativeCodes) {
                        $query->join('users', 'purchases.user_id', '=', 'users.id')
                              ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

                        if ($delegationId) {
                            $query->where('agribusinesses.delegation_id', $delegationId);
                        }

                        if ($cooperativeCodes && is_array($cooperativeCodes)) {
                            $query->whereIn('agribusinesses.reference', $cooperativeCodes);
                        }
                    }
                })
                ->whereNotNull('farmers.delegation')
                ->select('farmers.delegation', DB::raw('COUNT(DISTINCT farmers.id) as count'))
                ->groupBy('farmers.delegation')
                ->orderBy('count', 'desc')
                ->get();

            $pushFarmersDelegations = $pushFarmersQuery->map(function($item) {
                return [
                    'delegation' => $item->delegation,
                    'count' => $item->count
                ];
            })->toArray();
        }

        return [
            'total_amount' => $totalAmount,
            // ⚠️ DES KILOS, PAS DES TONNES. La conversion est faite à l'affichage,
            // comme pour tous les autres poids de cette API : renvoyer des tonnes
            // ici obligerait chaque consommateur à deviner laquelle des deux
            // unités il reçoit.
            'total_weight_kg' => $totalWeightKg,
            'push_amount' => $pushAmount,
            'cash_amount' => $cashAmount,
            'depot_vente_amount' => $depotVenteAmount,
            'depot_vente_push_amount' => $depotVentePushAmount,
            'unique_push_farmers' => $uniquePushFarmers,
            'push_farmers_delegations' => $pushFarmersDelegations
        ];
    }

    private function getRechargementStats($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = Rechargement::whereBetween('rechargements.created_at', [$startDate, $endDate]);

        if ($delegationId || $cooperativeCodes) {
            $query->join('users', 'rechargements.user_id', '=', 'users.id')
                ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id');

            if ($delegationId) {
                $query->where('agribusinesses.delegation_id', $delegationId);
            }

            if ($cooperativeCodes && is_array($cooperativeCodes)) {
                $query->whereIn('agribusinesses.reference', $cooperativeCodes);
            }
        }

        // Total, banque et POS en un seul passage. Un type NULL reste exclu de
        // la banque comme du POS, exactement comme avec les anciens `!=` / `=`.
        $sums = $query->toBase()
            ->selectRaw('SUM(rechargements.amount) as total_amount')
            ->selectRaw("SUM(CASE WHEN rechargements.type <> 'POS' THEN rechargements.amount END) as bank_amount")
            ->selectRaw("SUM(CASE WHEN rechargements.type = 'POS' THEN rechargements.amount END) as pos_amount")
            ->first();

        $totalRechargement = $sums->total_amount ?: 0;
        $bankRechargement = $sums->bank_amount ?: 0;
        $posRechargement = $sums->pos_amount ?: 0;

        return [
            'total_amount' => $totalRechargement,
            'bank_amount' => $bankRechargement,
            'pos_amount' => $posRechargement
        ];
    }

    private function getTopCooperatives($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = DB::table('agribusinesses')
            ->join('users', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->join('purchases', 'users.id', '=', 'purchases.user_id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->whereBetween('purchases.created_at', [$startDate, $endDate]);

        // Même alignement sur la campagne que les agrégats du haut de page : sans
        // lui, le classement des coopératives ne porterait pas sur la même
        // population que les totaux qu'il est censé détailler.
        $this->alignerSurLaCampagne($query);

        if ($delegationId) {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }

        if ($cooperativeCodes && is_array($cooperativeCodes)) {
            $query->whereIn('agribusinesses.reference', $cooperativeCodes);
        }

        $topCooperatives = $query->select(
                'agribusinesses.id',
                'agribusinesses.name',
                'delegations.delegation_name',
                DB::raw('SUM(purchase_items.amount) as total_amount'),
                DB::raw('COUNT(DISTINCT purchases.farmer_id) as unique_farmers_count')
            )
            ->groupBy('agribusinesses.id', 'agribusinesses.name', 'delegations.delegation_name')
            ->orderBy('total_amount', 'desc')
            ->limit(25)
            ->get();

        // Producteurs et montant push des 25 coopératives en deux requêtes
        // groupées, au lieu de deux requêtes par coopérative (50 balayages de
        // la période). Mêmes filtres qu'avant : coopérative + période seulement.
        $topCooperativeIds = $topCooperatives->pluck('id')->all();

        $farmersByCooperative = collect();
        $pushAmountByCooperative = collect();

        if ($topCooperativeIds) {
            $farmersByCooperative = DB::table('farmers')
                ->join('purchases', 'farmers.id', '=', 'purchases.farmer_id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->whereIn('users.agribusiness_id', $topCooperativeIds)
                ->whereBetween('purchases.created_at', [$startDate, $endDate])
                ->when($this->campagneAlignee, fn ($q) => $q->where('purchases.year_id', '=', $this->campagneAlignee))
                ->select('users.agribusiness_id', 'farmers.firstname', 'farmers.lastname', 'farmers.identifier')
                ->distinct()
                ->get()
                // Clés en minuscules : users.agribusiness_id et agribusinesses.id
                // peuvent revenir du pilote dans une casse différente.
                ->groupBy(function ($row) {
                    return strtolower($row->agribusiness_id);
                });

            $pushAmountByCooperative = DB::table('purchases')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->whereIn('users.agribusiness_id', $topCooperativeIds)
                ->whereBetween('purchases.created_at', [$startDate, $endDate])
                ->when($this->campagneAlignee, fn ($q) => $q->where('purchases.year_id', '=', $this->campagneAlignee))
                ->groupBy('users.agribusiness_id')
                ->select('users.agribusiness_id', DB::raw('SUM(purchases.amount_push) as push_amount'))
                ->get()
                ->mapWithKeys(function ($row) {
                    return [strtolower($row->agribusiness_id) => $row->push_amount];
                });
        }

        $result = [];
        foreach ($topCooperatives as $cooperative) {
            $farmers = $farmersByCooperative->get(strtolower($cooperative->id), collect());

            // `?: 0` : même retour que l'ancien Builder::sum() par coopérative.
            $pushAmount = $pushAmountByCooperative->get(strtolower($cooperative->id)) ?: 0;

            $result[] = [
                'cooperative_id' => $cooperative->id,
                'cooperative_name' => $cooperative->name,
                'delegation_regional' => $cooperative->delegation_name,
                'total_amount' => $cooperative->total_amount,
                'push_amount' => $pushAmount ?? 0,
                'unique_farmers_count' => $cooperative->unique_farmers_count,
                'farmers' => $farmers->map(function ($farmer) {
                    return [
                        'name' => $farmer->firstname . ' ' . $farmer->lastname,
                        'identifier' => $farmer->identifier
                    ];
                })->toArray()
            ];
        }

        return $result;
    }

    private function getTopPosDelegations($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = DB::table('rechargements')
            ->join('users', 'rechargements.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->whereBetween('rechargements.created_at', [$startDate, $endDate])
            ->where('rechargements.type', '=', 'POS');

        if ($delegationId) {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }

        if ($cooperativeCodes && is_array($cooperativeCodes)) {
            $query->whereIn('agribusinesses.reference', $cooperativeCodes);
        }

        $topDelegations = $query->select(
                'delegations.id',
                'delegations.delegation_name',
                DB::raw('SUM(rechargements.amount) as total_amount'),
                DB::raw('COUNT(rechargements.id) as rechargement_count'),
                DB::raw('COUNT(DISTINCT agribusinesses.id) as cooperative_count')
            )
            ->groupBy('delegations.id', 'delegations.delegation_name')
            ->orderBy('total_amount', 'desc')
            ->limit(5)
            ->get();

        return $topDelegations->map(function ($delegation) {
            return [
                'delegation_name' => $delegation->delegation_name,
                'total_amount' => $delegation->total_amount,
                'rechargement_count' => $delegation->rechargement_count,
                'cooperative_count' => $delegation->cooperative_count
            ];
        })->toArray();
    }

    private function getTopBankDelegations($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = DB::table('rechargements')
            ->join('users', 'rechargements.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->whereBetween('rechargements.created_at', [$startDate, $endDate])
            ->where('rechargements.type', '!=', 'POS');

        if ($delegationId) {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }

        if ($cooperativeCodes && is_array($cooperativeCodes)) {
            $query->whereIn('agribusinesses.reference', $cooperativeCodes);
        }

        $topDelegations = $query->select(
                'delegations.id',
                'delegations.delegation_name',
                DB::raw('SUM(rechargements.amount) as total_amount')
            )
            ->groupBy('delegations.id', 'delegations.delegation_name')
            ->orderBy('total_amount', 'desc')
            ->limit(5)
            ->get();

        return $topDelegations->map(function ($delegation) {
            return [
                'delegation_name' => $delegation->delegation_name,
                'total_amount' => $delegation->total_amount
            ];
        })->toArray();
    }

    private function getTopTotalRechargementDelegations($startDate, $endDate, $delegationId = null, $cooperativeCodes = null)
    {
        $query = DB::table('rechargements')
            ->join('users', 'rechargements.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->whereBetween('rechargements.created_at', [$startDate, $endDate]);

        if ($delegationId) {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }

        if ($cooperativeCodes && is_array($cooperativeCodes)) {
            $query->whereIn('agribusinesses.reference', $cooperativeCodes);
        }

        $topDelegations = $query->select(
                'delegations.id',
                'delegations.delegation_name',
                DB::raw('SUM(rechargements.amount) as total_amount')
            )
            ->groupBy('delegations.id', 'delegations.delegation_name')
            ->orderBy('total_amount', 'desc')
            ->limit(5)
            ->get();

        return $topDelegations->map(function ($delegation) {
            return [
                'delegation_name' => $delegation->delegation_name,
                'total_amount' => $delegation->total_amount
            ];
        })->toArray();
    }

    private function getPreviousPeriodRange($startDate, $endDate)
    {
        $diffInDays = $startDate->diffInDays($endDate) + 1;

        $prevEndDate = $startDate->copy()->subDay()->endOfDay();
        $prevStartDate = $prevEndDate->copy()->subDays($diffInDays - 1)->startOfDay();

        return [$prevStartDate, $prevEndDate];
    }

    private function addComparison($current, $previous)
    {
        $result = $current;

        foreach ($current as $key => $value) {
            if (is_numeric($value) && isset($previous[$key])) {
                $prevValue = $previous[$key];

                if ($prevValue > 0) {
                    $percentChange = (($value - $prevValue) / $prevValue) * 100;
                } else {
                    $percentChange = $value > 0 ? 100 : 0;
                }

                $result[$key . '_comparison'] = [
                    'previous_value' => $prevValue,
                    'change_percent' => round($percentChange, 1),
                    'trend' => $percentChange > 0 ? 'up' : ($percentChange < 0 ? 'down' : 'stable')
                ];
            }
        }

        return $result;
    }

    public function cooperativeDetails(Request $request)
    {
        $cooperativeId = $request->get('cooperative_id');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        if (!$cooperativeId || !$startDate || !$endDate) {
            return response()->json([
                'status' => false,
                'message' => 'Missing required parameters'
            ], 400);
        }

        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        // Get cooperative info
        $cooperative = Agribusiness::find($cooperativeId);
        if (!$cooperative) {
            return response()->json([
                'status' => false,
                'message' => 'Cooperative not found'
            ], 404);
        }

        // Get purchases for this cooperative during the period
        $purchases = Purchase::join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->select('purchases.*')
            ->get();

        $totalPurchases = $purchases->count();

        // Count purchases paid 100% in cash (amount_push = 0)
        $cashOnlyPurchases = $purchases->where('amount_push', 0)->count();

        // Count purchases with push payment (amount_push > 0)
        $withPushPurchases = $purchases->where('amount_push', '>', 0)->count();

        // Get unique farmers
        $farmerIds = $purchases->pluck('farmer_id')->unique()->values();
        $uniqueFarmersCount = $farmerIds->count();

        // Get farmer details (KYC status)
        // SQL Server-safe: Use JOIN instead of whereIn to avoid 2100 parameter limit
        $preRegisteredCount = DB::table('farmers')
            ->join('purchases', 'farmers.id', '=', 'purchases.farmer_id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->where('farmers.kyc', '-2') // chaine, pas entier : voir getFarmerStats()
            ->distinct()
            ->count('farmers.id');

        $withCardCCCCount = DB::table('farmers')
            ->join('purchases', 'farmers.id', '=', 'purchases.farmer_id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->where(function($q) {
                $q->where('farmers.kyc', '<>', '-2')
                  ->orWhereNull('farmers.kyc');
            })
            ->distinct()
            ->count('farmers.id');

        // Calculate total weight and value
        // SQL Server-safe: Use JOIN instead of whereIn to avoid 2100 parameter limit
        $totalWeight = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->sum('purchase_items.weight');
        $totalWeightTonnes = $totalWeight / 1000;

        // Get total amount before division
        $totalAmount = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->sum('purchase_items.amount');
        $equivalentValue = $totalAmount; // Already in FCFA

        // Payment statistics
        $totalPushAmount = $purchases->sum('amount_push');
        $totalCashAmount = $purchases->sum('cash_amount');

        // Depot vente
        $totalDepotVenteAmount = PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('depotventes', 'purchases.id', '=', 'depotventes.purchase_id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->sum('purchase_items.amount');

        // Calculate push percentage
        $pushPercentage = $totalAmount > 0 ? ($totalPushAmount / $totalAmount) * 100 : 0;

        // Rechargement statistics
        $bankRechargement = Rechargement::join('users', 'rechargements.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('rechargements.created_at', [$start, $end])
            ->where('rechargements.type', '!=', 'POS')
            ->sum('rechargements.amount');

        $posRechargement = Rechargement::join('users', 'rechargements.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('rechargements.created_at', [$start, $end])
            ->where('rechargements.type', '=', 'POS')
            ->sum('rechargements.amount');

        // Get top 50 transactions with aggregated purchase items
        $topTransactions = Purchase::join('users', 'purchases.user_id', '=', 'users.id')
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->select(
                'purchases.id as purchase_id',
                'purchases.reference as purchase_reference',
                DB::raw("CONCAT(farmers.lastname, ' ', farmers.firstname) as farmer_name"),
                'farmers.identifier as farmer_identifier',
                DB::raw("CONCAT(users.lastname, ' ', users.firstname) as delegate_name"),
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.created_at as purchase_date'
            )
            ->orderBy('purchases.created_at', 'desc')
            ->limit(50)
            ->get();

        // Add weight to each transaction : une requête groupée pour les 50
        // achats au lieu d'une par achat.
        $weightsByPurchase = collect();
        if ($topTransactions->isNotEmpty()) {
            $weightsByPurchase = PurchaseItem::whereIn('purchase_id', $topTransactions->pluck('purchase_id')->all())
                ->groupBy('purchase_id')
                ->toBase()
                ->select('purchase_id', DB::raw('SUM(weight) as total_weight'))
                ->get()
                ->mapWithKeys(function ($row) {
                    return [strtolower($row->purchase_id) => $row->total_weight];
                });
        }

        $topTransactions = $topTransactions->map(function ($transaction) use ($weightsByPurchase) {
            // `?: 0` : même retour que l'ancien sum() par achat.
            $transaction->total_weight = $weightsByPurchase->get(strtolower($transaction->purchase_id)) ?: 0;
            return $transaction;
        });

        // Get top 10 farmers by total purchase amount
        // We need to use subqueries to avoid multiplying purchase-level amounts when joining with purchase_items
        $topFarmers = DB::table('farmers')
            ->select(
                'farmers.id as farmer_id',
                DB::raw("CONCAT(farmers.firstname, ' ', farmers.lastname) as farmer_name"),
                'farmers.identifier',
                DB::raw('(SELECT COUNT(DISTINCT p.id)
                         FROM purchases p
                         INNER JOIN users u ON p.user_id = u.id
                         WHERE p.farmer_id = farmers.id
                         AND u.agribusiness_id = ?
                         AND p.created_at BETWEEN ? AND ?) as purchase_count'),
                DB::raw('(SELECT COALESCE(SUM(pi.amount), 0)
                         FROM purchase_items pi
                         INNER JOIN purchases p ON pi.purchase_id = p.id
                         INNER JOIN users u ON p.user_id = u.id
                         WHERE p.farmer_id = farmers.id
                         AND u.agribusiness_id = ?
                         AND p.created_at BETWEEN ? AND ?) as total_amount'),
                DB::raw('(SELECT COALESCE(SUM(p.amount_push), 0)
                         FROM purchases p
                         INNER JOIN users u ON p.user_id = u.id
                         WHERE p.farmer_id = farmers.id
                         AND u.agribusiness_id = ?
                         AND p.created_at BETWEEN ? AND ?) as total_push'),
                DB::raw('(SELECT COALESCE(SUM(p.cash_amount), 0)
                         FROM purchases p
                         INNER JOIN users u ON p.user_id = u.id
                         WHERE p.farmer_id = farmers.id
                         AND u.agribusiness_id = ?
                         AND p.created_at BETWEEN ? AND ?) as total_cash'),
                DB::raw('(SELECT COALESCE(SUM(pi2.amount), 0)
                         FROM purchase_items pi2
                         INNER JOIN purchases p2 ON pi2.purchase_id = p2.id
                         INNER JOIN depotventes dv ON p2.id = dv.purchase_id
                         INNER JOIN users u ON p2.user_id = u.id
                         WHERE p2.farmer_id = farmers.id
                         AND u.agribusiness_id = ?
                         AND p2.created_at BETWEEN ? AND ?) as total_depot_vente')
            )
            ->whereExists(function($query) use ($cooperativeId, $start, $end) {
                $query->select(DB::raw(1))
                      ->from('purchases')
                      ->join('users', 'purchases.user_id', '=', 'users.id')
                      ->whereColumn('purchases.farmer_id', 'farmers.id')
                      ->where('users.agribusiness_id', $cooperativeId)
                      ->whereBetween('purchases.created_at', [$start, $end]);
            })
            ->setBindings([
                $cooperativeId, $start, $end,  // purchase_count
                $cooperativeId, $start, $end,  // total_amount
                $cooperativeId, $start, $end,  // total_push
                $cooperativeId, $start, $end,  // total_cash
                $cooperativeId, $start, $end   // total_depot_vente
            ], 'select')
            ->orderByRaw('(SELECT COALESCE(SUM(pi.amount), 0)
                          FROM purchase_items pi
                          INNER JOIN purchases p ON pi.purchase_id = p.id
                          INNER JOIN users u ON p.user_id = u.id
                          WHERE p.farmer_id = farmers.id
                          AND u.agribusiness_id = ?
                          AND p.created_at BETWEEN ? AND ?) DESC', [$cooperativeId, $start, $end])
            ->limit(10)
            ->get();

        // Get daily purchase counts for the chart
        $dailyPurchases = DB::table('purchases')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $cooperativeId)
            ->whereBetween('purchases.created_at', [$start, $end])
            ->select(
                DB::raw('CAST(purchases.created_at AS DATE) as date'),
                DB::raw('COUNT(*) as count')
            )
            ->groupBy(DB::raw('CAST(purchases.created_at AS DATE)'))
            ->orderBy('date', 'asc')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'cooperative' => [
                    'id' => $cooperative->id,
                    'name' => $cooperative->name,
                    'reference' => $cooperative->reference
                ],
                'period' => [
                    'start' => $start->format('Y-m-d'),
                    'end' => $end->format('Y-m-d')
                ],
                'purchases' => [
                    'total' => $totalPurchases,
                    'cash_only' => $cashOnlyPurchases,
                    'with_push' => $withPushPurchases
                ],
                'farmers' => [
                    'unique_count' => $uniqueFarmersCount,
                    'pre_registered' => $preRegisteredCount,
                    'with_card_ccc' => $withCardCCCCount
                ],
                'weight_and_value' => [
                    'total_weight_tonnes' => round($totalWeightTonnes, 2),
                    'equivalent_value' => $equivalentValue
                ],
                'payments' => [
                    'total_amount' => $totalAmount,
                    'push_amount' => $totalPushAmount,
                    'cash_amount' => $totalCashAmount,
                    'depot_vente_amount' => $totalDepotVenteAmount,
                    'push_percentage' => round($pushPercentage, 2)
                ],
                'rechargements' => [
                    'bank_amount' => $bankRechargement,
                    'pos_amount' => $posRechargement,
                    'total_amount' => $bankRechargement + $posRechargement
                ],
                'top_farmers' => $topFarmers,
                'top_transactions' => $topTransactions,
                'daily_purchases' => $dailyPurchases
            ]
        ]);
    }

    public function cooperativeBalances($cooperativeId)
    {
        // Restrict access to developers only
        if (!auth()->check() || !auth()->user()->isDeveloper()) {
            return response()->json([
                'status' => false,
                'message' => 'Accès non autorisé'
            ], 403);
        }

        try {
            $agribusiness = Agribusiness::findOrFail($cooperativeId);

            // Get the first user of this agribusiness to access getSolde()
            $user = $agribusiness->users()->first();

            if (!$user) {
                return response()->json([
                    'status' => false,
                    'message' => 'Aucun utilisateur trouvé pour cette coopérative'
                ]);
            }

            $objectSolde = $user->getSolde();

            if (!$objectSolde) {
                return response()->json([
                    'status' => true,
                    'data' => [
                        'cooperative_balance' => 'Solde Indisponible',
                        'delegates_balance' => 0
                    ]
                ]);
            }

            $cooperativeBalance = 'Solde Indisponible';
            $delegatesBalance = 0;

            if (is_array($objectSolde->object)) {
                foreach ($objectSolde->object as $data) {
                    if ($data->isManager) {
                        $cooperativeBalance = format_amount($data->balance) . ' FCFA';
                    } else {
                        $delegatesBalance += $data->balance;
                    }
                }
            }

            return response()->json([
                'status' => true,
                'data' => [
                    'cooperative_balance' => $cooperativeBalance,
                    'delegates_balance' => $delegatesBalance
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Erreur lors de la récupération des soldes: ' . $e->getMessage()
            ]);
        }
    }
}