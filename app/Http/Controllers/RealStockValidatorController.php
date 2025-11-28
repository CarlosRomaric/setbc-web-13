<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Farmer;
use App\Models\User;
use App\Models\Sealed;
use App\Models\Year;
use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class RealStockValidatorController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.real-stock-validator');
    }

    public function validateStock(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'agribusiness_reference' => 'required|string'
        ]);

        $reference = $request->agribusiness_reference;

        // Find the agribusiness
        $agribusiness = Agribusiness::where('reference', $reference)->first();

        if (!$agribusiness) {
            return response()->json([
                'success' => false,
                'message' => 'Agribusiness not found with reference: ' . $reference
            ], 404);
        }

        try {
            // Get current campaign year
            $currentYear = (new GetSelectedYear())->run();

            // Load speculation relationship if year exists
            if ($currentYear) {
                $currentYear->load('speculation');
            }

            $campaignStartDate = null;
            $campaignInfo = null;

            if ($currentYear) {
                // Create campaign start date from year_start_at and month_start_at
                $campaignStartDate = Carbon::create(
                    $currentYear->year_start_at,
                    $currentYear->month_start_at,
                    1,
                    0,
                    0,
                    0
                );

                $campaignInfo = [
                    'name' => $currentYear->name,
                    'year' => $currentYear->year,
                    'start_date' => $campaignStartDate->format('Y-m-d'),
                    'speculation' => $currentYear->speculation ? $currentYear->speculation->speculation_name : 'N/A',
                ];
            }

            // Get total purchase items weight
            $totalPurchaseWeight = $this->getTotalPurchaseWeight($agribusiness->id);

            // Get total charged items weight
            $totalChargedWeight = $this->getTotalChargedWeight($agribusiness->id);

            // Get total counts
            $totalPurchaseItemsCount = $this->getTotalPurchaseItemsCount($agribusiness->id);
            $totalChargementItemsCount = $this->getTotalChargementItemsCount($agribusiness->id);

            // Calculate real stock (already in kg)
            $calculatedRealStock = $totalPurchaseWeight - $totalChargedWeight;

            // Get campaign breakdown if campaign start date is available
            $campaignBreakdown = null;
            if ($campaignStartDate) {
                $campaignBreakdown = [
                    'weight_before_campaign' => round($this->getPurchaseWeightBeforeCampaign($agribusiness->id, $campaignStartDate), 2),
                    'weight_after_campaign' => round($this->getPurchaseWeightAfterCampaign($agribusiness->id, $campaignStartDate), 2),
                    'count_before_campaign' => $this->getPurchaseItemsCountBeforeCampaign($agribusiness->id, $campaignStartDate),
                    'count_after_campaign' => $this->getPurchaseItemsCountAfterCampaign($agribusiness->id, $campaignStartDate),
                ];
            }

            // Detect duplicates (do this before breakdowns to reuse loaded data)
            $duplicatePurchasesData = $this->detectDuplicatePurchases($agribusiness->id);
            $duplicatePurchaseItemsData = $this->detectDuplicatePurchaseItems($agribusiness->id);

            // Get uncharged items and purchases
            $unchargedPurchaseItems = $this->getUnchargedPurchaseItems($agribusiness->id);
            $purchasesWithUnchargedItems = $this->getPurchasesWithUnchargedItems($agribusiness->id);

            // Get detailed breakdowns (no limit - show all)
            $purchaseBreakdown = $this->getPurchaseBreakdown($agribusiness->id);
            $chargementBreakdown = $this->getChargementBreakdown($agribusiness->id);

            return response()->json([
                'success' => true,
                'agribusiness' => [
                    'id' => $agribusiness->id,
                    'name' => $agribusiness->name,
                    'reference' => $agribusiness->reference,
                ],
                'campaign_info' => $campaignInfo,
                'campaign_breakdown' => $campaignBreakdown,
                'total_purchase_weight' => round($totalPurchaseWeight, 2),
                'total_charged_weight' => round($totalChargedWeight, 2),
                'total_purchase_items_count' => $totalPurchaseItemsCount,
                'total_chargement_items_count' => $totalChargementItemsCount,
                'calculated_real_stock' => round($calculatedRealStock, 2),
                'duplicate_purchases' => $duplicatePurchasesData,
                'duplicate_purchase_items' => $duplicatePurchaseItemsData,
                'uncharged_purchase_items' => $unchargedPurchaseItems,
                'purchases_with_uncharged_items' => $purchasesWithUnchargedItems,
                'purchase_breakdown' => $purchaseBreakdown,
                'chargement_breakdown' => $chargementBreakdown,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error validating stock: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Filter uncharged purchase items by date
     */
    public function filterUnchargedItems(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'agribusiness_id' => 'required|integer',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);

        try {
            $unchargedPurchaseItems = $this->getUnchargedPurchaseItems(
                $request->agribusiness_id,
                $request->start_date,
                $request->end_date
            );

            return response()->json([
                'success' => true,
                'data' => $unchargedPurchaseItems
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error filtering uncharged items: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Filter purchases with uncharged items by date
     */
    public function filterUnchargedPurchases(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'agribusiness_id' => 'required|integer',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);

        try {
            $purchasesWithUnchargedItems = $this->getPurchasesWithUnchargedItems(
                $request->agribusiness_id,
                $request->start_date,
                $request->end_date
            );

            return response()->json([
                'success' => true,
                'data' => $purchasesWithUnchargedItems
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error filtering uncharged purchases: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get total weight of all purchase items for an agribusiness
     */
    private function getTotalPurchaseWeight($agribusinessId)
    {
        return PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->sum('purchase_items.weight') ?? 0;
    }

    /**
     * Get total weight of purchase items created before current campaign start date
     */
    private function getPurchaseWeightBeforeCampaign($agribusinessId, $campaignStartDate)
    {
        return PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->where('purchase_items.created_at', '<', $campaignStartDate)
            ->sum('purchase_items.weight') ?? 0;
    }

    /**
     * Get total weight of purchase items created after current campaign start date
     */
    private function getPurchaseWeightAfterCampaign($agribusinessId, $campaignStartDate)
    {
        return PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->where('purchase_items.created_at', '>=', $campaignStartDate)
            ->sum('purchase_items.weight') ?? 0;
    }

    /**
     * Get count of purchase items created before current campaign start date
     */
    private function getPurchaseItemsCountBeforeCampaign($agribusinessId, $campaignStartDate)
    {
        return PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->where('purchase_items.created_at', '<', $campaignStartDate)
            ->count() ?? 0;
    }

    /**
     * Get count of purchase items created after current campaign start date
     */
    private function getPurchaseItemsCountAfterCampaign($agribusinessId, $campaignStartDate)
    {
        return PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->where('purchase_items.created_at', '>=', $campaignStartDate)
            ->count() ?? 0;
    }

    /**
     * Get total weight of all chargement items for an agribusiness
     */
    private function getTotalChargedWeight($agribusinessId)
    {
        // Use a single optimized query with joins
        return DB::table('chargement_items')
            ->join('sealeds', 'chargement_items.sealed_id', '=', 'sealeds.id')
            ->join('purchase_items', 'sealeds.code', '=', 'purchase_items.code')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->sum('chargement_items.weight') ?? 0;
    }

    /**
     * Get total count of all purchase items for an agribusiness
     */
    private function getTotalPurchaseItemsCount($agribusinessId)
    {
        return PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->count() ?? 0;
    }

    /**
     * Get total count of all chargement items for an agribusiness
     */
    private function getTotalChargementItemsCount($agribusinessId)
    {
        // Use a single optimized query with joins
        return DB::table('chargement_items')
            ->join('sealeds', 'chargement_items.sealed_id', '=', 'sealeds.id')
            ->join('purchase_items', 'sealeds.code', '=', 'purchase_items.code')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->count() ?? 0;
    }

    /**
     * Get detailed breakdown of purchases
     */
    private function getPurchaseBreakdown($agribusinessId, $limit = null, $startDate = null, $endDate = null)
    {
        // Use a single optimized query with joins and aggregation
        $query = DB::table('purchases')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->leftJoin('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('users.agribusiness_id', $agribusinessId);

        // Apply date filters
        if ($startDate) {
            $query->where('purchases.created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('purchases.created_at', '<=', $endDate . ' 23:59:59');
        }

        $query->select(
                'purchases.id',
                'purchases.reference',
                'purchases.created_at',
                DB::raw('COUNT(purchase_items.id) as items_count'),
                DB::raw('COALESCE(SUM(purchase_items.weight), 0) as total_weight')
            )
            ->groupBy('purchases.id', 'purchases.reference', 'purchases.created_at')
            ->orderBy('purchases.created_at', 'desc');

        if ($limit) {
            $query->limit($limit);
        }

        return collect($query->get())->map(function ($purchase) {
            return [
                'id' => $purchase->id,
                'reference' => $purchase->reference,
                'date' => Carbon::parse($purchase->created_at)->format('Y-m-d H:i'),
                'items_count' => (int) $purchase->items_count,
                'total_weight' => round((float) $purchase->total_weight, 2),
            ];
        })->filter(function ($purchase) {
            // Only include purchases with items
            return $purchase['items_count'] > 0;
        })->values();
    }

    /**
     * Get detailed breakdown of chargements
     */
    private function getChargementBreakdown($agribusinessId, $limit = null, $startDate = null, $endDate = null)
    {
        // Use a single optimized query with joins and aggregation
        $query = DB::table('chargements')
            ->join('chargement_items', 'chargements.id', '=', 'chargement_items.chargement_id')
            ->join('sealeds', 'chargement_items.sealed_id', '=', 'sealeds.id')
            ->join('purchase_items', 'sealeds.code', '=', 'purchase_items.code')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId);

        // Apply date filters
        if ($startDate) {
            $query->where('chargements.created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('chargements.created_at', '<=', $endDate . ' 23:59:59');
        }

        $query->select(
                'chargements.id',
                'chargements.reference',
                'chargements.created_at',
                DB::raw('COUNT(DISTINCT chargement_items.id) as items_count'),
                DB::raw('SUM(chargement_items.weight) as total_weight')
            )
            ->groupBy('chargements.id', 'chargements.reference', 'chargements.created_at')
            ->orderBy('chargements.created_at', 'desc');

        if ($limit) {
            $query->limit($limit);
        }

        return collect($query->get())->map(function ($chargement) {
            return [
                'id' => $chargement->id,
                'reference' => $chargement->reference,
                'date' => Carbon::parse($chargement->created_at)->format('Y-m-d H:i'),
                'items_count' => (int) $chargement->items_count,
                'total_weight' => round((float) $chargement->total_weight, 2),
            ];
        })->filter(function ($chargement) {
            // Only include chargements with items
            return $chargement['items_count'] > 0;
        })->values();
    }

    /**
     * Detect duplicate purchases for an agribusiness
     */
    private function detectDuplicatePurchases($agribusinessId)
    {
        // Get all purchases for this agribusiness
        $purchases = Purchase::query()
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->select('purchases.*')
            ->get();

        // Load purchase items in chunks
        $chunkSize = 2000;
        $purchaseIds = $purchases->pluck('id')->toArray();

        $purchaseItems = collect([]);
        foreach (array_chunk($purchaseIds, $chunkSize) as $purchaseChunk) {
            $purchaseItems = $purchaseItems->merge(
                PurchaseItem::whereIn('purchase_id', $purchaseChunk)->get()
            );
        }

        // Load related data
        $farmerIds = $purchases->pluck('farmer_id')->unique()->filter()->values()->toArray();
        $farmers = collect([]);
        foreach (array_chunk($farmerIds, $chunkSize) as $farmerChunk) {
            $farmers = $farmers->merge(
                Farmer::whereIn('id', $farmerChunk)->get()
            );
        }
        $farmerMap = $farmers->keyBy('id');

        $userIds = $purchases->pluck('user_id')->unique()->filter()->values()->toArray();
        $users = collect([]);
        foreach (array_chunk($userIds, $chunkSize) as $userChunk) {
            $users = $users->merge(
                User::whereIn('id', $userChunk)->get()
            );
        }
        $userMap = $users->keyBy('id');

        // Group purchase items by purchase_id
        $purchaseItemsGrouped = $purchaseItems->groupBy('purchase_id');

        // Manually attach relationships
        foreach ($purchases as $purchase) {
            $purchase->setRelation('purchaseItems', $purchaseItemsGrouped->get($purchase->id, collect()));
            $purchase->setRelation('farmer', $farmerMap->get($purchase->farmer_id));
            $purchase->setRelation('user', $userMap->get($purchase->user_id));
        }

        // Find duplicates
        $duplicateGroups = [];
        $processedIds = [];

        foreach ($purchases as $purchase) {
            if (in_array($purchase->id, $processedIds)) {
                continue;
            }

            // Create signature
            $purchaseItemsData = $purchase->purchaseItems->map(function($item) {
                return [
                    'code' => $item->code,
                    'amount' => $item->amount,
                    'weight' => $item->weight,
                    'price' => $item->price,
                ];
            })->sortBy('code')->values()->toArray();

            $signature = json_encode($purchaseItemsData);

            // Find duplicates
            $duplicates = $purchases->filter(function($p) use ($purchase, $signature, $processedIds) {
                if ($p->id === $purchase->id || in_array($p->id, $processedIds)) {
                    return false;
                }

                if ($p->user_id !== $purchase->user_id) return false;
                if ($p->farmer_id !== $purchase->farmer_id) return false;
                if ($p->amount_push != $purchase->amount_push) return false;
                if ($p->cash_amount != $purchase->cash_amount) return false;

                $pItems = $p->purchaseItems->map(function($item) {
                    return [
                        'code' => $item->code,
                        'amount' => $item->amount,
                        'weight' => $item->weight,
                        'price' => $item->price,
                    ];
                })->sortBy('code')->values()->toArray();

                return json_encode($pItems) === $signature;
            });

            if ($duplicates->count() > 0) {
                $group = collect([$purchase])->merge($duplicates->values());

                $duplicateGroups[] = [
                    'count' => $group->count(),
                    'purchases' => $group->map(function($p) {
                        return [
                            'id' => $p->id,
                            'reference' => $p->reference,
                            'created_at' => \Carbon\Carbon::parse($p->created_at)->format('Y-m-d H:i:s'),
                            'user' => $p->user ? [
                                'id' => $p->user->id,
                                'name' => $p->user->firstname . ' ' . $p->user->lastname,
                                'username' => $p->user->username,
                            ] : null,
                            'farmer' => $p->farmer ? [
                                'id' => $p->farmer->id,
                                'name' => $p->farmer->firstname . ' ' . $p->farmer->lastname,
                                'identifier' => $p->farmer->identifier,
                            ] : null,
                            'amount_push' => number_format($p->amount_push, 0, ',', ' '),
                            'cash_amount' => number_format($p->cash_amount, 0, ',', ' '),
                            'total_weight' => round($p->purchaseItems->sum('weight'), 2),
                            'items' => $p->purchaseItems->map(function($item) {
                                $calculatedPrice = $item->weight > 0 ? ($item->amount / $item->weight) : $item->price;
                                return [
                                    'code' => $item->code ?? 'N/A',
                                    'weight' => round($item->weight, 2),
                                    'price' => number_format($calculatedPrice, 0, ',', ' '),
                                    'amount' => number_format($item->amount, 0, ',', ' '),
                                ];
                            })->toArray(),
                        ];
                    })->toArray(),
                ];

                // Mark all as processed
                foreach ($group as $p) {
                    $processedIds[] = $p->id;
                }
            }
        }

        // Calculate totals
        $totalDuplicates = 0;
        $totalWeight = 0;
        foreach ($duplicateGroups as $group) {
            $totalDuplicates += ($group['count'] - 1); // Don't count the original, only duplicates
            foreach ($group['purchases'] as $purchase) {
                $totalWeight += $purchase['total_weight'];
            }
        }

        return [
            'summary' => [
                'duplicate_count' => $totalDuplicates,
                'total_weight' => round($totalWeight, 2),
                'groups_count' => count($duplicateGroups),
            ],
            'groups' => $duplicateGroups,
        ];
    }

    /**
     * Detect duplicate purchase items for an agribusiness
     */
    private function detectDuplicatePurchaseItems($agribusinessId)
    {
        // Find duplicate codes
        $duplicateCodes = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->whereNotNull('purchase_items.code')
            ->where('purchase_items.code', '!=', '')
            ->select('purchase_items.code', DB::raw('COUNT(*) as count'))
            ->groupBy('purchase_items.code')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('code')
            ->toArray();

        if (empty($duplicateCodes)) {
            return [
                'summary' => [
                    'duplicate_count' => 0,
                    'total_weight' => 0,
                    'codes_count' => 0,
                ],
                'groups' => [],
            ];
        }

        // Get all purchase items with duplicate codes
        $duplicateItems = collect([]);
        $chunkSize = 2000;

        foreach (array_chunk($duplicateCodes, $chunkSize) as $codeChunk) {
            $items = PurchaseItem::query()
                ->whereIn('code', $codeChunk)
                ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', $agribusinessId)
                ->select('purchase_items.*')
                ->orderBy('purchase_items.code')
                ->orderBy('purchase_items.created_at')
                ->get();

            $duplicateItems = $duplicateItems->merge($items);
        }

        // Load relationships
        $purchaseIds = $duplicateItems->pluck('purchase_id')->unique()->values()->toArray();
        $purchases = collect([]);
        foreach (array_chunk($purchaseIds, $chunkSize) as $purchaseChunk) {
            $purchases = $purchases->merge(
                Purchase::whereIn('id', $purchaseChunk)->get()
            );
        }
        $purchaseMap = $purchases->keyBy('id');

        $farmerIds = $purchases->pluck('farmer_id')->unique()->filter()->values()->toArray();
        $farmers = collect([]);
        foreach (array_chunk($farmerIds, $chunkSize) as $farmerChunk) {
            $farmers = $farmers->merge(
                Farmer::whereIn('id', $farmerChunk)->get()
            );
        }
        $farmerMap = $farmers->keyBy('id');

        $userIds = $purchases->pluck('user_id')->unique()->filter()->values()->toArray();
        $users = collect([]);
        foreach (array_chunk($userIds, $chunkSize) as $userChunk) {
            $users = $users->merge(
                User::whereIn('id', $userChunk)->get()
            );
        }
        $userMap = $users->keyBy('id');

        // Load agribusinesses
        $agribusinessIds = $users->pluck('agribusiness_id')->unique()->filter()->values()->toArray();
        $agribusinesses = collect([]);
        foreach (array_chunk($agribusinessIds, $chunkSize) as $agribusinessChunk) {
            $agribusinesses = $agribusinesses->merge(
                Agribusiness::whereIn('id', $agribusinessChunk)->get()
            );
        }
        $agribusinessMap = $agribusinesses->keyBy('id');

        // Attach relationships to users
        foreach ($users as $user) {
            if ($user->agribusiness_id) {
                $user->setRelation('agribusiness', $agribusinessMap->get($user->agribusiness_id));
            }
        }

        // Attach relationships to purchases
        foreach ($purchases as $purchase) {
            if ($purchase->farmer_id) {
                $purchase->setRelation('farmer', $farmerMap->get($purchase->farmer_id));
            }
            if ($purchase->user_id) {
                $purchase->setRelation('user', $userMap->get($purchase->user_id));
            }
        }

        foreach ($duplicateItems as $item) {
            $item->setRelation('purchase', $purchaseMap->get($item->purchase_id));
        }

        // Check if codes exist in chargement_items
        $chargementCodesMap = [];
        $sealedCodes = [];
        foreach (array_chunk($duplicateCodes, $chunkSize) as $codeChunk) {
            $sealedChunk = \App\Models\Sealed::whereIn('code', $codeChunk)
                ->select('id', 'code')
                ->get();

            foreach ($sealedChunk as $sealed) {
                $sealedCodes[$sealed->code] = $sealed->id;
            }
        }

        if (!empty($sealedCodes)) {
            $sealedIds = array_values($sealedCodes);
            foreach (array_chunk($sealedIds, $chunkSize) as $idChunk) {
                $chargementItems = ChargementItem::whereIn('sealed_id', $idChunk)
                    ->select('sealed_id')
                    ->distinct()
                    ->get();

                foreach ($chargementItems as $item) {
                    $code = array_search($item->sealed_id, $sealedCodes);
                    if ($code !== false) {
                        $chargementCodesMap[$code] = true;
                    }
                }
            }
        }

        // Group by code
        $groupedDuplicates = [];
        foreach ($duplicateItems as $item) {
            if (!isset($groupedDuplicates[$item->code])) {
                $groupedDuplicates[$item->code] = [
                    'code' => $item->code,
                    'count' => 0,
                    'in_chargement' => isset($chargementCodesMap[$item->code]),
                    'items' => [],
                    'has_same_purchase' => false,
                ];
            }

            $groupedDuplicates[$item->code]['count']++;
            $groupedDuplicates[$item->code]['items'][] = [
                'id' => $item->id,
                'purchase_id' => $item->purchase_id,
                'purchase_reference' => $item->purchase ? $item->purchase->reference : 'N/A',
                'created_at' => \Carbon\Carbon::parse($item->created_at)->format('Y-m-d H:i:s'),
                'weight' => round($item->weight, 2),
                'price' => $item->price,
                'amount' => number_format($item->amount, 0, ',', ' '),
                'cooperative' => $item->purchase && $item->purchase->user && $item->purchase->user->agribusiness ? [
                    'id' => $item->purchase->user->agribusiness->id,
                    'name' => $item->purchase->user->agribusiness->name,
                    'reference' => $item->purchase->user->agribusiness->reference,
                ] : null,
                'farmer' => $item->purchase && $item->purchase->farmer ? [
                    'id' => $item->purchase->farmer->id,
                    'name' => $item->purchase->farmer->firstname . ' ' . $item->purchase->farmer->lastname,
                    'identifier' => $item->purchase->farmer->identifier,
                ] : null,
                'user' => $item->purchase && $item->purchase->user ? [
                    'id' => $item->purchase->user->id,
                    'name' => $item->purchase->user->firstname . ' ' . $item->purchase->user->lastname,
                    'username' => $item->purchase->user->username,
                ] : null,
            ];
        }

        // Check for same-purchase duplicates
        foreach ($groupedDuplicates as $code => &$group) {
            $purchaseIds = array_map(function($item) {
                return $item['purchase_id'];
            }, $group['items']);

            $uniquePurchaseIds = array_unique($purchaseIds);
            $group['has_same_purchase'] = count($uniquePurchaseIds) < count($purchaseIds);
        }
        unset($group);

        // Convert to array and sort by count
        $groupedDuplicates = array_values($groupedDuplicates);
        usort($groupedDuplicates, function($a, $b) {
            return $b['count'] - $a['count'];
        });

        // Calculate totals
        $totalItems = $duplicateItems->count();
        $uniqueCodes = count($duplicateCodes);
        $duplicateCount = $totalItems - $uniqueCodes;
        $totalWeight = $duplicateItems->sum('weight');

        return [
            'summary' => [
                'duplicate_count' => $duplicateCount,
                'total_weight' => round($totalWeight, 2),
                'codes_count' => $uniqueCodes,
                'total_items' => $totalItems,
            ],
            'groups' => $groupedDuplicates,
        ];
    }

    /**
     * Get uncharged purchase items for an agribusiness
     */
    private function getUnchargedPurchaseItems($agribusinessId, $startDate = null, $endDate = null)
    {
        // Get all purchase items for this agribusiness
        $query = Purchase::query()
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId);

        // Apply date filters
        if ($startDate) {
            $query->where('purchases.created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('purchases.created_at', '<=', $endDate . ' 23:59:59');
        }

        $purchaseIds = $query->pluck('purchases.id')->toArray();

        if (empty($purchaseIds)) {
            return [
                'summary' => [
                    'total_items' => 0,
                    'total_weight' => 0,
                ],
                'items' => [],
            ];
        }

        // Get all purchase items
        $chunkSize = 2000;
        $allPurchaseItems = collect([]);

        foreach (array_chunk($purchaseIds, $chunkSize) as $purchaseChunk) {
            $items = PurchaseItem::whereIn('purchase_id', $purchaseChunk)
                ->whereNotNull('code')
                ->where('code', '!=', '')
                ->get();

            $allPurchaseItems = $allPurchaseItems->merge($items);
        }

        if ($allPurchaseItems->isEmpty()) {
            return [
                'summary' => [
                    'total_items' => 0,
                    'total_weight' => 0,
                ],
                'items' => [],
            ];
        }

        // Get all codes
        $allCodes = $allPurchaseItems->pluck('code')->unique()->toArray();

        // Check which codes are in chargement
        $chargedCodesMap = [];
        $sealedCodes = [];

        foreach (array_chunk($allCodes, $chunkSize) as $codeChunk) {
            $sealedChunk = \App\Models\Sealed::whereIn('code', $codeChunk)
                ->select('id', 'code')
                ->get();

            foreach ($sealedChunk as $sealed) {
                $sealedCodes[$sealed->code] = $sealed->id;
            }
        }

        if (!empty($sealedCodes)) {
            $sealedIds = array_values($sealedCodes);
            foreach (array_chunk($sealedIds, $chunkSize) as $idChunk) {
                $chargementItems = ChargementItem::whereIn('sealed_id', $idChunk)
                    ->select('sealed_id')
                    ->distinct()
                    ->get();

                foreach ($chargementItems as $item) {
                    $code = array_search($item->sealed_id, $sealedCodes);
                    if ($code !== false) {
                        $chargedCodesMap[$code] = true;
                    }
                }
            }
        }

        // Filter to get only uncharged items
        $unchargedItems = $allPurchaseItems->filter(function ($item) use ($chargedCodesMap) {
            return !isset($chargedCodesMap[$item->code]);
        });

        // Load relationships
        $purchaseIdsForItems = $unchargedItems->pluck('purchase_id')->unique()->values()->toArray();
        $purchases = collect([]);
        foreach (array_chunk($purchaseIdsForItems, $chunkSize) as $purchaseChunk) {
            $purchases = $purchases->merge(
                Purchase::whereIn('id', $purchaseChunk)->get()
            );
        }
        $purchaseMap = $purchases->keyBy('id');

        $farmerIds = $purchases->pluck('farmer_id')->unique()->filter()->values()->toArray();
        $farmers = collect([]);
        foreach (array_chunk($farmerIds, $chunkSize) as $farmerChunk) {
            $farmers = $farmers->merge(
                Farmer::whereIn('id', $farmerChunk)->get()
            );
        }
        $farmerMap = $farmers->keyBy('id');

        $userIds = $purchases->pluck('user_id')->unique()->filter()->values()->toArray();
        $users = collect([]);
        foreach (array_chunk($userIds, $chunkSize) as $userChunk) {
            $users = $users->merge(
                User::whereIn('id', $userChunk)->get()
            );
        }
        $userMap = $users->keyBy('id');

        // Attach relationships
        foreach ($purchases as $purchase) {
            if ($purchase->farmer_id) {
                $purchase->setRelation('farmer', $farmerMap->get($purchase->farmer_id));
            }
            if ($purchase->user_id) {
                $purchase->setRelation('user', $userMap->get($purchase->user_id));
            }
        }

        foreach ($unchargedItems as $item) {
            $item->setRelation('purchase', $purchaseMap->get($item->purchase_id));
        }

        // Format items for response
        $formattedItems = $unchargedItems->map(function ($item) {
            return [
                'id' => $item->id,
                'code' => $item->code,
                'purchase_id' => $item->purchase_id,
                'purchase_reference' => $item->purchase ? $item->purchase->reference : 'N/A',
                'created_at' => \Carbon\Carbon::parse($item->created_at)->format('Y-m-d H:i:s'),
                'weight' => round($item->weight, 2),
                'price' => $item->price,
                'amount' => number_format($item->amount, 0, ',', ' '),
                'farmer' => $item->purchase && $item->purchase->farmer ? [
                    'id' => $item->purchase->farmer->id,
                    'name' => $item->purchase->farmer->firstname . ' ' . $item->purchase->farmer->lastname,
                    'identifier' => $item->purchase->farmer->identifier,
                ] : null,
                'user' => $item->purchase && $item->purchase->user ? [
                    'id' => $item->purchase->user->id,
                    'name' => $item->purchase->user->firstname . ' ' . $item->purchase->user->lastname,
                    'username' => $item->purchase->user->username,
                ] : null,
            ];
        })->sortByDesc('created_at')->values();

        $totalWeight = $unchargedItems->sum('weight');

        return [
            'summary' => [
                'total_items' => $unchargedItems->count(),
                'total_weight' => round($totalWeight, 2),
            ],
            'items' => $formattedItems,
        ];
    }

    /**
     * Get purchases with uncharged items
     */
    private function getPurchasesWithUnchargedItems($agribusinessId, $startDate = null, $endDate = null)
    {
        // Get all purchases for this agribusiness
        $query = Purchase::query()
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId);

        // Apply date filters
        if ($startDate) {
            $query->where('purchases.created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('purchases.created_at', '<=', $endDate . ' 23:59:59');
        }

        $purchases = $query->select('purchases.*')->get();

        if ($purchases->isEmpty()) {
            return [
                'summary' => [
                    'total_purchases' => 0,
                    'total_weight' => 0,
                ],
                'purchases' => [],
            ];
        }

        // Load purchase items
        $chunkSize = 2000;
        $purchaseIds = $purchases->pluck('id')->toArray();

        $purchaseItems = collect([]);
        foreach (array_chunk($purchaseIds, $chunkSize) as $purchaseChunk) {
            $items = PurchaseItem::whereIn('purchase_id', $purchaseChunk)
                ->whereNotNull('code')
                ->where('code', '!=', '')
                ->get();

            $purchaseItems = $purchaseItems->merge($items);
        }

        // Get all codes
        $allCodes = $purchaseItems->pluck('code')->unique()->toArray();

        // Check which codes are charged
        $chargedCodesMap = [];
        $sealedCodes = [];

        foreach (array_chunk($allCodes, $chunkSize) as $codeChunk) {
            $sealedChunk = \App\Models\Sealed::whereIn('code', $codeChunk)
                ->select('id', 'code')
                ->get();

            foreach ($sealedChunk as $sealed) {
                $sealedCodes[$sealed->code] = $sealed->id;
            }
        }

        if (!empty($sealedCodes)) {
            $sealedIds = array_values($sealedCodes);
            foreach (array_chunk($sealedIds, $chunkSize) as $idChunk) {
                $chargementItems = ChargementItem::whereIn('sealed_id', $idChunk)
                    ->select('sealed_id')
                    ->distinct()
                    ->get();

                foreach ($chargementItems as $item) {
                    $code = array_search($item->sealed_id, $sealedCodes);
                    if ($code !== false) {
                        $chargedCodesMap[$code] = true;
                    }
                }
            }
        }

        // Group items by purchase
        $purchaseItemsGrouped = $purchaseItems->groupBy('purchase_id');

        // Load relationships
        $farmerIds = $purchases->pluck('farmer_id')->unique()->filter()->values()->toArray();
        $farmers = collect([]);
        foreach (array_chunk($farmerIds, $chunkSize) as $farmerChunk) {
            $farmers = $farmers->merge(
                Farmer::whereIn('id', $farmerChunk)->get()
            );
        }
        $farmerMap = $farmers->keyBy('id');

        $userIds = $purchases->pluck('user_id')->unique()->filter()->values()->toArray();
        $users = collect([]);
        foreach (array_chunk($userIds, $chunkSize) as $userChunk) {
            $users = $users->merge(
                User::whereIn('id', $userChunk)->get()
            );
        }
        $userMap = $users->keyBy('id');

        // Attach relationships and filter purchases with uncharged items
        $purchasesWithUnchargedItems = [];

        foreach ($purchases as $purchase) {
            $purchase->setRelation('farmer', $farmerMap->get($purchase->farmer_id));
            $purchase->setRelation('user', $userMap->get($purchase->user_id));
            $purchase->setRelation('purchaseItems', $purchaseItemsGrouped->get($purchase->id, collect()));

            // Check if purchase has any uncharged items
            $unchargedItems = $purchase->purchaseItems->filter(function ($item) use ($chargedCodesMap) {
                return !isset($chargedCodesMap[$item->code]);
            });

            if ($unchargedItems->count() > 0) {
                $totalWeight = $purchase->purchaseItems->sum('weight');
                $unchargedWeight = $unchargedItems->sum('weight');

                $purchasesWithUnchargedItems[] = [
                    'id' => $purchase->id,
                    'reference' => $purchase->reference,
                    'created_at' => \Carbon\Carbon::parse($purchase->created_at)->format('Y-m-d H:i:s'),
                    'total_items' => $purchase->purchaseItems->count(),
                    'uncharged_items' => $unchargedItems->count(),
                    'total_weight' => round($totalWeight, 2),
                    'uncharged_weight' => round($unchargedWeight, 2),
                    'farmer' => $purchase->farmer ? [
                        'id' => $purchase->farmer->id,
                        'name' => $purchase->farmer->firstname . ' ' . $purchase->farmer->lastname,
                        'identifier' => $purchase->farmer->identifier,
                    ] : null,
                    'user' => $purchase->user ? [
                        'id' => $purchase->user->id,
                        'name' => $purchase->user->firstname . ' ' . $purchase->user->lastname,
                        'username' => $purchase->user->username,
                    ] : null,
                ];
            }
        }

        // Sort by date descending
        usort($purchasesWithUnchargedItems, function ($a, $b) {
            return strcmp($b['created_at'], $a['created_at']);
        });

        $totalWeight = array_sum(array_column($purchasesWithUnchargedItems, 'uncharged_weight'));

        return [
            'summary' => [
                'total_purchases' => count($purchasesWithUnchargedItems),
                'total_weight' => round($totalWeight, 2),
            ],
            'purchases' => $purchasesWithUnchargedItems,
        ];
    }
}
