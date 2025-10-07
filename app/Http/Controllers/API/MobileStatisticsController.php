<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Rechargement;
use App\Models\PurchaseItem;
use App\Models\Delegation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class MobileStatisticsController extends Controller
{
    public function index(Request $request)
    {
        $period = $request->get('period', 'today');
        $customStartDate = $request->get('start_date');
        $customEndDate = $request->get('end_date');

        [$startDate, $endDate] = $this->getDateRange($period, $customStartDate, $customEndDate);

        $data = [
            'period' => $period,
            'date_range' => [
                'start' => $startDate->format('Y-m-d H:i:s'),
                'end' => $endDate->format('Y-m-d H:i:s')
            ],
            'purchases' => $this->getPurchaseStats($startDate, $endDate),
            'cooperatives' => $this->getCooperativeStats($startDate, $endDate),
            'farmers' => $this->getFarmerStats($startDate, $endDate),
            'payments' => $this->getPaymentStats($startDate, $endDate),
            'rechargements' => $this->getRechargementStats($startDate, $endDate),
            'top_cooperatives' => $this->getTopCooperatives($startDate, $endDate)
        ];

        return response()->json([
            'status' => true,
            'data' => $data
        ]);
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
            case 'year_to_date':
                return [$now->copy()->startOfYear(), $now->copy()->endOfDay()];
            default:
                return [$now->copy()->startOfDay(), $now->copy()->endOfDay()];
        }
    }

    private function getPurchaseStats($startDate, $endDate)
    {
        $totalPurchases = Purchase::whereBetween('created_at', [$startDate, $endDate])->count();

        return [
            'total_count' => $totalPurchases
        ];
    }

    private function getCooperativeStats($startDate, $endDate)
    {
        $uniqueCooperatives = Purchase::whereBetween('purchases.created_at', [$startDate, $endDate])
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->distinct()
            ->count('agribusinesses.id');

        return [
            'unique_transacted' => $uniqueCooperatives
        ];
    }

    private function getFarmerStats($startDate, $endDate)
    {
        $uniqueFarmers = Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->distinct()
            ->count('farmer_id');

        return [
            'unique_transacted' => $uniqueFarmers
        ];
    }

    private function getPaymentStats($startDate, $endDate)
    {
        $totalAmount = PurchaseItem::join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->sum('purchase_items.amount');

        $pushAmount = Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->sum('amount_push');

        $cashAmount = Purchase::whereBetween('created_at', [$startDate, $endDate])
            ->sum('cash_amount');

        return [
            'total_amount' => $totalAmount,
            'push_amount' => $pushAmount,
            'cash_amount' => $cashAmount
        ];
    }

    private function getRechargementStats($startDate, $endDate)
    {
        $totalRechargement = Rechargement::whereBetween('created_at', [$startDate, $endDate])
            ->sum('amount');

        $bankRechargement = Rechargement::whereBetween('created_at', [$startDate, $endDate])
            ->where('type', '!=', 'POS')
            ->sum('amount');

        $posRechargement = Rechargement::whereBetween('created_at', [$startDate, $endDate])
            ->where('type', '=', 'POS')
            ->sum('amount');

        return [
            'total_amount' => $totalRechargement,
            'bank_amount' => $bankRechargement,
            'pos_amount' => $posRechargement
        ];
    }

    private function getTopCooperatives($startDate, $endDate)
    {
        
        $topCooperatives = DB::table('agribusinesses')
            ->join('users', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->join('purchases', 'users.id', '=', 'purchases.user_id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->select(
                'agribusinesses.id',
                'agribusinesses.name',
                'delegations.delegation_name',
                DB::raw('SUM(purchase_items.amount) as total_amount'),
                DB::raw('COUNT(DISTINCT purchases.farmer_id) as unique_farmers_count')
            )
            ->groupBy('agribusinesses.id', 'agribusinesses.name', 'delegations.delegation_name')
            ->orderBy('total_amount', 'desc')
            ->limit(10)
            ->get();

        $result = [];
        foreach ($topCooperatives as $cooperative) {
            $farmers = DB::table('farmers')
                ->join('purchases', 'farmers.id', '=', 'purchases.farmer_id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', $cooperative->id)
                ->whereBetween('purchases.created_at', [$startDate, $endDate])
                ->select('farmers.firstname', 'farmers.lastname', 'farmers.identifier')
                ->distinct()
                ->get();

            $result[] = [
                'cooperative_name' => $cooperative->name,
                'delegation_regional' => $cooperative->delegation_name,
                'total_amount' => $cooperative->total_amount,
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
}