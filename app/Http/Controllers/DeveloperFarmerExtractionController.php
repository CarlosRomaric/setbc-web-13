<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Delegation;
use App\Models\Agribusiness;
use App\Models\Farmer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DeveloperFarmerExtractionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Affiche la page d'extraction des producteurs pré-enregistrés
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

        return view('developer.farmer-extraction.index', compact('delegations', 'agribusinesses'));
    }

    /**
     * Exporte les données des producteurs pré-enregistrés selon les filtres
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
                'period_filter' => 'nullable|in:all,period',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'export_format' => 'nullable|in:csv',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $messages = collect($e->errors())->flatten()->implode(', ');
            return response()->json([
                'success' => false,
                'error' => 'Erreur de validation: ' . $messages
            ], 422);
        }

        // Vérifier que si extraction_type = cooperative, l'agribusiness_id est fourni
        if ($validated['extraction_type'] === 'cooperative' && empty($validated['agribusiness_id'])) {
            return response()->json([
                'success' => false,
                'error' => 'La coopérative est obligatoire pour une extraction par coopérative.'
            ], 422);
        }

        // Vérifier que si extraction_type = delegation, le delegation_id est fourni
        if ($validated['extraction_type'] === 'delegation' && empty($validated['delegation_id'])) {
            return response()->json([
                'success' => false,
                'error' => 'La délégation est obligatoire pour une extraction par délégation.'
            ], 422);
        }

        // Si filtre par période activé, les deux dates sont obligatoires
        if (($validated['period_filter'] ?? 'all') === 'period') {
            if (empty($validated['start_date']) || empty($validated['end_date'])) {
                return response()->json([
                    'success' => false,
                    'error' => 'Les dates de début et de fin sont obligatoires pour un filtre par période.'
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
                'error' => 'Aucun producteur pré-enregistré trouvé avec ces critères.'
            ], 404);
        }

        // Récupérer les données
        $farmers = $query->limit($maxExport)->get();

        // Générer le fichier
        $filename = $this->generateFilename($format);

        try {
            $this->exportToCsv($farmers, $filename);

            // Retourner une réponse JSON pour AJAX
            return response()->json([
                'success' => true,
                'filename' => $filename,
                'count' => $count,
                'message' => "Export de {$count} producteurs pré-enregistrés réussi !"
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
        // Commencer avec Farmer - uniquement les producteurs pré-enregistrés (kyc = -2)
        $query = Farmer::where('kyc', '-2')
            ->with([
                'agribusiness',
                'delegationRegional',
                'departementRelation',
                'buyer'
            ]);

        // Filtre par coopérative
        if ($filters['extraction_type'] === 'cooperative' && !empty($filters['agribusiness_id'])) {
            $query->where('agribusiness_id', $filters['agribusiness_id']);
        }

        // Filtre par délégation
        if ($filters['extraction_type'] === 'delegation' && !empty($filters['delegation_id'])) {
            $delegationName = Delegation::where('id', $filters['delegation_id'])->value('delegation_name');
            if ($delegationName) {
                $query->where('delegation', $delegationName);
            }
        }

        // Filtre par période sur la date d'enregistrement (farmers.created_at)
        if (($filters['period_filter'] ?? 'all') === 'period') {
            if (!empty($filters['start_date'])) {
                $query->where('farmers.created_at', '>=', $filters['start_date']);
            }
            if (!empty($filters['end_date'])) {
                $query->where('farmers.created_at', '<=', $filters['end_date'] . ' 23:59:59');
            }
        }

        // Ordonner par date de création décroissante
        $query->orderBy('created_at', 'desc');

        return $query;
    }

    /**
     * Exporte en CSV
     */
    private function exportToCsv($farmers, $filename)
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
        foreach ($farmers as $farmer) {
            try {
                $row = $this->formatFarmerRow($farmer);
            } catch (\Exception $e) {
                Log::warning('Farmer extraction: skipping farmer due to formatting error', [
                    'farmer_id' => $farmer->id ?? null,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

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
     * En-têtes des colonnes pour l'export
     */
    private function getColumnHeaders()
    {
        return [
            'nom',
            'prénom',
            'civilité',
            'téléphone',
            'sous-préfecture',
            'lieu de naissance',
            'lieu de résidence',
            'date de naissance',
            'délégation',
            'département',
            'coopérative',
            'sigle',
            'date de création',
            'date de modification',
        ];
    }

    /**
     * Formate une ligne de données pour l'export
     */
    private function formatFarmerRow($farmer)
    {
        // Lire les valeurs brutes pour contourner les accesseurs du modèle
        // qui appellent Carbon::parse() et lèvent une exception si la date est corrompue
        $birthday = $this->safeParseDate($farmer->getRawOriginal('birthday'), 'Y-m-d');
        $dateCreation = $this->safeParseDate($farmer->getRawOriginal('created_at'), 'Y-m-d H:i:s.000');
        $dateModification = $this->safeParseDate($farmer->getRawOriginal('updated_at'), 'Y-m-d H:i:s.000');

        // Coopérative
        $agribusinessName = $farmer->agribusiness ? $farmer->agribusiness->name : '';
        $agribusinessSigle = $farmer->agribusiness ? ($farmer->agribusiness->sigle ?? '') : '';

        return [
            $farmer->lastname ?? '',
            $farmer->firstname ?? '',
            $farmer->civility ?? '',
            $farmer->phone ?? '',
            $farmer->sub_prefecture ?? '',
            $farmer->birth_place ?? '',
            $farmer->residence ?? '',
            $birthday,
            $farmer->delegation ?? '',
            $farmer->departement ?? '',
            $agribusinessName,
            $agribusinessSigle,
            $dateCreation,
            $dateModification,
        ];
    }

    /**
     * Parse une date de manière sûre, retourne '' si la valeur est vide ou invalide
     */
    private function safeParseDate($rawValue, $format)
    {
        if (empty($rawValue)) {
            return '';
        }

        // Cas explicites de dates corrompues fréquentes en base
        if (in_array($rawValue, ['0000-00-00', '0000-00-00 00:00:00'], true)) {
            return '';
        }

        try {
            return Carbon::parse($rawValue)->format($format);
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Génère un nom de fichier unique
     */
    private function generateFilename($format)
    {
        $timestamp = now()->format('d_m_Y');

        return "farmers_preregistered_{$timestamp}.csv";
    }
}
