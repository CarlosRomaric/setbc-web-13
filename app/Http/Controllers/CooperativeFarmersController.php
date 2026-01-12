<?php

namespace App\Http\Controllers;

use App\Models\Agribusiness;
use App\Models\Farmer;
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

        // Build query
        $query = DB::table('purchases')
            ->select(
                'farmers.id',
                'farmers.identifier',
                'farmers.firstname',
                'farmers.lastname',
                'farmers.phone',
                'farmers.cni',
                DB::raw('COUNT(DISTINCT purchases.id) as purchase_count'),
                DB::raw('SUM(purchases.amount_push) as total_amount'),
                DB::raw('MIN(purchases.created_at) as first_purchase_date'),
                DB::raw('MAX(purchases.created_at) as last_purchase_date')
            )
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->where('users.type', 'DELEGUE');

        // Apply search filter
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('farmers.identifier', 'like', '%' . $search . '%')
                    ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.phone', 'like', '%' . $search . '%')
                    ->orWhere('farmers.cni', 'like', '%' . $search . '%');
            });
        }

        // Apply date filters
        if ($dateFrom) {
            $query->whereDate('purchases.created_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('purchases.created_at', '<=', $dateTo);
        }

        // Group by farmer
        $query->groupBy('farmers.id', 'farmers.identifier', 'farmers.firstname', 'farmers.lastname', 'farmers.phone', 'farmers.cni');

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

        // Build query
        $query = DB::table('purchases')
            ->select(
                'farmers.id',
                'farmers.identifier',
                'farmers.firstname',
                'farmers.lastname',
                'farmers.phone',
                'farmers.cni',
                DB::raw('COUNT(DISTINCT purchases.id) as purchase_count'),
                DB::raw('SUM(purchases.amount_push) as total_amount'),
                DB::raw('MIN(purchases.created_at) as first_purchase_date'),
                DB::raw('MAX(purchases.created_at) as last_purchase_date')
            )
            ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusinessId)
            ->where('users.type', 'DELEGUE');

        // Apply search filter
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('farmers.identifier', 'like', '%' . $search . '%')
                    ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.lastname', 'like', '%' . $search . '%')
                    ->orWhere('farmers.phone', 'like', '%' . $search . '%')
                    ->orWhere('farmers.cni', 'like', '%' . $search . '%');
            });
        }

        // Apply date filters
        if ($dateFrom) {
            $query->whereDate('purchases.created_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('purchases.created_at', '<=', $dateTo);
        }

        // Group by farmer
        $query->groupBy('farmers.id', 'farmers.identifier', 'farmers.firstname', 'farmers.lastname', 'farmers.phone', 'farmers.cni');

        // Order by total amount descending
        $query->orderBy('total_amount', 'desc');

        $farmers = $query->get();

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
                'CNI',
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
                    $farmer->cni,
                    $farmer->purchase_count,
                    number_format($farmer->total_amount, 0, ',', ' '),
                    $farmer->first_purchase_date ? \Carbon\Carbon::parse($farmer->first_purchase_date)->format('d/m/Y H:i') : '',
                    $farmer->last_purchase_date ? \Carbon\Carbon::parse($farmer->last_purchase_date)->format('d/m/Y H:i') : ''
                ], ';');
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
