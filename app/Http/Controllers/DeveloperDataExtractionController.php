<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Delegation;
use App\Models\Year;
use App\Models\Purchase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DeveloperDataExtractionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Affiche la page d'extraction des données depot-vente
     */
    public function index()
    {
        $this->authorize('viewDeveloper');

        // Récupérer les délégations avec cache
        $delegations = Cache::remember('delegations_list', 3600, function () {
            return Delegation::orderBy('delegation_name')->get(['id', 'delegation_name']);
        });

        // Récupérer les campagnes avec cache
        $years = Cache::remember('years_list', 3600, function () {
            return Year::orderBy('year_start_at', 'desc')
                ->get(['id', 'name', 'year', 'type']);
        });

        return view('developer.data-extraction.index', compact('delegations', 'years'));
    }

    /**
     * Exporte les données depot-vente selon les filtres
     */
    public function export(Request $request)
    {
        $this->authorize('viewDeveloper');

        try {
            // Validation des inputs
            $validated = $request->validate([
                'extraction_type' => 'nullable|in:all,period',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'delegation_id' => 'nullable|exists:delegations,id',
                'year_id' => 'nullable|exists:years,id',
                'payment_status' => 'nullable|in:paid,unpaid',
                'export_format' => 'nullable|in:csv,xlsx',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $messages = collect($e->errors())->flatten()->implode(', ');
            return response()->json([
                'success' => false,
                'error' => 'Erreur de validation: ' . $messages
            ], 422);
        }

        // Si extraction par période, les deux dates sont obligatoires
        if (($validated['extraction_type'] ?? 'all') === 'period') {
            if (empty($validated['start_date']) || empty($validated['end_date'])) {
                return response()->json([
                    'success' => false,
                    'error' => 'Les dates de début et de fin sont obligatoires pour une extraction par période.'
                ], 422);
            }
        }

        $format = $validated['export_format'] ?? 'csv';

        // Construire la requête Eloquent
        $query = $this->buildQuery($validated);

        // Compter les résultats
        $count = $query->count();

        // Limiter à 50 000 enregistrements pour éviter les timeouts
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
                'error' => 'Aucun résultat trouvé avec ces critères.'
            ], 404);
        }

        // Récupérer les données
        $purchases = $query->limit($maxExport)->get();

        // Générer le fichier
        $filename = $this->generateFilename($format);

        try {
            if ($format === 'xlsx') {
                $this->exportToXlsx($purchases, $filename);
            } else {
                $this->exportToCsv($purchases, $filename);
            }

            // Retourner une réponse JSON pour AJAX
            return response()->json([
                'success' => true,
                'filename' => $filename,
                'count' => $count,
                'message' => "Export de {$count} enregistrements réussi !"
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

        // Vérifier que le fichier existe
        if (!Storage::exists("exports/{$filename}")) {
            return back()
                ->withErrors(['error' => 'Fichier non trouvé ou expiré.']);
        }

        // Retourner le fichier en réponse téléchargeable
        return Storage::download("exports/{$filename}");
    }

    /**
     * Construit la requête Eloquent avec les filtres
     */
    private function buildQuery($filters)
    {
        // Commencer avec Purchase et charger les relations
        $query = Purchase::with([
            'user',
            'farmer.delegationRegional',
            'year',
            'depotventes.agribusiness',
        ])
        ->whereHas('depotventes') // Uniquement les achats avec depot-vente
        ->select([
            'purchases.*',
            // Sous-requête pour calculer le montant total directement en SQL
            DB::raw('(
                SELECT COALESCE(SUM(pi.amount), 0)
                FROM purchase_items pi
                WHERE pi.purchase_id = purchases.id
            ) as montant_total_calc')
        ]);

        // Filtre par délégation
        if (!empty($filters['delegation_id'])) {
            $delegationName = Delegation::where('id', $filters['delegation_id'])
                ->value('delegation_name');

            if ($delegationName) {
                $query->whereHas('farmer', function ($q) use ($delegationName) {
                    $q->where('delegation', $delegationName);
                });
            }
        }

        // Filtre par campagne (year)
        if (!empty($filters['year_id'])) {
            $query->where('year_id', $filters['year_id']);
        }

        // Filtre statut de paiement
        if ($filters['payment_status'] === 'paid') {
            $query->whereNotNull('date_paiement');
        } elseif ($filters['payment_status'] === 'unpaid') {
            $query->whereNull('date_paiement');
        }

        // Extraction par période sur la date d'achat (purchases.created_at)
        if (($filters['extraction_type'] ?? 'all') === 'period') {
            if (!empty($filters['start_date'])) {
                $query->where('purchases.created_at', '>=', $filters['start_date']);
            }
            if (!empty($filters['end_date'])) {
                $query->where('purchases.created_at', '<=', $filters['end_date'] . ' 23:59:59');
            }
        }

        // Ordonner par date de création décroissante
        $query->orderBy('created_at', 'desc');

        return $query;
    }

    /**
     * Exporte en CSV
     */
    private function exportToCsv($purchases, $filename)
    {
        $filePath = storage_path("app/exports/{$filename}");

        // Créer le dossier s'il n'existe pas
        if (!is_dir(dirname($filePath))) {
            mkdir(dirname($filePath), 0755, true);
        }

        // Ouvrir le fichier en mode écriture binaire
        $file = fopen($filePath, 'wb');

        // En-têtes des colonnes - Convertir en ISO-8859-15 pour Excel Windows
        $headers = $this->getColumnHeaders();
        $encodedHeaders = array_map(function($header) {
            // Convertir UTF-8 vers ISO-8859-15 (compatible Windows-1252 pour Excel)
            return mb_convert_encoding($header, 'ISO-8859-15', 'UTF-8');
        }, $headers);
        $headerLine = implode(';', $encodedHeaders) . "\r\n";
        fwrite($file, $headerLine);

        // Données
        foreach ($purchases as $purchase) {
            $row = $this->formatPurchaseRow($purchase);
            // Convertir chaque champ et formater pour CSV
            $line = implode(';', array_map(function($field) {
                if ($field === null || $field === '') return '';
                if (is_string($field)) {
                    // Convertir UTF-8 vers ISO-8859-15 pour Excel Windows
                    $converted = mb_convert_encoding($field, 'ISO-8859-15', 'UTF-8');
                    // Échapper les guillemets et entourer si nécessaire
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

    /**
     * Exporte en XLSX (format manuel sans bibliothèque externe)
     * Note: Si tu as Maatwebsite/Laravel-Excel, on peut l'utiliser
     */
    private function exportToXlsx($purchases, $filename)
    {
        // Pour l'instant, on génère un CSV avec extension .xlsx
        // Idéalement, il faudrait utiliser une bibliothèque comme PhpSpreadsheet
        $this->exportToCsv($purchases, str_replace('.xlsx', '.csv', $filename));

        // TODO: Implémenter le vrai export XLSX avec PhpSpreadsheet si nécessaire
    }

    /**
     * En-têtes des colonnes pour l'export
     */
    private function getColumnHeaders()
    {
        return [
            'Référence Achat',
            'Date Achat',
            'Date Paiement',
            'Statut Paiement',
            'Type de Vente',
            'Montant PUSH',
            'Montant Espèces',
            'Montant Total',
            'Poids Total (kg)',
            'Nom Producteur',
            'Téléphone Producteur',
            'Délégation',
            'Nom du Délégué',
            'Campagne',
            'Type Campagne',
            'Date Échéance Depot-Vente',
            'Coopérative',
        ];
    }

    /**
     * Formate une ligne de données pour l'export
     */
    private function formatPurchaseRow($purchase)
    {
        // Récupérer le premier depot-vente (s'il y en a plusieurs)
        $depotvente = $purchase->depotventes->first();

        // Statut de paiement
        $paymentStatus = $purchase->date_paiement ? 'Payé' : 'Non payé';
        $datePaiement = $purchase->date_paiement
            ? Carbon::parse($purchase->date_paiement)->format('d/m/Y H:i:s')
            : '';

        // Montant total = Calculé via sous-requête SQL (optimisé)
        $montantTotal = $purchase->montant_total_calc ?? 0;

        // Type de vente (comme dans origin.blade.php)
        $typeVente = '';
        if ($purchase->status === 'PAYE') {
            if ($depotvente) {
                $typeVente = 'PAIEMENT EFFECTUÉ - DEPOT VENTE';
            } else {
                $typeVente = 'PAIEMENT EFFECTUÉ - VENTE DIRECTE';
            }
        } elseif ($purchase->status === 'IMPAYE') {
            if ($depotvente) {
                $typeVente = 'PAIEMENT NON EFFECTUÉ - DEPOT VENTE';
            } else {
                $typeVente = 'PAIEMENT NON EFFECTUÉ - VENTE DIRECTE';
            }
        } else {
            // status NULL
            if ($depotvente) {
                $typeVente = 'PAIEMENT NON EFFECTUÉ - DEPOT VENTE';
            } else {
                $typeVente = 'PAIEMENT NON EFFECTUÉ - VENTE DIRECTE';
            }
        }

        // Données Farmer
        $farmerName = $purchase->farmer ? $purchase->farmer->firstname .' '.$purchase->farmer->lastname: '';
        $farmerPhone = $purchase->farmer ? ($purchase->farmer->phone ?? '') : '';
        $delegationName = $purchase->farmer ? ($purchase->farmer->delegation ?? '') : '';

        // Données Délégué (via la relation user de l'achat)
        $delegueName = '';
        if ($purchase->user) {
            $firstname = $purchase->user->firstname ?? '';
            $lastname = $purchase->user->lastname ?? '';
            $delegueName = trim($firstname . ' ' . $lastname);
        }

        // Données Year/Campagne
        $yearName = $purchase->year ? $purchase->year->name : '';
        $yearType = $purchase->year ? ($purchase->year->type ?? '') : '';

        // Données Depot-Vente
        $dueDate = $depotvente ? Carbon::parse($depotvente->due_date)->format('d/m/Y') : '';
        $agribusinessName = $depotvente && $depotvente->agribusiness
            ? $depotvente->agribusiness->name
            : '';

        return [
            $purchase->reference ?? '',
            Carbon::parse($purchase->created_at)->format('d/m/Y H:i:s'),
            $datePaiement,
            $paymentStatus,
            $typeVente,
            $purchase->amount_push ?? 0,
            $purchase->cash_amount ?? 0,
            $montantTotal,
            $purchase->total_weight ?? 0,
            $farmerName,
            $farmerPhone,
            $delegationName,
            $delegueName,
            $yearName,
            $yearType,
            $dueDate,
            $agribusinessName,
        ];
    }

    /**
     * Génère un nom de fichier unique
     */
    private function generateFilename($format)
    {
        $timestamp = now()->format('Y-m-d_His');
        $extension = $format === 'xlsx' ? 'xlsx' : 'csv';

        return "depot_vente_export_{$timestamp}.{$extension}";
    }
}
