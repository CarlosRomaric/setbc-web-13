<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Delegation;
use App\Models\Agribusiness;
use App\Models\Purchase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DeveloperPaymentExtractionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Affiche la page d'extraction des paiements en attente
     */
    public function index()
    {
        $this->authorize('viewDeveloper');

        // Récupérer les délégations avec cache
        $delegations = Cache::remember('delegations_list', 3600, function () {
            return Delegation::orderBy('delegation_name')->get(['id', 'delegation_name']);
        });

        // Récupérer les coopératives avec cache
        $agribusinesses = Cache::remember('agribusinesses_list', 3600, function () {
            return Agribusiness::orderBy('name')->get(['id', 'name', 'reference']);
        });

        // Récupérer les statistiques des paiements en attente
        $stats = $this->getPendingPaymentsStats();

        return view('developer.payment-extraction.index', compact('delegations', 'agribusinesses', 'stats'));
    }

    /**
     * Exporte les données des paiements en attente selon les filtres
     */
    public function export(Request $request)
    {
        $this->authorize('viewDeveloper');

        try {
            // Validation des inputs
            $validated = $request->validate([
                'extraction_type' => 'required|in:all,cooperative,delegation',
                'agribusiness_id' => 'nullable|exists:agribusinesses,id',
                'delegation_id' => 'nullable|exists:delegations,id',
                'export_format' => 'nullable|in:csv',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => 'Erreur de validation: ' . implode(', ', $e->errors())
            ], 422);
        }

        // Vérifications spécifiques
        if ($validated['extraction_type'] === 'cooperative' && empty($validated['agribusiness_id'])) {
            return response()->json([
                'success' => false,
                'error' => 'La coopérative est obligatoire pour une extraction par coopérative.'
            ], 422);
        }

        if ($validated['extraction_type'] === 'delegation' && empty($validated['delegation_id'])) {
            return response()->json([
                'success' => false,
                'error' => 'La délégation est obligatoire pour une extraction par délégation.'
            ], 422);
        }

        $format = $validated['export_format'] ?? 'csv';

        // Construire la requête Eloquent
        $query = $this->buildQuery($validated);

        // Compter les résultats
        $count = $query->count();

        // Limite
        $maxExport = 50000;
        if ($count > $maxExport) {
            return response()->json([
                'success' => false,
                'error' => "Trop de résultats ({$count}). Veuillez affiner vos filtres (max {$maxExport})."
            ], 422);
        }

        if ($count === 0) {
            return response()->json([
                'success' => false,
                'error' => 'Aucun paiement en attente trouvé avec ces critères.'
            ], 404);
        }

        // Récupérer les données avec les relations nécessaires
        $payments = $query->limit($maxExport)->get();

        // Générer le fichier
        $filename = $this->generateFilename($format);

        try {
            $this->exportToCsv($payments, $filename);

            return response()->json([
                'success' => true,
                'filename' => $filename,
                'count' => $count,
                'message' => "Export de {$count} paiements réussi !"
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => "Erreur lors de l'export : " . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Télécharge le fichier généré
     */
    public function download($filename)
    {
        $this->authorize('viewDeveloper');

        if (!Storage::exists("exports/{$filename}")) {
            return back()
                ->withErrors(['error' => 'Fichier non trouvé ou expiré.']);
        }

        return Storage::download("exports/{$filename}");
    }

    /**
     * Construit la requête Eloquent avec les filtres
     */
    private function buildQuery($filters)
    {
        $query = Purchase::where('purchases.status', 'IMPAYE')
            ->with([
                'farmer',
                'user.agribusiness.delegation',
                'year'
            ]);

        // Filtre par coopérative
        if ($filters['extraction_type'] === 'cooperative' && !empty($filters['agribusiness_id'])) {
            $query->whereHas('user', function($q) use ($filters) {
                $q->where('agribusiness_id', $filters['agribusiness_id']);
            });
        }

        // Filtre par délégation
        if ($filters['extraction_type'] === 'delegation' && !empty($filters['delegation_id'])) {
            $query->whereHas('user.agribusiness', function($q) use ($filters) {
                $q->where('delegation_id', $filters['delegation_id']);
            });
        }

        // Filtre par date
        if (!empty($filters['start_date'])) {
            $query->whereDate('purchases.created_at', '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $query->whereDate('purchases.created_at', '<=', $filters['end_date']);
        }

        $query->orderBy('purchases.created_at', 'desc');

        return $query;
    }

    /**
     * Exporte en CSV
     */
    private function exportToCsv($payments, $filename)
    {
        $filePath = storage_path("app/exports/{$filename}");

        if (!is_dir(dirname($filePath))) {
            mkdir(dirname($filePath), 0755, true);
        }

        $file = fopen($filePath, 'wb');

        $headers = $this->getColumnHeaders();
        $encodedHeaders = array_map(function($header) {
            return mb_convert_encoding($header, 'ISO-8859-15', 'UTF-8');
        }, $headers);
        $headerLine = implode(';', $encodedHeaders) . "\r\n";
        fwrite($file, $headerLine);

        foreach ($payments as $payment) {
            $row = $this->formatRow($payment);
            $line = implode(';', array_map(function($field) {
                if ($field === null || $field === '') return '';
                if (is_string($field)) {
                    $converted = mb_convert_encoding($field, 'ISO-8859-15', 'UTF-8');
                    $escaped = str_replace('"', '""', $converted);
                    if (strpos($escaped, ';') !== false || strpos($escaped, '"') !== false || strpos($escaped, "\n") !== false) {
                        return '"' . $escaped . '"';
                    }
                    return $escaped;
                }
                return $field;
            }, $row)) . "\r\n";
            fwrite($file, $line);
        }

        fclose($file);
    }

    private function getColumnHeaders()
    {
        return [
            'Référence',
            'Date Création',
            'Producteur ',
            'Producteur Téléphone',
            'Délégué',
            'Délégué Téléphone',
            'Coopérative',
            'Sigle',
            'Délégation',
            'Montant (FCFA)',
            'Poids Total (kg)',
            'Statut',
            'Campagne'
        ];
    }

    private function formatRow($payment)
    {
        $farmer = $payment->farmer;
        $user = $payment->user;
        $agribusiness = $user ? $user->agribusiness : null;
        $delegation = $agribusiness ? $agribusiness->delegation : null;

        $createdAt = '';
        if (!empty($payment->created_at)) {
            if ($payment->created_at instanceof \Carbon\Carbon) {
                $createdAt = $payment->created_at->format('d/m/Y H:i:s');
            } elseif (is_string($payment->created_at)) {
                try {
                    $createdAt = Carbon::parse($payment->created_at)->format('d/m/Y H:i:s');
                } catch (\Exception $e) {
                    $createdAt = $payment->created_at;
                }
            }
        }



        return [
            $payment->setbc_reference ?? $payment->reference,
            $createdAt,
            $farmer ? $farmer->lastname. ' '. $farmer->firstname : '',
            $farmer ? $farmer->phone : '',
            $user ? $user->lastname. ' '. $user->firstname : '',
            $user ? $user->phone : '',
            $agribusiness ? $agribusiness->name : '',
            $agribusiness ? ($agribusiness->sigle ?? '') : '',
            $delegation ? $delegation->delegation_name : '',
            $payment->amount_push ?? 0,
            $payment->total_weight ?? 0,
            $payment->status,
            $payment->year ? $payment->year->year : ''
        ];
    }

   /**
 * Récupère les statistiques des paiements en attente
 */
private function getPendingPaymentsStats()
{
    try {
        // Requête de base pour les paiements impayés
        $query = Purchase::where('purchases.status', 'IMPAYE');

        // Statistiques globales
        $totalCount = $query->count();
        $totalAmount = $query->sum('purchases.amount_push');

        // Statistiques par coopérative
        $statsByAgribusiness = Purchase::where('purchases.status', 'IMPAYE')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->select(
                'agribusinesses.id',
                'agribusinesses.name',
                DB::raw('COUNT(purchases.id) as total_count'),
                DB::raw('COALESCE(SUM(purchases.amount_push), 0) as total_amount')
            )
            ->groupBy('agribusinesses.id', 'agribusinesses.name')
            ->orderBy('total_amount', 'desc')
            ->get();

        // Statistiques par délégation
        $statsByDelegation = Purchase::where('purchases.status', 'IMPAYE')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->select(
                'delegations.id',
                'delegations.delegation_name',
                DB::raw('COUNT(purchases.id) as total_count'),
                DB::raw('COALESCE(SUM(purchases.amount_push), 0) as total_amount')
            )
            ->groupBy('delegations.id', 'delegations.delegation_name')
            ->orderBy('total_amount', 'desc')
            ->get();

        return (object) [
            'total_count' => $totalCount,
            'total_amount' => $totalAmount,
            'by_agribusiness' => $statsByAgribusiness,
            'by_delegation' => $statsByDelegation
        ];
    } catch (\Exception $e) {
        // En cas d'erreur, retourner des valeurs par défaut
        \Log::error('Erreur lors de la récupération des statistiques: ' . $e->getMessage());

        return (object) [
            'total_count' => 0,
            'total_amount' => 0,
            'by_agribusiness' => collect([]),
            'by_delegation' => collect([])
        ];
    }
}

    private function generateFilename($format)
    {
        $timestamp = now()->format('d_m_Y_His');
        return "paiements_impayes_{$timestamp}.csv";
    }
}
