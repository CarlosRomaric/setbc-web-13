<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Farmer Scoring Dashboard | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.js"></script>
    
    <!-- DataTables -->
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #10b981;
            --secondary-color: #f8f9fa;
            --success-color: #22c55e;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --info-color: #3b82f6;
        }
        
        body {
            background-color: #f5f6fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--primary-color) 0%, #059669 100%);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            border: none;
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }
        
        .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            margin: 10px 0;
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: #6c757d;
            font-weight: 500;
        }
        
        .stat-icon {
            font-size: 2.5rem;
            opacity: 0.7;
        }
        
        .chart-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 25px;
        }
        
        .chart-container canvas {
            max-height: 400px !important;
        }
        
        /* Activity Calendar Styles */
        .calendar-container {
            display: flex;
            gap: 15px;
            overflow-x: auto;
            padding: 15px;
            background: white;
            border-radius: 10px;
        }
        
        .month-block {
            min-width: 150px;
        }
        
        .month-title {
            font-size: 0.9rem;
            font-weight: 600;
            color: #495057;
            margin-bottom: 8px;
        }
        
        .days-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
        }
        
        .day-cell {
            width: 18px;
            height: 18px;
            border-radius: 3px;
            position: relative;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .day-cell:hover {
            transform: scale(1.2);
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }
        
        .day-cell.none { background: #e9ecef; }
        .day-cell.low { background: #86efac; }
        .day-cell.medium { background: #22c55e; }
        .day-cell.high { background: #16a34a; }
        
        .day-cell.today {
            box-shadow: 0 0 0 2px #3b82f6;
        }
        
        .tooltip-custom {
            position: absolute;
            bottom: 25px;
            left: 50%;
            transform: translateX(-50%);
            background: #212529;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
            white-space: nowrap;
            z-index: 1000;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.2s;
        }
        
        .day-cell:hover .tooltip-custom {
            opacity: 1;
        }
        
        .table-responsive {
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        
        .farmer-photo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .rank-badge {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .rank-1 { background: #ffd700; color: #000; }
        .rank-2 { background: #c0c0c0; color: #000; }
        .rank-3 { background: #cd7f32; color: #fff; }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .status-excellent { background: #dcfce7; color: #166534; }
        .status-good { background: #dbeafe; color: #1e40af; }
        .status-average { background: #f3f4f6; color: #374151; }
        
        .trend-up { color: #22c55e; }
        .trend-down { color: #ef4444; }
        
        .progress-bar-container {
            width: 100px;
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #22c55e 0%, #16a34a 100%);
            transition: width 0.3s ease;
        }
        
        .loading-spinner {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
        }
        
        .loading-spinner.active {
            display: block;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center" href="{{ route('backend.dashboard') }}">
                <i class="fas fa-arrow-left me-3"></i>
                <span class="fw-bold">SETBC - Farmer Scoring Dashboard</span>
            </a>
            <div class="d-flex align-items-center">
                <span class="text-white me-3">
                    <i class="fas fa-clock"></i> Last Update: <span id="lastUpdate">{{ $last_update ?? 'Loading...' }}</span>
                </span>
                <button class="btn btn-light btn-sm me-2" onclick="refreshData()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
                <button class="btn btn-warning btn-sm" onclick="exportData()">
                    <i class="fas fa-download"></i> Export
                </button>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container-fluid py-4">
        <!-- Filters Row -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-3">
                                <label class="form-label">Date Range</label>
                                <select class="form-select" id="dateRange" onchange="applyFilters()">
                                    <option value="7days">Last 7 Days</option>
                                    <option value="30days" selected>Last 30 Days</option>
                                    <option value="90days">Last 90 Days</option>
                                    <option value="year">This Year</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Delegation</label>
                                <select class="form-select" id="delegationFilter" onchange="applyFilters()">
                                    <option value="">All Delegations</option>
                                    <option value="ABENGOUROU">ABENGOUROU</option>
                                    <option value="DALOA">DALOA</option>
                                    <option value="GAGNOA">GAGNOA</option>
                                    <option value="SAN-PEDRO">SAN-PEDRO</option>
                                    <option value="SOUBRE">SOUBRE</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Cooperative</label>
                                <select class="form-select" id="cooperativeFilter" onchange="applyFilters()">
                                    <option value="">All Cooperatives</option>
                                    @foreach($cooperative_distribution ?? [] as $coop)
                                    <option value="{{ $coop['name'] }}">{{ $coop['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <button class="btn btn-primary w-100" onclick="applyFilters()">
                                    <i class="fas fa-filter"></i> Apply Filters
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Key Metrics Row -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stat-label">Total Farmers</div>
                            <div class="stat-number text-primary">{{ number_format($farmer_metrics['total_farmers'] ?? 0) }}</div>
                            <small class="text-success">
                                <i class="fas fa-arrow-up"></i> {{ $farmer_metrics['new_farmers_month'] ?? 0 }} this month
                            </small>
                        </div>
                        <div class="stat-icon text-primary">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stat-label">Active Farmers</div>
                            <div class="stat-number text-success">{{ number_format($farmer_metrics['active_farmers'] ?? 0) }}</div>
                            <small class="text-muted">
                                {{ round(($farmer_metrics['active_farmers'] ?? 0) / max(($farmer_metrics['total_farmers'] ?? 1), 1) * 100) }}% of total
                            </small>
                        </div>
                        <div class="stat-icon text-success">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stat-label">Total Push Balance</div>
                            <div class="stat-number text-info">{{ number_format($farmer_metrics['total_push_balance'] ?? 0) }}</div>
                            <small class="text-muted">
                                Avg: {{ number_format($farmer_metrics['avg_push_balance'] ?? 0) }} FCFA
                            </small>
                        </div>
                        <div class="stat-icon text-info">
                            <i class="fas fa-wallet"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stat-label">Total Withdrawals</div>
                            <div class="stat-number text-warning">{{ number_format($farmer_metrics['total_withdrawals'] ?? 0) }}</div>
                            <small class="text-muted">
                                POS: {{ number_format($farmer_metrics['withdrawal_by_pos'] ?? 0) }}
                            </small>
                        </div>
                        <div class="stat-icon text-warning">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Farmers Table -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="chart-container">
                    <h5 class="mb-4">
                        <i class="fas fa-trophy text-warning"></i> Top Performing Farmers
                    </h5>
                    <div class="table-responsive">
                        <table class="table table-hover" id="topFarmersTable">
                            <thead class="table-light">
                                <tr>
                                    <th>Rank</th>
                                    <th>Farmer</th>
                                    <th>Purchases</th>
                                    <th>Total Amount</th>
                                    <th>Push Balance</th>
                                    <th>Withdrawals</th>
                                    <th>POS</th>
                                    <th>Push</th>
                                    <th>Cooperatives</th>
                                    <th>Score</th>
                                    <th>Status</th>
                                    <th>Features</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($top_farmers ?? [] as $farmer)
                                <tr class="farmer-row" data-farmer-id="{{ $farmer['id'] }}" style="cursor: pointer;" 
                                    onclick="showFarmerDetail('{{ $farmer['id'] }}')">
                                    <td>
                                        @if($farmer['rank'] <= 3)
                                        <div class="rank-badge rank-{{ $farmer['rank'] }}">
                                            {{ $farmer['rank'] }}
                                        </div>
                                        @else
                                        <span class="fw-bold">{{ $farmer['rank'] }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <img src="{{ $farmer['photo'] }}" alt="{{ $farmer['name'] }}" class="farmer-photo me-2">
                                            <div>
                                                <div class="fw-bold">{{ $farmer['name'] }}</div>
                                                <small class="text-muted">{{ $farmer['id'] }}</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div>{{ $farmer['purchases'] }}</div>
                                        <small class="{{ $farmer['trend'] == 'up' ? 'trend-up' : 'trend-down' }}">
                                            <i class="fas fa-arrow-{{ $farmer['trend'] }}"></i> {{ $farmer['trend_value'] }}%
                                        </small>
                                    </td>
                                    <td>{{ number_format($farmer['total_amount']) }} FCFA</td>
                                    <td>{{ number_format($farmer['push_balance']) }} FCFA</td>
                                    <td>{{ $farmer['withdrawals'] }}</td>
                                    <td>{{ $farmer['withdrawal_by_pos'] }}</td>
                                    <td>{{ $farmer['withdrawal_by_push'] }}</td>
                                    <td>{{ $farmer['cooperatives_count'] }}</td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <span class="me-2">{{ $farmer['score'] }}</span>
                                            <div class="progress-bar-container">
                                                <div class="progress-bar-fill" style="width: {{ $farmer['score'] }}%"></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-{{ $farmer['status'] }}">
                                            {{ ucfirst($farmer['status']) }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <span class="badge bg-{{ $farmer['push_business_receiver'] == 'Yes' ? 'success' : 'secondary' }}" 
                                                  title="Push Business">PB</span>
                                            <span class="badge bg-{{ $farmer['recharge_from_pos'] == 'Yes' ? 'success' : 'secondary' }}" 
                                                  title="POS Recharge">PR</span>
                                            <span class="badge bg-{{ $farmer['recharge_from_mobile'] == 'Yes' ? 'success' : 'secondary' }}" 
                                                  title="Mobile Money">MM</span>
                                            <span class="badge bg-{{ $farmer['push_to_push_transfer'] == 'Yes' ? 'success' : 'secondary' }}" 
                                                  title="P2P Transfer">P2P</span>
                                            <span class="badge bg-{{ $farmer['pos_from_cooperative'] == 'Yes' ? 'primary' : 'secondary' }}" 
                                                  title="Coop POS">CP</span>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <!-- Push Metrics Chart -->
            <div class="col-lg-6 mb-3">
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-credit-card text-primary"></i> Push Account Metrics
                    </h5>
                    <canvas id="pushMetricsChart"></canvas>
                    <div class="mt-3">
                        <div class="row text-center">
                            <div class="col-4">
                                <div class="fw-bold">{{ number_format($push_metrics['total_push_accounts'] ?? 0) }}</div>
                                <small class="text-muted">Total Accounts</small>
                            </div>
                            <div class="col-4">
                                <div class="fw-bold">{{ number_format($push_metrics['active_push_accounts'] ?? 0) }}</div>
                                <small class="text-muted">Active Accounts</small>
                            </div>
                            <div class="col-4">
                                <div class="fw-bold">{{ number_format($push_metrics['avg_balance'] ?? 0) }}</div>
                                <small class="text-muted">Avg Balance</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Withdrawal Patterns Chart -->
            <div class="col-lg-6 mb-3">
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-hand-holding-usd text-warning"></i> Withdrawal Patterns
                    </h5>
                    <canvas id="withdrawalChart"></canvas>
                    <div class="mt-3">
                        <div class="row text-center">
                            <div class="col-4">
                                <div class="fw-bold">{{ number_format($withdrawal_metrics['total_withdrawals'] ?? 0) }}</div>
                                <small class="text-muted">Total</small>
                            </div>
                            <div class="col-4">
                                <div class="fw-bold">{{ number_format($withdrawal_metrics['pos_withdrawals'] ?? 0) }}</div>
                                <small class="text-muted">POS</small>
                            </div>
                            <div class="col-4">
                                <div class="fw-bold">{{ number_format($withdrawal_metrics['push_withdrawals'] ?? 0) }}</div>
                                <small class="text-muted">Push</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recharge and POS Metrics Row -->
        <div class="row mb-4">
            <!-- Recharge Methods -->
            <div class="col-lg-6 mb-3">
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-bolt text-success"></i> Recharge Methods Distribution
                    </h5>
                    <canvas id="rechargeChart"></canvas>
                    <div class="mt-3">
                        <div class="row">
                            @foreach($recharge_metrics['source_distribution'] ?? [] as $source)
                            <div class="col-6 mb-2">
                                <div class="d-flex justify-content-between">
                                    <small>{{ $source['source'] }}</small>
                                    <strong>{{ $source['percentage'] }}%</strong>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- POS Usage -->
            <div class="col-lg-6 mb-3">
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-store text-info"></i> POS Transaction Distribution
                    </h5>
                    <canvas id="posChart"></canvas>
                    <div class="mt-3">
                        <div class="row text-center">
                            <div class="col-6">
                                <div class="fw-bold text-primary">{{ $pos_metrics['cooperative_pos_usage']['percentage'] ?? 0 }}%</div>
                                <small class="text-muted">Cooperative POS</small>
                            </div>
                            <div class="col-6">
                                <div class="fw-bold text-secondary">{{ $pos_metrics['merchant_pos_usage']['percentage'] ?? 0 }}%</div>
                                <small class="text-muted">Merchant POS</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cooperative Distribution -->
        <div class="row mb-4">
            <div class="col-lg-8">
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-building text-primary"></i> Farmer Distribution by Cooperative
                    </h5>
                    <canvas id="cooperativeChart"></canvas>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="chart-container">
                    <h5 class="mb-3">Top Cooperatives</h5>
                    <div class="list-group list-group-flush">
                        @foreach(array_slice($cooperative_distribution ?? [], 0, 5) as $coop)
                        <div class="list-group-item px-0">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1">{{ $coop['name'] }}</h6>
                                    <small class="text-muted">{{ $coop['farmers_count'] }} farmers</small>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold">{{ $coop['percentage'] }}%</div>
                                    <small class="text-muted">{{ number_format($coop['total_volume']) }} kg</small>
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly Trends -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-chart-line text-success"></i> Monthly Activity Trends
                    </h5>
                    <canvas id="monthlyTrendsChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Activity Calendar -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-calendar-alt text-info"></i> Farmer Activity Calendar
                    </h5>
                    <div class="calendar-container">
                        @foreach($activity_calendar ?? [] as $month => $days)
                        <div class="month-block">
                            <div class="month-title">{{ $month }}</div>
                            <div class="days-grid">
                                @foreach($days as $day)
                                <div class="day-cell {{ $day['status'] }} {{ $day['is_today'] ? 'today' : '' }}" 
                                     data-date="{{ $day['date'] }}"
                                     data-activity="{{ $day['activity_level'] }}"
                                     data-purchases="{{ $day['purchases'] }}"
                                     data-withdrawals="{{ $day['withdrawals'] }}">
                                    <div class="tooltip-custom">
                                        <strong>{{ \Carbon\Carbon::parse($day['date'])->format('M d, Y') }}</strong><br>
                                        Activity: {{ $day['activity_level'] }}%<br>
                                        Purchases: {{ $day['purchases'] }}<br>
                                        Withdrawals: {{ $day['withdrawals'] }}
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        @endforeach
                    </div>
                    <div class="mt-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge bg-secondary">No activity</span>
                            <span class="badge bg-success bg-opacity-25 text-dark">Low</span>
                            <span class="badge bg-success bg-opacity-50">Medium</span>
                            <span class="badge bg-success">High</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Loading Spinner -->
    <div class="loading-spinner">
        <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    </div>

    <!-- Farmer Detail Modal -->
    <div class="modal fade" id="farmerDetailModal" tabindex="-1" aria-labelledby="farmerDetailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="farmerDetailModalLabel">
                        <i class="fas fa-user-circle"></i> Farmer Details
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="farmerDetailContent">
                    <div class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading farmer details...</span>
                        </div>
                        <p class="mt-2">Loading farmer details...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
        // Initialize charts
        let pushChart, withdrawalChart, rechargeChart, posChart, cooperativeChart, trendsChart;
        
        document.addEventListener('DOMContentLoaded', function() {
            initializeCharts();
            initializeDataTable();
        });
        
        function initializeDataTable() {
            $('#topFarmersTable').DataTable({
                pageLength: 10,
                responsive: true,
                order: [[0, 'asc']],
                language: {
                    search: "Search farmers:",
                    lengthMenu: "Show _MENU_ farmers",
                    info: "Showing _START_ to _END_ of _TOTAL_ farmers",
                    paginate: {
                        first: "First",
                        last: "Last",
                        next: "Next",
                        previous: "Previous"
                    }
                }
            });
        }
        
        function initializeCharts() {
            // Push Metrics Chart
            const pushCtx = document.getElementById('pushMetricsChart').getContext('2d');
            pushChart = new Chart(pushCtx, {
                type: 'doughnut',
                data: {
                    labels: {!! json_encode(array_column($push_metrics['balance_distribution'] ?? [], 'range')) !!},
                    datasets: [{
                        data: {!! json_encode(array_column($push_metrics['balance_distribution'] ?? [], 'count')) !!},
                        backgroundColor: [
                            '#e3f2fd',
                            '#90caf9',
                            '#42a5f5',
                            '#1e88e5',
                            '#1565c0'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
            
            // Withdrawal Chart
            const withdrawalCtx = document.getElementById('withdrawalChart').getContext('2d');
            withdrawalChart = new Chart(withdrawalCtx, {
                type: 'bar',
                data: {
                    labels: {!! json_encode(array_column($withdrawal_metrics['frequency_distribution'] ?? [], 'range')) !!},
                    datasets: [{
                        label: 'Withdrawal Frequency',
                        data: {!! json_encode(array_column($withdrawal_metrics['frequency_distribution'] ?? [], 'count')) !!},
                        backgroundColor: '#ffc107'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
            
            // Recharge Chart
            const rechargeCtx = document.getElementById('rechargeChart').getContext('2d');
            rechargeChart = new Chart(rechargeCtx, {
                type: 'pie',
                data: {
                    labels: {!! json_encode(array_column($recharge_metrics['source_distribution'] ?? [], 'source')) !!},
                    datasets: [{
                        data: {!! json_encode(array_column($recharge_metrics['source_distribution'] ?? [], 'percentage')) !!},
                        backgroundColor: [
                            '#22c55e',
                            '#3b82f6',
                            '#f59e0b',
                            '#ef4444'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
            
            // POS Chart
            const posCtx = document.getElementById('posChart').getContext('2d');
            posChart = new Chart(posCtx, {
                type: 'bar',
                data: {
                    labels: {!! json_encode(array_column($pos_metrics['pos_locations'] ?? [], 'location')) !!},
                    datasets: [{
                        label: 'POS Locations',
                        data: {!! json_encode(array_column($pos_metrics['pos_locations'] ?? [], 'count')) !!},
                        backgroundColor: '#0dcaf0'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
            
            // Cooperative Chart
            const coopCtx = document.getElementById('cooperativeChart').getContext('2d');
            cooperativeChart = new Chart(coopCtx, {
                type: 'bar',
                data: {
                    labels: {!! json_encode(array_column(array_slice($cooperative_distribution ?? [], 0, 8), 'name')) !!},
                    datasets: [{
                        label: 'Number of Farmers',
                        data: {!! json_encode(array_column(array_slice($cooperative_distribution ?? [], 0, 8), 'farmers_count')) !!},
                        backgroundColor: '#10b981'
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
            
            // Monthly Trends Chart
            const trendsCtx = document.getElementById('monthlyTrendsChart').getContext('2d');
            trendsChart = new Chart(trendsCtx, {
                type: 'line',
                data: {
                    labels: {!! json_encode(array_column($monthly_trends ?? [], 'month')) !!},
                    datasets: [
                        {
                            label: 'Purchases',
                            data: {!! json_encode(array_column($monthly_trends ?? [], 'purchases')) !!},
                            borderColor: '#22c55e',
                            backgroundColor: 'rgba(34, 197, 94, 0.1)',
                            tension: 0.3
                        },
                        {
                            label: 'Withdrawals',
                            data: {!! json_encode(array_column($monthly_trends ?? [], 'withdrawals')) !!},
                            borderColor: '#f59e0b',
                            backgroundColor: 'rgba(245, 158, 11, 0.1)',
                            tension: 0.3
                        },
                        {
                            label: 'Recharges',
                            data: {!! json_encode(array_column($monthly_trends ?? [], 'recharges')) !!},
                            borderColor: '#3b82f6',
                            backgroundColor: 'rgba(59, 130, 246, 0.1)',
                            tension: 0.3
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }
        
        function applyFilters() {
            const dateRange = document.getElementById('dateRange').value;
            const delegation = document.getElementById('delegationFilter').value;
            const cooperative = document.getElementById('cooperativeFilter').value;
            
            // Show loading spinner
            document.querySelector('.loading-spinner').classList.add('active');
            
            // Build query parameters
            const params = new URLSearchParams({
                date_range: dateRange,
                delegation: delegation,
                cooperative: cooperative
            });
            
            // Reload page with filters
            window.location.href = `{{ route('backend.farmer.scoring.dashboard') }}?${params.toString()}`;
        }
        
        function refreshData() {
            document.querySelector('.loading-spinner').classList.add('active');
            
            fetch('{{ route('backend.farmer.scoring.data') }}', {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                }
            })
            .then(response => response.json())
            .then(data => {
                // Update last update time
                document.getElementById('lastUpdate').textContent = new Date().toLocaleString();
                
                // Reload page to refresh all data
                location.reload();
            })
            .catch(error => {
                console.error('Error refreshing data:', error);
                alert('Failed to refresh data. Please try again.');
            })
            .finally(() => {
                document.querySelector('.loading-spinner').classList.remove('active');
            });
        }
        
        function exportData() {
            alert('Export functionality will be implemented soon!');
        }
        
        // Auto-refresh every 5 minutes
        setInterval(function() {
            refreshData();
        }, 300000);

        // Farmer detail functions
        function showFarmerDetail(farmerId) {
            // Show the modal
            const modal = new bootstrap.Modal(document.getElementById('farmerDetailModal'));
            modal.show();
            
            // Reset modal content to loading state
            document.getElementById('farmerDetailContent').innerHTML = `
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading farmer details...</span>
                    </div>
                    <p class="mt-2">Loading farmer details...</p>
                </div>
            `;
            
            // Fetch farmer details
            fetch(`{{ route('backend.farmer.scoring.dashboard') }}/farmer/${farmerId}`, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                }
            })
            .then(response => response.json())
            .then(data => {
                displayFarmerDetail(data);
            })
            .catch(error => {
                console.error('Error loading farmer details:', error);
                document.getElementById('farmerDetailContent').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        Failed to load farmer details. Please try again.
                    </div>
                `;
            });
        }

        function displayFarmerDetail(data) {
            const farmer = data.farmer;
            const detailedInfo = data.detailed_info;
            const financialSummary = data.financial_summary;
            const activityBreakdown = data.activity_breakdown;
            const pushAccountDetails = data.push_account_details;
            const performanceMetrics = data.performance_metrics;
            const recentActivities = data.recent_activities;

            const content = `
                <!-- Farmer Header -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card border-0 bg-gradient-primary text-white">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-auto">
                                        <img src="${farmer.photo}" alt="${farmer.name}" 
                                             class="rounded-circle" style="width: 80px; height: 80px; object-fit: cover;">
                                    </div>
                                    <div class="col">
                                        <h3 class="mb-1">${farmer.name}</h3>
                                        <p class="mb-1"><strong>ID:</strong> ${farmer.id}</p>
                                        <p class="mb-1"><strong>Rank:</strong> #${farmer.rank} | <strong>Score:</strong> ${farmer.score}/100</p>
                                        <span class="badge bg-light text-dark">${farmer.status.charAt(0).toUpperCase() + farmer.status.slice(1)} Performance</span>
                                    </div>
                                    <div class="col-auto text-end">
                                        <div class="row">
                                            <div class="col-12 mb-2">
                                                <h4 class="mb-0">${formatNumber(farmer.total_amount)} FCFA</h4>
                                                <small>Total Earnings</small>
                                            </div>
                                            <div class="col-12">
                                                <h5 class="mb-0">${farmer.purchases}</h5>
                                                <small>Purchases</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Stats -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-center">
                            <div class="card-body">
                                <h4 class="text-success">${formatNumber(farmer.push_balance)}</h4>
                                <small class="text-muted">Push Balance (FCFA)</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center">
                            <div class="card-body">
                                <h4 class="text-warning">${farmer.withdrawals}</h4>
                                <small class="text-muted">Total Withdrawals</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center">
                            <div class="card-body">
                                <h4 class="text-info">${farmer.cooperatives_count}</h4>
                                <small class="text-muted">Cooperatives</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-center">
                            <div class="card-body">
                                <h4 class="text-primary">${detailedInfo.age}</h4>
                                <small class="text-muted">Age (Years)</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabs -->
                <ul class="nav nav-tabs" id="farmerDetailTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab">
                            <i class="fas fa-user"></i> Overview
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="financial-tab" data-bs-toggle="tab" data-bs-target="#financial" type="button" role="tab">
                            <i class="fas fa-wallet"></i> Financial
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="push-tab" data-bs-toggle="tab" data-bs-target="#push" type="button" role="tab">
                            <i class="fas fa-credit-card"></i> Push Account
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="activity-tab" data-bs-toggle="tab" data-bs-target="#activity" type="button" role="tab">
                            <i class="fas fa-chart-line"></i> Activity
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="performance-tab" data-bs-toggle="tab" data-bs-target="#performance" type="button" role="tab">
                            <i class="fas fa-trophy"></i> Performance
                        </button>
                    </li>
                </ul>

                <div class="tab-content mt-3" id="farmerDetailTabsContent">
                    <!-- Overview Tab -->
                    <div class="tab-pane fade show active" id="overview" role="tabpanel">
                        <div class="row">
                            <div class="col-md-6">
                                <h6><i class="fas fa-info-circle"></i> Personal Information</h6>
                                <table class="table table-sm">
                                    <tr><td><strong>Phone:</strong></td><td>${detailedInfo.phone}</td></tr>
                                    <tr><td><strong>Gender:</strong></td><td>${detailedInfo.gender}</td></tr>
                                    <tr><td><strong>Registration:</strong></td><td>${detailedInfo.registration_date}</td></tr>
                                    <tr><td><strong>Village:</strong></td><td>${detailedInfo.location.village}</td></tr>
                                    <tr><td><strong>Department:</strong></td><td>${detailedInfo.location.department}</td></tr>
                                    <tr><td><strong>Region:</strong></td><td>${detailedInfo.location.region}</td></tr>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <h6><i class="fas fa-seedling"></i> Plots Information</h6>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead><tr><th>Plot ID</th><th>Size (ha)</th><th>Crop</th><th>Status</th></tr></thead>
                                        <tbody>
                                            ${detailedInfo.plots.map(plot => `
                                                <tr>
                                                    <td>${plot.plot_id}</td>
                                                    <td>${plot.size_hectares}</td>
                                                    <td>${plot.crop_type}</td>
                                                    <td><span class="badge bg-${plot.certification_status === 'Certified' ? 'success' : 'warning'}">${plot.certification_status}</span></td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Certifications -->
                        ${detailedInfo.certifications.length > 0 ? `
                        <div class="row mt-3">
                            <div class="col-12">
                                <h6><i class="fas fa-certificate"></i> Certifications</h6>
                                <div class="row">
                                    ${detailedInfo.certifications.map(cert => `
                                        <div class="col-md-6 mb-2">
                                            <div class="card">
                                                <div class="card-body p-2">
                                                    <strong>${cert.name}</strong>
                                                    <span class="badge bg-${cert.status === 'Active' ? 'success' : 'danger'} ms-2">${cert.status}</span>
                                                    <br><small class="text-muted">Expires: ${cert.expiry_date}</small>
                                                </div>
                                            </div>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        </div>
                        ` : ''}
                    </div>

                    <!-- Financial Tab -->
                    <div class="tab-pane fade" id="financial" role="tabpanel">
                        <div class="row">
                            <div class="col-md-8">
                                <h6><i class="fas fa-chart-bar"></i> Monthly Purchases</h6>
                                <div class="table-responsive">
                                    <table class="table">
                                        <thead>
                                            <tr><th>Month</th><th>Transactions</th><th>Quantity (kg)</th><th>Amount (FCFA)</th><th>Avg Price/kg</th></tr>
                                        </thead>
                                        <tbody>
                                            ${activityBreakdown.purchases_by_month.map(month => `
                                                <tr>
                                                    <td>${month.month}</td>
                                                    <td>${month.transactions}</td>
                                                    <td>${formatNumber(month.quantity_kg)}</td>
                                                    <td>${formatNumber(month.amount)}</td>
                                                    <td>${formatNumber(month.average_price_per_kg)}</td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <h6><i class="fas fa-money-bill-wave"></i> Financial Summary</h6>
                                <div class="card">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Total Earnings:</span>
                                            <strong>${formatNumber(financialSummary.total_earnings)} FCFA</strong>
                                        </div>
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Total Withdrawals:</span>
                                            <strong>${formatNumber(financialSummary.total_withdrawals_amount)} FCFA</strong>
                                        </div>
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Total Recharges:</span>
                                            <strong>${formatNumber(financialSummary.total_recharges_amount)} FCFA</strong>
                                        </div>
                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Avg Transaction:</span>
                                            <strong>${formatNumber(financialSummary.average_transaction)} FCFA</strong>
                                        </div>
                                        <hr>
                                        <div class="d-flex justify-content-between mb-1">
                                            <span>Cash:</span>
                                            <span>${financialSummary.payment_methods.cash_percentage}%</span>
                                        </div>
                                        <div class="d-flex justify-content-between">
                                            <span>Push:</span>
                                            <span>${financialSummary.payment_methods.push_percentage}%</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Push Account Tab -->
                    <div class="tab-pane fade" id="push" role="tabpanel">
                        <div class="row">
                            <div class="col-md-4">
                                <h6><i class="fas fa-info-circle"></i> Account Information</h6>
                                <div class="card">
                                    <div class="card-body">
                                        <p><strong>Account Number:</strong> ${pushAccountDetails.account_number}</p>
                                        <p><strong>Status:</strong> <span class="badge bg-success">${pushAccountDetails.account_status}</span></p>
                                        <p><strong>Current Balance:</strong> ${formatNumber(farmer.push_balance)} FCFA</p>
                                        <p><strong>Transactions (30 days):</strong> ${pushAccountDetails.transactions_last_30_days}</p>
                                    </div>
                                </div>

                                <h6 class="mt-3"><i class="fas fa-cogs"></i> Features Used</h6>
                                <div class="card">
                                    <div class="card-body">
                                        ${Object.entries(pushAccountDetails.push_features_used).map(([feature, used]) => `
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>${feature.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}:</span>
                                                <span class="badge bg-${used === 'Yes' ? 'success' : 'secondary'}">${used}</span>
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <h6><i class="fas fa-arrow-down"></i> Withdrawal Methods</h6>
                                <div class="card">
                                    <div class="card-body">
                                        ${Object.entries(pushAccountDetails.withdrawal_methods).map(([method, count]) => `
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>${method.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}:</span>
                                                <span>${count}</span>
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>

                                <h6 class="mt-3"><i class="fas fa-arrow-up"></i> Recharge Sources</h6>
                                <div class="card">
                                    <div class="card-body">
                                        ${Object.entries(pushAccountDetails.recharge_sources).map(([source, count]) => `
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>${source.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}:</span>
                                                <span>${count}</span>
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <h6><i class="fas fa-history"></i> Recent Activities</h6>
                                <div style="max-height: 400px; overflow-y: auto;">
                                    ${recentActivities.slice(0, 8).map(activity => `
                                        <div class="card mb-2">
                                            <div class="card-body p-2">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div>
                                                        <strong>${activity.type}</strong>
                                                        <br><small class="text-muted">${activity.description}</small>
                                                        <br><small class="text-muted">${activity.date}</small>
                                                    </div>
                                                    <div class="text-end">
                                                        <div>${formatNumber(activity.amount)} FCFA</div>
                                                        <span class="badge bg-${activity.status === 'Completed' ? 'success' : 'warning'}">${activity.status}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Activity Tab -->
                    <div class="tab-pane fade" id="activity" role="tabpanel">
                        <div class="row">
                            <div class="col-md-6">
                                <h6><i class="fas fa-building"></i> Cooperatives</h6>
                                <div class="table-responsive">
                                    <table class="table">
                                        <thead><tr><th>Cooperative</th><th>Member Since</th><th>Transactions</th><th>Amount</th><th>Role</th></tr></thead>
                                        <tbody>
                                            ${activityBreakdown.cooperatives.map(coop => `
                                                <tr>
                                                    <td>${coop.name}</td>
                                                    <td>${coop.member_since}</td>
                                                    <td>${coop.transactions_count}</td>
                                                    <td>${formatNumber(coop.total_amount)}</td>
                                                    <td><span class="badge bg-${coop.role === 'Member' ? 'primary' : 'success'}">${coop.role}</span></td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h6><i class="fas fa-leaf"></i> Products</h6>
                                <div class="table-responsive">
                                    <table class="table">
                                        <thead><tr><th>Product</th><th>Quantity</th><th>Avg Price</th><th>Grade</th><th>Last Sale</th></tr></thead>
                                        <tbody>
                                            ${activityBreakdown.products.map(product => `
                                                <tr>
                                                    <td>${product.product}</td>
                                                    <td>${product.quantity_sold}</td>
                                                    <td>${product.average_price}</td>
                                                    <td><span class="badge bg-info">${product.quality_grade}</span></td>
                                                    <td>${product.last_sale}</td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>

                                <h6 class="mt-3"><i class="fas fa-clock"></i> Transaction Patterns</h6>
                                <div class="card">
                                    <div class="card-body">
                                        <p><strong>Preferred Days:</strong> ${activityBreakdown.transaction_patterns.preferred_days.join(', ')}</p>
                                        <p><strong>Peak Hours:</strong> ${activityBreakdown.transaction_patterns.peak_hours}</p>
                                        <p><strong>Avg Transaction Size:</strong> ${activityBreakdown.transaction_patterns.average_transaction_size}</p>
                                        <p><strong>Payment Preference:</strong> ${activityBreakdown.transaction_patterns.payment_preference}</p>
                                        <p><strong>High Season:</strong> ${activityBreakdown.transaction_patterns.seasonal_activity.high_season}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Performance Tab -->
                    <div class="tab-pane fade" id="performance" role="tabpanel">
                        <div class="row">
                            <div class="col-md-4">
                                <h6><i class="fas fa-chart-line"></i> Performance Scores</h6>
                                <div class="card">
                                    <div class="card-body">
                                        ${Object.entries(performanceMetrics).filter(([key]) => key.includes('score')).map(([metric, score]) => `
                                            <div class="mb-3">
                                                <div class="d-flex justify-content-between mb-1">
                                                    <span>${metric.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}:</span>
                                                    <strong>${score}/100</strong>
                                                </div>
                                                <div class="progress">
                                                    <div class="progress-bar bg-${score >= 80 ? 'success' : score >= 60 ? 'warning' : 'danger'}" 
                                                         style="width: ${score}%"></div>
                                                </div>
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <h6><i class="fas fa-trophy"></i> Achievements</h6>
                                ${performanceMetrics.achievements.map(achievement => `
                                    <div class="card mb-2">
                                        <div class="card-body p-2">
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-medal text-warning me-2"></i>
                                                <div>
                                                    <strong>${achievement.title}</strong>
                                                    <br><small class="text-muted">${achievement.description}</small>
                                                    <br><small class="text-muted">${achievement.date}</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                `).join('')}
                            </div>
                            <div class="col-md-4">
                                <h6><i class="fas fa-history"></i> Ranking History</h6>
                                <div style="max-height: 300px; overflow-y: auto;">
                                    <table class="table table-sm">
                                        <thead><tr><th>Month</th><th>Rank</th><th>Score</th><th>Percentile</th></tr></thead>
                                        <tbody>
                                            ${performanceMetrics.ranking_history.slice(0, 6).map(history => `
                                                <tr>
                                                    <td>${history.month}</td>
                                                    <td>#${history.rank}</td>
                                                    <td>${history.score}</td>
                                                    <td>${history.percentile}%</td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            document.getElementById('farmerDetailContent').innerHTML = content;
            document.getElementById('farmerDetailModalLabel').innerHTML = `
                <i class="fas fa-user-circle"></i> ${farmer.name} - Detailed Information
            `;
        }

        function formatNumber(num) {
            return new Intl.NumberFormat().format(num);
        }
    </script>
</body>
</html>