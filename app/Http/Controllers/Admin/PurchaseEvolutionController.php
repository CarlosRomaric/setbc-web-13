<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PurchaseEvolutionController extends Controller
{
    /**
     * Retourne les données pour la courbe d'évolution des types d'achat
     */
    public function getPurchaseEvolution()
    {
        // Récupérer la campagne en cours (année avec state = 1)
        $currentYear = Year::where('state', 1)->first();

        if (!$currentYear) {
            return response()->json([
                'error' => 'Aucune campagne active trouvée'
            ], 404);
        }

        // Définir la période de la campagne
        $startDate = Carbon::parse($currentYear->year_start_at);
        $endDate = Carbon::parse($currentYear->year_end_at);

        // Récupérer les données par mois pour chaque type d'achat
        $monthlyData = DB::table('purchases')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->select(
                DB::raw('MONTH(purchases.created_at) as month'),
                DB::raw('YEAR(purchases.created_at) as year'),
                'purchases.origin',
                DB::raw('SUM(purchase_items.weight) / 1000 as total_weight'),
                DB::raw('COUNT(purchases.id) as purchase_count'),
                DB::raw('SUM(purchase_items.amount) as total_amount')
            )
            ->where('purchases.year_id', $currentYear->id)
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->groupBy(DB::raw('YEAR(purchases.created_at)'), DB::raw('MONTH(purchases.created_at)'), 'purchases.origin')
            ->orderBy(DB::raw('YEAR(purchases.created_at)'), 'ASC')
            ->orderBy(DB::raw('MONTH(purchases.created_at)'), 'ASC')
            ->get();

        // Regrouper les données par type d'achat
        $dataByOrigin = [
            'ONLINE' => [],
            'OFFLINE' => []
        ];

        // Labels pour les mois
        $labels = [];
        for ($i = 1; $i <= 12; $i++) {
            $labels[$i] = Carbon::create()->month($i)->format('M');
        }

        // Initialiser les données pour chaque mois
        $monthlyWeights = [
            'ONLINE' => array_fill(1, 12, 0),
            'OFFLINE' => array_fill(1, 12, 0)
        ];

        // Remplir les données réelles
        foreach ($monthlyData as $row) {
            $month = $row->month;
            $origin = $row->origin;
            $monthlyWeights[$origin][$month] = round($row->total_weight, 3);
        }

        // Préparer les données pour le graphique
        $chartData = [
            'labels' => array_values($labels),
            'datasets' => [
                [
                    'label' => 'ACHATS EN LIGNE',
                    'data' => array_values($monthlyWeights['ONLINE']),
                    'backgroundColor' => 'rgba(54, 162, 235, 0.2)',
                    'borderColor' => 'rgba(54, 162, 235, 1)',
                    'borderWidth' => 2,
                    'tension' => 0.1
                ],
                [
                    'label' => 'ACHATS HORS LIGNE',
                    'data' => array_values($monthlyWeights['OFFLINE']),
                    'backgroundColor' => 'rgba(255, 99, 132, 0.2)',
                    'borderColor' => 'rgba(255, 99, 132, 1)',
                    'borderWidth' => 2,
                    'tension' => 0.1
                ]
            ],
            'period' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d'),
                'campaign_name' => $currentYear->name . ' ' . $currentYear->type
            ]
        ];

        return response()->json($chartData);
    }

    /**
     * Affiche la page de visualisation
     */
    public function showEvolutionChart()
    {
        return view('backend.purchase.evolution');
    }

    /**
     * Retourne uniquement les données brutes pour les autres usages
     */
    public function getRawData()
    {
        $chartComponent = new \App\Http\Livewire\Purchase\PurchaseEvolutionChart();
        return response()->json($chartComponent->getEvolutionData());
    }
}