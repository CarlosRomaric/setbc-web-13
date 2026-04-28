<?php

namespace App\Http\Livewire\Purchase;

use App\Models\Depotvente;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Year;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Log;

class PurchaseEvolutionChart extends Component
{
    public $chartData = [];

    public function mount()
    {
        $this->loadChartData();
    }

   public function loadChartData()
    {
        // Récupérer la campagne en cours (année avec state = 1)
        $currentYear = Year::where('state', 1)->first();

        if (!$currentYear) {
            $this->chartData = ['error' => 'Aucune campagne active trouvée'];
            return;
        }

        // Définir la période de la campagne
        $startDate = Carbon::parse($currentYear->year_start_at);
        $endDate = Carbon::parse($currentYear->year_end_at);

        // 🔥 NOUVEAU : Générer la liste des mois dans la période
        $monthsInPeriod = [];
        $currentMonth = $startDate->copy()->startOfMonth();
        $endMonth = $endDate->copy()->startOfMonth();

        while ($currentMonth <= $endMonth) {
            $monthsInPeriod[] = [
                'number' => $currentMonth->month,
                'label'  => [
                    ucfirst($currentMonth->locale('fr')->isoFormat('MMMM')),
                    (string) $currentMonth->year,
                ],
                'year' => $currentMonth->year
            ];
            $currentMonth->addMonth();
        }

        $numberOfMonths = count($monthsInPeriod);
        $dynamicLabels = array_column($monthsInPeriod, 'label');

        // Types d'achats mis à jour
        $typesAchats = [
            'PAIEMENT_EFFECTUE' => 'PAIEMENT EFFECTUÉ',
            'CHARGEMENTS' => 'CHARGEMENTS',
            'DEPOT_VENTE_NON_REGLE' => 'DEPOT VENTE NON RÉGLÉ',
            'PAIEMENT_EN_ATTENTE' => 'PAIEMENT EN ATTENTE'
        ];

        // Initialiser les données pour chaque mois (DYNAMIQUE selon le nombre de mois)
        $monthlyWeights = [];
        foreach ($typesAchats as $type => $label) {
            $monthlyWeights[$type] = array_fill(0, $numberOfMonths, 0);
        }

        // Récupérer l'utilisateur connecté
        $user = auth()->user();

        // Récupérer les données par mois pour chaque type d'achat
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
                    -- DÉPOT VENTE NON RÉGLÉ : quand depotventes existe ET depotventes.status = 0
                    WHEN depotventes.id IS NOT NULL AND depotventes.status = 0 THEN 'DEPOT_VENTE_NON_REGLE'

                    -- DÉPOT VENTE RÉGLÉ (PAYÉ) : quand depotventes existe ET depotventes.status = 1
                    WHEN depotventes.id IS NOT NULL AND depotventes.status = 1 THEN 'PAIEMENT_EFFECTUE'

                    -- PAIEMENT EFFECTUÉ (sans dépôt vente) : quand purchases.status = 'PAYE'
                    WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'

                    -- PAIEMENT EN ATTENTE : quand purchases.status = 'IMPAYE' ou NULL
                    WHEN purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '' THEN 'PAIEMENT_EN_ATTENTE'

                    ELSE 'PAIEMENT_EN_ATTENTE'
                END as type_achat"),
                DB::raw('SUM(purchase_items.weight) / 1000.0 as total_weight')
            )
            ->where('purchases.year_id', $currentYear->id)
            ->whereBetween('purchases.created_at', [$startDate, $endDate]);

        // Filtrer par coopérative
        if (!$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent() && $user->agribusiness_id) {
            $query->where('users.agribusiness_id', $user->agribusiness_id);
        }

        // Clause WHERE qui inclut correctement tous les cas
        $monthlyData = $query->where(function($q) {
                $q->whereNull('depotventes.id')
                ->orWhere('depotventes.status', 0)
                ->orWhere('depotventes.status', 1);
            })
            ->groupBy(
                DB::raw('YEAR(purchases.created_at)'),
                DB::raw('MONTH(purchases.created_at)'),
                DB::raw("CASE
                    WHEN depotventes.id IS NOT NULL AND depotventes.status = 0 THEN 'DEPOT_VENTE_NON_REGLE'
                    WHEN depotventes.id IS NOT NULL AND depotventes.status = 1 THEN 'PAIEMENT_EFFECTUE'
                    WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
                    WHEN purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '' THEN 'PAIEMENT_EN_ATTENTE'
                    ELSE 'PAIEMENT_EN_ATTENTE'
                END")
            )
            ->orderBy(DB::raw('YEAR(purchases.created_at)'), 'ASC')
            ->orderBy(DB::raw('MONTH(purchases.created_at)'), 'ASC')
            ->get();

        // Récupérer les données des chargements
        $chargementQuery = DB::table('chargements')
            ->join('chargement_items', 'chargements.id', '=', 'chargement_items.chargement_id')
            ->join('users', 'chargements.user_id', '=', 'users.id')
            ->select(
                DB::raw('MONTH(chargements.created_at) as month'),
                DB::raw('YEAR(chargements.created_at) as year'),
                DB::raw("'CHARGEMENTS' as type_achat"),
                DB::raw('SUM(chargement_items.weight) / 1000.0 as total_weight')
            )
            ->where('chargements.year_id', $currentYear->id)
            ->whereBetween('chargements.created_at', [$startDate, $endDate]);

        if (!$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent() && $user->agribusiness_id) {
            $chargementQuery->where('users.agribusiness_id', $user->agribusiness_id);
        }

        $chargementData = $chargementQuery->groupBy(DB::raw('YEAR(chargements.created_at)'), DB::raw('MONTH(chargements.created_at)'))
            ->orderBy(DB::raw('YEAR(chargements.created_at)'), 'ASC')
            ->orderBy(DB::raw('MONTH(chargements.created_at)'), 'ASC')
            ->get();

        // Fusionner les données
        foreach ($chargementData as $row) {
            $monthlyData->push($row);
        }

        // 🔥 NOUVEAU : Remplir les données réelles avec mapping dynamique
        foreach ($monthlyData as $row) {
            $monthNumber = $row->month;
            $type = $row->type_achat;

            // Trouver l'index correspondant dans notre tableau de mois
            $index = null;
            foreach ($monthsInPeriod as $i => $monthInfo) {
                if ($monthInfo['number'] == $monthNumber && $monthInfo['year'] == $row->year) {
                    $index = $i;
                    break;
                }
            }

            if ($index !== null && isset($monthlyWeights[$type])) {
                $monthlyWeights[$type][$index] = round($row->total_weight, 3);
            }
        }

        // Debug : Afficher les données collectées
        Log::info('Période de campagne:', ['start' => $startDate, 'end' => $endDate]);
        Log::info('Mois dynamiques:', $monthsInPeriod);
        Log::info('Monthly Weights (corrigé):', $monthlyWeights);

        // 🔥 NOUVEAU : Utiliser les labels DYNAMIQUES au lieu des 12 mois fixes
        $labels = $dynamicLabels;

        $colors = [
            'PAIEMENT_EFFECTUE' => ['bg' => 'rgba(75, 192, 192, 0.2)', 'border' => 'rgba(75, 192, 192, 1)'],
            'CHARGEMENTS' => ['bg' => 'rgba(255, 206, 86, 0.2)', 'border' => 'rgba(255, 206, 86, 1)'],
            'DEPOT_VENTE_NON_REGLE' => ['bg' => 'rgba(255, 159, 64, 0.2)', 'border' => 'rgba(255, 159, 64, 1)'],
            'PAIEMENT_EN_ATTENTE' => ['bg' => 'rgba(153, 102, 255, 0.2)', 'border' => 'rgba(153, 102, 255, 1)']
        ];

        $datasets = [];
        foreach ($typesAchats as $type => $label) {
            if (isset($colors[$type])) {
                $datasets[] = [
                    'label' => $label,
                    'data' => array_values($monthlyWeights[$type]),
                    'backgroundColor' => $colors[$type]['bg'],
                    'borderColor' => $colors[$type]['border'],
                    'borderWidth' => 2,
                    'tension' => 0.1,
                    'fill' => false,
                    'pointBackgroundColor' => $colors[$type]['bg'],
                    'pointBorderColor' => $colors[$type]['border']
                ];
            }
        }

        // Préparer les données pour chaque type individuel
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
                            'fill' => false,
                            'pointBackgroundColor' => $colors[$type]['bg'],
                            'pointBorderColor' => $colors[$type]['border']
                        ]]
                    ]
                ];
            }
        }

        $this->chartData = [
            'labels' => array_values($labels),
            'datasets' => $datasets,
            'individual_charts' => $individualCharts,
            'period' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d'),
                'campaign_name' => ($currentYear->name ?? '') . ' ' . ($currentYear->type ?? '')
            ],
            'tabs' => $typesAchats
        ];
    }

    public function render()
    {
        return view('livewire.purchase.purchase-evolution-chart');
    }
}
