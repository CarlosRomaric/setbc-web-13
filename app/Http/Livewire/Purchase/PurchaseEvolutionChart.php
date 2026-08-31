<?php

namespace App\Http\Livewire\Purchase;

use App\Models\Depotvente;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\PurchaseItem;
use App\Models\Year;
use App\Support\SpeculationScope;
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
        /**
         * LE GRAPHE SUIT LE SÉLECTEUR « SÉLECTIONNER LE PRODUIT » DU TABLEAU DE BORD.
         *
         * Cacao sélectionné -> campagnes cacao ; café -> campagnes café ;
         * « TOUT » -> toutes. La règle (et le traitement du cas « aucun choix
         * encore fait ») vit dans SpeculationScope, partagée avec StatsService
         * qui alimente les tuiles de la même page.
         *
         * ⚠️ IL SUFFIT DE RESTREINDRE LES CAMPAGNES ICI. Tout le reste en
         * découle : les bornes de la période, la liste des mois affichés en
         * abscisse, et la requête des achats — qui filtre sur
         * « purchases.year_id IN (ces campagnes) ». Ajouter un second filtre
         * plus bas serait redondant, et surtout ce serait un deuxième endroit
         * à penser à mettre à jour.
         */
        $speculationId = SpeculationScope::fromSession();
        $activeYears = SpeculationScope::activeYears($speculationId);

        if ($activeYears->isEmpty()) {
            // On nomme le produit concerné : « aucune campagne active » tout
            // court laisserait croire à une panne, alors qu'il s'agit le plus
            // souvent d'un produit dont la campagne est simplement close.
            $this->chartData = [
                'error' => 'Aucune campagne active pour ' . $this->speculationLabel($speculationId),
            ];
            return;
        }

        $activeYearIds = $activeYears->pluck('id')->toArray();

        // La plage la plus large parmi les campagnes RETENUES.
        $startDate = $this->borneDeCampagne($activeYears->min('year_start_at'));
        $endDate = $this->borneDeCampagne($activeYears->max('year_end_at'));

        // ⚠️ SANS CE TEST, LE GRAPHE MENT AU LIEU DE SE TAIRE.
        // Une borne inexploitable donnait « aujourd'hui » (voir borneDeCampagne).
        // Les deux bornes valant alors le même jour, la période affichée se
        // réduisait à la date du jour et l'axe ne portait qu'un seul mois — un
        // graphe d'apparence normale, sur un périmètre qui n'existe pas.
        if (is_null($startDate) || is_null($endDate) || $endDate->lt($startDate)) {
            $this->chartData = [
                'error' => 'Les dates de la campagne ne sont pas exploitables pour '
                    . $this->speculationLabel($speculationId)
                    . '. Vérifiez « Début » et « Fin » sur la fiche de la campagne.',
            ];

            return;
        }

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
        // Sous-requête ligne à ligne (mois / année / type_achat par ligne), puis
        // agrégation externe en groupant sur des COLONNES RÉELLES de la table
        // dérivée — et non des alias de SELECT. Seul écrit portable à la fois sur
        // MySQL/MariaDB (ONLY_FULL_GROUP_BY refuse le CASE répété à cause des
        // colonnes depotventes.*) et SQL Server (qui refuse les alias en GROUP BY).
        $inner = DB::table('purchases')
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
                DB::raw('purchase_items.weight as weight')
            )
            ->whereIn('purchases.year_id', $activeYearIds);

        // Filtre coopérative
        if ($agribusinessId) {
            $inner->where('users.agribusiness_id', $agribusinessId);
        } elseif (!$user->isAdmin() && !$user->isDeveloper() && !$user->isPanelysAgent() && $user->agribusiness_id) {
            $inner->where('users.agribusiness_id', $user->agribusiness_id);
        }

        $inner->where(function($q) {
            $q->whereNull('depotventes.id')
              ->orWhere('depotventes.status', 0)
              ->orWhere('depotventes.status', 1);
        });

        $monthlyData = DB::query()->fromSub($inner, 'purchase_rows')
            ->select('year', 'month', 'type_achat', DB::raw('SUM(weight) / 1000.0 as total_weight'))
            ->groupBy('year', 'month', 'type_achat')
            ->orderBy('year', 'ASC')
            ->orderBy('month', 'ASC')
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

                /**
                 * TOUTES les campagnes retenues sont nommées, pas seulement la
                 * première.
                 *
                 * ⚠️ Auparavant : « $activeYears->first() », sans tri. Quand
                 * cacao et café étaient actifs, l'encadré annonçait UNE campagne
                 * pendant que le graphe en agrégeait deux — et laquelle des deux
                 * dépendait de l'ordre renvoyé par le moteur, donc pouvait
                 * différer entre MySQL (local) et SQL Server (QA/PROD).
                 */
                'campaign_name' => $activeYears
                    ->map(fn ($year) => trim(($year->name ?? '')))
                    ->filter()
                    ->implode(' + '),

                // Le produit sélectionné, affiché tel quel : c'est ce qui rend
                // le lien avec le sélecteur vérifiable d'un coup d'œil.
                'speculation_name' => $this->speculationLabel($speculationId),
            ],
            'tabs' => $typesAchats
        ];
    }

    /**
     * Le nom lisible du produit sélectionné, pour l'encadré d'en-tête.
     *
     * On repasse par SpeculationScope::resolve pour que « aucun choix » donne le
     * même produit que celui que le sélecteur affiche comme sélectionné — sans
     * quoi l'en-tête et le menu déroulant se contrediraient.
     */
    private function speculationLabel($speculationId): string
    {
        if ($speculationId === SpeculationScope::ALL) {
            return 'Toutes les spéculations';
        }

        $speculation = Speculation::find(SpeculationScope::resolve($speculationId));

        return $speculation->speculation_name ?? 'Spéculation inconnue';
    }

    /**
     * ========================================================================
     *  LIRE UNE BORNE DE CAMPAGNE SANS SE FAIRE PIÉGER PAR CARBON
     * ========================================================================
     *
     * Carbon::parse() ne refuse presque rien, et ses réponses aux valeurs
     * douteuses ressemblent toutes à des dates valables :
     *
     *     null          -> MAINTENANT
     *     ''            -> MAINTENANT
     *     '2025'        -> AUJOURD'HUI à 20:25   (!)
     *     '0000-00-00'  -> 30 novembre de l'an -1
     *
     * ⚠️ LE PIÈGE DES QUATRE CHIFFRES. « 2025 » n'est pas une année pour PHP :
     * strtotime() y lit un HORAIRE, 20 h 25. Une campagne dont la borne
     * contiendrait juste l'année produirait donc un graphe calé sur le jour même.
     * C'est la forme que produit YearFactory, là où la production stocke une
     * vraie date — ce qui rend le défaut invisible en test.
     *
     * On rend donc null pour tout ce qui n'est pas une date exploitable, et
     * l'appelant le dit à l'écran. Une période absente fait poser une question ;
     * une période fausse se lit et fait décider.
     *
     * @param  mixed  $valeur  la borne telle qu'elle sort de la base
     * @return Carbon|null     null si elle est inexploitable
     */
    private function borneDeCampagne($valeur): ?Carbon
    {
        if (is_null($valeur) || trim((string) $valeur) === '') {
            return null;
        }

        $valeur = trim((string) $valeur);

        // Une suite de chiffres seule ne peut pas être une date : refusée avant
        // que strtotime() n'en fasse un horaire.
        if (preg_match('/^\d{1,4}$/', $valeur)) {
            return null;
        }

        try {
            $date = Carbon::parse($valeur);
        } catch (\Throwable $exception) {
            return null;
        }

        // La « date zéro » de MySQL, qui parse vers l'an -1 sans lever d'erreur.
        return $date->year < 1900 ? null : $date;
    }

    public function render()
    {
        return view('livewire.purchase.purchase-evolution-chart');
    }
}
