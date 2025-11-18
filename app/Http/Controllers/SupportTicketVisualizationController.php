<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SupportTicketVisualizationController extends Controller
{
    /**
     * Display the support ticket visualization page
     */
    public function index(Request $request)
    {
        // Check if user has developer role
        if (!$request->user()->hasRole('DEVELOPER')) {
            abort(403, 'Accès non autorisé. Seuls les développeurs peuvent accéder à cette page.');
        }

        return view('support-tickets.visualization');
    }

    /**
     * Get support ticket data for visualization
     */
    public function getData(Request $request)
    {
        // Check if user has developer role
        if (!$request->user()->hasRole('DEVELOPER')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $query = SupportTicket::with('supportUser');

        // Apply filters if provided
        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('call_type') && $request->call_type !== 'all') {
            $query->where('call_type', $request->call_type);
        }

        if ($request->has('start_date')) {
            $query->whereDate('call_time', '>=', $request->start_date);
        }

        if ($request->has('end_date')) {
            $query->whereDate('call_time', '<=', $request->end_date);
        }

        // Get tickets
        $tickets = $query->orderBy('call_time', 'desc')->limit(1000)->get();

        // Get statistics
        $stats = [
            'total' => SupportTicket::count(),
            'pending' => SupportTicket::where('status', 'pending')->count(),
            'done' => SupportTicket::where('status', 'done')->count(),
            'incoming' => SupportTicket::where('call_type', 'incoming')->count(),
            'outgoing' => SupportTicket::where('call_type', 'outgoing')->count(),
            'missed' => SupportTicket::where('call_type', 'missed')->count(),
        ];

        // Get tickets by date (last 30 days)
        // Use CAST for SQL Server compatibility
        $dateColumn = DB::getDriverName() === 'sqlsrv'
            ? DB::raw('CAST(call_time AS DATE) as date')
            : DB::raw('DATE(call_time) as date');

        $ticketsByDate = SupportTicket::select(
            $dateColumn,
            DB::raw('COUNT(*) as count')
        )
            ->where('call_time', '>=', now()->subDays(30))
            ->groupBy(DB::raw(DB::getDriverName() === 'sqlsrv' ? 'CAST(call_time AS DATE)' : 'DATE(call_time)'))
            ->orderBy('date')
            ->get();

        // Get tickets by support user (top 10)
        $ticketsByUser = SupportTicket::select(
            'support_user_id',
            DB::raw('COUNT(*) as count')
        )
            ->whereNotNull('support_user_id')
            ->groupBy('support_user_id')
            ->orderByDesc('count')
            ->limit(10)
            ->with('supportUser:id,firstname,lastname')
            ->get()
            ->map(function ($item) {
                return [
                    'user' => $item->supportUser ? $item->supportUser->firstname . ' ' . $item->supportUser->lastname : 'Unknown',
                    'count' => $item->count
                ];
            });

        // Define date range for comparison (October 2025 onwards)
        $startDate = Carbon::create(2025, 10, 1)->startOfMonth();
        $endDate = now();

        // Get tickets by cooperative since October 2025 (top 25)
        // First get cooperative names and counts
        $ticketsByCooperative = SupportTicket::select(
            'cooperative',
            DB::raw('COUNT(*) as ticket_count'),
            DB::raw("COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count"),
            DB::raw("COUNT(CASE WHEN status = 'done' THEN 1 END) as done_count")
        )
            ->whereNotNull('cooperative')
            ->whereBetween('call_time', [$startDate, $endDate])
            ->groupBy('cooperative')
            ->orderByDesc('ticket_count')
            ->limit(25)
            ->get();

        // Get agribusiness IDs for these cooperatives
        $cooperativeNames = $ticketsByCooperative->pluck('cooperative')->toArray();
        $agribusinessIds = DB::table('agribusinesses')
            ->whereIn('name', $cooperativeNames)
            ->pluck('id', 'name');

        $ticketsByCooperative = $ticketsByCooperative->map(function ($item) use ($agribusinessIds) {
            return [
                'cooperative' => $item->cooperative,
                'ticket_count' => $item->ticket_count,
                'pending_count' => $item->pending_count,
                'done_count' => $item->done_count,
                'agribusiness_id' => $agribusinessIds->get($item->cooperative),
            ];
        });

        // Get purchases count since October 2025 by cooperative (agribusiness)
        $purchasesByCooperative = Purchase::select(
            'agribusinesses.name as cooperative_name',
            DB::raw('COUNT(purchases.id) as purchase_count')
        )
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->where('users.type', 'DELEGUE')
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->groupBy('agribusinesses.name')
            ->get()
            ->keyBy('cooperative_name');

        // Get motifs breakdown by cooperative
        $motifsByCooperative = SupportTicket::select(
            'cooperative',
            'motif_appel',
            DB::raw('COUNT(*) as motif_count')
        )
            ->whereNotNull('cooperative')
            ->whereNotNull('motif_appel')
            ->where('motif_appel', '!=', '')
            ->whereBetween('call_time', [$startDate, $endDate])
            ->groupBy('cooperative', 'motif_appel')
            ->orderBy('cooperative')
            ->orderByDesc('motif_count')
            ->get()
            ->groupBy('cooperative')
            ->map(function ($motifs) {
                return $motifs->take(5)->map(function ($m) {
                    return [
                        'motif' => $m->motif_appel,
                        'count' => $m->motif_count
                    ];
                })->values();
            });

        // Merge ticket, purchase and motif data
        $ticketsByCooperative = $ticketsByCooperative->map(function ($item) use ($purchasesByCooperative, $motifsByCooperative) {
            $cooperative = is_array($item) ? $item['cooperative'] : $item->cooperative;
            $ticketCount = is_array($item) ? $item['ticket_count'] : $item->ticket_count;
            $pendingCount = is_array($item) ? $item['pending_count'] : $item->pending_count;
            $doneCount = is_array($item) ? $item['done_count'] : $item->done_count;
            $agribusinessId = is_array($item) ? $item['agribusiness_id'] : null;

            $purchaseData = $purchasesByCooperative->get($cooperative);
            $motifs = $motifsByCooperative->get($cooperative, collect());

            return [
                'cooperative' => $cooperative,
                'agribusiness_id' => $agribusinessId,
                'ticket_count' => $ticketCount,
                'pending_count' => $pendingCount,
                'done_count' => $doneCount,
                'purchase_count' => $purchaseData ? $purchaseData->purchase_count : 0,
                'top_motifs' => $motifs,
            ];
        });

        // Get tickets by motif_appel (call reason/subject)
        $ticketsByMotif = SupportTicket::select(
            'motif_appel',
            DB::raw('COUNT(*) as count')
        )
            ->whereNotNull('motif_appel')
            ->where('motif_appel', '!=', '')
            ->groupBy('motif_appel')
            ->orderByDesc('count')
            ->limit(15)
            ->get();

        return response()->json([
            'tickets' => $tickets,
            'stats' => $stats,
            'charts' => [
                'byDate' => $ticketsByDate,
                'byUser' => $ticketsByUser,
                'byCooperative' => $ticketsByCooperative,
                'byMotif' => $ticketsByMotif,
            ]
        ]);
    }

    /**
     * Get details for a specific ticket
     */
    public function show(Request $request, $id)
    {
        // Check if user has developer role
        if (!$request->user()->hasRole('DEVELOPER')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $ticket = SupportTicket::with('supportUser')->findOrFail($id);

        return response()->json($ticket);
    }
}
