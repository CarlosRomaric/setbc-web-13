<?php

namespace App\Nova\Dashboards;

use Laravel\Nova\Dashboard;

class ScoringDashboard extends Dashboard
{
    /**
     * Get the displayable name of the dashboard.
     *
     * @return string
     */
    public function name()
    {
        return 'Cooperative Scoring Dashboard';
    }

    /**
     * Get the cards for the dashboard.
     *
     * @return array
     */
    public function cards()
    {
        return [
            new \App\Nova\Metrics\CooperativeScoringOverview,
            new \App\Nova\Metrics\TotalScoredTransactions,
            new \App\Nova\Metrics\TopPerformingCooperatives,
        ];
    }

    /**
     * Get the URI key for the dashboard.
     *
     * @return string
     */
    public static function uriKey()
    {
        return 'scoring-dashboard';
    }
}