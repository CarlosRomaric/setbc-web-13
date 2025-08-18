<?php

namespace App\Console\Commands;

use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Farmer;
use App\Models\User;
use App\Models\Delegation;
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
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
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
            'number_of_transactions' => $this->getNumberOfTransactions($agribusiness),
            'number_of_transaction_days' => $this->getNumberOfTransactionDays($agribusiness),
            'number_of_active_days' => $this->getNumberOfActiveDays($agribusiness),
            'number_of_impacted_farmers' => $this->getNumberOfImpactedFarmers($agribusiness),
            'number_of_received_cards' => $this->getNumberOfReceivedCards($agribusiness),
            'push_payment_ratio' => $this->getPushPaymentRatio($agribusiness),
            'regional_delegation' => $this->getRegionalDelegation($agribusiness),
            
            // Additional useful metrics
            'total_amount' => $this->getTotalAmount($agribusiness),
            'total_push_amount' => $this->getTotalPushAmount($agribusiness),
            'total_cash_amount' => $this->getTotalCashAmount($agribusiness),
            'average_transaction_amount' => $this->getAverageTransactionAmount($agribusiness),
            'first_transaction_date' => $this->getFirstTransactionDate($agribusiness),
            'last_transaction_date' => $this->getLastTransactionDate($agribusiness),
            
            // Activity calendar data from Telescope (disabled by default)
            'activity_calendar' => $this->option('telescope') ? $this->getActivityCalendar($agribusiness) : [],
        ];
        
        // Store in Redis with TTL of 24 hours (86400 seconds)
        Redis::setex($redisKey, 86400, json_encode($scoringData));
    }
    
    /**
     * Get number of transactions for the agribusiness
     */
    private function getNumberOfTransactions(Agribusiness $agribusiness)
    {
        // Get purchases made by users belonging to this agribusiness
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->count();
    }
    
    /**
     * Get number of days where transactions occurred
     */
    private function getNumberOfTransactionDays(Agribusiness $agribusiness)
    {
        $dateFunction = $this->getDateFunction();
        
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
     * Get number of days with activity (including other activities beyond transactions)
     */
    private function getNumberOfActiveDays(Agribusiness $agribusiness)
    {
        $dateFunction = $this->getDateFunction();
        
        // Get transaction days by cooperative users
        $purchaseDates = Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })
        ->selectRaw($this->isSqlServer() ? "CAST(created_at AS DATE) as activity_date" : "DATE(created_at) as activity_date")
        ->pluck('activity_date');
        
        // Get user registration/activity days for this cooperative
        $userDates = User::where('agribusiness_id', $agribusiness->id)
            ->selectRaw($this->isSqlServer() ? "CAST(created_at AS DATE) as activity_date" : "DATE(created_at) as activity_date")
            ->pluck('activity_date');
        
        // Combine and get unique dates
        $allDates = $purchaseDates->merge($userDates)->unique();
        
        return $allDates->count();
    }
    
    /**
     * Get number of farmers who have made at least one transaction with this cooperative
     */
    private function getNumberOfImpactedFarmers(Agribusiness $agribusiness)
    {
        // Get unique farmers who have purchases made by users of this cooperative
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })
        ->distinct('farmer_id')
        ->count('farmer_id');
    }
    
    /**
     * Get number of received cards (POS terminals/payment points)
     */
    private function getNumberOfReceivedCards(Agribusiness $agribusiness)
    {
        // Based on the analysis, each agribusiness with a pos_id has a "card"
        // We check if the agribusiness has a pos_id assigned
        if (!empty($agribusiness->pos_id)) {
            return 1;
        }
        
        return 0;
    }
    
    /**
     * Calculate the ratio of Push payments to total payments
     */
    private function getPushPaymentRatio(Agribusiness $agribusiness)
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
            // Get total from purchase items
            $purchaseTotal = $purchase->purchaseItems()->sum('amount');
            $totalAmount += $purchaseTotal;
            
            // Add push amount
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
     * Get the regional delegation information
     */
    private function getRegionalDelegation(Agribusiness $agribusiness)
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
     * Get total transaction amount
     */
    private function getTotalAmount(Agribusiness $agribusiness)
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
     * Get total Push payment amount
     */
    private function getTotalPushAmount(Agribusiness $agribusiness)
    {
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->sum('amount_push');
    }
    
    /**
     * Get total cash payment amount
     */
    private function getTotalCashAmount(Agribusiness $agribusiness)
    {
        return Purchase::whereHas('user', function ($query) use ($agribusiness) {
            $query->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
        })->sum('cash_amount');
    }
    
    /**
     * Get average transaction amount
     */
    private function getAverageTransactionAmount(Agribusiness $agribusiness)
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
     * Get first transaction date
     */
    private function getFirstTransactionDate(Agribusiness $agribusiness)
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
        
        // Handle both Carbon instances and string dates
        $createdAt = $firstPurchase->created_at;
        if ($createdAt instanceof \Carbon\Carbon) {
            return $createdAt->toIso8601String();
        }
        
        return $createdAt;
    }
    
    /**
     * Get last transaction date
     */
    private function getLastTransactionDate(Agribusiness $agribusiness)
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
        
        // Handle both Carbon instances and string dates
        $createdAt = $lastPurchase->created_at;
        if ($createdAt instanceof \Carbon\Carbon) {
            return $createdAt->toIso8601String();
        }
        
        return $createdAt;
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
            $score = $this->calculateScore($data, $minMax);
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
     * Calculate score for a single cooperative based on normalized KPIs
     */
    private function calculateScore($data, $minMax)
    {
        // Define weights for each metric (total = 100%)
        $weights = [
            'transactions_per_day' => 0.25,  // 25%
            'transaction_days' => 0.20,       // 20%
            'impacted_farmers' => 0.20,       // 20%
            'push_ratio' => 0.20,             // 20%
            'push_amount' => 0.15,            // 15%
        ];
        
        $scores = [];
        $weightedScore = 0;
        
        // Calculate transactions per day
        $transactionDays = $data['number_of_transaction_days'] ?? 1;
        $transactionsPerDay = $transactionDays > 0 ? 
            ($data['number_of_transactions'] ?? 0) / $transactionDays : 0;
        
        // Normalize and score transactions per day
        $scores['transactions_per_day'] = $this->normalize(
            $transactionsPerDay,
            $minMax['transactions_per_day']['min'],
            $minMax['transactions_per_day']['max']
        ) * 100;
        
        // Normalize and score transaction days
        $scores['transaction_days'] = $this->normalize(
            $data['number_of_transaction_days'] ?? 0,
            $minMax['transaction_days']['min'],
            $minMax['transaction_days']['max']
        ) * 100;
        
        // Normalize and score impacted farmers
        $scores['impacted_farmers'] = $this->normalize(
            $data['number_of_impacted_farmers'] ?? 0,
            $minMax['impacted_farmers']['min'],
            $minMax['impacted_farmers']['max']
        ) * 100;
        
        // Extract and normalize push ratio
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
        
        // Normalize and score push amount
        $scores['push_amount'] = $this->normalize(
            $data['total_push_amount'] ?? 0,
            $minMax['push_amount']['min'],
            $minMax['push_amount']['max']
        ) * 100;
        
        // Calculate weighted total score
        foreach ($scores as $metric => $score) {
            $weightedScore += $score * $weights[$metric];
        }
        
        return [
            'total' => round($weightedScore, 2),
            'metrics' => array_map(function($score) {
                return round($score, 2);
            }, $scores),
            'weights' => $weights,
        ];
    }
    
    /**
     * Normalize a value between 0 and 1 based on min and max
     */
    private function normalize($value, $min, $max)
    {
        if ($max == $min) {
            return 0;
        }
        
        return ($value - $min) / ($max - $min);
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