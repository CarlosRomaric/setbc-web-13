<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use Carbon\Carbon;

class PaiementFailedCheckerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.paiement-failed-checker');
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

        // Get user IDs belonging to this agribusiness
        $userIds = $agribusiness->users()->pluck('id')->toArray();

        if (empty($userIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun utilisateur trouvé pour cette coopérative'
            ]);
        }

        // Get failed payments (status = IMPAYE) for this agribusiness
        $failedPayments = PaiementFailed::with(['user', 'purchase.purchaseItems', 'purchase.farmer'])
            ->whereIn('user_id', $userIds)
            ->where('status', 'IMPAYE')
            ->orderBy('created_at', 'desc')
            ->get();

        // Calculate statistics
        $totalAmount = 0;
        $onlineCount = 0;
        $offlineCount = 0;
        $onlineAmount = 0;
        $offlineAmount = 0;
        $transactions = [];
        $today = now()->startOfDay();

        foreach ($failedPayments as $payment) {
            $totalAmount += $payment->amount;

            if ($payment->type === 'ONLINE') {
                $onlineCount++;
                $onlineAmount += $payment->amount;
            } else {
                $offlineCount++;
                $offlineAmount += $payment->amount;
            }

            // Calculate days since failure
            $createdAt = $payment->created_at ? Carbon::parse($payment->created_at)->startOfDay() : null;
            $daysSinceFailure = $createdAt ? $today->diffInDays($createdAt) : null;

            // Get farmer info from purchase or directly
            $farmer = null;
            $purchase = $payment->purchase;

            if ($purchase && $purchase->farmer) {
                $farmer = $purchase->farmer;
            }

            // Get purchase items if available
            $items = [];
            $purchaseWeight = 0;
            if ($purchase && $purchase->purchaseItems) {
                foreach ($purchase->purchaseItems as $item) {
                    $purchaseWeight += $item->weight;
                    $items[] = [
                        'code' => $item->code,
                        'weight' => $item->weight,
                        'price' => $item->price,
                        'amount' => $item->amount
                    ];
                }
            }

            $transactions[] = [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'pos_id' => $payment->pos_id,
                'date' => $createdAt ? $createdAt->format('d/m/Y H:i') : 'N/A',
                'type' => $payment->type,
                'farmer' => [
                    'name' => $farmer ? ($farmer->first_name . ' ' . $farmer->last_name) : 'N/A',
                    'identifier' => $farmer ? $farmer->identifier : 'N/A',
                    'phone' => $payment->receiver ?: ($farmer ? $farmer->phone : 'N/A')
                ],
                'user' => [
                    'name' => $payment->user ? $payment->user->name : 'N/A',
                    'username' => $payment->user ? $payment->user->username : 'N/A',
                    'phone' => $payment->sender ?: 'N/A'
                ],
                'amount' => $payment->amount,
                'weight' => $purchaseWeight,
                'reason' => $payment->reason,
                'days_since_failure' => $daysSinceFailure,
                'status' => $this->getAgeStatus($daysSinceFailure),
                'items' => $items,
                'purchase_id' => $purchase ? $purchase->id : null,
                'purchase_status' => $purchase ? $purchase->status : null
            ];
        }

        // Sort transactions: oldest first (most urgent)
        usort($transactions, function ($a, $b) {
            if ($a['days_since_failure'] === null && $b['days_since_failure'] === null) {
                return 0;
            }
            if ($a['days_since_failure'] === null) {
                return 1;
            }
            if ($b['days_since_failure'] === null) {
                return -1;
            }
            // Oldest first (higher days = more urgent)
            return $b['days_since_failure'] <=> $a['days_since_failure'];
        });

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
                'online_count' => $onlineCount,
                'online_amount' => $onlineAmount,
                'online_amount_formatted' => number_format($onlineAmount, 0, ',', ' ') . ' FCFA',
                'offline_count' => $offlineCount,
                'offline_amount' => $offlineAmount,
                'offline_amount_formatted' => number_format($offlineAmount, 0, ',', ' ') . ' FCFA',
                'old_count' => collect($transactions)->filter(fn($t) => $t['days_since_failure'] !== null && $t['days_since_failure'] > 7)->count(),
                'recent_count' => collect($transactions)->filter(fn($t) => $t['days_since_failure'] !== null && $t['days_since_failure'] <= 7)->count()
            ],
            'transactions' => $transactions
        ]);
    }

    private function getAgeStatus($daysSinceFailure)
    {
        if ($daysSinceFailure === null) {
            return 'unknown';
        }
        if ($daysSinceFailure > 30) {
            return 'critical'; // More than 30 days - critical
        }
        if ($daysSinceFailure > 7) {
            return 'warning'; // More than 7 days - warning
        }
        if ($daysSinceFailure > 3) {
            return 'normal'; // 3-7 days - normal
        }
        return 'recent'; // Less than 3 days - recent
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
