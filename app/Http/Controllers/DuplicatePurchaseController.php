<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Purchase;
use App\Models\Agribusiness;
use App\Models\PurchaseItem;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class DuplicatePurchaseController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $this->authorize('viewDeveloper');

        $agribusinessId = $request->query('agribusiness');
        $reference = $request->query('reference');
        $agribusiness = null;

        // If agribusiness ID provided in URL
        if ($agribusinessId) {
            $agribusiness = Agribusiness::find($agribusinessId);
        }
        // If reference provided, search by reference
        elseif ($reference) {
            $agribusiness = Agribusiness::where('reference', $reference)->first();
        }

        $agribusinesses = Agribusiness::orderBy('name')->get(['id', 'name', 'reference']);

        return view('developer.duplicate-checker', compact('agribusiness', 'agribusinesses'));
    }

    public function check(Request $request)
    {
        $this->authorize('viewDeveloper');

        // Validate that either agribusiness_id or reference is provided
        $request->validate([
            'agribusiness_id' => 'required_without:reference|nullable|exists:agribusinesses,id',
            'reference' => 'required_without:agribusiness_id|nullable|string'
        ]);

        // Find agribusiness by ID or reference
        if ($request->agribusiness_id) {
            $agribusiness = Agribusiness::find($request->agribusiness_id);
        } else {
            $agribusiness = Agribusiness::where('reference', $request->reference)->first();

            if (!$agribusiness) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cooperative not found with reference: ' . $request->reference
                ], 404);
            }
        }

        $agribusinessId = $agribusiness->id;

        // Get all purchases for this agribusiness using JOIN to avoid parameter limit
        $purchases = Purchase::query()
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->select('purchases.*')
            ->get();

        // Load relationships in chunks to avoid the 2100 parameter limit
        // This approach prevents the "2100 parameter" error by:
        // 1. Loading each relationship type separately in chunks of 2000
        // 2. Manually attaching relationships instead of using eager loading
        $chunkSize = 2000; // SQL Server limit is 2100, use 2000 to be safe
        $purchaseIds = $purchases->pluck('id')->toArray();

        // Load purchase items in chunks
        $purchaseItems = new Collection();
        foreach (array_chunk($purchaseIds, $chunkSize) as $purchaseChunk) {
            $purchaseItems = $purchaseItems->merge(
                PurchaseItem::whereIn('purchase_id', $purchaseChunk)->get()
            );
        }

        // Load farmers in chunks
        $farmerIds = $purchases->pluck('farmer_id')->unique()->filter()->values()->toArray();
        $farmers = new Collection();
        foreach (array_chunk($farmerIds, $chunkSize) as $farmerChunk) {
            $farmers = $farmers->merge(
                Farmer::whereIn('id', $farmerChunk)->get()
            );
        }
        $farmerMap = $farmers->keyBy('id');

        // Load users in chunks
        $userIds = $purchases->pluck('user_id')->unique()->filter()->values()->toArray();
        $users = new Collection();
        foreach (array_chunk($userIds, $chunkSize) as $userChunk) {
            $users = $users->merge(
                User::whereIn('id', $userChunk)->get()
            );
        }
        $userMap = $users->keyBy('id');

        // Group purchase items by purchase_id for easy attachment
        $purchaseItemsGrouped = $purchaseItems->groupBy('purchase_id');

        // Manually attach relationships to purchases
        foreach ($purchases as $purchase) {
            $purchase->setRelation('purchaseItems', $purchaseItemsGrouped->get($purchase->id, collect()));
            $purchase->setRelation('farmer', $farmerMap->get($purchase->farmer_id));
            $purchase->setRelation('user', $userMap->get($purchase->user_id));
        }

        // Group purchases by potential duplicate criteria
        $duplicateGroups = [];
        $processedIds = [];

        foreach ($purchases as $purchase) {
            // Skip if already processed
            if (in_array($purchase->id, $processedIds)) {
                continue;
            }

            // Create a signature for this purchase
            $purchaseItems = $purchase->purchaseItems->map(function($item) {
                return [
                    'code' => $item->code,
                    'amount' => $item->amount,
                    'weight' => $item->weight,
                    'price' => $item->price,
                ];
            })->sortBy('code')->values()->toArray();

            $signature = json_encode($purchaseItems);

            // Find potential duplicates
            $duplicates = $purchases->filter(function($p) use ($purchase, $signature, $processedIds) {
                if ($p->id === $purchase->id || in_array($p->id, $processedIds)) {
                    return false;
                }

                // Check matching criteria
                if ($p->user_id !== $purchase->user_id) return false;
                if ($p->farmer_id !== $purchase->farmer_id) return false;
                if ($p->amount_push != $purchase->amount_push) return false;
                if ($p->cash_amount != $purchase->cash_amount) return false;

                // Check if purchase items match
                $pItems = $p->purchaseItems->map(function($item) {
                    return [
                        'code' => $item->code,
                        'amount' => $item->amount,
                        'weight' => $item->weight,
                        'price' => $item->price,
                    ];
                })->sortBy('code')->values()->toArray();

                $pSignature = json_encode($pItems);

                return $signature === $pSignature;
            });

            // If duplicates found, add to groups
            if ($duplicates->count() > 0) {
                $group = collect([$purchase])->merge($duplicates->values());
                $duplicateGroups[] = [
                    'count' => $group->count(),
                    'purchases' => $group->map(function($p) {
                        return [
                            'id' => $p->id,
                            'reference' => $p->reference,
                            'created_at' => is_string($p->created_at) ? $p->created_at : $p->created_at->format('Y-m-d H:i:s'),
                            'user' => [
                                'id' => $p->user->id,
                                'name' => $p->user->firstname . ' ' . $p->user->lastname,
                                'username' => $p->user->username,
                            ],
                            'farmer' => [
                                'id' => $p->farmer->id,
                                'name' => $p->farmer->firstname . ' ' . $p->farmer->lastname,
                                'identifier' => $p->farmer->identifier,
                            ],
                            'amount_push' => number_format($p->amount_push, 0, ',', ' '),
                            'cash_amount' => number_format($p->cash_amount, 0, ',', ' '),
                            'items' => $p->purchaseItems->map(function($item) {
                                $calculatedPrice = $item->weight > 0 ? ($item->amount / $item->weight) : $item->price;
                                return [
                                    'code' => $item->code ?? 'N/A',
                                    'weight' => $item->weight,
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

        return response()->json([
            'success' => true,
            'agribusiness' => [
                'id' => $agribusiness->id,
                'name' => $agribusiness->name,
                'reference' => $agribusiness->reference,
            ],
            'total_purchases' => $purchases->count(),
            'duplicate_groups' => $duplicateGroups,
            'total_duplicates' => count($duplicateGroups),
        ]);
    }
}
