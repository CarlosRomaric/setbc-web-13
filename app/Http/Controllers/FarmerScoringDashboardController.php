<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;

class FarmerScoringDashboardController extends Controller
{
    /**
     * Display the farmer scoring dashboard
     */
    public function index(Request $request)
    {
        $data = $this->getDashboardData($request);
        return view('scoring.farmer-dashboard', $data);
    }

    /**
     * Get data via AJAX
     */
    public function getData(Request $request)
    {
        return response()->json($this->getDashboardData($request));
    }

    /**
     * Get detailed farmer information
     */
    public function getFarmerDetail(Request $request, $farmerId)
    {
        $farmerDetail = $this->generateFarmerDetail($farmerId);
        return response()->json($farmerDetail);
    }

    /**
     * Gather all dashboard data (mocked for POC)
     */
    private function getDashboardData($request)
    {
        $dateRange = $request->get('date_range', '30days');
        $selectedDelegation = $request->get('delegation');
        $selectedCooperative = $request->get('cooperative');
        
        // Generate mock data
        $topFarmers = $this->generateTopFarmers();
        $farmerMetrics = $this->generateFarmerMetrics();
        $activityCalendar = $this->generateActivityCalendar();
        $cooperativeDistribution = $this->generateCooperativeDistribution();
        $pushMetrics = $this->generatePushMetrics();
        $withdrawalMetrics = $this->generateWithdrawalMetrics();
        $rechargeMetrics = $this->generateRechargeMetrics();
        $posMetrics = $this->generatePosMetrics();
        $monthlyTrends = $this->generateMonthlyTrends();
        
        return [
            'date_range' => $dateRange,
            'selected_delegation' => $selectedDelegation,
            'selected_cooperative' => $selectedCooperative,
            'top_farmers' => $topFarmers,
            'farmer_metrics' => $farmerMetrics,
            'activity_calendar' => $activityCalendar,
            'cooperative_distribution' => $cooperativeDistribution,
            'push_metrics' => $pushMetrics,
            'withdrawal_metrics' => $withdrawalMetrics,
            'recharge_metrics' => $rechargeMetrics,
            'pos_metrics' => $posMetrics,
            'monthly_trends' => $monthlyTrends,
            'last_update' => Carbon::now()->format('Y-m-d H:i:s'),
        ];
    }

    private function generateTopFarmers()
    {
        $names = [
            'Kouassi Yao', 'Adama Traoré', 'Fatou Diallo', 'Mamadou Coulibaly',
            'Awa Koné', 'Ibrahim Touré', 'Aminata Sanogo', 'Seydou Bamba',
            'Mariam Ouattara', 'Abdoulaye Fofana', 'Fatoumata Doumbia', 'Moussa Camara',
            'Rokia Diabaté', 'Issouf Konaté', 'Aissatou Dembélé'
        ];
        
        $farmers = [];
        foreach (array_slice($names, 0, 10) as $index => $name) {
            $purchases = rand(150, 500);
            $pushBalance = rand(50000, 500000);
            $score = 100 - ($index * 5) + rand(-3, 3);
            
            $farmers[] = [
                'id' => 'FRM' . str_pad($index + 1, 6, '0', STR_PAD_LEFT),
                'name' => $name,
                'photo' => 'https://ui-avatars.com/api/?name=' . urlencode($name) . '&background=random',
                'purchases' => $purchases,
                'total_amount' => $purchases * rand(15000, 45000),
                'push_balance' => $pushBalance,
                'withdrawals' => rand(5, 50),
                'cooperatives_count' => rand(1, 4),
                'score' => $score,
                'rank' => $index + 1,
                'trend' => rand(0, 1) ? 'up' : 'down',
                'trend_value' => rand(1, 10),
                'last_activity' => Carbon::now()->subDays(rand(0, 7))->format('Y-m-d'),
                'status' => $score > 80 ? 'excellent' : ($score > 60 ? 'good' : 'average'),
                'withdrawal_by_pos' => rand(3, 30),
                'withdrawal_by_push' => rand(2, 20),
                'pos_from_cooperative' => rand(0, 1) ? 'Yes' : 'No',
                'push_business_receiver' => rand(0, 1) ? 'Yes' : 'No',
                'recharge_from_pos' => rand(0, 1) ? 'Yes' : 'No',
                'recharge_from_mobile' => rand(0, 1) ? 'Yes' : 'No',
                'push_to_push_transfer' => rand(0, 1) ? 'Yes' : 'No',
                'pos_purchases' => rand(0, 1) ? 'Yes' : 'No',
            ];
        }
        
        return $farmers;
    }

    private function generateFarmerMetrics()
    {
        $totalFarmers = rand(5000, 8000);
        $activeFarmers = rand(3500, 5000);
        
        return [
            'total_farmers' => $totalFarmers,
            'active_farmers' => $activeFarmers,
            'inactive_farmers' => $totalFarmers - $activeFarmers,
            'new_farmers_month' => rand(50, 200),
            'avg_purchases_per_farmer' => rand(15, 35),
            'avg_push_balance' => rand(25000, 75000),
            'total_push_balance' => rand(150000000, 350000000),
            'total_withdrawals' => rand(15000, 25000),
            'withdrawal_by_pos' => rand(8000, 15000),
            'withdrawal_by_push' => rand(5000, 10000),
            'push_business_receivers' => rand(1500, 3000),
            'push_to_push_transfers' => rand(2000, 4000),
            'pos_purchases' => rand(3000, 6000),
            'cooperative_pos_withdrawals' => rand(5000, 8000),
            'mobile_money_recharges' => rand(4000, 7000),
            'pos_recharges' => rand(3000, 5000),
            'avg_withdrawal_amount' => rand(15000, 35000),
            'avg_recharge_amount' => rand(20000, 40000),
            'farmers_with_most_purchases' => rand(500, 1000),
            'average_cooperatives_per_farmer' => number_format(rand(10, 30) / 10, 1),
        ];
    }

    private function generateActivityCalendar()
    {
        $calendar = [];
        $startDate = Carbon::now()->subMonths(6)->startOfMonth();
        $endDate = Carbon::now()->endOfMonth();
        
        $calendarData = [];
        while ($startDate <= $endDate) {
            $dayData = [
                'date' => $startDate->format('Y-m-d'),
                'day' => $startDate->day,
                'month' => $startDate->format('M'),
                'year' => $startDate->year,
                'activity_level' => rand(0, 100),
                'purchases' => rand(0, 50),
                'withdrawals' => rand(0, 20),
                'recharges' => rand(0, 15),
                'is_weekend' => $startDate->isWeekend(),
                'is_today' => $startDate->isToday(),
            ];
            
            if ($dayData['activity_level'] > 80) {
                $dayData['status'] = 'high';
            } elseif ($dayData['activity_level'] > 40) {
                $dayData['status'] = 'medium';
            } elseif ($dayData['activity_level'] > 0) {
                $dayData['status'] = 'low';
            } else {
                $dayData['status'] = 'none';
            }
            
            $monthKey = $startDate->format('F Y');
            if (!isset($calendarData[$monthKey])) {
                $calendarData[$monthKey] = [];
            }
            $calendarData[$monthKey][] = $dayData;
            
            $startDate->addDay();
        }
        
        return $calendarData;
    }

    private function generateCooperativeDistribution()
    {
        $cooperatives = [
            'SCOOP-CA YAPLEU' => rand(200, 400),
            'COOP-CA GOIN' => rand(150, 350),
            'ECOOKIM' => rand(300, 500),
            'CAPEDIG' => rand(180, 380),
            'COOPAGA' => rand(120, 280),
            'SOCABB' => rand(250, 450),
            'COOPAC' => rand(100, 250),
            'SCOOP-CA DALOA' => rand(160, 320),
        ];
        
        $distribution = [];
        $total = array_sum($cooperatives);
        
        foreach ($cooperatives as $name => $farmers) {
            $distribution[] = [
                'name' => $name,
                'farmers_count' => $farmers,
                'percentage' => round($farmers / $total * 100, 1),
                'avg_purchases' => rand(20, 40),
                'total_volume' => $farmers * rand(1000, 3000),
            ];
        }
        
        usort($distribution, function($a, $b) {
            return $b['farmers_count'] - $a['farmers_count'];
        });
        
        return $distribution;
    }

    private function generatePushMetrics()
    {
        return [
            'total_push_accounts' => rand(3000, 5000),
            'active_push_accounts' => rand(2000, 3500),
            'avg_balance' => rand(25000, 75000),
            'total_balance' => rand(150000000, 350000000),
            'monthly_transactions' => rand(15000, 25000),
            'monthly_volume' => rand(500000000, 1000000000),
            'push_to_push_transfers' => [
                'count' => rand(2000, 4000),
                'volume' => rand(50000000, 150000000),
                'avg_amount' => rand(15000, 35000),
            ],
            'push_business_payments' => [
                'count' => rand(1500, 3000),
                'volume' => rand(75000000, 200000000),
                'avg_amount' => rand(25000, 50000),
            ],
            'balance_distribution' => [
                ['range' => '0-10K', 'count' => rand(200, 400), 'percentage' => 0],
                ['range' => '10K-50K', 'count' => rand(800, 1200), 'percentage' => 0],
                ['range' => '50K-100K', 'count' => rand(600, 900), 'percentage' => 0],
                ['range' => '100K-500K', 'count' => rand(400, 600), 'percentage' => 0],
                ['range' => '500K+', 'count' => rand(50, 150), 'percentage' => 0],
            ],
        ];
    }

    private function generateWithdrawalMetrics()
    {
        $totalWithdrawals = rand(15000, 25000);
        $posWithdrawals = rand(8000, 15000);
        $pushWithdrawals = $totalWithdrawals - $posWithdrawals;
        
        return [
            'total_withdrawals' => $totalWithdrawals,
            'pos_withdrawals' => $posWithdrawals,
            'push_withdrawals' => $pushWithdrawals,
            'total_volume' => rand(300000000, 600000000),
            'avg_withdrawal' => rand(15000, 35000),
            'cooperative_pos' => [
                'count' => rand(5000, 8000),
                'percentage' => rand(60, 80),
                'volume' => rand(150000000, 300000000),
            ],
            'other_pos' => [
                'count' => $posWithdrawals - rand(5000, 8000),
                'percentage' => rand(20, 40),
                'volume' => rand(50000000, 150000000),
            ],
            'frequency_distribution' => [
                ['range' => 'Daily', 'count' => rand(50, 150)],
                ['range' => 'Weekly', 'count' => rand(500, 800)],
                ['range' => 'Bi-weekly', 'count' => rand(800, 1200)],
                ['range' => 'Monthly', 'count' => rand(1500, 2000)],
                ['range' => 'Occasional', 'count' => rand(200, 400)],
            ],
        ];
    }

    private function generateRechargeMetrics()
    {
        return [
            'total_recharges' => rand(10000, 18000),
            'pos_recharges' => rand(3000, 5000),
            'mobile_money_recharges' => rand(4000, 7000),
            'bank_transfer_recharges' => rand(2000, 4000),
            'other_recharges' => rand(1000, 2000),
            'total_volume' => rand(400000000, 700000000),
            'avg_recharge' => rand(20000, 40000),
            'monthly_trend' => $this->generateMonthlyRechargesTrend(),
            'source_distribution' => [
                ['source' => 'POS', 'percentage' => rand(25, 35), 'volume' => rand(100000000, 200000000)],
                ['source' => 'Mobile Money', 'percentage' => rand(35, 45), 'volume' => rand(150000000, 250000000)],
                ['source' => 'Bank Transfer', 'percentage' => rand(20, 30), 'volume' => rand(80000000, 150000000)],
                ['source' => 'Other', 'percentage' => rand(5, 15), 'volume' => rand(20000000, 50000000)],
            ],
        ];
    }

    private function generatePosMetrics()
    {
        return [
            'total_pos_transactions' => rand(20000, 35000),
            'pos_purchases' => rand(3000, 6000),
            'pos_withdrawals' => rand(8000, 15000),
            'pos_recharges' => rand(3000, 5000),
            'other_pos_operations' => rand(2000, 4000),
            'cooperative_pos_usage' => [
                'transactions' => rand(12000, 20000),
                'percentage' => rand(60, 75),
                'volume' => rand(250000000, 450000000),
            ],
            'merchant_pos_usage' => [
                'transactions' => rand(5000, 10000),
                'percentage' => rand(25, 40),
                'volume' => rand(100000000, 200000000),
            ],
            'pos_locations' => [
                ['location' => 'Cooperative Offices', 'count' => rand(150, 250)],
                ['location' => 'Markets', 'count' => rand(80, 150)],
                ['location' => 'Rural Shops', 'count' => rand(200, 350)],
                ['location' => 'Collection Centers', 'count' => rand(100, 180)],
                ['location' => 'Other', 'count' => rand(50, 100)],
            ],
        ];
    }

    private function generateMonthlyTrends()
    {
        $trends = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $trends[] = [
                'month' => $month->format('M Y'),
                'purchases' => rand(8000, 15000),
                'withdrawals' => rand(3000, 6000),
                'recharges' => rand(2000, 4000),
                'new_farmers' => rand(50, 200),
            ];
        }
        return $trends;
    }

    private function generateMonthlyRechargesTrend()
    {
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $trend[] = [
                'month' => $month->format('M'),
                'year' => $month->year,
                'count' => rand(1500, 3000),
                'volume' => rand(50000000, 120000000),
            ];
        }
        return $trend;
    }

    /**
     * Generate detailed farmer information (mocked for POC)
     */
    private function generateFarmerDetail($farmerId)
    {
        // Find farmer from top farmers list
        $topFarmers = $this->generateTopFarmers();
        $farmer = collect($topFarmers)->firstWhere('id', $farmerId);
        
        if (!$farmer) {
            // Generate a mock farmer if not found
            $farmer = [
                'id' => $farmerId,
                'name' => 'Farmer ' . substr($farmerId, -3),
                'photo' => 'https://ui-avatars.com/api/?name=' . urlencode('Farmer ' . substr($farmerId, -3)) . '&background=random',
                'purchases' => rand(150, 500),
                'total_amount' => rand(5000000, 20000000),
                'push_balance' => rand(50000, 500000),
                'withdrawals' => rand(5, 50),
                'cooperatives_count' => rand(1, 4),
                'score' => rand(60, 95),
                'rank' => rand(1, 100),
                'status' => 'good',
            ];
        }

        return [
            'farmer' => $farmer,
            'detailed_info' => [
                'registration_date' => Carbon::now()->subDays(rand(30, 365))->format('Y-m-d'),
                'phone' => '+225 ' . rand(10000000, 99999999),
                'age' => rand(25, 65),
                'gender' => rand(0, 1) ? 'Male' : 'Female',
                'location' => [
                    'village' => $this->getRandomVillage(),
                    'department' => $this->getRandomDepartment(),
                    'region' => $this->getRandomRegion(),
                ],
                'plots' => $this->generateFarmerPlots(),
                'certifications' => $this->generateFarmerCertifications(),
            ],
            'financial_summary' => [
                'total_earnings' => $farmer['total_amount'],
                'current_push_balance' => $farmer['push_balance'],
                'total_withdrawals_amount' => rand(1000000, 5000000),
                'total_recharges_amount' => rand(500000, 2000000),
                'average_transaction' => rand(15000, 45000),
                'payment_methods' => [
                    'cash_percentage' => rand(20, 40),
                    'push_percentage' => rand(60, 80),
                ],
            ],
            'activity_breakdown' => [
                'purchases_by_month' => $this->generateMonthlyPurchases(),
                'cooperatives' => $this->generateFarmerCooperatives($farmer['cooperatives_count']),
                'products' => $this->generateFarmerProducts(),
                'transaction_patterns' => $this->generateTransactionPatterns(),
            ],
            'push_account_details' => [
                'account_number' => 'PA' . rand(100000, 999999),
                'account_status' => 'Active',
                'balance_history' => $this->generateBalanceHistory(),
                'transactions_last_30_days' => rand(10, 50),
                'withdrawal_methods' => [
                    'pos_transactions' => rand(10, 30),
                    'push_transfers' => rand(5, 20),
                    'mobile_money' => rand(2, 10),
                ],
                'recharge_sources' => [
                    'pos_recharges' => rand(5, 15),
                    'mobile_money_recharges' => rand(3, 12),
                    'bank_transfers' => rand(1, 5),
                ],
                'push_features_used' => [
                    'push_to_push_transfers' => rand(0, 1) ? 'Yes' : 'No',
                    'push_business_payments' => rand(0, 1) ? 'Yes' : 'No',
                    'pos_purchases' => rand(0, 1) ? 'Yes' : 'No',
                    'mobile_money_integration' => rand(0, 1) ? 'Yes' : 'No',
                ],
            ],
            'performance_metrics' => [
                'productivity_score' => rand(70, 95),
                'consistency_score' => rand(65, 90),
                'digital_adoption_score' => rand(60, 85),
                'financial_health_score' => rand(70, 95),
                'ranking_history' => $this->generateRankingHistory(),
                'achievements' => $this->generateFarmerAchievements(),
            ],
            'recent_activities' => $this->generateRecentActivities(),
        ];
    }

    private function getRandomVillage()
    {
        $villages = ['Akouedo', 'Bingerville', 'Cocody', 'Daloa', 'Gagnoa', 'Yamoussoukro', 'Bouaké', 'Korhogo'];
        return $villages[array_rand($villages)];
    }

    private function getRandomDepartment()
    {
        $departments = ['Abidjan', 'Daloa', 'Gagnoa', 'San-Pedro', 'Soubré', 'Divo', 'Issia'];
        return $departments[array_rand($departments)];
    }

    private function getRandomRegion()
    {
        $regions = ['Lagunes', 'Haut-Sassandra', 'Gôh', 'Bas-Sassandra', 'Nawa'];
        return $regions[array_rand($regions)];
    }

    private function generateFarmerPlots()
    {
        $plots = [];
        $plotCount = rand(1, 4);
        
        for ($i = 0; $i < $plotCount; $i++) {
            $plots[] = [
                'plot_id' => 'P' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                'size_hectares' => rand(1, 10) + (rand(0, 9) / 10),
                'crop_type' => rand(0, 1) ? 'Cocoa' : 'Coffee',
                'planting_year' => rand(2010, 2020),
                'productivity' => rand(200, 800) . ' kg/ha',
                'certification_status' => rand(0, 1) ? 'Certified' : 'In Process',
            ];
        }
        
        return $plots;
    }

    private function generateFarmerCertifications()
    {
        $certifications = [];
        $possible = ['Rainforest Alliance', 'Fair Trade', 'UTZ', 'Organic'];
        
        foreach ($possible as $cert) {
            if (rand(0, 1)) {
                $certifications[] = [
                    'name' => $cert,
                    'status' => rand(0, 1) ? 'Active' : 'Expired',
                    'issue_date' => Carbon::now()->subDays(rand(30, 365))->format('Y-m-d'),
                    'expiry_date' => Carbon::now()->addDays(rand(30, 365))->format('Y-m-d'),
                ];
            }
        }
        
        return $certifications;
    }

    private function generateMonthlyPurchases()
    {
        $purchases = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $purchases[] = [
                'month' => $month->format('M Y'),
                'transactions' => rand(5, 25),
                'quantity_kg' => rand(100, 1000),
                'amount' => rand(500000, 2000000),
                'average_price_per_kg' => rand(800, 1200),
            ];
        }
        return $purchases;
    }

    private function generateFarmerCooperatives($count)
    {
        $coops = ['SCOOP-CA YAPLEU', 'COOP-CA GOIN', 'ECOOKIM', 'CAPEDIG', 'COOPAGA', 'SOCABB'];
        $farmerCoops = [];
        
        for ($i = 0; $i < min($count, count($coops)); $i++) {
            $farmerCoops[] = [
                'name' => $coops[$i],
                'member_since' => Carbon::now()->subDays(rand(100, 1000))->format('Y-m-d'),
                'transactions_count' => rand(10, 100),
                'total_amount' => rand(1000000, 5000000),
                'status' => 'Active',
                'role' => rand(0, 1) ? 'Member' : 'Committee Member',
            ];
        }
        
        return $farmerCoops;
    }

    private function generateFarmerProducts()
    {
        return [
            [
                'product' => 'Cocoa',
                'quantity_sold' => rand(500, 2000) . ' kg',
                'average_price' => rand(800, 1200) . ' FCFA/kg',
                'quality_grade' => rand(0, 1) ? 'Grade I' : 'Grade II',
                'last_sale' => Carbon::now()->subDays(rand(1, 30))->format('Y-m-d'),
            ],
            [
                'product' => 'Coffee',
                'quantity_sold' => rand(200, 800) . ' kg',
                'average_price' => rand(600, 1000) . ' FCFA/kg',
                'quality_grade' => rand(0, 1) ? 'Premium' : 'Standard',
                'last_sale' => Carbon::now()->subDays(rand(1, 45))->format('Y-m-d'),
            ],
        ];
    }

    private function generateTransactionPatterns()
    {
        return [
            'preferred_days' => ['Monday', 'Wednesday', 'Friday'],
            'peak_hours' => '10:00 AM - 2:00 PM',
            'average_transaction_size' => rand(20, 100) . ' kg',
            'payment_preference' => rand(0, 1) ? 'Push Account' : 'Cash',
            'seasonal_activity' => [
                'high_season' => 'October - February',
                'low_season' => 'June - August',
            ],
        ];
    }

    private function generateBalanceHistory()
    {
        $history = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $history[] = [
                'date' => $date->format('Y-m-d'),
                'balance' => rand(10000, 200000),
                'change' => rand(-50000, 100000),
            ];
        }
        return $history;
    }

    private function generateRankingHistory()
    {
        $history = [];
        for ($i = 11; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $history[] = [
                'month' => $month->format('M Y'),
                'rank' => rand(1, 100),
                'score' => rand(60, 95),
                'percentile' => rand(70, 95),
            ];
        }
        return $history;
    }

    private function generateFarmerAchievements()
    {
        $achievements = [
            ['title' => 'Top Producer', 'description' => 'Exceeded production targets for 3 consecutive months', 'date' => Carbon::now()->subDays(30)->format('Y-m-d')],
            ['title' => 'Digital Pioneer', 'description' => 'Early adopter of Push payment system', 'date' => Carbon::now()->subDays(60)->format('Y-m-d')],
            ['title' => 'Quality Champion', 'description' => 'Consistently delivered Grade I cocoa', 'date' => Carbon::now()->subDays(90)->format('Y-m-d')],
            ['title' => 'Sustainable Farmer', 'description' => 'Obtained organic certification', 'date' => Carbon::now()->subDays(120)->format('Y-m-d')],
        ];
        
        return array_slice($achievements, 0, rand(2, 4));
    }

    private function generateRecentActivities()
    {
        $activities = [];
        $types = ['Purchase', 'Withdrawal', 'Recharge', 'Transfer', 'Payment'];
        
        for ($i = 0; $i < 10; $i++) {
            $type = $types[array_rand($types)];
            $activities[] = [
                'date' => Carbon::now()->subDays(rand(0, 30))->format('Y-m-d H:i'),
                'type' => $type,
                'description' => $this->getActivityDescription($type),
                'amount' => rand(5000, 100000),
                'status' => rand(0, 9) ? 'Completed' : 'Pending',
            ];
        }
        
        return $activities;
    }

    private function getActivityDescription($type)
    {
        $descriptions = [
            'Purchase' => 'Sold cocoa to SCOOP-CA YAPLEU',
            'Withdrawal' => 'Withdrew cash from POS terminal',
            'Recharge' => 'Recharged Push account via mobile money',
            'Transfer' => 'Sent money to family member',
            'Payment' => 'Paid for agricultural supplies',
        ];
        
        return $descriptions[$type] ?? 'Unknown activity';
    }
}