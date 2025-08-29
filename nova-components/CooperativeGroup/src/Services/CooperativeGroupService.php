<?php

namespace Setbc\CooperativeGroup\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PaiementFailed;
use App\Models\Depotvente;
use App\Models\Farmer;
use Carbon\Carbon;

class CooperativeGroupService
{
    private const REDIS_PREFIX = 'cooperative_group:';
    private const GROUP_LIST_KEY = 'cooperative_groups:list';

    /**
     * Create a new cooperative group
     */
    public function createGroup(string $name, string $description = '', array $metadata = []): string
    {
        $groupId = Str::uuid()->toString();
        $groupData = [
            'id' => $groupId,
            'name' => $name,
            'description' => $description,
            'metadata' => $metadata,
            'cooperatives' => [],
            'created_at' => Carbon::now()->toISOString(),
            'updated_at' => Carbon::now()->toISOString(),
        ];

        // Store group data
        Redis::setex(
            self::REDIS_PREFIX . $groupId,
            86400 * 30, // 30 days TTL
            json_encode($groupData)
        );

        // Add to groups list
        Redis::sadd(self::GROUP_LIST_KEY, $groupId);

        return $groupId;
    }

    /**
     * Get all cooperative groups
     */
    public function getAllGroups(): array
    {
        $groupIds = Redis::smembers(self::GROUP_LIST_KEY);
        $groups = [];

        foreach ($groupIds as $groupId) {
            $groupData = $this->getGroup($groupId);
            if ($groupData) {
                $groups[] = $groupData;
            }
        }

        return $groups;
    }

    /**
     * Get a specific group
     */
    public function getGroup(string $groupId): ?array
    {
        $data = Redis::get(self::REDIS_PREFIX . $groupId);
        return $data ? json_decode($data, true) : null;
    }

    /**
     * Add cooperatives to a group
     */
    public function addCooperativesToGroup(string $groupId, array $cooperativeIds): bool
    {
        $group = $this->getGroup($groupId);
        if (!$group) {
            return false;
        }

        // Validate cooperatives exist
        $validCooperatives = Agribusiness::whereIn('id', $cooperativeIds)->pluck('id')->toArray();
        
        // Merge with existing cooperatives (avoid duplicates)
        $existingCooperatives = $group['cooperatives'] ?? [];
        $group['cooperatives'] = array_unique(array_merge($existingCooperatives, $validCooperatives));
        $group['updated_at'] = Carbon::now()->toISOString();

        // Store updated group
        Redis::setex(
            self::REDIS_PREFIX . $groupId,
            86400 * 30,
            json_encode($group)
        );

        return true;
    }

    /**
     * Remove cooperatives from a group
     */
    public function removeCooperativesFromGroup(string $groupId, array $cooperativeIds): bool
    {
        $group = $this->getGroup($groupId);
        if (!$group) {
            return false;
        }

        $group['cooperatives'] = array_diff($group['cooperatives'] ?? [], $cooperativeIds);
        $group['updated_at'] = Carbon::now()->toISOString();

        Redis::setex(
            self::REDIS_PREFIX . $groupId,
            86400 * 30,
            json_encode($group)
        );

        return true;
    }

    /**
     * Delete a group
     */
    public function deleteGroup(string $groupId): bool
    {
        Redis::del(self::REDIS_PREFIX . $groupId);
        Redis::srem(self::GROUP_LIST_KEY, $groupId);
        return true;
    }

    /**
     * Get analytics for a group
     */
    public function getGroupAnalytics(string $groupId, ?string $fromDate = null, ?string $toDate = null): array
    {
        Log::info('CooperativeGroup Analytics Request', [
            'group_id' => $groupId,
            'from_date' => $fromDate,
            'to_date' => $toDate
        ]);

        $group = $this->getGroup($groupId);
        if (!$group || empty($group['cooperatives'])) {
            Log::warning('CooperativeGroup Analytics - No group or cooperatives found', [
                'group_id' => $groupId,
                'group' => $group
            ]);
            return [
                'total_purchases_cash' => 0,
                'total_purchases_count' => 0,
                'total_cooperatives' => 0,
                'date_range' => null,
            ];
        }

        $cooperativeIds = $group['cooperatives'];
        Log::info('CooperativeGroup Analytics - Cooperative IDs', [
            'cooperative_ids' => $cooperativeIds,
            'count' => count($cooperativeIds)
        ]);
        
        // Get purchases for all cooperatives in the group by joining with users table
        $query = Purchase::join('users', 'purchases.user_id', '=', 'users.id')
            ->whereIn('users.agribusiness_id', $cooperativeIds)
            ->where('purchases.cash_amount', '>', 0)
            ->select('purchases.*', 'users.agribusiness_id');
        
        // Apply date filters if provided
        if ($fromDate) {
            Log::info('Applying from_date filter', ['from_date' => $fromDate]);
            $query->whereDate('purchases.created_at', '>=', $fromDate);
        }
        if ($toDate) {
            Log::info('Applying to_date filter', ['to_date' => $toDate]);
            $query->whereDate('purchases.created_at', '<=', $toDate);
        }
        
        // Log the SQL query
        Log::info('CooperativeGroup Analytics SQL Query', [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings()
        ]);
        
        $purchases = $query->get();
        Log::info('CooperativeGroup Analytics - Purchases found', [
            'count' => $purchases->count(),
            'first_purchase' => $purchases->first()
        ]);

        // Get unique agribusiness IDs from the purchases (cooperatives that actually have purchases)
        $cooperativesWithPurchases = $purchases->pluck('agribusiness_id')->unique()->values()->toArray();
        
        Log::info('CooperativeGroup Analytics - Cooperatives with purchases', [
            'cooperatives_with_purchases' => $cooperativesWithPurchases,
            'count' => count($cooperativesWithPurchases)
        ]);
        
        // Calculate additional metrics
        $additionalMetrics = $this->calculateAdditionalMetrics($cooperativeIds, $fromDate, $toDate);
        
        $analytics = [
            'total_purchases_cash' => $purchases->sum('cash_amount'),
            'total_purchases_count' => $purchases->count(),
            'total_cooperatives' => count($cooperativesWithPurchases),
            'cooperatives' => $this->getCooperativeDetails($cooperativesWithPurchases),
            'date_range' => [
                'from' => $purchases->min('created_at'),
                'to' => $purchases->max('created_at'),
            ],
            // New metrics
            'impacted_farmers' => $additionalMetrics['impacted_farmers'],
            'sum_payment_on_push' => $additionalMetrics['sum_payment_on_push'],
            'sum_failed_payments' => $additionalMetrics['sum_failed_payments'],
            'sum_depot_vente_payment' => $additionalMetrics['sum_depot_vente_payment'],
        ];

        Log::info('CooperativeGroup Analytics Result', [
            'total_cash' => $analytics['total_purchases_cash'],
            'total_count' => $analytics['total_purchases_count'],
            'date_range' => $analytics['date_range']
        ]);

        return $analytics;
    }

    /**
     * Get cooperative details
     */
    private function getCooperativeDetails(array $cooperativeIds): array
    {
        return Agribusiness::whereIn('id', $cooperativeIds)
            ->select('id', 'name', 'reference', 'delegation_id')
            ->with('delegation:id,delegation_name')
            ->get()
            ->toArray();
    }


    /**
     * Calculate total cash payments for a group
     */
    public function calculateCashPayments(string $groupId, ?string $fromDate = null, ?string $toDate = null): float
    {
        Log::info('CooperativeGroup Cash Payments Request', [
            'group_id' => $groupId,
            'from_date' => $fromDate,
            'to_date' => $toDate
        ]);

        $group = $this->getGroup($groupId);
        if (!$group || empty($group['cooperatives'])) {
            Log::warning('CooperativeGroup Cash Payments - No group or cooperatives found', [
                'group_id' => $groupId,
                'group' => $group
            ]);
            return 0;
        }

        $cooperativeIds = $group['cooperatives'];
        Log::info('CooperativeGroup Cash Payments - Cooperative IDs', [
            'cooperative_ids' => $cooperativeIds,
            'count' => count($cooperativeIds)
        ]);
        
        // Build query for purchases paid in cash by joining with users table
        $query = Purchase::join('users', 'purchases.user_id', '=', 'users.id')
            ->whereIn('users.agribusiness_id', $cooperativeIds)
            ->where('purchases.type_purchase', 'cash');
        
        // Apply date filters if provided
        if ($fromDate) {
            Log::info('Cash Payments - Applying from_date filter', ['from_date' => $fromDate]);
            $query->whereDate('purchases.created_at', '>=', $fromDate);
        }
        if ($toDate) {
            Log::info('Cash Payments - Applying to_date filter', ['to_date' => $toDate]);
            $query->whereDate('purchases.created_at', '<=', $toDate);
        }
        
        // Log the SQL query
        Log::info('CooperativeGroup Cash Payments SQL Query', [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings()
        ]);
        
        // Sum the total amount
        $total = $query->sum('purchases.total_amount') ?: 0;
        
        Log::info('CooperativeGroup Cash Payments Result', [
            'total_amount' => $total
        ]);
        
        return $total;
    }

    /**
     * Calculate additional metrics for cooperative group analytics
     */
    private function calculateAdditionalMetrics(array $cooperativeIds, ?string $fromDate = null, ?string $toDate = null): array
    {
        $dateQuery = function ($query) use ($fromDate, $toDate) {
            if ($fromDate) {
                $query->whereDate('purchases.created_at', '>=', $fromDate);
            }
            if ($toDate) {
                $query->whereDate('purchases.created_at', '<=', $toDate);
            }
        };

        // 1. Impacted Farmers - Get unique farmers from purchases
        $impactedFarmersQuery = Purchase::join('users', 'purchases.user_id', '=', 'users.id')
            ->whereIn('users.agribusiness_id', $cooperativeIds)
            ->where(function ($query) use ($dateQuery) {
                $dateQuery($query);
            });
        
        $impactedFarmers = $impactedFarmersQuery->distinct('purchases.farmer_id')->count('purchases.farmer_id');

        // 2. Sum Payment on Push - Total amount_push from purchases
        $sumPaymentOnPushQuery = Purchase::join('users', 'purchases.user_id', '=', 'users.id')
            ->whereIn('users.agribusiness_id', $cooperativeIds)
            ->where(function ($query) use ($dateQuery) {
                $dateQuery($query);
            });
        
        $sumPaymentOnPush = $sumPaymentOnPushQuery->sum('purchases.amount_push') ?: 0;

        // 3. Sum of Failed Payments - Total amount from paiement_failed table
        $sumFailedPaymentsQuery = PaiementFailed::join('users', 'paiement_failed.user_id', '=', 'users.id')
            ->whereIn('users.agribusiness_id', $cooperativeIds)
            ->where('paiement_failed.status', 'IMPAYE');
        
        if ($fromDate) {
            $sumFailedPaymentsQuery->whereDate('paiement_failed.created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $sumFailedPaymentsQuery->whereDate('paiement_failed.created_at', '<=', $toDate);
        }
        
        $sumFailedPayments = $sumFailedPaymentsQuery->sum('paiement_failed.amount') ?: 0;

        // 4. Sum of depot vente payment - Total purchase amounts from depot vente
        $sumDepotVentePaymentQuery = Depotvente::join('purchases', 'depotventes.purchase_id', '=', 'purchases.id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereIn('depotventes.agribusiness_id', $cooperativeIds);
        
        if ($fromDate) {
            $sumDepotVentePaymentQuery->whereDate('depotventes.created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $sumDepotVentePaymentQuery->whereDate('depotventes.created_at', '<=', $toDate);
        }
        
        $sumDepotVentePayment = $sumDepotVentePaymentQuery->sum('purchase_items.amount') ?: 0;

        Log::info('CooperativeGroup Additional Metrics', [
            'impacted_farmers' => $impactedFarmers,
            'sum_payment_on_push' => $sumPaymentOnPush,
            'sum_failed_payments' => $sumFailedPayments,
            'sum_depot_vente_payment' => $sumDepotVentePayment,
        ]);

        return [
            'impacted_farmers' => $impactedFarmers,
            'sum_payment_on_push' => $sumPaymentOnPush,
            'sum_failed_payments' => $sumFailedPayments,
            'sum_depot_vente_payment' => $sumDepotVentePayment,
        ];
    }
}