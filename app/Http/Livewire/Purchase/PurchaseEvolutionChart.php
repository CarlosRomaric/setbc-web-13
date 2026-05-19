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
        // Récupérer TOUTES les campagnes actives (Cacao + Café)
        $activeYears = Year::where('state', 1)->get();

        if ($activeYears->isEmpty()) {
            $this->chartData = ['error' => 'Aucune campagne active trouvée'];
            return;
        }

        $activeYearIds = $activeYears->pluck('id')->toArray();

        // Utiliser la plage la plus large parmi toutes les campagnes actives
        $startDate = Carbon::parse($activeYears->min('year_start_at'));
        $endDate = Carbon::parse($activeYears->max('year_end_at'));

        // Campagne principale pour l'affichage
        $currentYear = $activeYears->first();

        // Générer la liste des mois dans la période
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

        // Types d'achats
        $typesAchats = [
            'PAIEMENT_EFFECTUE' => 'PAIEMENT EFFECTUÉ',
            'CHARGEMENTS' => 'CHARGEMENTS',
            'DEPOT_VENTE_NON_REGLE' => 'DEPOT VENTE NON RÉGLÉ',
            'PAIEMENT_EN_ATTENTE' => 'PAIEMENT EN ATTENTE'
        ];

        // Initialiser les données pour chaque mois
        $monthlyWeights = [];
        foreach ($typesAchats as $type => $label) {
            $monthlyWeights[$type] = array_fill(0, $numberOfMonths, 0);
        }

        // Récupérer l'utilisateur connecté
        $user = auth()->user();

        // Déterminer le filtre coopérative :
        // 1. Session agribusiness_id (admin visualisant une coopérative spécifique)
        // 2. Sinon, agribusiness_id de l'utilisateur connecté
        $agribusinessId = session('agribusiness_id') ?? null;

        // Requête achats — filtre par TOUTES les années actives (sans whereBetween,
        // cohérent avec les calculs de stocks)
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
                    WHEN depotventes.id IS NOT NULL AND depotventes.status = 0 THEN 'DEPOT_VENTE_NON_REGLE'
                    WHEN depotventes.id IS NOT NULL AND depotventes.status = 1 THEN 'PAIEMENT_EFFECTUE'
                    WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
                    WHEN purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '' THEN 'PAIEMENT_EN_ATTENTE'
                    ELSE 'PAIEMENT_EN_ATTENTE'
                END as type_achat"),
                DB::raw('SUM(purchase_items.weight) / 1000.0 as total_weight')
            )
            ->whereIn('purchases.year_id', $activeYearIds);

        // Filtre coopérative
        if ($agribusinessId) {
            $query->where('users.agribusiness_id', $agribusinessId);
        } elseif (!$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent() && $user->agribusiness_id) {
            $query->where('users.agribusiness_id', $user->agribusiness_id);
        }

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

        // Requête chargements — filtre par TOUTES les années actives
        $chargementQuery = DB::table('chargements')
            ->join('chargement_items', 'chargements.id', '=', 'chargement_items.chargement_id')
            ->join('users', 'chargements.user_id', '=', 'users.id')
            ->select(
                DB::raw('MONTH(chargements.created_at) as month'),
                DB::raw('YEAR(chargements.created_at) as year'),
                DB::raw("'CHARGEMENTS' as type_achat"),
                DB::raw('SUM(chargement_items.weight) / 1000.0 as total_weight')
            )
            ->whereIn('chargements.year_id', $activeYearIds);

        if ($agribusinessId) {
            $chargementQuery->where('users.agribusiness_id', $agribusinessId);
        } elseif (!$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent() && $user->agribusiness_id) {
            $chargementQuery->where('users.agribusiness_id', $user->agribusiness_id);
        }

        $chargementData = $chargementQuery
            ->groupBy(DB::raw('YEAR(chargements.created_at)'), DB::raw('MONTH(chargements.created_at)'))
            ->orderBy(DB::raw('YEAR(chargements.created_at)'), 'ASC')
            ->orderBy(DB::raw('MONTH(chargements.created_at)'), 'ASC')
            ->get();

        // Fusionner les données
        foreach ($chargementData as $row) {
            $monthlyData->push($row);
        }

        // Remplir les données avec mapping dynamique des mois
        foreach ($monthlyData as $row) {
            $monthNumber = $row->month;
            $type = $row->type_achat;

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

        Log::info('Campagnes actives:', ['ids' => $activeYearIds]);
        Log::info('Période de campagne:', ['start' => $startDate, 'end' => $endDate]);
        Log::info('Mois dynamiques:', $monthsInPeriod);
        Log::info('Monthly Weights (corrigé):', $monthlyWeights);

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
