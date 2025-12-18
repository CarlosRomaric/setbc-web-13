<?php

namespace App\Http\Livewire\Purchase;

use App\Models\Year;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Depotvente;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Livewire\Component;

class PurchaseEvolutionChart extends Component
{
    public function render()
    {
        return view('livewire.purchase.purchase-evolution-chart');
    }

    public function getEvolutionData()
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

        // Types d'achats basés sur le fichier origin.blade.php
        $typesAchats = [
            'PAIEMENT_EFFECTUE' => 'PAIEMENT EFFECTUÉ',
            'DEPOT_VENTE' => 'DEPOT VENTE',
            'VENTE_DIRECTE' => 'VENTE DIRECTE',
            'PAIEMENT_NON_EFFECTUE' => 'PAIEMENT NON EFFECTUÉ'
        ];

        // Initialiser les données pour chaque mois
        $monthlyWeights = [];
        foreach ($typesAchats as $type => $label) {
            $monthlyWeights[$type] = array_fill(1, 12, 0);
        }

        // Récupérer les données par mois pour chaque type d'achat
        $monthlyData = DB::table('purchases')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->leftJoin('depotventes', function($join) {
                $join->on('purchases.id', '=', 'depotventes.purchase_id');
            })
            ->leftJoin('paiement_failed', function($join) {
                $join->on('purchases.reference', '=', 'paiement_failed.reference');
            })
            ->select(
                DB::raw('MONTH(purchases.created_at) as month'),
                DB::raw('YEAR(purchases.created_at) as year'),
                DB::raw("CASE
                    WHEN depotventes.id IS NOT NULL AND purchases.status = 'PAYE' THEN 'DEPOT_VENTE'
                    WHEN depotventes.id IS NOT NULL AND (purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '') THEN 'PAIEMENT_NON_EFFECTUE'
                    WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
                    WHEN paiement_failed.id IS NOT NULL AND purchases.status = 'IMPAYE' THEN 'VENTE_DIRECTE'
                    WHEN purchases.status = 'IMPAYE' THEN 'PAIEMENT_NON_EFFECTUE'
                    ELSE 'VENTE_DIRECTE'
                END as type_achat"),
                DB::raw('SUM(purchase_items.weight) / 1000 as total_weight')
            )
            ->where('purchases.year_id', $currentYear->id)
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->groupBy(DB::raw('YEAR(purchases.created_at)'), DB::raw('MONTH(purchases.created_at)'), DB::raw("CASE
                WHEN depotventes.id IS NOT NULL AND purchases.status = 'PAYE' THEN 'DEPOT_VENTE'
                WHEN depotventes.id IS NOT NULL AND (purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '') THEN 'PAIEMENT_NON_EFFECTUE'
                WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
                WHEN paiement_failed.id IS NOT NULL AND purchases.status = 'IMPAYE' THEN 'VENTE_DIRECTE'
                WHEN purchases.status = 'IMPAYE' THEN 'PAIEMENT_NON_EFFECTUE'
                ELSE 'VENTE_DIRECTE'
            END"))
            ->orderBy(DB::raw('YEAR(purchases.created_at)'), 'ASC')
            ->orderBy(DB::raw('MONTH(purchases.created_at)'), 'ASC')
            ->get();

        // Remplir les données réelles
        foreach ($monthlyData as $row) {
            $month = $row->month;
            $type = $row->type_achat;
            if (isset($monthlyWeights[$type])) {
                $monthlyWeights[$type][$month] = round($row->total_weight, 3);
            }
        }

        // Labels pour les mois
        $labels = [];
        for ($i = 1; $i <= 12; $i++) {
            $labels[$i] = Carbon::create()->month($i)->format('M');
        }

        // Préparer les datasets pour le graphique
        $datasets = [];
        $colors = [
            'PAIEMENT_EFFECTUE' => ['bg' => 'rgba(75, 192, 192, 0.2)', 'border' => 'rgba(75, 192, 192, 1)'],
            'DEPOT_VENTE' => ['bg' => 'rgba(255, 206, 86, 0.2)', 'border' => 'rgba(255, 206, 86, 1)'],
            'VENTE_DIRECTE' => ['bg' => 'rgba(54, 162, 235, 0.2)', 'border' => 'rgba(54, 162, 235, 1)'],
            'PAIEMENT_NON_EFFECTUE' => ['bg' => 'rgba(255, 99, 132, 0.2)', 'border' => 'rgba(255, 99, 132, 1)']
        ];

        foreach ($typesAchats as $type => $label) {
            if (isset($colors[$type])) {
                $datasets[] = [
                    'label' => $label,
                    'data' => array_values($monthlyWeights[$type]),
                    'backgroundColor' => $colors[$type]['bg'],
                    'borderColor' => $colors[$type]['border'],
                    'borderWidth' => 2,
                    'tension' => 0.1
                ];
            }
        }

        // Préparer les données pour le graphique
        $chartData = [
            'labels' => array_values($labels),
            'datasets' => $datasets,
            'period' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d'),
                'campaign_name' => $currentYear->name . ' ' . $currentYear->type
            ]
        ];

        return $chartData;
    }
}