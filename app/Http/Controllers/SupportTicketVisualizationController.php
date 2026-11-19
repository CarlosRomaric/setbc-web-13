<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupportTicket\StoreSupportTicketRequest;
use App\Models\SupportTicket;
use App\Models\Purchase;
use App\Services\Support\EnregistrerTicketSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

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

        return view('support-tickets.visualization', [
            'formOptions' => $this->formOptions(),
        ]);
    }

    /**
     * Enregistrer un ticket saisi depuis le back-office (même formulaire que le mobile).
     */
    public function store(StoreSupportTicketRequest $request, EnregistrerTicketSupport $enregistrer)
    {
        $ticket = $enregistrer->handle(
            $request->user(),
            collect($request->validated())->except('attachments')->all(),
            $request->file('attachments', [])
        );

        return response()->json([
            'message' => 'Ticket ' . $ticket->ticket_number . ' enregistré.',
            'ticket' => $ticket,
        ], 201);
    }

    /**
     * Listes de valeurs du formulaire « Nouveau ticket ».
     * Chaque coopérative porte le nom de sa délégation pour la pré-remplir.
     */
    private function formOptions(): array
    {
        $cooperatives = DB::table('agribusinesses')
            ->leftJoin('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
            ->whereNotNull('agribusinesses.name')
            ->orderBy('agribusinesses.name')
            ->get(['agribusinesses.name', 'agribusinesses.reference', 'delegations.delegation_name'])
            ->map(function ($coop) {
                return [
                    'name' => trim($coop->name),
                    'reference' => $coop->reference !== null ? trim($coop->reference) : null,
                    'delegation' => $coop->delegation_name,
                ];
            });

        // Liste « Matricule » : une entrée par référence SCxxxxxx, avec sa coopérative.
        $matricules = $cooperatives
            ->filter(function ($coop) {
                return $coop['reference'] !== null && $coop['reference'] !== '';
            })
            ->unique('reference')
            ->sortBy('reference')
            ->values();

        // Liste « Coopérative » : un nom n'apparaît qu'une fois ; sa référence n'est
        // reprise que si le nom n'en désigne qu'une (sinon, le matricule se choisit à part).
        $cooperatives = $cooperatives
            ->groupBy('name')
            ->map(function ($memesNoms) {
                $references = $memesNoms->pluck('reference')->filter()->unique();

                return [
                    'name' => $memesNoms->first()['name'],
                    'reference' => $references->count() === 1 ? $references->first() : null,
                    'delegation' => $memesNoms->pluck('delegation')->filter()->first(),
                ];
            })
            ->values();

        return [
            'call_types' => config('support_tickets.call_types'),
            'statuses' => config('support_tickets.statuses'),
            'canaux_contact' => config('support_tickets.canaux_contact'),
            'fonctions_appelant' => config('support_tickets.fonctions_appelant'),
            'domaines_resolution' => config('support_tickets.domaines_resolution'),
            'motifs_appel' => config('support_tickets.motifs_appel'),
            'delegations' => DB::table('delegations')->orderBy('delegation_name')->pluck('delegation_name'),
            'cooperatives' => $cooperatives,
            'matricules' => $matricules,
            'fonctions_cooperative' => config('support_tickets.fonctions_cooperative'),
            'attachments' => config('support_tickets.attachments'),
        ];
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
            // Coopératives ayant fait l'objet d'au moins un ticket : chacune ne compte
            // qu'une fois, quel que soit son nombre de tickets (COUNT DISTINCT).
            'cooperatives' => SupportTicket::whereNotNull('cooperative')
                ->where('cooperative', '<>', '')
                ->distinct()
                ->count('cooperative'),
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

    /**
     * Export support tickets to Excel
     */
    public function export(Request $request)
    {
        // Check if user has developer role
        if (!$request->user()->hasRole('DEVELOPER')) {
            abort(403, 'Accès non autorisé. Seuls les développeurs peuvent accéder à cette fonctionnalité.');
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

        // Get all tickets ordered by call_time
        $tickets = $query->orderBy('call_time', 'desc')->get();

        // Create spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Tickets Support');

        // Define headers
        $headers = [
            'A1' => 'Numéro de téléphone',
            'B1' => 'Date et heure de l\'appel',
            'C1' => 'Canal de contact',
            'D1' => 'Durée de l\'appel (secondes)',
            'E1' => 'Nom de la coopérative',
            'F1' => 'Matricule',
            'G1' => 'Délégation régionale',
            'H1' => 'Localité',
            'I1' => 'Fonction de l\'appelant',
            'J1' => 'Motif d\'appel',
            'K1' => 'Notes',
            'L1' => 'Statut de support',
        ];

        // Write headers
        foreach ($headers as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }

        // Style headers
        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '667eea'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                ],
            ],
        ];
        $sheet->getStyle('A1:L1')->applyFromArray($headerStyle);

        // Write data
        $row = 2;
        foreach ($tickets as $ticket) {
            // Format call_time
            $callTime = $ticket->call_time ? Carbon::parse($ticket->call_time)->format('d/m/Y H:i:s') : '';

            // Format status
            $status = $ticket->status === 'pending' ? 'En attente' : ($ticket->status === 'done' ? 'Terminé' : $ticket->status);

            // Format call type as canal de contact
            $canalContact = $ticket->canal_contact;
            if (empty($canalContact)) {
                // Fallback to call_type if canal_contact is empty
                switch ($ticket->call_type) {
                    case 'incoming':
                        $canalContact = 'Appel entrant';
                        break;
                    case 'outgoing':
                        $canalContact = 'Appel sortant';
                        break;
                    case 'missed':
                        $canalContact = 'Appel manqué';
                        break;
                    default:
                        $canalContact = $ticket->call_type;
                }
            }

            $sheet->setCellValue('A' . $row, $ticket->phone_number ?? '');
            $sheet->setCellValue('B' . $row, $callTime);
            $sheet->setCellValue('C' . $row, $canalContact);
            $sheet->setCellValue('D' . $row, $ticket->call_duration ?? '');
            $sheet->setCellValue('E' . $row, $ticket->cooperative ?? '');
            $sheet->setCellValue('F' . $row, $ticket->matricule ?? '');
            $sheet->setCellValue('G' . $row, $ticket->delegation_regionale ?? '');
            $sheet->setCellValue('H' . $row, $ticket->localite ?? '');
            $sheet->setCellValue('I' . $row, $ticket->fonction_appelant ?? '');
            $sheet->setCellValue('J' . $row, $ticket->motif_appel ?? '');
            $sheet->setCellValue('K' . $row, $ticket->notes ?? '');
            $sheet->setCellValue('L' . $row, $status);

            $row++;
        }

        // Auto-size columns
        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Apply borders to data rows
        if ($row > 2) {
            $dataStyle = [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ];
            $sheet->getStyle('A2:L' . ($row - 1))->applyFromArray($dataStyle);
        }

        // Generate filename
        $filename = 'tickets_support_' . date('Y-m-d_H-i-s') . '.xlsx';

        // Create response
        $writer = new Xlsx($spreadsheet);

        // Create temp file
        $tempFile = tempnam(sys_get_temp_dir(), 'export');
        $writer->save($tempFile);

        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
