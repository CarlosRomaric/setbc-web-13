<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\Depotvente;
use App\Models\Purchase;
use App\Models\Year;
use App\Models\Speculation;
use Illuminate\Support\Facades\DB;

class DepotVenteCheckerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.depot-vente-checker');
    }

    public function check(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'reference' => 'required|string|max:255'
        ]);

        $reference = trim($request->reference);

        // Find agribusiness by reference
        $agribusiness = Agribusiness::where('reference', $reference)->first();

        if (!$agribusiness) {
            return response()->json([
                'success' => false,
                'message' => 'Coopérative non trouvée avec la référence: ' . $reference
            ]);
        }

        // Get the current year
        $yearId = Year::where([
            ['state', 1],
            ['speculation_id', Speculation::where('speculation_name', 'Cacao')->value('id')]
        ])->value('id');

        // Get unpaid depot-vente transactions (status = 0 or null means unpaid)
        $unpaidDepotventes = Depotvente::with(['purchase.purchaseItems', 'purchase.user', 'farmer'])
            ->where('agribusiness_id', $agribusiness->id)
            ->where(function ($query) {
                $query->where('status', 0)
                    ->orWhereNull('status');
            })
            ->orderBy('due_date', 'asc')
            ->get();

        // Calculate statistics
        $totalAmount = 0;
        $totalWeight = 0;
        $transactions = [];
        $nearExpiry = 0; // Within 7 days
        $expired = 0;
        $today = now()->startOfDay();

        foreach ($unpaidDepotventes as $depotvente) {
            $purchase = $depotvente->purchase;

            if (!$purchase) {
                continue;
            }

            $purchaseAmount = 0;
            $purchaseWeight = 0;

            foreach ($purchase->purchaseItems as $item) {
                $purchaseAmount += $item->amount;
                $purchaseWeight += $item->weight;
            }

            $totalAmount += $purchaseAmount;
            $totalWeight += $purchaseWeight;

            // Calculate days until expiry
            $dueDate = $depotvente->due_date ? \Carbon\Carbon::parse($depotvente->due_date)->startOfDay() : null;
            $daysUntilExpiry = $dueDate ? $today->diffInDays($dueDate, false) : null;

            if ($daysUntilExpiry !== null) {
                if ($daysUntilExpiry < 0) {
                    $expired++;
                } elseif ($daysUntilExpiry <= 7) {
                    $nearExpiry++;
                }
            }

            // Parse created_at in case it's a string
            $purchaseDate = $purchase->created_at;
            if ($purchaseDate && is_string($purchaseDate)) {
                $purchaseDate = \Carbon\Carbon::parse($purchaseDate);
            }

            $transactions[] = [
                'id' => $depotvente->id,
                'purchase_id' => $purchase->id,
                'reference' => $purchase->reference,
                'date' => $purchaseDate ? $purchaseDate->format('d/m/Y H:i') : 'N/A',
                'farmer' => [
                    'name' => $depotvente->farmer ? ($depotvente->farmer->first_name . ' ' . $depotvente->farmer->last_name) : 'N/A',
                    'identifier' => $depotvente->farmer ? $depotvente->farmer->identifier : 'N/A',
                    'phone' => $depotvente->farmer ? $depotvente->farmer->phone : 'N/A'
                ],
                'user' => [
                    'name' => $purchase->user ? $purchase->user->name : 'N/A',
                    'username' => $purchase->user ? $purchase->user->username : 'N/A'
                ],
                'amount' => $purchaseAmount,
                'weight' => $purchaseWeight,
                'due_date' => $dueDate ? $dueDate->format('d/m/Y') : 'Non définie',
                'days_until_expiry' => $daysUntilExpiry,
                'status' => $this->getExpiryStatus($daysUntilExpiry),
                'items' => $purchase->purchaseItems->map(function ($item) {
                    return [
                        'code' => $item->code,
                        'weight' => $item->weight,
                        'price' => $item->price,
                        'amount' => $item->amount
                    ];
                })->toArray()
            ];
        }

        // Sort transactions: expired first, then near expiry, then by days until expiry
        usort($transactions, function ($a, $b) {
            // Both null - keep original order
            if ($a['days_until_expiry'] === null && $b['days_until_expiry'] === null) {
                return 0;
            }
            // Null goes to end
            if ($a['days_until_expiry'] === null) {
                return 1;
            }
            if ($b['days_until_expiry'] === null) {
                return -1;
            }
            // Sort by days (expired = negative, comes first)
            return $a['days_until_expiry'] <=> $b['days_until_expiry'];
        });

        // Calculate limit information (40T limit)
        $usedLimit = $totalWeight;
        $maxLimit = 40000; // 40 tonnes in kg
        $remainingLimit = max(0, $maxLimit - $usedLimit);
        $limitPercentage = min(100, round(($usedLimit / $maxLimit) * 100, 2));

        // Get agribusiness solde (balance)
        $soldeInfo = $this->getAgribusinessSolde($agribusiness);

        return response()->json([
            'success' => true,
            'agribusiness' => [
                'id' => $agribusiness->id,
                'name' => $agribusiness->name,
                'reference' => $agribusiness->reference,
                'delegation' => $agribusiness->delegation ? $agribusiness->delegation->delegation_name : 'N/A',
                'pos_id' => $agribusiness->pos_id
            ],
            'solde' => $soldeInfo,
            'statistics' => [
                'total_transactions' => count($transactions),
                'total_amount' => $totalAmount,
                'total_amount_formatted' => number_format($totalAmount, 0, ',', ' ') . ' FCFA',
                'total_weight' => $totalWeight,
                'total_weight_formatted' => number_format($totalWeight, 2, ',', ' ') . ' kg',
                'expired_count' => $expired,
                'near_expiry_count' => $nearExpiry,
                'limit' => [
                    'used' => $usedLimit,
                    'used_formatted' => number_format($usedLimit, 2, ',', ' ') . ' kg',
                    'max' => $maxLimit,
                    'max_formatted' => number_format($maxLimit, 0, ',', ' ') . ' kg',
                    'remaining' => $remainingLimit,
                    'remaining_formatted' => number_format($remainingLimit, 2, ',', ' ') . ' kg',
                    'percentage' => $limitPercentage
                ]
            ],
            'transactions' => $transactions
        ]);
    }

    private function getExpiryStatus($daysUntilExpiry)
    {
        if ($daysUntilExpiry === null) {
            return 'unknown';
        }
        if ($daysUntilExpiry < 0) {
            return 'expired';
        }
        if ($daysUntilExpiry <= 7) {
            return 'warning';
        }
        if ($daysUntilExpiry <= 30) {
            return 'normal';
        }
        return 'safe';
    }

    private function getAgribusinessSolde($agribusiness)
    {
        $result = [
            'available' => false,
            'manager_balance' => 0,
            'manager_balance_formatted' => 'Indisponible',
            'delegue_balance' => 0,
            'delegue_balance_formatted' => '0 FCFA',
            'total_balance' => 0,
            'total_balance_formatted' => '0 FCFA',
            'accounts' => []
        ];

        try {
            $objectSolde = $agribusiness->getSolde();

            if (!$objectSolde || !isset($objectSolde->object) || !is_array($objectSolde->object)) {
                return $result;
            }

            $result['available'] = true;
            $managerBalance = 0;
            $delegueBalance = 0;

            foreach ($objectSolde->object as $data) {
                $account = [
                    'username' => $data->username ?? 'N/A',
                    'balance' => $data->balance ?? 0,
                    'balance_formatted' => number_format($data->balance ?? 0, 0, ',', ' ') . ' FCFA',
                    'is_manager' => $data->isManager ?? false
                ];

                $result['accounts'][] = $account;

                if ($data->isManager) {
                    $managerBalance += $data->balance ?? 0;
                } else {
                    $delegueBalance += $data->balance ?? 0;
                }
            }

            $result['manager_balance'] = $managerBalance;
            $result['manager_balance_formatted'] = number_format($managerBalance, 0, ',', ' ') . ' FCFA';
            $result['delegue_balance'] = $delegueBalance;
            $result['delegue_balance_formatted'] = number_format($delegueBalance, 0, ',', ' ') . ' FCFA';
            $result['total_balance'] = $managerBalance + $delegueBalance;
            $result['total_balance_formatted'] = number_format($managerBalance + $delegueBalance, 0, ',', ' ') . ' FCFA';

        } catch (\Exception $e) {
            \Log::error('Error fetching agribusiness solde: ' . $e->getMessage());
        }

        return $result;
    }
}
