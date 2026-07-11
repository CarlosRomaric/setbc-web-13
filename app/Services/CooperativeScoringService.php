<?php

namespace App\Services;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\User;
use Carbon\Carbon;

/**
 * Calcul des KPI et du score des coopératives.
 *
 * Ce service centralise la logique de scoring partagée par les commandes
 * `cooperative:calculate-scoring` (toutes les coops) et
 * `cooperative:calculate-scoring-by-id` (une coop). Chaque commande garde
 * son orchestration et son affichage propres ; le calcul, lui, vit ici.
 */
class CooperativeScoringService
{
    /**
     * Assemble le tableau complet des KPI d'une coopérative (données stockées dans Redis).
     *
     * `activity_calendar` vaut [] par défaut ; chaque commande peut le surcharger
     * via $overrides (les données Telescope sont propres à chaque commande).
     *
     * @param array $overrides Valeurs qui remplacent/complètent le tableau de base.
     */
    public function buildScoringData(Agribusiness $agribusiness, array $overrides = []): array
    {
        return array_merge([
            'agribusiness_id' => $agribusiness->id,
            'agribusiness_reference' => $agribusiness->reference,
            'agribusiness_name' => $agribusiness->name,
            'calculated_at' => Carbon::now()->toIso8601String(),

            // KPIs
            'number_of_transactions' => $this->getNumberOfTransactions($agribusiness),
            'number_of_transaction_days' => $this->getNumberOfTransactionDays($agribusiness),
            'number_of_active_days' => $this->getNumberOfActiveDays($agribusiness),
            'number_of_impacted_farmers' => $this->getNumberOfImpactedFarmers($agribusiness),
            'number_of_received_cards' => $this->getNumberOfReceivedCards($agribusiness),
            'push_payment_ratio' => $this->getPushPaymentRatio($agribusiness),
            'regional_delegation' => $this->getRegionalDelegation($agribusiness),

            // Métriques complémentaires
            'total_amount' => $this->getTotalAmount($agribusiness),
            'total_push_amount' => $this->getTotalPushAmount($agribusiness),
            'total_cash_amount' => $this->getTotalCashAmount($agribusiness),
            'average_transaction_amount' => $this->getAverageTransactionAmount($agribusiness),
            'first_transaction_date' => $this->getFirstTransactionDate($agribusiness),
            'last_transaction_date' => $this->getLastTransactionDate($agribusiness),

            // Calendrier d'activité (Telescope) : surchargé par la commande si besoin.
            'activity_calendar' => [],
        ], $overrides);
    }

    /**
     * Nombre de transactions (achats) réalisées par les délégués de la coopérative.
     */
    public function getNumberOfTransactions(Agribusiness $agribusiness)
    {
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->count();
    }

    /**
     * Nombre de jours distincts où au moins une transaction a eu lieu.
     */
    public function getNumberOfTransactionDays(Agribusiness $agribusiness)
    {
        $dates = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })
        ->selectRaw($this->isSqlServer() ? "CAST(created_at AS DATE) as transaction_date" : "DATE(created_at) as transaction_date")
        ->distinct()
        ->pluck('transaction_date');

        return $dates->count();
    }

    /**
     * Nombre de jours distincts d'activité (transactions + inscriptions d'utilisateurs).
     */
    public function getNumberOfActiveDays(Agribusiness $agribusiness)
    {
        // Jours de transaction par les utilisateurs de la coopérative.
        $purchaseDates = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })
        ->selectRaw($this->isSqlServer() ? "CAST(created_at AS DATE) as activity_date" : "DATE(created_at) as activity_date")
        ->pluck('activity_date');

        // Jours d'inscription/activité des utilisateurs de la coopérative.
        $userDates = User::where('agribusiness_id', $agribusiness->id)
            ->selectRaw($this->isSqlServer() ? "CAST(created_at AS DATE) as activity_date" : "DATE(created_at) as activity_date")
            ->pluck('activity_date');

        // Fusion et dédoublonnage.
        $allDates = $purchaseDates->merge($userDates)->unique();

        return $allDates->count();
    }

    /**
     * Nombre de producteurs distincts ayant fait au moins une transaction avec la coopérative.
     */
    public function getNumberOfImpactedFarmers(Agribusiness $agribusiness)
    {
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })
        ->distinct('farmer_id')
        ->count('farmer_id');
    }

    /**
     * Nombre de cartes reçues (1 si la coopérative a un pos_id, 0 sinon).
     */
    public function getNumberOfReceivedCards(Agribusiness $agribusiness)
    {
        if (!empty($agribusiness->pos_id)) {
            return 1;
        }

        return 0;
    }

    /**
     * Ratio des paiements Push sur le total des paiements.
     */
    public function getPushPaymentRatio(Agribusiness $agribusiness)
    {
        $purchases = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->get();

        if ($purchases->isEmpty()) {
            return null;
        }

        $totalAmount = 0;
        $totalPushAmount = 0;

        foreach ($purchases as $purchase) {
            $purchaseTotal = $purchase->purchaseItems()->sum('amount');
            $totalAmount += $purchaseTotal;

            if ($purchase->amount_push) {
                $totalPushAmount += $purchase->amount_push;
            }
        }

        if ($totalAmount == 0) {
            return null;
        }

        return [
            'ratio' => round(($totalPushAmount / $totalAmount) * 100, 2),
            'total_amount' => $totalAmount,
            'push_amount' => $totalPushAmount,
            'cash_amount' => $totalAmount - $totalPushAmount
        ];
    }

    /**
     * Nom de la délégation régionale de la coopérative.
     */
    public function getRegionalDelegation(Agribusiness $agribusiness)
    {
        if (!$agribusiness->delegation_id) {
            return null;
        }

        $delegation = Delegation::find($agribusiness->delegation_id);

        if (!$delegation) {
            return null;
        }

        return $delegation->delegation_name;
    }

    /**
     * Montant total des transactions.
     */
    public function getTotalAmount(Agribusiness $agribusiness)
    {
        $purchases = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->get();

        $total = 0;
        foreach ($purchases as $purchase) {
            $total += $purchase->purchaseItems()->sum('amount');
        }

        return $total;
    }

    /**
     * Montant total des paiements Push.
     */
    public function getTotalPushAmount(Agribusiness $agribusiness)
    {
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->sum('amount_push');
    }

    /**
     * Montant total des paiements cash.
     */
    public function getTotalCashAmount(Agribusiness $agribusiness)
    {
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->sum('cash_amount');
    }

    /**
     * Montant moyen par transaction (sur les transactions à montant positif).
     */
    public function getAverageTransactionAmount(Agribusiness $agribusiness)
    {
        $purchases = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->get();

        if ($purchases->isEmpty()) {
            return null;
        }

        $total = 0;
        $count = 0;

        foreach ($purchases as $purchase) {
            $purchaseTotal = $purchase->purchaseItems()->sum('amount');
            if ($purchaseTotal > 0) {
                $total += $purchaseTotal;
                $count++;
            }
        }

        return $count > 0 ? round($total / $count, 2) : null;
    }

    /**
     * Date de la première transaction (ISO 8601) ou null.
     */
    public function getFirstTransactionDate(Agribusiness $agribusiness)
    {
        $firstPurchase = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })
        ->orderBy('created_at', 'asc')
        ->first();

        if (!$firstPurchase) {
            return null;
        }

        $createdAt = $firstPurchase->created_at;
        if ($createdAt instanceof \Carbon\Carbon) {
            return $createdAt->toIso8601String();
        }

        return $createdAt;
    }

    /**
     * Date de la dernière transaction (ISO 8601) ou null.
     */
    public function getLastTransactionDate(Agribusiness $agribusiness)
    {
        $lastPurchase = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })
        ->orderBy('created_at', 'desc')
        ->first();

        if (!$lastPurchase) {
            return null;
        }

        $createdAt = $lastPurchase->created_at;
        if ($createdAt instanceof \Carbon\Carbon) {
            return $createdAt->toIso8601String();
        }

        return $createdAt;
    }

    /**
     * Calcule le score pondéré d'une coopérative à partir de ses KPI et des bornes min/max.
     */
    public function calculateScore($data, $minMax)
    {
        // Poids de chaque métrique (total = 100%).
        $weights = [
            'transactions_per_day' => 0.25,  // 25%
            'transaction_days' => 0.20,       // 20%
            'impacted_farmers' => 0.20,       // 20%
            'push_ratio' => 0.20,             // 20%
            'push_amount' => 0.15,            // 15%
        ];

        $scores = [];
        $weightedScore = 0;

        // Transactions par jour.
        $transactionDays = $data['number_of_transaction_days'] ?? 1;
        $transactionsPerDay = $transactionDays > 0 ?
            ($data['number_of_transactions'] ?? 0) / $transactionDays : 0;

        $scores['transactions_per_day'] = $this->normalize(
            $transactionsPerDay,
            $minMax['transactions_per_day']['min'],
            $minMax['transactions_per_day']['max']
        ) * 100;

        $scores['transaction_days'] = $this->normalize(
            $data['number_of_transaction_days'] ?? 0,
            $minMax['transaction_days']['min'],
            $minMax['transaction_days']['max']
        ) * 100;

        $scores['impacted_farmers'] = $this->normalize(
            $data['number_of_impacted_farmers'] ?? 0,
            $minMax['impacted_farmers']['min'],
            $minMax['impacted_farmers']['max']
        ) * 100;

        // Extraction et normalisation du ratio Push.
        $pushRatio = 0;
        if (isset($data['push_payment_ratio'])) {
            if (is_array($data['push_payment_ratio'])) {
                $pushRatio = $data['push_payment_ratio']['ratio'] ?? 0;
            } else {
                $pushRatio = $data['push_payment_ratio'];
            }
        }
        $scores['push_ratio'] = $this->normalize(
            $pushRatio,
            $minMax['push_ratio']['min'],
            $minMax['push_ratio']['max']
        ) * 100;

        $scores['push_amount'] = $this->normalize(
            $data['total_push_amount'] ?? 0,
            $minMax['push_amount']['min'],
            $minMax['push_amount']['max']
        ) * 100;

        // Score total pondéré.
        foreach ($scores as $metric => $score) {
            $weightedScore += $score * $weights[$metric];
        }

        return [
            'total' => round($weightedScore, 2),
            'metrics' => array_map(function ($score) {
                return round($score, 2);
            }, $scores),
            'weights' => $weights,
        ];
    }

    /**
     * Normalise une valeur entre 0 et 1 selon des bornes min/max.
     */
    public function normalize($value, $min, $max)
    {
        if ($max == $min) {
            return 0;
        }

        return ($value - $min) / ($max - $min);
    }

    /**
     * Détermine si la connexion courante est SQL Server.
     */
    private function isSqlServer()
    {
        $driver = config('database.default');
        $connection = config("database.connections.{$driver}.driver");

        return in_array($connection, ['sqlsrv', 'dblib']);
    }
}
