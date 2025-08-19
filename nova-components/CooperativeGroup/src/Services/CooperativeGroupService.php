<?php

namespace Setbc\CooperativeGroup\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use App\Models\Agribusiness;
use App\Models\Purchase;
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
        $group = $this->getGroup($groupId);
        if (!$group || empty($group['cooperatives'])) {
            return [
                'total_purchases_cash' => 0,
                'total_purchases_count' => 0,
                'total_cooperatives' => 0,
                'date_range' => null,
            ];
        }

        $cooperativeIds = $group['cooperatives'];
        
        // Get purchases for all cooperatives in the group
        $query = Purchase::whereIn('agribusiness_id', $cooperativeIds)
            ->where('type_purchase', 'cash'); // Assuming 'cash' is the cash type
        
        // Apply date filters if provided
        if ($fromDate) {
            $query->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate('created_at', '<=', $toDate);
        }
        
        $purchases = $query->get();

        $analytics = [
            'total_purchases_cash' => $purchases->sum('total_amount'),
            'total_purchases_count' => $purchases->count(),
            'total_cooperatives' => count($cooperativeIds),
            'cooperatives' => $this->getCooperativeDetails($cooperativeIds),
            'date_range' => [
                'from' => $purchases->min('created_at'),
                'to' => $purchases->max('created_at'),
            ],
            'monthly_breakdown' => $this->getMonthlyBreakdown($purchases),
            'cooperative_breakdown' => $this->getCooperativeBreakdown($purchases),
        ];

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
     * Get monthly breakdown of purchases
     */
    private function getMonthlyBreakdown($purchases): array
    {
        return $purchases->groupBy(function ($purchase) {
            return Carbon::parse($purchase->created_at)->format('Y-m');
        })->map(function ($monthPurchases) {
            return [
                'count' => $monthPurchases->count(),
                'total_amount' => $monthPurchases->sum('total_amount'),
            ];
        })->toArray();
    }

    /**
     * Get cooperative-wise breakdown
     */
    private function getCooperativeBreakdown($purchases): array
    {
        return $purchases->groupBy('agribusiness_id')->map(function ($cooperativePurchases) {
            $agribusiness = $cooperativePurchases->first()->agribusiness;
            return [
                'cooperative_id' => $agribusiness->id,
                'cooperative_name' => $agribusiness->name,
                'count' => $cooperativePurchases->count(),
                'total_amount' => $cooperativePurchases->sum('total_amount'),
            ];
        })->values()->toArray();
    }

    /**
     * Calculate total cash payments for a group
     */
    public function calculateCashPayments(string $groupId, ?string $fromDate = null, ?string $toDate = null): float
    {
        $group = $this->getGroup($groupId);
        if (!$group || empty($group['cooperatives'])) {
            return 0;
        }

        $cooperativeIds = $group['cooperatives'];
        
        // Build query for purchases paid in cash
        $query = Purchase::whereIn('agribusiness_id', $cooperativeIds)
            ->where('type_purchase', 'cash');
        
        // Apply date filters if provided
        if ($fromDate) {
            $query->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate('created_at', '<=', $toDate);
        }
        
        // Sum the total amount
        return $query->sum('total_amount') ?: 0;
    }
}