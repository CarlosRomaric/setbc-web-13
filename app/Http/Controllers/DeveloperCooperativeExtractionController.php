<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Delegation;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DeveloperCooperativeExtractionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Affiche la page d'extraction des coopératives
     */
    public function index()
    {
        $this->authorize('viewDeveloper');

        // Récupérer les délégations avec cache
        $delegations = Cache::remember('delegations_list', 3600, function () {
            return Delegation::orderBy('delegation_name')->get(['id', 'delegation_name']);
        });

        return view('developer.cooperative-extraction.index', compact('delegations'));
    }

    /**
     * Exporte les données des coopératives selon les filtres
     */
    public function export(Request $request)
    {
        $this->authorize('viewDeveloper');

        try {
            // Validation des inputs
            $validated = $request->validate([
                'extraction_type' => 'required|in:all,period',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'delegation_id' => 'nullable|exists:delegations,id',
                'export_format' => 'nullable|in:csv',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $messages = collect($e->errors())->flatten()->implode(', ');
            return response()->json([
                'success' => false,
                'error' => 'Erreur de validation: ' . $messages
            ], 422);
        }

        // Vérifier que si extraction_type = period, les dates sont fournies
        if ($validated['extraction_type'] === 'period') {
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
                'error' => 'Aucune coopérative trouvée avec ces critères.'
            ], 404);
        }

        // Récupérer les données
        $cooperatives = $query->limit($maxExport)->get();

        // Générer le fichier
        $filename = $this->generateFilename($format);

        try {
            $this->exportToCsv($cooperatives, $filename);

            // Retourner une réponse JSON pour AJAX
            return response()->json([
                'success' => true,
                'filename' => $filename,
                'count' => $count,
                'message' => "Export de {$count} coopératives réussi !"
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
        // Commencer avec Agribusiness
        $query = Agribusiness::query();

        // Filtre par délégation
        if (!empty($filters['delegation_id'])) {
            $query->where('delegation_id', $filters['delegation_id']);
        }

        // Extraction par période (date de création de la coopérative)
        if ($filters['extraction_type'] === 'period') {
            if (!empty($filters['start_date'])) {
                $query->where('created_at', '>=', $filters['start_date']);
            }
            if (!empty($filters['end_date'])) {
                $query->where('created_at', '<=', $filters['end_date'] . ' 23:59:59');
            }
        }

        // Ordonner par date de création décroissante
        $query->orderBy('created_at', 'desc');

        return $query;
    }

    /**
     * Exporte en CSV
     */
    private function exportToCsv($cooperatives, $filename)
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
            return mb_convert_encoding($header, 'ISO-8859-15', 'UTF-8');
        }, $headers);
        $headerLine = implode(';', $encodedHeaders) . "\r\n";
        fwrite($file, $headerLine);

        // Données
        foreach ($cooperatives as $cooperative) {
            $row = $this->formatCooperativeRow($cooperative);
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
     * En-têtes des colonnes pour l'export (mêmes colonnes que le fichier CSV existant)
     */
    private function getColumnHeaders()
    {
        return [
            'name',
            'reference',
            'sigle',
            'email',
            'created_year',
            'departement',
            'phone',
            'manager',
            'pos_id',
            'status',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * Formate une ligne de données pour l'export
     */
    private function formatCooperativeRow($cooperative)
    {
        // Dates
        $dateCreation = $cooperative->created_at
            ? Carbon::parse($cooperative->created_at)->format('Y-m-d H:i:s.000')
            : '';
        $dateModification = $cooperative->updated_at
            ? Carbon::parse($cooperative->updated_at)->format('Y-m-d H:i:s.000')
            : '';

        return [
            $cooperative->name ?? '',
            $cooperative->reference ?? '',
            $cooperative->sigle ?? '',
            $cooperative->email ?? '',
            $cooperative->created_year ?? '',
            $cooperative->departement ?? '',
            $cooperative->phone ?? '',
            $cooperative->manager ?? '',
            $cooperative->pos_id ?? '',
            $cooperative->status ?? 1,
            $dateCreation,
            $dateModification,
        ];
    }

    /**
     * Génère un nom de fichier unique
     */
    private function generateFilename($format)
    {
        $timestamp = now()->format('d_m_Y');

        return "agribusinesses_{$timestamp}.csv";
    }
}
