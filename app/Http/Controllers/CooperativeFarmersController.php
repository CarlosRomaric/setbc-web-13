<?php

namespace App\Http\Controllers;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CooperativeFarmersController extends Controller
{
    /**
     * Display farmers who made purchases with a specific cooperative
     *
     * @param Request $request
     * @param int $agribusinessId
     * @return \Illuminate\View\View
     */
    public function index(Request $request, $agribusinessId)
    {
        $agribusiness = Agribusiness::findOrFail($agribusinessId);

        return view('cooperative-farmers.index', [
            'agribusiness' => $agribusiness,
        ]);
    }

    /**
     * Get the delegate user IDs for an agribusiness (cached for performance)
     *
     * @param string $agribusinessId
     * @return array
     */
    private function getDelegateUserIds($agribusinessId)
    {
        return User::where('agribusiness_id', $agribusinessId)
            ->where('type', 'DELEGUE')
            ->pluck('id')
            ->toArray();
    }

    /**
     * Get farmers data via API
     *
     * @param Request $request
     * @param int $agribusinessId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFarmers(Request $request, $agribusinessId)
    {
        $agribusiness = Agribusiness::findOrFail($agribusinessId);

        // Get filters from request
        $search = $request->input('search', '');
        $dateFrom = $request->input('date_from', '');
        $dateTo = $request->input('date_to', '');
        $sortBy = $request->input('sort_by', 'total_amount');
        $sortDir = $request->input('sort_dir', 'desc');
        $perPage = $request->input('per_page', 50);

        // Get delegate user IDs first (small query)
        $delegateUserIds = $this->getDelegateUserIds($agribusinessId);

        if (empty($delegateUserIds)) {
            return response()->json([
                'data' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => $perPage
            ]);
        }

        // Build optimized query - filter by user_id directly instead of joining users table
        $query = DB::table('purchases')
            ->select(
                'farmers.id',
                'farmers.identifier',
                'farmers.firstname',
                'farmers.lastname',
                'farmers.phone',
                DB::raw('COUNT(purchases.id) as purchase_count'),
                DB::raw('SUM(purchases.amount_push) as total_amount'),
                DB::raw('MIN(purchases.created_at) as first_purchase_date'),
                DB::raw('MAX(purchases.created_at) as last_purchase_date')
            )
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->whereIn('purchases.user_id', $delegateUserIds);

        // Apply search filter
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('farmers.identifier', 'like', '%' . $search . '%')
                    ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.phone', 'like', '%' . $search . '%');
            });
        }

        // Apply date filters
        if ($dateFrom) {
            $query->where('purchases.created_at', '>=', $dateFrom . ' 00:00:00');
        }

        if ($dateTo) {
            $query->where('purchases.created_at', '<=', $dateTo . ' 23:59:59');
        }

        // Group by farmer
        $query->groupBy('farmers.id', 'farmers.identifier', 'farmers.firstname', 'farmers.lastname', 'farmers.phone');

        // Apply sorting
        $allowedSortColumns = ['identifier', 'firstname', 'lastname', 'phone', 'purchase_count', 'total_amount', 'first_purchase_date', 'last_purchase_date'];
        if (in_array($sortBy, $allowedSortColumns)) {
            $query->orderBy($sortBy, $sortDir === 'asc' ? 'asc' : 'desc');
        }

        // Get paginated results
        $farmers = $query->paginate($perPage);

        return response()->json($farmers);
    }

    /**
     * Export farmers to CSV
     *
     * @param Request $request
     * @param int $agribusinessId
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function export(Request $request, $agribusinessId)
    {
        $agribusiness = Agribusiness::findOrFail($agribusinessId);

        // Get filters from request
        $search = $request->input('search', '');
        $dateFrom = $request->input('date_from', '');
        $dateTo = $request->input('date_to', '');

        // Get delegate user IDs first (small query)
        $delegateUserIds = $this->getDelegateUserIds($agribusinessId);

        if (empty($delegateUserIds)) {
            $farmers = collect([]);
        } else {
            // Build optimized query
            $query = DB::table('purchases')
                ->select(
                    'farmers.id',
                    'farmers.identifier',
                    'farmers.firstname',
                    'farmers.lastname',
                    'farmers.phone',
                    DB::raw('COUNT(purchases.id) as purchase_count'),
                    DB::raw('SUM(purchases.amount_push) as total_amount'),
                    DB::raw('MIN(purchases.created_at) as first_purchase_date'),
                    DB::raw('MAX(purchases.created_at) as last_purchase_date')
                )
                ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
                ->whereIn('purchases.user_id', $delegateUserIds);

            // Apply search filter
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('farmers.identifier', 'like', '%' . $search . '%')
                        ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                        ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                        ->orWhere('farmers.phone', 'like', '%' . $search . '%');
                });
            }

            // Apply date filters
            if ($dateFrom) {
                $query->where('purchases.created_at', '>=', $dateFrom . ' 00:00:00');
            }

            if ($dateTo) {
                $query->where('purchases.created_at', '<=', $dateTo . ' 23:59:59');
            }

            // Group by farmer
            $query->groupBy('farmers.id', 'farmers.identifier', 'farmers.firstname', 'farmers.lastname', 'farmers.phone');

            // Order by total amount descending
            $query->orderBy('total_amount', 'desc');

            $farmers = $query->get();
        }

        // Generate filename
        $agribusinessName = preg_replace('/[^A-Za-z0-9_-]/', '_', $agribusiness->name);
        $timestamp = now()->format('Y-m-d_His');
        $filename = "farmers_{$agribusinessName}_{$timestamp}.csv";

        // Stream CSV response
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($farmers) {
            $file = fopen('php://output', 'w');

            // Add UTF-8 BOM for Excel compatibility
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Write header row
            fputcsv($file, [
                'Identifiant',
                'Nom',
                'Prénom',
                'Téléphone',
                'Nombre d\'achats',
                'Montant total (XOF)',
                'Premier achat',
                'Dernier achat'
            ], ';');

            // Write data rows
            foreach ($farmers as $farmer) {
                fputcsv($file, [
                    $farmer->identifier,
                    $farmer->lastname,
                    $farmer->firstname,
                    $farmer->phone,
                    $farmer->purchase_count,
                    number_format($farmer->total_amount ?? 0, 0, ',', ' '),
                    $farmer->first_purchase_date ? \Carbon\Carbon::parse($farmer->first_purchase_date)->format('d/m/Y H:i') : '',
                    $farmer->last_purchase_date ? \Carbon\Carbon::parse($farmer->last_purchase_date)->format('d/m/Y H:i') : ''
                ], ';');
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
