<?php

namespace App\Console\Commands;

use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Farmer;
use App\Models\User;
use App\Models\Delegation;
use App\Services\CooperativeScoringService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Carbon\Carbon;

class CalculateCooperativeScoring extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cooperative:calculate-scoring {--telescope : Enable Telescope activity data collection (default: disabled)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Calculate scoring KPIs for all cooperatives and store in Redis. Use --telescope to enable activity data from Telescope.';

    /**
     * Service de calcul des KPI/scores partagé avec la commande par référence.
     *
     * @var CooperativeScoringService
     */
    protected $scoring;

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(CooperativeScoringService $scoring)
    {
        $this->scoring = $scoring;

        $this->info('Starting cooperative scoring calculation for all cooperatives...');
        
        // Get all agribusinesses
        $agribusinesses = Agribusiness::all();
        $totalCount = $agribusinesses->count();
        
        $this->info("Processing {$totalCount} cooperatives...");
        
        $progressBar = $this->output->createProgressBar($totalCount);
        $progressBar->start();
        
        foreach ($agribusinesses as $agribusiness) {
            $this->processAgribusiness($agribusiness);
            $progressBar->advance();
        }
        
        $progressBar->finish();
        $this->newLine();
        $this->info('KPI calculation completed for all cooperatives!');
        
        // Calculate relative scores for all cooperatives
        $this->calculateAllScores();
        
        // Update dashboard cache
        $this->updateDashboardCache();
        
        $this->info('Scoring calculation completed successfully for all cooperatives!');
        
        return Command::SUCCESS;
    }
    
    /**
     * Process scoring for a single agribusiness
     */
    private function processAgribusiness(Agribusiness $agribusiness)
    {
        $redisKey = "scoring:coop:{$agribusiness->reference}";
        
        // Calculate all KPIs
        $scoringData = [
            'agribusiness_id' => $agribusiness->id,
            'agribusiness_reference' => $agribusiness->reference,
            'agribusiness_name' => $agribusiness->name,
            'calculated_at' => Carbon::now()->toIso8601String(),
            
            // KPIs
            'number_of_transactions' => $this->scoring->getNumberOfTransactions($agribusiness),
            'number_of_transaction_days' => $this->scoring->getNumberOfTransactionDays($agribusiness),
            'number_of_active_days' => $this->scoring->getNumberOfActiveDays($agribusiness),
            'number_of_impacted_farmers' => $this->scoring->getNumberOfImpactedFarmers($agribusiness),
            'number_of_received_cards' => $this->scoring->getNumberOfReceivedCards($agribusiness),
            'push_payment_ratio' => $this->scoring->getPushPaymentRatio($agribusiness),
            'regional_delegation' => $this->scoring->getRegionalDelegation($agribusiness),
            
            // Additional useful metrics
            'total_amount' => $this->scoring->getTotalAmount($agribusiness),
            'total_push_amount' => $this->scoring->getTotalPushAmount($agribusiness),
            'total_cash_amount' => $this->scoring->getTotalCashAmount($agribusiness),
            'average_transaction_amount' => $this->scoring->getAverageTransactionAmount($agribusiness),
            'first_transaction_date' => $this->scoring->getFirstTransactionDate($agribusiness),
            'last_transaction_date' => $this->scoring->getLastTransactionDate($agribusiness),
            
            // Activity calendar data from Telescope (disabled by default)
            'activity_calendar' => $this->option('telescope') ? $this->getActivityCalendar($agribusiness) : [],
        ];
        
        // Store in Redis with TTL of 24 hours (86400 seconds)
        Redis::setex($redisKey, 86400, json_encode($scoringData));
    }
    
    /**
     * Calculate relative scores for all cooperatives based on their KPIs
     */
    private function calculateAllScores()
    {
        $this->info('Calculating relative scores for all cooperatives...');
        
        // Get all cooperatives data from Redis
        $agribusinesses = Agribusiness::all();
        $allData = [];
        
        // Collect all KPI data
        foreach ($agribusinesses as $agribusiness) {
            $redisKey = "scoring:coop:{$agribusiness->reference}";
            $data = Redis::get($redisKey);
            
            if ($data) {
                $decodedData = json_decode($data, true);
                $allData[] = $decodedData;
            }
        }
        
        if (empty($allData)) {
            $this->warn('No cooperative data found in Redis. Skipping score calculation.');
            return;
        }
        
        // Calculate min and max values for normalization
        $metrics = [
            'transactions_per_day' => [],
            'transaction_days' => [],
            'impacted_farmers' => [],
            'push_ratio' => [],
            'push_amount' => [],
        ];
        
        // Gather all metric values
        foreach ($allData as $data) {
            // Calculate transactions per day
            $transactionDays = $data['number_of_transaction_days'] ?? 1;
            $transactionsPerDay = $transactionDays > 0 ? 
                ($data['number_of_transactions'] ?? 0) / $transactionDays : 0;
            
            $metrics['transactions_per_day'][] = $transactionsPerDay;
            $metrics['transaction_days'][] = $data['number_of_transaction_days'] ?? 0;
            $metrics['impacted_farmers'][] = $data['number_of_impacted_farmers'] ?? 0;
            
            // Extract push ratio percentage
            $pushRatio = 0;
            if (isset($data['push_payment_ratio'])) {
                if (is_array($data['push_payment_ratio'])) {
                    $pushRatio = $data['push_payment_ratio']['ratio'] ?? 0;
                } else {
                    $pushRatio = $data['push_payment_ratio'];
                }
            }
            $metrics['push_ratio'][] = $pushRatio;
            $metrics['push_amount'][] = $data['total_push_amount'] ?? 0;
        }
        
        // Calculate min and max for each metric
        $minMax = [];
        foreach ($metrics as $key => $values) {
            if (!empty($values)) {
                $minMax[$key] = [
                    'min' => min($values),
                    'max' => max($values),
                ];
            } else {
                $minMax[$key] = ['min' => 0, 'max' => 0];
            }
        }
        
        // Calculate scores for each cooperative
        foreach ($allData as &$data) {
            $score = $this->scoring->calculateScore($data, $minMax);
            $data['score'] = $score;
            
            // Update Redis with the score
            $redisKey = "scoring:coop:{$data['agribusiness_reference']}";
            Redis::setex($redisKey, 86400, json_encode($data));
        }
        
        // Sort cooperatives by score and store ranking
        usort($allData, function($a, $b) {
            return $b['score']['total'] <=> $a['score']['total'];
        });
        
        // Add ranking and update Redis
        $rank = 1;
        foreach ($allData as $data) {
            $data['rank'] = $rank++;
            $redisKey = "scoring:coop:{$data['agribusiness_reference']}";
            Redis::setex($redisKey, 86400, json_encode($data));
        }
        
        // Store summary statistics
        $this->storeScoringStatistics($allData, $minMax);
        
        $this->info("Scoring calculation completed. Processed " . count($allData) . " cooperatives.");
    }
    
    /**
     * Store scoring statistics in Redis for dashboard use
     */
    private function storeScoringStatistics($allData, $minMax)
    {
        $statistics = [
            'total_cooperatives' => count($allData),
            'average_score' => 0,
            'top_performers' => [],
            'score_distribution' => [
                'excellent' => 0,  // 80-100
                'good' => 0,       // 60-79
                'average' => 0,    // 40-59
                'below_average' => 0, // 20-39
                'poor' => 0,       // 0-19
            ],
            'metrics_ranges' => $minMax,
            'calculated_at' => Carbon::now()->toIso8601String(),
        ];
        
        $totalScore = 0;
        
        // Process statistics
        foreach ($allData as $index => $data) {
            $score = $data['score']['total'] ?? 0;
            $totalScore += $score;
            
            // Top 10 performers
            if ($index < 10) {
                $statistics['top_performers'][] = [
                    'name' => $data['agribusiness_name'],
                    'reference' => $data['agribusiness_reference'],
                    'score' => $score,
                    'rank' => $index + 1,
                ];
            }
            
            // Score distribution
            if ($score >= 80) {
                $statistics['score_distribution']['excellent']++;
            } elseif ($score >= 60) {
                $statistics['score_distribution']['good']++;
            } elseif ($score >= 40) {
                $statistics['score_distribution']['average']++;
            } elseif ($score >= 20) {
                $statistics['score_distribution']['below_average']++;
            } else {
                $statistics['score_distribution']['poor']++;
            }
        }
        
        $statistics['average_score'] = count($allData) > 0 ? 
            round($totalScore / count($allData), 2) : 0;
        
        // Store in Redis
        Redis::setex('scoring:statistics', 86400, json_encode($statistics));
    }
    
    /**
     * Update dashboard cache with summary data
     */
    private function updateDashboardCache()
    {
        $this->info('Updating dashboard cache...');
        
        // Cache total cooperatives count
        $totalCooperatives = Agribusiness::count();
        Redis::setex('dashboard:total_cooperatives', 3600, $totalCooperatives);
        
        // Cache last update time
        Redis::setex('dashboard:last_update', 300, Carbon::now()->format('Y-m-d H:i:s'));
        
        // Generate and cache monthly trends
        $monthlyTrends = $this->generateMonthlyTrends();
        Redis::setex('dashboard:monthly_trends', 3600, json_encode($monthlyTrends));
        
        $this->info('Dashboard cache updated successfully.');
    }
    
    /**
     * Generate monthly trends for caching
     */
    private function generateMonthlyTrends()
    {
        $trends = [];
        
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            
            $count = Purchase::whereHas('user', function ($query) {
                $query->whereNotNull('agribusiness_id')
                      ->where('type', 'DELEGUE');
            });
            
            // Apply date filtering based on database driver
            if ($this->isSqlServer()) {
                $count = $count->whereRaw('YEAR(created_at) = ?', [$month->year])
                              ->whereRaw('MONTH(created_at) = ?', [$month->month]);
            } else {
                // MySQL
                $count = $count->whereYear('created_at', $month->year)
                              ->whereMonth('created_at', $month->month);
            }
            
            $trends[] = [
                'month' => $month->format('M Y'),
                'transactions' => $count->count(),
            ];
        }
        
        return $trends;
    }
    
    /**
     * Get the appropriate date function based on database driver
     */
    private function getDateFunction()
    {
        return $this->isSqlServer() ? 'CAST' : 'DATE';
    }
    
    /**
     * Check if we're using SQL Server
     */
    private function isSqlServer()
    {
        $driver = config('database.default');
        $connection = config("database.connections.{$driver}.driver");
        
        return in_array($connection, ['sqlsrv', 'dblib']);
    }
    
    /**
     * Check if we're using MySQL
     */
    private function isMySQL() 
    {
        $driver = config('database.default');
        $connection = config("database.connections.{$driver}.driver");
        
        return $connection === 'mysql';
    }
    
    /**
     * Get activity calendar data from Telescope entries
     * 
     * NOTE: This uses real Telescope data for all cooperatives.
     * The same logic as single cooperative scoring is applied here.
     */
    private function getActivityCalendar(Agribusiness $agribusiness)
    {
        // Get users associated with this agribusiness
        $userIds = User::where('agribusiness_id', $agribusiness->id)
            ->pluck('id')
            ->toArray();
        
        if (empty($userIds)) {
            return [];
        }
        
        $activityData = [];
        
        // Query real Telescope data for the last 90 days
        $startDate = Carbon::now()->subDays(90)->startOfDay();
        $endDate = Carbon::now()->endOfDay();
        
        // Query telescope_entries table for activities by cooperative users
        // Use SQL Server compatible date casting and JSON extraction
        $dateSelect = $this->isSqlServer() 
            ? "CAST(telescope_entries.created_at AS DATE) as activity_date"
            : "DATE(telescope_entries.created_at) as activity_date";
        
        // Build the query based on database type
        if ($this->isSqlServer()) {
            // SQL Server query with OPENJSON
            $userIdsString = "'" . implode("','", $userIds) . "'";
            
            $query = "
                SELECT 
                    CAST(telescope_entries.created_at AS DATE) as activity_date,
                    COUNT(*) as total_activities,
                    COUNT(DISTINCT json_data.user_id) as unique_users,
                    SUM(CASE WHEN json_data.uri LIKE '%/purchases%' THEN 1 ELSE 0 END) as purchases,
                    SUM(CASE WHEN json_data.uri LIKE '%/payments%' OR json_data.uri LIKE '%/recharge%' THEN 1 ELSE 0 END) as payments,
                    SUM(CASE WHEN json_data.uri LIKE '%/sync%' THEN 1 ELSE 0 END) as syncs,
                    SUM(CASE WHEN json_data.uri LIKE '%/ping%' THEN 1 ELSE 0 END) as pings
                FROM telescope_entries
                CROSS APPLY OPENJSON(content)
                WITH (
                    user_id NVARCHAR(36) '$.user.id',
                    uri NVARCHAR(MAX) '$.uri'
                ) AS json_data
                WHERE telescope_entries.type = 'request'
                    AND json_data.user_id IN ($userIdsString)
                    AND telescope_entries.created_at >= ?
                    AND telescope_entries.created_at <= ?
                GROUP BY CAST(telescope_entries.created_at AS DATE)
            ";
            
            $activities = \DB::select($query, [
                $startDate->format('Y-m-d H:i:s'),
                $endDate->format('Y-m-d H:i:s')
            ]);
        } else {
            // MySQL/PostgreSQL query with JSON functions
            $activities = \DB::table('telescope_entries')
                ->where('type', 'request')
                ->whereRaw("JSON_EXTRACT(content, '$.user.id') IN ('" . implode("','", $userIds) . "')")
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<=', $endDate)
                ->selectRaw($dateSelect)
                ->selectRaw('COUNT(*) as total_activities')
                ->selectRaw("COUNT(DISTINCT JSON_EXTRACT(content, '$.user.id')) as unique_users")
                ->selectRaw("SUM(CASE WHEN JSON_EXTRACT(content, '$.uri') LIKE '%/purchases%' THEN 1 ELSE 0 END) as purchases")
                ->selectRaw("SUM(CASE WHEN JSON_EXTRACT(content, '$.uri') LIKE '%/payments%' OR JSON_EXTRACT(content, '$.uri') LIKE '%/recharge%' THEN 1 ELSE 0 END) as payments")
                ->selectRaw("SUM(CASE WHEN JSON_EXTRACT(content, '$.uri') LIKE '%/sync%' THEN 1 ELSE 0 END) as syncs")
                ->selectRaw("SUM(CASE WHEN JSON_EXTRACT(content, '$.uri') LIKE '%/ping%' THEN 1 ELSE 0 END) as pings")
                ->groupBy('activity_date')
                ->get();
        }
        
        // Process the results
        foreach ($activities as $activity) {
            $date = $activity->activity_date;
            
            // Calculate activity intensity (0-10 scale)
            $intensity = $this->calculateActivityIntensity(
                $activity->total_activities,
                $activity->unique_users,
                $activity->purchases,
                $activity->payments,
                $activity->syncs
            );
            
            $activityData[$date] = [
                'total_activities' => $activity->total_activities,
                'unique_users' => $activity->unique_users,
                'purchases' => $activity->purchases,
                'payments' => $activity->payments,
                'syncs' => $activity->syncs,
                'pings' => $activity->pings,
                'intensity' => $intensity,
                'intensity_color' => $this->getIntensityColor($intensity),
            ];
        }
        
        return $activityData;
    }
    
    /**
     * Get cooperative activity level based on its characteristics
     */
    private function getCooperativeActivityLevel(Agribusiness $agribusiness)
    {
        // Create a deterministic activity level based on cooperative characteristics
        $seed = crc32($agribusiness->reference . $agribusiness->name);
        mt_srand($seed);
        
        // Base activity level
        $baseLevel = 0.5;
        
        // Factors that influence activity level
        
        // Has POS terminal increases activity
        if (!empty($agribusiness->pos_id)) {
            $baseLevel += 0.3;
        }
        
        // Recent creation might have higher activity
        if ($agribusiness->created_at && Carbon::parse($agribusiness->created_at)->isAfter(Carbon::now()->subMonths(6))) {
            $baseLevel += 0.2;
        }
        
        // Add some randomization but keep it consistent
        $randomFactor = (mt_rand(50, 150) / 100); // 0.5 to 1.5
        $baseLevel *= $randomFactor;
        
        // Ensure it's within reasonable bounds
        $activityLevel = max(0.1, min(1.0, $baseLevel));
        
        // Reset MT seed
        mt_srand();
        
        return $activityLevel;
    }
    
    /**
     * Calculate activity intensity on a scale of 0-10
     */
    private function calculateActivityIntensity($totalActivities, $uniqueUsers, $purchases, $payments, $syncs)
    {
        // Weight different activities
        $weightedScore = 0;
        
        // Total activities (max 3 points)
        if ($totalActivities > 100) {
            $weightedScore += 3;
        } elseif ($totalActivities > 50) {
            $weightedScore += 2;
        } elseif ($totalActivities > 10) {
            $weightedScore += 1;
        }
        
        // Unique users (max 2 points)
        if ($uniqueUsers > 5) {
            $weightedScore += 2;
        } elseif ($uniqueUsers > 2) {
            $weightedScore += 1;
        }
        
        // Purchases (max 2 points)
        if ($purchases > 10) {
            $weightedScore += 2;
        } elseif ($purchases > 0) {
            $weightedScore += 1;
        }
        
        // Payments (max 2 points)
        if ($payments > 10) {
            $weightedScore += 2;
        } elseif ($payments > 0) {
            $weightedScore += 1;
        }
        
        // Syncs (max 1 point)
        if ($syncs > 5) {
            $weightedScore += 1;
        }
        
        return min($weightedScore, 10); // Cap at 10
    }
    
    /**
     * Get color code based on activity intensity
     */
    private function getIntensityColor($intensity)
    {
        if ($intensity >= 8) {
            return '#8B0000'; // Dark red - very high activity
        } elseif ($intensity >= 6) {
            return '#DC143C'; // Crimson - high activity
        } elseif ($intensity >= 4) {
            return '#FF6347'; // Tomato - moderate activity
        } elseif ($intensity >= 2) {
            return '#FFA07A'; // Light salmon - low activity
        } elseif ($intensity > 0) {
            return '#FFE4E1'; // Misty rose - very low activity
        } else {
            return '#FFFFFF'; // White - no activity
        }
    }
}