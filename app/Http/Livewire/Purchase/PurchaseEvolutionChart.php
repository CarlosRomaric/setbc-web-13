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

        // Types d'achats mis à jour - suppression de 'Paiement Non effectué' et 'Vente directe'
        // Remplacement du graphe 'Dépôt vente' par 'Chargements' - garder 'Dépôt vente non réglé'
        $typesAchats = [
            'PAIEMENT_EFFECTUE' => 'PAIEMENT EFFECTUÉ',
            'CHARGEMENTS' => 'CHARGEMENTS',
            'DEPOT_VENTE_NON_REGLE' => 'DEPOT VENTE NON RÉGLÉ',
            'PAIEMENT_EN_ATTENTE' => 'PAIEMENT EN ATTENTE'
        ];

        // Initialiser les données pour chaque mois
        $monthlyWeights = [];
        foreach ($typesAchats as $type => $label) {
            $monthlyWeights[$type] = array_fill(1, 12, 0);
        }

        // Récupérer l'utilisateur connecté
        $user = auth()->user();

        // Récupérer les données par mois pour chaque type d'achat (sauf CHARGEMENTS qui viendra des données de chargements)
        $query = DB::table('purchases')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->leftJoin('depotventes', function($join) {
                $join->on('purchases.id', '=', 'depotventes.purchase_id');
            })
            ->select(
                DB::raw('MONTH(purchases.created_at) as month'),
                DB::raw('YEAR(purchases.created_at) as year'),
                DB::raw("CASE
                    WHEN depotventes.id IS NOT NULL AND (purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '') THEN 'DEPOT_VENTE_NON_REGLE'
                    WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
                    WHEN purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '' THEN 'PAIEMENT_EN_ATTENTE'
                    ELSE 'PAIEMENT_EN_ATTENTE'
                END as type_achat"),
                DB::raw('SUM(purchase_items.weight) / 1000 as total_weight')
            )
            ->where('purchases.year_id', $currentYear->id)
            ->whereBetween('purchases.created_at', [$startDate, $endDate]);

        // Filtrer par coopérative si l'utilisateur n'est pas admin/developer/panelys
        if (!$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent() && $user->agribusiness_id) {
            $query->where('users.agribusiness_id', $user->agribusiness_id);
        }

        $monthlyData = $query->where(function($q) {
                $q->whereNull('depotventes.id') // Exclure les dépôts vente pour les autres types
                  ->orWhere(function($query) {
                      $query->whereNotNull('depotventes.id')
                            ->where(function($subQuery) {
                                $subQuery->where('purchases.status', '!=', 'PAYE')
                                         ->orWhere('purchases.status', null);
                            });
                  });
            })
            ->groupBy(DB::raw('YEAR(purchases.created_at)'), DB::raw('MONTH(purchases.created_at)'), DB::raw("CASE
                WHEN depotventes.id IS NOT NULL AND (purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '') THEN 'DEPOT_VENTE_NON_REGLE'
                WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
                WHEN purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '' THEN 'PAIEMENT_EN_ATTENTE'
                ELSE 'PAIEMENT_EN_ATTENTE'
            END"))
            ->orderBy(DB::raw('YEAR(purchases.created_at)'), 'ASC')
            ->orderBy(DB::raw('MONTH(purchases.created_at)'), 'ASC')
            ->get();

        // Récupérer les données des chargements pour le type CHARGEMENTS
        $chargementQuery = DB::table('chargements')
            ->join('chargement_items', 'chargements.id', '=', 'chargement_items.chargement_id')
            ->join('users', 'chargements.user_id', '=', 'users.id')
            ->select(
                DB::raw('MONTH(chargements.created_at) as month'),
                DB::raw('YEAR(chargements.created_at) as year'),
                DB::raw("'CHARGEMENTS' as type_achat"),
                DB::raw('SUM(chargement_items.weight) / 1000 as total_weight')
            )
            ->where('chargements.year_id', $currentYear->id)
            ->whereBetween('chargements.created_at', [$startDate, $endDate]);

        // Filtrer par coopérative si l'utilisateur n'est pas admin/developer/panelys
        if (!$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent() && $user->agribusiness_id) {
            $chargementQuery->where('users.agribusiness_id', $user->agribusiness_id);
        }

        $chargementData = $chargementQuery->groupBy(DB::raw('YEAR(chargements.created_at)'), DB::raw('MONTH(chargements.created_at)'))
            ->orderBy(DB::raw('YEAR(chargements.created_at)'), 'ASC')
            ->orderBy(DB::raw('MONTH(chargements.created_at)'), 'ASC')
            ->get();

        // Fusionner les données des chargements avec les autres données
        foreach ($chargementData as $row) {
            $monthlyData->push($row);
        }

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

        $labels = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'];

        // for ($i = 1; $i <= 12; $i++) {
        //     $labels[$i] = Carbon::create()->month($i)->format('M');
        // }

        // Préparer les datasets pour le graphique
        $datasets = [];
        $colors = [
            'PAIEMENT_EFFECTUE' => ['bg' => 'rgba(75, 192, 192, 0.2)', 'border' => 'rgba(75, 192, 192, 1)'],
            'CHARGEMENTS' => ['bg' => 'rgba(255, 206, 86, 0.2)', 'border' => 'rgba(255, 206, 86, 1)'],
            'DEPOT_VENTE_NON_REGLE' => ['bg' => 'rgba(255, 159, 64, 0.2)', 'border' => 'rgba(255, 159, 64, 1)'],
            'PAIEMENT_EN_ATTENTE' => ['bg' => 'rgba(153, 102, 255, 0.2)', 'border' => 'rgba(153, 102, 255, 1)']
        ];

        foreach ($typesAchats as $type => $label) {
            if (isset($colors[$type])) {
                $datasets[] = [
                    'label' => $label,
                    'data' => array_values($monthlyWeights[$type]),
                    'backgroundColor' => $colors[$type]['bg'],
                    'borderColor' => $colors[$type]['border'],
                    'borderWidth' => 2,
                    'tension' => 0.1,
                    'fill' => false, // Ne pas remplir l'aire sous la courbe
                    'pointBackgroundColor' => $colors[$type]['bg'], // Utiliser la couleur de fond pour les points
                    'pointBorderColor' => $colors[$type]['border']  // Utiliser la couleur de bord pour les points
                ];
            }
        }

        // Préparer les données pour chaque type d'achat individuel
        $individualCharts = [];
        foreach ($typesAchats as $type => $label) {
            if (isset($colors[$type])) {
                $individualCharts[$type] = [
                    'label' => $label,
                    'data' => [
                        'labels' => array_values($labels),
                        'datasets' => [[
                            'label' => $label,
                            'data' => array_values($monthlyWeights[$type]),
                            'backgroundColor' => $colors[$type]['bg'],
                            'borderColor' => $colors[$type]['border'],
                            'borderWidth' => 2,
                            'tension' => 0.1,
                            'fill' => false, // Ne pas remplir l'aire sous la courbe
                            'pointBackgroundColor' => $colors[$type]['bg'], // Utiliser la couleur de fond pour les points
                            'pointBorderColor' => $colors[$type]['border']  // Utiliser la couleur de bord pour les points
                        ]]
                    ]
                ];
            }
        }

        // Préparer les données pour le graphique
        $chartData = [
            'labels' => array_values($labels),
            'datasets' => $datasets,
            'individual_charts' => $individualCharts,
            'period' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d'),
                'campaign_name' => $currentYear->name . ' ' . $currentYear->type
            ],
            'tabs' => $typesAchats
        ];

        return $chartData;
    }
}
