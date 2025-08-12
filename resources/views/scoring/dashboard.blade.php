<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord - Scoring des Coopératives | SETBC</title>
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
            --primary-color: #2c5aa0;
            --secondary-color: #f8f9fa;
            --success-color: #198754;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #0dcaf0;
        }
        
        body {
            background-color: #f5f6fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--primary-color) 0%, #1e3a8a 100%);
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
        
        #topPerformersChart {
            cursor: pointer;
        }
        
        /* Activity Calendar Styles */
        .calendar-scroll-container {
            max-height: 400px;
            overflow-y: auto;
            overflow-x: hidden;
            border: 1px solid #dee2e6;
            border-radius: 10px;
            background: #f8f9fa;
            padding: 10px;
        }
        
        .activity-calendar-month {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 4px;
            min-height: 300px;
        }
        
        .calendar-week-header {
            font-size: 10px;
            text-align: center;
            font-weight: 600;
            color: #6c757d;
            padding: 5px;
        }
        
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
            max-width: 100%;
        }
        
        .calendar-header {
            background-color: #f8f9fa;
            padding: 8px 4px;
            text-align: center;
            font-weight: 600;
            font-size: 11px;
            color: #6c757d;
            border-radius: 4px;
        }
        
        .calendar-day {
            aspect-ratio: 1;
            border-radius: 4px;
            position: relative;
            cursor: pointer;
            transition: all 0.2s;
            min-height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            border: 1px solid #e0e0e0;
            flex-direction: column;
        }
        
        .calendar-day.empty {
            border: none;
            cursor: default;
        }
        
        .calendar-day.today {
            border: 2px solid #007bff;
            font-weight: bold;
        }
        
        .calendar-day.future {
            opacity: 0.5;
            cursor: default;
        }
        
        .calendar-day.has-activity {
            font-weight: 600;
        }
        
        .activity-indicator {
            font-size: 0.7em !important;
            line-height: 1 !important;
            margin-top: 1px;
            opacity: 0.8;
        }
        
        .calendar-day:hover {
            transform: scale(1.1);
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            z-index: 10;
        }
        
        .calendar-month-label {
            grid-column: span 7;
            font-size: 11px;
            font-weight: 600;
            color: #495057;
            padding: 5px 0;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
            margin-bottom: 3px;
        }
        
        /* Custom scrollbar for calendar */
        .calendar-scroll-container::-webkit-scrollbar {
            width: 8px;
        }
        
        .calendar-scroll-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .calendar-scroll-container::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 10px;
        }
        
        .calendar-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
        
        .activity-tooltip {
            position: absolute;
            bottom: 120%;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0, 0, 0, 0.9);
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 11px;
            white-space: nowrap;
            z-index: 1000;
            pointer-events: none;
            opacity: 0;
            transition: opacity 0.2s;
        }
        
        .activity-tooltip::after {
            content: '';
            position: absolute;
            top: 100%;
            left: 50%;
            transform: translateX(-50%);
            border: 5px solid transparent;
            border-top-color: rgba(0, 0, 0, 0.9);
        }
        
        .calendar-day:hover .activity-tooltip {
            opacity: 1;
        }
        
        .page-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color) 0%, #1e3a8a 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 25px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(44, 90, 160, 0.3);
        }
        
        .table {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        
        .table thead th {
            background: linear-gradient(135deg, var(--primary-color) 0%, #1e3a8a 100%);
            color: white;
            border: none;
            font-weight: 600;
            padding: 15px;
        }
        
        .table tbody td {
            padding: 15px;
            border-color: #f1f1f1;
        }
        
        .badge {
            border-radius: 20px;
            padding: 8px 15px;
            font-weight: 500;
        }
        
        .loading-spinner {
            display: none;
        }
        
        .loading-spinner.show {
            display: inline-block;
        }
        
        .refresh-button {
            position: relative;
            overflow: hidden;
        }
        
        .refresh-button .spinner-border {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
        
        #last-update {
            font-size: 0.85rem;
            color: #6c757d;
        }
        
        .metric-trend {
            font-size: 0.8rem;
            margin-top: 5px;
        }
        
        .trend-up {
            color: var(--success-color);
        }
        
        .trend-down {
            color: var(--danger-color);
        }
        
        .chart-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #333;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f1f1f1;
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="#">
                <i class="fas fa-chart-line me-2"></i>
                SETBC - Scoring des Coopératives
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3" id="last-update">
                    Dernière mise à jour: {{ \Carbon\Carbon::now()->format('d/m/Y H:i') }}
                </span>
                <button class="btn btn-outline-light btn-sm refresh-button" onclick="refreshData()">
                    <i class="fas fa-sync-alt me-1"></i>
                    <span class="button-text">Actualiser</span>
                    <div class="spinner-border spinner-border-sm loading-spinner" role="status">
                        <span class="visually-hidden">Chargement...</span>
                    </div>
                </button>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <!-- Page Header -->
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="h2 mb-2">
                        <i class="fas fa-analytics text-primary me-2"></i>
                        Tableau de Bord - Scoring des Coopératives
                    </h1>
                    <p class="text-muted mb-0">
                        Analyse des performances et métriques des coopératives agricoles
                        @if(isset($selected_delegation) && $selected_delegation)
                            <br><strong class="text-info">Filtre actif: {{ $selected_delegation }} ({{ count($cooperatives) }} coopératives)</strong>
                        @else
                            <br><span class="text-muted">Toutes les délégations ({{ count($cooperatives) }} coopératives)</span>
                        @endif
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <button class="btn btn-primary" onclick="calculateScoring()">
                        <i class="fas fa-calculator me-2"></i>
                        Recalculer le Scoring
                    </button>
                </div>
            </div>
        </div>

        <!-- Summary Statistics -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-primary">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-number text-primary" id="totalCooperatives">
                        {{ number_format($summary['total_cooperatives']) }}
                    </div>
                    <div class="stat-label">Coopératives Totales</div>
                    <div class="metric-trend">
                        <span class="text-success">
                            <i class="fas fa-check-circle"></i>
                            {{ number_format($summary['scored_cooperatives']) }} scorées
                            @if(isset($selected_delegation) && $selected_delegation)
                                ({{ number_format($summary['filtered_cooperatives']) }} filtrées)
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-success">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div class="stat-number text-success" id="totalTransactions">
                        {{ number_format($summary['total_transactions']) }}
                    </div>
                    <div class="stat-label">Transactions Totales</div>
                    <div class="metric-trend">
                        <span class="text-info">
                            <i class="fas fa-chart-line"></i>
                            {{ number_format($summary['avg_transactions']) }} moy/coop
                        </span>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-warning">
                        <i class="fas fa-coins"></i>
                    </div>
                    <div class="stat-number text-warning" id="totalAmount">
                        {{ number_format($summary['total_amount']) }}
                    </div>
                    <div class="stat-label">Montant Total (FCFA)</div>
                    <div class="metric-trend">
                        <span class="text-success">
                            <i class="fas fa-credit-card"></i>
                            {{ $summary['avg_push_ratio'] }}% Push
                        </span>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-info">
                        <i class="fas fa-seedling"></i>
                    </div>
                    <div class="stat-number text-info" id="totalFarmers">
                        {{ number_format($summary['total_farmers']) }}
                    </div>
                    <div class="stat-label">Producteurs Impactés</div>
                    <div class="metric-trend">
                        <span class="text-primary">
                            <i class="fas fa-handshake"></i>
                            Partenaires actifs
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Score Statistics Row -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-success">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="stat-number text-success" id="averageScore">
                        {{ number_format($summary['avg_score'], 1) }}
                    </div>
                    <div class="stat-label">Score Moyen</div>
                    <div class="metric-trend">
                        <span class="text-muted">
                            <i class="fas fa-star"></i>
                            Sur 100 points
                        </span>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-warning">
                        <i class="fas fa-medal"></i>
                    </div>
                    <div class="stat-number text-warning" id="excellentCount">
                        {{ $score_distribution['excellent'] ?? 0 }}
                    </div>
                    <div class="stat-label">Excellentes (80-100)</div>
                    <div class="metric-trend">
                        <span class="text-success">
                            <i class="fas fa-arrow-up"></i>
                            Top performers
                        </span>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-primary">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                    <div class="stat-number text-primary" id="goodCount">
                        {{ $score_distribution['good'] ?? 0 }}
                    </div>
                    <div class="stat-label">Bonnes (60-79)</div>
                    <div class="metric-trend">
                        <span class="text-info">
                            <i class="fas fa-thumbs-up"></i>
                            Bon niveau
                        </span>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card text-center">
                    <div class="stat-icon text-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-number text-danger" id="needsImprovement">
                        {{ ($score_distribution['below_average'] ?? 0) + ($score_distribution['poor'] ?? 0) }}
                    </div>
                    <div class="stat-label">À Améliorer (&lt;40)</div>
                    <div class="metric-trend">
                        <span class="text-danger">
                            <i class="fas fa-arrow-down"></i>
                            Besoin de support
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <!-- Monthly Trends Chart -->
            <div class="col-xl-8 mb-4">
                <div class="chart-container">
                    <div class="chart-title">
                        <i class="fas fa-chart-line text-primary me-2"></i>
                        Évolution des Transactions (6 derniers mois)
                    </div>
                    <canvas id="monthlyTrendsChart" style="height: 300px; max-height: 300px;"></canvas>
                </div>
            </div>

            <!-- Push Ratio Distribution -->
            <div class="col-xl-4 mb-4">
                <div class="chart-container">
                    <div class="chart-title">
                        <i class="fas fa-chart-pie text-success me-2"></i>
                        Distribution Ratio Push
                    </div>
                    <canvas id="pushRatioChart" style="height: 300px; max-height: 300px;"></canvas>
                </div>
            </div>
        </div>

        <!-- Second Charts Row -->
        <div class="row mb-4">
            <!-- Top Performers -->
            <div class="col-xl-6 mb-4">
                <div class="chart-container">
                    <div class="chart-title">
                        <i class="fas fa-trophy text-warning me-2"></i>
                        Top 10 Coopératives (Par Score)
                    </div>
                    <canvas id="topPerformersChart" style="height: 350px; max-height: 350px;"></canvas>
                </div>
            </div>

            <!-- Score Distribution -->
            <div class="col-xl-6 mb-4">
                <div class="chart-container">
                    <div class="chart-title">
                        <i class="fas fa-chart-bar text-success me-2"></i>
                        Distribution des Scores
                    </div>
                    <canvas id="scoreDistributionChart" style="height: 350px; max-height: 350px;"></canvas>
                </div>
            </div>
        </div>

        <!-- Third Charts Row -->
        <div class="row mb-4">
            <!-- Delegation Distribution -->
            <div class="col-xl-12 mb-4">
                <div class="chart-container">
                    <div class="chart-title">
                        <i class="fas fa-map-marker-alt text-info me-2"></i>
                        Répartition par Délégation
                    </div>
                    <canvas id="delegationChart" style="height: 350px; max-height: 350px;"></canvas>
                </div>
            </div>
        </div>

        <!-- Cooperatives Table -->
        <div class="chart-container">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="chart-title mb-0">
                    <i class="fas fa-table text-primary me-2"></i>
                    Liste Détaillée des Coopératives
                </div>
                <div class="d-flex gap-2 align-items-center">
                    @if(isset($selected_delegation) && $selected_delegation)
                        <span class="badge bg-info">
                            <i class="fas fa-filter me-1"></i>
                            Filtre actif: {{ $selected_delegation }}
                        </span>
                    @endif
                    <select id="delegationFilter" class="form-select form-select-sm" style="width: 200px;" onchange="filterByDelegation()">
                        <option value="">Toutes les délégations</option>
                        @foreach($delegation_distribution as $delegation)
                            <option value="{{ $delegation['name'] }}" {{ isset($selected_delegation) && $selected_delegation == $delegation['name'] ? 'selected' : '' }}>{{ $delegation['name'] }} ({{ $delegation['count'] }})</option>
                        @endforeach
                    </select>
                    @if(isset($selected_delegation) && $selected_delegation)
                        <button class="btn btn-outline-secondary btn-sm" onclick="clearFilter()">
                            <i class="fas fa-times me-1"></i>
                            Effacer
                        </button>
                    @endif
                    <button class="btn btn-outline-primary btn-sm" onclick="exportTable()">
                        <i class="fas fa-download me-1"></i>
                        Exporter
                    </button>
                </div>
            </div>
            
            <div class="table-responsive">
                <table id="cooperativesTable" class="table table-hover">
                    <thead>
                        <tr>
                            <th>Rang</th>
                            <th>Référence</th>
                            <th>Nom</th>
                            <th>Score</th>
                            <th>Délégation</th>
                            <th>Transactions</th>
                            <th>Producteurs</th>
                            <th>Ratio Push</th>
                            <th>Montant Total</th>
                            <th>Dernière Transaction</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($cooperatives as $index => $coop)
                        <tr>
                            <td>
                                @if($coop['rank'])
                                    @if($coop['rank'] <= 3)
                                        <span class="badge bg-warning">
                                            <i class="fas fa-trophy"></i> {{ $coop['rank'] }}
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">{{ $coop['rank'] }}</span>
                                    @endif
                                @else
                                    <span class="badge bg-light text-dark">{{ $index + 1 }}</span>
                                @endif
                            </td>
                            <td>
                                <strong class="text-primary">{{ $coop['reference'] }}</strong>
                            </td>
                            <td>{{ $coop['name'] }}</td>
                            <td>
                                @if($coop['score'])
                                    @php
                                        $score = $coop['score'];
                                        $scoreClass = $score >= 80 ? 'bg-success' : 
                                                     ($score >= 60 ? 'bg-primary' : 
                                                     ($score >= 40 ? 'bg-warning' : 'bg-danger'));
                                    @endphp
                                    <span class="badge {{ $scoreClass }}">
                                        {{ number_format($score, 1) }}
                                    </span>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-secondary">{{ $coop['delegation'] }}</span>
                            </td>
                            <td>
                                <span class="badge bg-success">{{ number_format($coop['transactions']) }}</span>
                            </td>
                            <td>
                                <span class="badge bg-info">{{ number_format($coop['farmers']) }}</span>
                            </td>
                            <td>
                                @php
                                    $ratio = $coop['push_ratio'];
                                    $class = $ratio >= 70 ? 'bg-success' : ($ratio >= 40 ? 'bg-warning' : 'bg-danger');
                                @endphp
                                <span class="badge {{ $class }}">{{ number_format($ratio, 1) }}%</span>
                            </td>
                            <td>{{ number_format($coop['total_amount']) }} FCFA</td>
                            <td>
                                @if($coop['last_transaction'])
                                    {{ \Carbon\Carbon::parse($coop['last_transaction'])->format('d/m/Y') }}
                                @else
                                    <span class="text-muted">Aucune</span>
                                @endif
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-primary" onclick="viewDetails('{{ $coop['reference'] }}')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal for Cooperative Details -->
    <div class="modal fade" id="cooperativeModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-info-circle me-2"></i>
                        Détails de la Coopérative
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modalContent">
                    <!-- Content will be loaded dynamically -->
                </div>
            </div>
        </div>
    </div>

    <!-- Modal for Cooperative Metrics -->
    <div class="modal fade" id="metricsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-chart-line me-2"></i>
                        <span id="metricsModalTitle">Métriques de Performance</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-12">
                            <h5 class="text-primary" id="cooperativeName"></h5>
                            <p class="text-muted mb-0">Référence: <strong id="cooperativeRef"></strong></p>
                            <p class="text-muted">Délégation: <span class="badge bg-secondary" id="cooperativeDelegation"></span></p>
                        </div>
                    </div>
                    
                    <!-- Score Overview -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body text-center">
                                    <h3 class="mb-0">
                                        <span id="totalScore" class="text-primary">0</span>/100
                                    </h3>
                                    <p class="text-muted mb-0">Score Total</p>
                                    <div class="mt-2">
                                        <span id="rankBadge" class="badge bg-warning"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body">
                                    <h6 class="text-muted mb-3">Détail des Scores</h6>
                                    <div id="scoreBreakdown"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- KPI Metrics -->
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center">
                                    <i class="fas fa-exchange-alt text-success fa-2x mb-2"></i>
                                    <h4 id="metricTransactions" class="mb-1">0</h4>
                                    <p class="text-muted small mb-0">Transactions</p>
                                    <small class="text-info"><span id="transPerDay">0</span> par jour</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center">
                                    <i class="fas fa-users text-info fa-2x mb-2"></i>
                                    <h4 id="metricFarmers" class="mb-1">0</h4>
                                    <p class="text-muted small mb-0">Producteurs Impactés</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center">
                                    <i class="fas fa-percentage text-warning fa-2x mb-2"></i>
                                    <h4 id="metricPushRatio" class="mb-1">0%</h4>
                                    <p class="text-muted small mb-0">Ratio Push</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center">
                                    <i class="fas fa-calendar-check text-primary fa-2x mb-2"></i>
                                    <h4 id="metricTransactionDays" class="mb-1">0</h4>
                                    <p class="text-muted small mb-0">Jours de Transaction</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center">
                                    <i class="fas fa-money-bill-wave text-success fa-2x mb-2"></i>
                                    <h4 id="metricTotalAmount" class="mb-1">0</h4>
                                    <p class="text-muted small mb-0">Montant Total (FCFA)</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body text-center">
                                    <i class="fas fa-credit-card text-danger fa-2x mb-2"></i>
                                    <h4 id="metricPushAmount" class="mb-1">0</h4>
                                    <p class="text-muted small mb-0">Montant Push (FCFA)</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Activity Calendar -->
                    <div class="row mt-4">
                        <div class="col-12">
                            <h6 class="text-muted mb-3">
                                <i class="fas fa-calendar-alt me-2"></i>
                                Calendrier d'Activité (90 derniers jours)
                            </h6>
                            
                            <!-- Calendar Navigation -->
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <button class="btn btn-sm btn-outline-primary" onclick="navigateCalendar('prev')">
                                    <i class="fas fa-chevron-left"></i> Mois précédent
                                </button>
                                <h6 class="mb-0" id="currentMonthLabel">Mois actuel</h6>
                                <button class="btn btn-sm btn-outline-primary" onclick="navigateCalendar('next')">
                                    Mois suivant <i class="fas fa-chevron-right"></i>
                                </button>
                            </div>
                            
                            <!-- Calendar Container with Scroll -->
                            <div class="calendar-scroll-container">
                                <div id="activityCalendar" class="activity-calendar-month">
                                    <!-- Calendar will be rendered here -->
                                </div>
                            </div>
                            
                            <div class="mt-3">
                                <div class="row">
                                    <div class="col-md-8">
                                        <small class="text-muted">Légende:</small>
                                        <div class="d-flex flex-wrap gap-2 mt-1">
                                            <span class="badge" style="background-color: #8B0000;">Très élevée</span>
                                            <span class="badge" style="background-color: #DC143C;">Élevée</span>
                                            <span class="badge" style="background-color: #FF6347;">Modérée</span>
                                            <span class="badge" style="background-color: #FFA07A;">Faible</span>
                                            <span class="badge" style="background-color: #FFE4E1; color: #333;">Très faible</span>
                                            <span class="badge" style="background-color: #FFFFFF; color: #333; border: 1px solid #ddd;">Aucune</span>
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <small class="text-muted">
                                            <i class="fas fa-keyboard me-1"></i>
                                            Utilisez ← → pour naviguer
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
                    <button type="button" class="btn btn-primary" onclick="viewFullDetails()">
                        <i class="fas fa-external-link-alt me-1"></i>
                        Voir Détails Complets
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>

    <script>
        // Global variables
        let monthlyTrendsChart, pushRatioChart, topPerformersChart, delegationChart, scoreDistributionChart;
        let cooperativesTable;

        // Initialize Dashboard
        $(document).ready(function() {
            initializeCharts();
            initializeDataTable();
            
            // Auto-refresh every 5 minutes
            setInterval(refreshData, 300000);
        });

        // Initialize Charts
        function initializeCharts() {
            // Monthly Trends Chart
            const monthlyCtx = document.getElementById('monthlyTrendsChart').getContext('2d');
            const monthlyData = @json($monthly_trends);
            
            monthlyTrendsChart = new Chart(monthlyCtx, {
                type: 'line',
                data: {
                    labels: monthlyData.map(item => item.month),
                    datasets: [{
                        label: 'Transactions',
                        data: monthlyData.map(item => item.transactions),
                        borderColor: '#2c5aa0',
                        backgroundColor: 'rgba(44, 90, 160, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    aspectRatio: 2,
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0,0,0,0.1)'
                            }
                        },
                        x: {
                            grid: {
                                color: 'rgba(0,0,0,0.1)'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });

            // Push Ratio Distribution Chart
            const pushCtx = document.getElementById('pushRatioChart').getContext('2d');
            const pushData = @json($push_ratio_distribution);
            
            pushRatioChart = new Chart(pushCtx, {
                type: 'doughnut',
                data: {
                    labels: pushData.map(item => item.range),
                    datasets: [{
                        data: pushData.map(item => item.count),
                        backgroundColor: [
                            '#dc3545', '#fd7e14', '#ffc107', '#198754', '#20c997'
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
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

            // Top Performers Chart (by Score)
            const topCtx = document.getElementById('topPerformersChart').getContext('2d');
            const topData = @json($top_performers);
            
            topPerformersChart = new Chart(topCtx, {
                type: 'bar',
                data: {
                    labels: topData.slice(0, 10).map(item => item.reference),
                    datasets: [{
                        label: 'Score',
                        data: topData.slice(0, 10).map(item => item.score || 0),
                        backgroundColor: 'rgba(44, 90, 160, 0.8)',
                        borderColor: '#2c5aa0',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100
                        }
                    },
                    onClick: function(event, elements) {
                        if (elements.length > 0) {
                            const index = elements[0].index;
                            const cooperative = topData[index];
                            showCooperativeMetrics(cooperative);
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                title: function(context) {
                                    const index = context[0].dataIndex;
                                    const item = topData[index];
                                    return item.reference + ' - ' + item.name;
                                },
                                label: function(context) {
                                    return 'Score: ' + context.parsed.y.toFixed(1) + '/100';
                                }
                            }
                        }
                    }
                }
            });

            // Score Distribution Chart
            const scoreCtx = document.getElementById('scoreDistributionChart').getContext('2d');
            const scoreDistData = @json($score_distribution ?? []);
            
            scoreDistributionChart = new Chart(scoreCtx, {
                type: 'bar',
                data: {
                    labels: ['Excellent (80-100)', 'Bon (60-79)', 'Moyen (40-59)', 'Faible (20-39)', 'Très faible (0-19)'],
                    datasets: [{
                        label: 'Nombre de coopératives',
                        data: [
                            scoreDistData.excellent || 0,
                            scoreDistData.good || 0,
                            scoreDistData.average || 0,
                            scoreDistData.below_average || 0,
                            scoreDistData.poor || 0
                        ],
                        backgroundColor: [
                            'rgba(25, 135, 84, 0.8)',
                            'rgba(44, 90, 160, 0.8)',
                            'rgba(255, 193, 7, 0.8)',
                            'rgba(253, 126, 20, 0.8)',
                            'rgba(220, 53, 69, 0.8)'
                        ],
                        borderColor: [
                            '#198754',
                            '#2c5aa0',
                            '#ffc107',
                            '#fd7e14',
                            '#dc3545'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.parsed.y + ' coopérative(s)';
                                }
                            }
                        }
                    }
                }
            });

            // Delegation Distribution Chart
            const delegationCtx = document.getElementById('delegationChart').getContext('2d');
            const delegationData = @json($delegation_distribution);
            
            delegationChart = new Chart(delegationCtx, {
                type: 'pie',
                data: {
                    labels: delegationData.slice(0, 8).map(item => item.name),
                    datasets: [{
                        data: delegationData.slice(0, 8).map(item => item.count),
                        backgroundColor: [
                            '#2c5aa0', '#198754', '#ffc107', '#dc3545', '#0dcaf0',
                            '#6f42c1', '#fd7e14', '#20c997'
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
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
        }

        // Initialize DataTable
        function initializeDataTable() {
            cooperativesTable = $('#cooperativesTable').DataTable({
                responsive: true,
                pageLength: 25,
                order: [[3, 'desc']], // Sort by score descending
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/fr-FR.json'
                },
                dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>rtip',
                columnDefs: [
                    { targets: [0], className: 'text-center' },        // Rang - center
                    { targets: [3], className: 'text-center' },        // Score - center  
                    { targets: [4], className: 'text-center' },        // Délégation - center
                    { targets: [5, 6, 7], className: 'text-center' },  // Transactions, Producteurs, Ratio Push - center
                    { targets: [8], className: 'text-end' },           // Montant Total - right align
                    { targets: [10], className: 'text-center' }        // Actions - center
                ]
            });
        }

        // Refresh Data
        function refreshData() {
            const button = $('.refresh-button');
            const buttonText = button.find('.button-text');
            const spinner = button.find('.loading-spinner');
            
            // Show loading state
            buttonText.text('Chargement...');
            spinner.addClass('show');
            button.prop('disabled', true);
            
            // Include delegation filter if selected
            const delegation = $('#delegationFilter').val();
            const params = delegation ? { delegation: delegation } : {};
            
            $.get('{{ route("backend.scoring.data") }}', params)
                .done(function(data) {
                    // Update summary statistics
                    updateSummaryStats(data.summary);
                    
                    // Update charts
                    updateCharts(data);
                    
                    // Update table
                    updateTable(data.cooperatives);
                    
                    // Update delegation filter options if distribution changed
                    updateDelegationFilter(data.delegation_distribution);
                    
                    // Update last update time
                    $('#last-update').text('Dernière mise à jour: ' + new Date().toLocaleString('fr-FR'));
                    
                    // Show success message
                    showNotification('Données mises à jour avec succès', 'success');
                })
                .fail(function() {
                    showNotification('Erreur lors de la mise à jour des données', 'error');
                })
                .always(function() {
                    // Reset button state
                    buttonText.text('Actualiser');
                    spinner.removeClass('show');
                    button.prop('disabled', false);
                });
        }

        // Calculate Scoring
        function calculateScoring() {
            if (!confirm('Voulez-vous recalculer le scoring pour toutes les coopératives ? Cette opération peut prendre quelques minutes.')) {
                return;
            }
            
            $.post('{{ route("backend.scoring.calculate") }}', {
                _token: $('meta[name="csrf-token"]').attr('content')
            })
            .done(function(response) {
                showNotification(response.message, 'success');
                setTimeout(refreshData, 5000); // Refresh after 5 seconds
            })
            .fail(function() {
                showNotification('Erreur lors du calcul du scoring', 'error');
            });
        }

        // Update Summary Statistics
        function updateSummaryStats(summary) {
            $('#totalCooperatives').text(Number(summary.total_cooperatives).toLocaleString('fr-FR'));
            $('#totalTransactions').text(Number(summary.total_transactions).toLocaleString('fr-FR'));
            $('#totalAmount').text(Number(summary.total_amount).toLocaleString('fr-FR'));
            $('#totalFarmers').text(Number(summary.total_farmers).toLocaleString('fr-FR'));
            $('#averageScore').text(Number(summary.avg_score || 0).toFixed(1));
            $('#excellentCount').text(Number(summary.score_distribution?.excellent || 0).toLocaleString('fr-FR'));
            $('#goodCount').text(Number(summary.score_distribution?.good || 0).toLocaleString('fr-FR'));
            $('#needsImprovement').text(Number((summary.score_distribution?.below_average || 0) + (summary.score_distribution?.poor || 0)).toLocaleString('fr-FR'));
        }

        // Update Charts
        function updateCharts(data) {
            // Update monthly trends
            monthlyTrendsChart.data.labels = data.monthly_trends.map(item => item.month);
            monthlyTrendsChart.data.datasets[0].data = data.monthly_trends.map(item => item.transactions);
            monthlyTrendsChart.update();
            
            // Update push ratio distribution
            pushRatioChart.data.datasets[0].data = data.push_ratio_distribution.map(item => item.count);
            pushRatioChart.update();
            
            // Update top performers (by score)
            topPerformersChart.data.labels = data.top_performers.slice(0, 10).map(item => item.reference);
            topPerformersChart.data.datasets[0].data = data.top_performers.slice(0, 10).map(item => item.score || 0);
            
            // Update click handler with fresh data
            topPerformersChart.options.onClick = function(event, elements) {
                if (elements.length > 0) {
                    const index = elements[0].index;
                    const cooperative = data.top_performers[index];
                    showCooperativeMetrics(cooperative);
                }
            };
            
            // Update the topData reference for tooltips
            topPerformersChart.options.plugins.tooltip.callbacks.title = function(context) {
                const index = context[0].dataIndex;
                const item = data.top_performers[index];
                return item.reference + ' - ' + item.name;
            };
            topPerformersChart.update();
            
            // Update score distribution if available
            if (data.score_distribution && scoreDistributionChart) {
                scoreDistributionChart.data.datasets[0].data = [
                    data.score_distribution.excellent || 0,
                    data.score_distribution.good || 0,
                    data.score_distribution.average || 0,
                    data.score_distribution.below_average || 0,
                    data.score_distribution.poor || 0
                ];
                scoreDistributionChart.update();
            }
            
            // Update delegation distribution
            delegationChart.data.labels = data.delegation_distribution.slice(0, 8).map(item => item.name);
            delegationChart.data.datasets[0].data = data.delegation_distribution.slice(0, 8).map(item => item.count);
            delegationChart.update();
        }

        // Update Table
        function updateTable(cooperatives) {
            cooperativesTable.clear();
            
            cooperatives.forEach(function(coop, index) {
                const ratioClass = coop.push_ratio >= 70 ? 'bg-success' : (coop.push_ratio >= 40 ? 'bg-warning' : 'bg-danger');
                const lastTransaction = coop.last_transaction ? new Date(coop.last_transaction).toLocaleDateString('fr-FR') : 'Aucune';
                
                // Rank column
                let rankHtml = '';
                if (coop.rank) {
                    if (coop.rank <= 3) {
                        rankHtml = '<span class="badge bg-warning"><i class="fas fa-trophy"></i> ' + coop.rank + '</span>';
                    } else {
                        rankHtml = '<span class="badge bg-secondary">' + coop.rank + '</span>';
                    }
                } else {
                    rankHtml = '<span class="badge bg-light text-dark">' + (index + 1) + '</span>';
                }
                
                // Score column
                let scoreHtml = '';
                if (coop.score !== null && coop.score !== undefined) {
                    const score = Number(coop.score);
                    const scoreClass = score >= 80 ? 'bg-success' : 
                                     (score >= 60 ? 'bg-primary' : 
                                     (score >= 40 ? 'bg-warning' : 'bg-danger'));
                    scoreHtml = '<span class="badge ' + scoreClass + '">' + score.toFixed(1) + '</span>';
                } else {
                    scoreHtml = '<span class="badge bg-light text-muted">N/A</span>';
                }
                
                cooperativesTable.row.add([
                    rankHtml,                                                                                           // Column 0: Rang
                    '<strong class="text-primary">' + coop.reference + '</strong>',                                   // Column 1: Référence
                    coop.name,                                                                                         // Column 2: Nom
                    scoreHtml,                                                                                         // Column 3: Score
                    '<span class="badge bg-secondary">' + coop.delegation + '</span>',                                // Column 4: Délégation
                    '<span class="badge bg-success">' + Number(coop.transactions).toLocaleString('fr-FR') + '</span>', // Column 5: Transactions
                    '<span class="badge bg-info">' + Number(coop.farmers).toLocaleString('fr-FR') + '</span>',        // Column 6: Producteurs
                    '<span class="badge ' + ratioClass + '">' + Number(coop.push_ratio).toFixed(1) + '%</span>',      // Column 7: Ratio Push
                    Number(coop.total_amount).toLocaleString('fr-FR') + ' FCFA',                                       // Column 8: Montant Total
                    lastTransaction,                                                                                   // Column 9: Dernière Transaction
                    '<button class="btn btn-sm btn-outline-primary" onclick="viewDetails(\'' + coop.reference + '\')"><i class="fas fa-eye"></i></button>' // Column 10: Actions
                ]);
            });
            
            cooperativesTable.draw();
        }

        // View Cooperative Details
        // Store current cooperative reference for viewFullDetails function
        let currentCooperativeRef = null;
        
        // Show cooperative metrics in modal
        function showCooperativeMetrics(cooperative) {
            // Store reference for viewFullDetails
            currentCooperativeRef = cooperative.reference;
            
            // Update modal header
            $('#cooperativeName').text(cooperative.name || 'N/A');
            $('#cooperativeRef').text(cooperative.reference || 'N/A');
            $('#cooperativeDelegation').text(cooperative.delegation || 'N/A');
            
            // Update score information
            const score = cooperative.score || 0;
            $('#totalScore').text(score.toFixed(1));
            
            // Update rank badge
            if (cooperative.rank) {
                if (cooperative.rank <= 3) {
                    $('#rankBadge').html('<i class="fas fa-trophy"></i> Rang #' + cooperative.rank);
                    $('#rankBadge').removeClass('bg-secondary').addClass('bg-warning');
                } else {
                    $('#rankBadge').text('Rang #' + cooperative.rank);
                    $('#rankBadge').removeClass('bg-warning').addClass('bg-secondary');
                }
            } else {
                $('#rankBadge').text('Non classé');
                $('#rankBadge').removeClass('bg-warning').addClass('bg-secondary');
            }
            
            // Update score breakdown if available
            if (cooperative.score_metrics) {
                let breakdownHtml = '';
                const metrics = {
                    'transactions_per_day': 'Transactions/Jour',
                    'transaction_days': 'Jours de Transaction',
                    'impacted_farmers': 'Producteurs Impactés',
                    'push_ratio': 'Ratio Push',
                    'push_amount': 'Montant Push'
                };
                
                for (const [key, label] of Object.entries(metrics)) {
                    const value = cooperative.score_metrics[key] || 0;
                    const progressClass = value >= 80 ? 'bg-success' : 
                                        value >= 60 ? 'bg-primary' : 
                                        value >= 40 ? 'bg-warning' : 'bg-danger';
                    
                    breakdownHtml += `
                        <div class="mb-2">
                            <div class="d-flex justify-content-between mb-1">
                                <small>${label}</small>
                                <small class="fw-bold">${value.toFixed(1)}/100</small>
                            </div>
                            <div class="progress" style="height: 8px;">
                                <div class="progress-bar ${progressClass}" role="progressbar" 
                                     style="width: ${value}%" aria-valuenow="${value}" 
                                     aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                    `;
                }
                $('#scoreBreakdown').html(breakdownHtml);
            } else {
                $('#scoreBreakdown').html('<p class="text-muted small">Détails non disponibles</p>');
            }
            
            // Update KPI metrics
            $('#metricTransactions').text((cooperative.transactions || 0).toLocaleString('fr-FR'));
            $('#metricFarmers').text((cooperative.farmers || 0).toLocaleString('fr-FR'));
            $('#metricPushRatio').text((cooperative.push_ratio || 0).toFixed(1) + '%');
            $('#metricTransactionDays').text((cooperative.transaction_days || 0).toLocaleString('fr-FR'));
            $('#metricTotalAmount').text((cooperative.total_amount || 0).toLocaleString('fr-FR'));
            $('#metricPushAmount').text((cooperative.push_amount || 0).toLocaleString('fr-FR'));
            
            // Calculate transactions per day
            const transPerDay = cooperative.transaction_days > 0 ? 
                (cooperative.transactions / cooperative.transaction_days).toFixed(1) : 0;
            $('#transPerDay').text(transPerDay);
            
            // Render activity calendar if available
            if (cooperative.activity_calendar) {
                renderActivityCalendar(cooperative.activity_calendar);
            } else {
                $('#activityCalendar').html('<p class="text-muted text-center">Aucune donnée d\'activité disponible</p>');
            }
            
            // Show the modal
            $('#metricsModal').modal('show');
            
            // Add keyboard navigation for calendar
            $(document).off('keydown.calendar').on('keydown.calendar', function(e) {
                if ($('#metricsModal').is(':visible')) {
                    if (e.key === 'ArrowLeft') {
                        e.preventDefault();
                        navigateCalendar('prev');
                    } else if (e.key === 'ArrowRight') {
                        e.preventDefault();
                        navigateCalendar('next');
                    }
                }
            });
        }
        
        // Remove keyboard navigation when modal is closed
        $('#metricsModal').on('hidden.bs.modal', function() {
            $(document).off('keydown.calendar');
        });
        
        // Calendar state
        let calendarActivityData = {};
        let currentCalendarMonth = new Date();
        
        // Render the activity calendar
        function renderActivityCalendar(activityData) {
            calendarActivityData = activityData;
            currentCalendarMonth = new Date();
            renderCalendarMonth(currentCalendarMonth);
            updateNavigationButtons();
        }
        
        // Render a specific month
        function renderCalendarMonth(monthDate) {
            const calendarEl = document.getElementById('activityCalendar');
            let calendarHTML = '';
            
            // Update month label
            const monthName = monthDate.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
            document.getElementById('currentMonthLabel').textContent = monthName;
            
            // Add day headers
            const dayNames = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
            dayNames.forEach(day => {
                calendarHTML += `<div class="calendar-week-header">${day}</div>`;
            });
            
            // Get first and last day of month
            const firstDay = new Date(monthDate.getFullYear(), monthDate.getMonth(), 1);
            const lastDay = new Date(monthDate.getFullYear(), monthDate.getMonth() + 1, 0);
            
            // Adjust to start on Monday
            const startDate = new Date(firstDay);
            const dayOfWeek = startDate.getDay();
            const daysToMonday = dayOfWeek === 0 ? -6 : 1 - dayOfWeek;
            startDate.setDate(startDate.getDate() + daysToMonday);
            
            // Adjust to end on Sunday
            const endDate = new Date(lastDay);
            const endDayOfWeek = endDate.getDay();
            const daysToSunday = endDayOfWeek === 0 ? 0 : 7 - endDayOfWeek;
            endDate.setDate(endDate.getDate() + daysToSunday);
            
            // Generate calendar days
            let currentDate = new Date(startDate);
            while (currentDate <= endDate) {
                const dateStr = currentDate.toISOString().split('T')[0];
                const isCurrentMonth = currentDate.getMonth() === monthDate.getMonth();
                const dayNum = currentDate.getDate();
                const dayActivity = calendarActivityData[dateStr];
                
                if (dayActivity) {
                    const color = dayActivity.intensity_color || '#FFFFFF';
                    const opacity = isCurrentMonth ? '1' : '0.5';
                    
                    calendarHTML += `
                        <div class="calendar-day" style="background-color: ${color}; opacity: ${opacity};" 
                             data-date="${dateStr}" data-activity='${JSON.stringify(dayActivity)}'>
                            ${dayNum}
                            <div class="activity-tooltip">
                                <strong>${dateStr}</strong><br>
                                Activités: ${dayActivity.total_activities}<br>
                                Utilisateurs: ${dayActivity.unique_users}<br>
                                Achats: ${dayActivity.purchases}<br>
                                Paiements: ${dayActivity.payments}<br>
                                Syncs: ${dayActivity.syncs}
                            </div>
                        </div>
                    `;
                } else {
                    const bgColor = isCurrentMonth ? '#FFFFFF' : '#F5F5F5';
                    const textColor = isCurrentMonth ? '#333' : '#999';
                    
                    calendarHTML += `
                        <div class="calendar-day" style="background-color: ${bgColor}; color: ${textColor};">
                            ${dayNum}
                            <div class="activity-tooltip">
                                <strong>${dateStr}</strong><br>
                                Aucune activité
                            </div>
                        </div>
                    `;
                }
                
                currentDate.setDate(currentDate.getDate() + 1);
            }
            
            calendarEl.innerHTML = calendarHTML;
        }
        
        // Navigate calendar
        function navigateCalendar(direction) {
            const today = new Date();
            const minDate = new Date();
            minDate.setDate(today.getDate() - 90);
            
            if (direction === 'prev') {
                const prevMonth = new Date(currentCalendarMonth);
                prevMonth.setMonth(prevMonth.getMonth() - 1);
                
                // Check if previous month is within range
                if (prevMonth >= new Date(minDate.getFullYear(), minDate.getMonth(), 1)) {
                    currentCalendarMonth = prevMonth;
                }
            } else if (direction === 'next') {
                const nextMonth = new Date(currentCalendarMonth);
                nextMonth.setMonth(nextMonth.getMonth() + 1);
                
                // Check if next month is within range
                if (nextMonth <= new Date(today.getFullYear(), today.getMonth(), today.getDate())) {
                    currentCalendarMonth = nextMonth;
                }
            }
            
            renderCalendarMonth(currentCalendarMonth);
            updateNavigationButtons();
        }
        
        // Update navigation button states
        function updateNavigationButtons() {
            const today = new Date();
            const minDate = new Date();
            minDate.setDate(today.getDate() - 90);
            
            const prevBtn = $('button[onclick="navigateCalendar(\'prev\')"]');
            const nextBtn = $('button[onclick="navigateCalendar(\'next\')"]');
            
            // Check if we're at the earliest month
            const isAtMin = currentCalendarMonth <= new Date(minDate.getFullYear(), minDate.getMonth(), 1);
            const isAtMax = currentCalendarMonth >= new Date(today.getFullYear(), today.getMonth(), 1);
            
            prevBtn.prop('disabled', isAtMin);
            nextBtn.prop('disabled', isAtMax);
        }
        
        // View full details (redirect to details page or open full modal)
        function viewFullDetails() {
            if (currentCooperativeRef) {
                // Close metrics modal and open full details modal
                $('#metricsModal').modal('hide');
                setTimeout(() => {
                    viewDetails(currentCooperativeRef);
                }, 300);
            }
        }
        
        function viewDetails(reference) {
            // Find cooperative data
            const coop = @json($cooperatives).find(c => c.reference === reference);
            
            if (!coop) {
                showNotification('Coopérative non trouvée', 'error');
                return;
            }
            
            // Build modal content
            const modalContent = `
                <div class="row">
                    <div class="col-md-6">
                        <h6 class="text-primary mb-3">Informations Générales</h6>
                        <p><strong>Référence:</strong> ${coop.reference}</p>
                        <p><strong>Nom:</strong> ${coop.name}</p>
                        <p><strong>Délégation:</strong> ${coop.delegation}</p>
                        <p><strong>Cartes POS:</strong> ${coop.cards}</p>
                        ${coop.score !== null ? `
                        <h6 class="text-warning mb-3 mt-4">Score de Performance</h6>
                        <p><strong>Score Total:</strong> <span class="badge bg-primary">${Number(coop.score).toFixed(1)}/100</span></p>
                        <p><strong>Rang:</strong> #${coop.rank || 'N/A'}</p>
                        ` : ''}
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-success mb-3">Métriques de Performance</h6>
                        <p><strong>Transactions:</strong> ${Number(coop.transactions).toLocaleString('fr-FR')}</p>
                        <p><strong>Jours de Transaction:</strong> ${coop.transaction_days}</p>
                        <p><strong>Jours d'Activité:</strong> ${coop.active_days}</p>
                        <p><strong>Producteurs Impactés:</strong> ${Number(coop.farmers).toLocaleString('fr-FR')}</p>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-md-6">
                        <h6 class="text-warning mb-3">Informations Financières</h6>
                        <p><strong>Montant Total:</strong> ${Number(coop.total_amount).toLocaleString('fr-FR')} FCFA</p>
                        <p><strong>Montant Push:</strong> ${Number(coop.push_amount).toLocaleString('fr-FR')} FCFA</p>
                        <p><strong>Montant Cash:</strong> ${Number(coop.cash_amount).toLocaleString('fr-FR')} FCFA</p>
                        <p><strong>Ratio Push:</strong> ${Number(coop.push_ratio).toFixed(1)}%</p>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-info mb-3">Historique</h6>
                        <p><strong>Première Transaction:</strong> ${coop.first_transaction ? new Date(coop.first_transaction).toLocaleDateString('fr-FR') : 'Aucune'}</p>
                        <p><strong>Dernière Transaction:</strong> ${coop.last_transaction ? new Date(coop.last_transaction).toLocaleDateString('fr-FR') : 'Aucune'}</p>
                        <p><strong>Transaction Moyenne:</strong> ${Number(coop.avg_transaction).toLocaleString('fr-FR')} FCFA</p>
                        <p><strong>Calculé le:</strong> ${coop.calculated_at ? new Date(coop.calculated_at).toLocaleDateString('fr-FR') : 'N/A'}</p>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-12">
                        <h6 class="text-secondary mb-3">Calendrier d'Activité (90 derniers jours)</h6>
                        <div class="activity-calendar-container">
                            <div class="calendar-navigation mb-3">
                                <button type="button" class="btn btn-sm btn-outline-secondary me-2" onclick="navigateDetailsCalendar(-1)">
                                    <i class="fas fa-chevron-left"></i> Mois précédent
                                </button>
                                <span id="detailsCurrentMonth" class="fw-bold"></span>
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-2" onclick="navigateDetailsCalendar(1)">
                                    Mois suivant <i class="fas fa-chevron-right"></i>
                                </button>
                            </div>
                            <div id="detailsActivityCalendar" class="activity-calendar"></div>
                            <div class="mt-3">
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i>
                                    L'intensité des couleurs représente le niveau d'activité (connexions, transactions, etc.)
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            $('#modalContent').html(modalContent);
            
            // Store current cooperative data for calendar navigation
            window.currentDetailsCooperative = coop;
            
            // Initialize the calendar for this cooperative
            initializeDetailsCalendar(coop);
            
            $('#cooperativeModal').modal('show');
        }
        
        // Calendar functions for cooperative details modal
        let detailsCurrentMonth = new Date();
        
        function initializeDetailsCalendar(cooperative) {
            detailsCurrentMonth = new Date(); // Reset to current month
            renderDetailsActivityCalendar(cooperative);
        }
        
        function navigateDetailsCalendar(direction) {
            if (!window.currentDetailsCooperative) return;
            
            detailsCurrentMonth.setMonth(detailsCurrentMonth.getMonth() + direction);
            
            // Prevent going beyond current month
            const now = new Date();
            if (detailsCurrentMonth > now) {
                detailsCurrentMonth = new Date(now);
            }
            
            // Prevent going beyond 3 months ago (since we have 90 days of data)
            const threeMonthsAgo = new Date();
            threeMonthsAgo.setMonth(threeMonthsAgo.getMonth() - 3);
            if (detailsCurrentMonth < threeMonthsAgo) {
                detailsCurrentMonth = new Date(threeMonthsAgo);
            }
            
            renderDetailsActivityCalendar(window.currentDetailsCooperative);
        }
        
        function renderDetailsActivityCalendar(cooperative) {
            const monthNames = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
            const dayNames = ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'];
            
            // Update month display
            const monthDisplay = monthNames[detailsCurrentMonth.getMonth()] + ' ' + detailsCurrentMonth.getFullYear();
            document.getElementById('detailsCurrentMonth').textContent = monthDisplay;
            
            // Get the calendar container
            const calendarContainer = document.getElementById('detailsActivityCalendar');
            
            // Get first day of the month
            const firstDay = new Date(detailsCurrentMonth.getFullYear(), detailsCurrentMonth.getMonth(), 1);
            const lastDay = new Date(detailsCurrentMonth.getFullYear(), detailsCurrentMonth.getMonth() + 1, 0);
            
            // Get first day of week for the month (0 = Sunday)
            const startDay = firstDay.getDay();
            
            let calendarHtml = '<div class="calendar-grid">';
            
            // Add day headers
            dayNames.forEach(day => {
                calendarHtml += `<div class="calendar-header">${day}</div>`;
            });
            
            // Add empty cells for days before the first day of the month
            for (let i = 0; i < startDay; i++) {
                calendarHtml += '<div class="calendar-day empty"></div>';
            }
            
            // Add days of the month
            for (let day = 1; day <= lastDay.getDate(); day++) {
                const currentDate = new Date(detailsCurrentMonth.getFullYear(), detailsCurrentMonth.getMonth(), day);
                const dateString = currentDate.toISOString().split('T')[0];
                
                // Check if this cooperative has activity on this date
                const activityData = cooperative.activity_calendar && cooperative.activity_calendar[dateString] 
                    ? cooperative.activity_calendar[dateString] 
                    : null;
                
                const hasActivity = activityData && activityData.total_activities > 0;
                const intensity = activityData ? activityData.intensity : 0;
                const color = activityData ? activityData.intensity_color : '#FFFFFF';
                
                // Check if it's today
                const today = new Date();
                const isToday = currentDate.toDateString() === today.toDateString();
                
                // Check if it's in the future
                const isFuture = currentDate > today;
                
                let dayClass = 'calendar-day';
                if (isToday) dayClass += ' today';
                if (isFuture) dayClass += ' future';
                if (hasActivity) dayClass += ' has-activity';
                
                // Create tooltip content
                let tooltipContent = `${day}`;
                if (hasActivity) {
                    tooltipContent += `\\nActivité: ${activityData.total_activities}\\nUtilisateurs: ${activityData.unique_users}\\nTransactions: ${activityData.purchases}\\nPaiements: ${activityData.payments}`;
                } else {
                    tooltipContent += '\\nAucune activité';
                }
                
                calendarHtml += `
                    <div class="${dayClass}" 
                         style="background-color: ${color}; ${hasActivity ? 'border: 1px solid #ddd;' : ''}" 
                         title="${tooltipContent}">
                        ${day}
                        ${hasActivity ? `<small class="activity-indicator" style="font-size: 0.7em; display: block; line-height: 1;">${activityData.total_activities}</small>` : ''}
                    </div>
                `;
            }
            
            calendarHtml += '</div>';
            
            calendarContainer.innerHTML = calendarHtml;
        }

        // Export Table
        function exportTable() {
            // Simple CSV export
            let csv = 'Référence,Nom,Délégation,Transactions,Producteurs,Ratio Push,Montant Total,Moyenne,Dernière Transaction\n';
            
            // Use filtered data (currently displayed cooperatives)
            const cooperativesData = @json($cooperatives);
            const selectedDelegation = $('#delegationFilter').val();
            
            cooperativesData.forEach(function(coop) {
                // Skip if delegation filter is active and doesn't match
                if (selectedDelegation && coop.delegation !== selectedDelegation) {
                    return;
                }
                
                const lastTransaction = coop.last_transaction ? new Date(coop.last_transaction).toLocaleDateString('fr-FR') : 'Aucune';
                csv += `"${coop.reference}","${coop.name}","${coop.delegation}",${coop.transactions},${coop.farmers},${coop.push_ratio.toFixed(1)},${coop.total_amount},${coop.avg_transaction},"${lastTransaction}"\n`;
            });
            
            const blob = new Blob([csv], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            const filterSuffix = selectedDelegation ? '_' + selectedDelegation.replace(/\s+/g, '_') : '';
            a.download = 'cooperatives_scoring_' + new Date().toISOString().split('T')[0] + filterSuffix + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
            
            showNotification('Export terminé avec succès', 'success');
        }

        // Filter by Delegation
        function filterByDelegation() {
            const delegation = $('#delegationFilter').val();
            console.log('Filter by delegation called with:', delegation);
            const url = new URL(window.location);
            
            if (delegation) {
                url.searchParams.set('delegation', delegation);
            } else {
                url.searchParams.delete('delegation');
            }
            
            console.log('Redirecting to:', url.toString());
            window.location = url.toString();
        }
        
        // Clear filter
        function clearFilter() {
            const url = new URL(window.location);
            url.searchParams.delete('delegation');
            window.location = url.toString();
        }

        // Update delegation filter dropdown with new distribution
        function updateDelegationFilter(delegationDistribution) {
            const currentValue = $('#delegationFilter').val();
            const filter = $('#delegationFilter');
            
            // Clear existing options except the first one
            filter.find('option:not(:first)').remove();
            
            // Add new options
            delegationDistribution.forEach(function(delegation) {
                const option = $('<option></option>')
                    .attr('value', delegation.name)
                    .text(delegation.name + ' (' + delegation.count + ')');
                
                if (currentValue === delegation.name) {
                    option.attr('selected', 'selected');
                }
                
                filter.append(option);
            });
        }


        // Show Notification
        function showNotification(message, type) {
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
            const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle';
            
            const notification = $(`
                <div class="alert ${alertClass} alert-dismissible fade show position-fixed" style="top: 20px; right: 20px; z-index: 9999; min-width: 300px;">
                    <i class="fas ${iconClass} me-2"></i>
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            `);
            
            $('body').append(notification);
            
            // Auto-dismiss after 5 seconds
            setTimeout(function() {
                notification.alert('close');
            }, 5000);
        }
    </script>
</body>
</html>