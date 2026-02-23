<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visualisation des plages de scellés | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
            --success-color: #198754;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #0dcaf0;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .navbar {
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.2);
        }

        .main-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .page-header {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            margin-bottom: 40px;
            color: white;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .btn-load {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-load:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .delegation-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 4px solid #667eea;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
        }

        .delegation-card:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .delegation-name {
            font-size: 1.2rem;
            font-weight: 600;
            color: #333;
        }

        .dept-code {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .range-info {
            font-family: 'Courier New', monospace;
            background: #f8f9fa;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 0.9rem;
        }

        .progress-custom {
            height: 8px;
            border-radius: 4px;
            background: #e9ecef;
        }

        .progress-custom .progress-bar {
            border-radius: 4px;
        }

        .stat-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85rem;
        }

        .stat-total {
            background: #e7f1ff;
            color: #0d6efd;
        }

        .stat-used {
            background: #d1e7dd;
            color: #198754;
        }

        .stat-unused {
            background: #f8d7da;
            color: #dc3545;
        }

        .summary-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
        }

        .summary-number {
            font-size: 2.5rem;
            font-weight: 700;
        }

        .summary-label {
            font-size: 1rem;
            opacity: 0.9;
        }

        .year-select {
            font-size: 1.1rem;
            padding: 12px 20px;
            border-radius: 10px;
            border: 2px solid #667eea;
        }

        .year-select:focus {
            border-color: #764ba2;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        .table-ranges {
            border-radius: 12px;
            overflow: hidden;
        }

        .table-ranges thead th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px;
            font-weight: 600;
        }

        .table-ranges tbody tr {
            transition: all 0.2s ease;
        }

        .table-ranges tbody tr:hover {
            background: #f8f9fa;
        }

        .table-ranges tbody td {
            padding: 15px;
            vertical-align: middle;
        }

        .code-display {
            font-family: 'Courier New', monospace;
            background: #f1f3f5;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.85rem;
        }

        /* Creation Form Styles */
        .creation-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #198754;
        }

        .creation-card .form-label {
            font-weight: 600;
            color: #333;
        }

        .creation-card .form-control,
        .creation-card .form-select {
            border-radius: 8px;
            border: 2px solid #e9ecef;
            padding: 10px 15px;
        }

        .creation-card .form-control:focus,
        .creation-card .form-select:focus {
            border-color: #198754;
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.25);
        }

        .btn-create {
            background: linear-gradient(135deg, #198754 0%, #20c997 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-create:hover {
            transform: scale(1.02);
            box-shadow: 0 5px 20px rgba(25, 135, 84, 0.4);
            color: white;
        }

        .btn-validate {
            background: linear-gradient(135deg, #0dcaf0 0%, #6610f2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-validate:hover {
            transform: scale(1.02);
            box-shadow: 0 5px 20px rgba(13, 202, 240, 0.4);
            color: white;
        }

        .preview-card {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 10px;
            padding: 20px;
            margin-top: 15px;
        }

        .preview-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #dee2e6;
        }

        .preview-item:last-child {
            border-bottom: none;
        }

        .preview-label {
            color: #6c757d;
            font-weight: 500;
        }

        .preview-value {
            font-weight: 600;
            color: #333;
            font-family: 'Courier New', monospace;
        }

        /* Progress Display Styles */
        .progress-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #0dcaf0;
        }

        .progress-large {
            height: 25px;
            border-radius: 12px;
            background: #e9ecef;
            overflow: hidden;
        }

        .progress-large .progress-bar {
            border-radius: 12px;
            font-size: 0.9rem;
            font-weight: 600;
            transition: width 0.5s ease;
        }

        .progress-status {
            display: flex;
            align-items: center;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 15px;
        }

        .progress-status.status-queued {
            background: #fff3cd;
            color: #856404;
        }

        .progress-status.status-checking {
            background: #cce5ff;
            color: #004085;
        }

        .progress-status.status-starting {
            background: #d4edda;
            color: #155724;
        }

        .progress-status.status-creating {
            background: #d1ecf1;
            color: #0c5460;
        }

        .progress-status.status-completed {
            background: #d4edda;
            color: #155724;
        }

        .progress-status.status-error {
            background: #f8d7da;
            color: #721c24;
        }

        .progress-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 20px;
        }

        .progress-stat {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
        }

        .progress-stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #333;
        }

        .progress-stat-label {
            font-size: 0.85rem;
            color: #6c757d;
        }

        .console-output {
            background: #1e1e1e;
            color: #d4d4d4;
            border-radius: 10px;
            padding: 15px;
            font-family: 'Courier New', monospace;
            font-size: 0.85rem;
            max-height: 200px;
            overflow-y: auto;
            margin-top: 15px;
        }

        .console-line {
            padding: 2px 0;
        }

        .console-line.info {
            color: #4fc3f7;
        }

        .console-line.success {
            color: #81c784;
        }

        .console-line.error {
            color: #e57373;
        }

        .console-line.warning {
            color: #ffb74d;
        }

        .nav-tabs-custom {
            border: none;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 5px;
            margin-bottom: 20px;
        }

        .nav-tabs-custom .nav-link {
            border: none;
            border-radius: 8px;
            color: white;
            padding: 10px 25px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .nav-tabs-custom .nav-link:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .nav-tabs-custom .nav-link.active {
            background: white;
            color: #667eea;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-code me-2"></i>
                SETBC Developer Tools
            </a>
            <div class="ms-auto">
                <a class="btn btn-sm btn-outline-light" href="{{ route('developer.dashboard') }}">
                    <i class="fas fa-arrow-left me-1"></i> Retour au tableau de bord
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4">
        <!-- Page Header -->
        <div class="page-header text-center">
            <h1>
                <i class="fas fa-barcode me-3"></i>
                Gestion des plages de scellés
            </h1>
            <p>Consultez et créez des plages de scellés par délégation régionale</p>

            <!-- Tab Navigation -->
            <ul class="nav nav-tabs-custom justify-content-center mt-4" id="mainTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="visualization-tab" data-bs-toggle="tab" data-bs-target="#visualization" type="button" role="tab">
                        <i class="fas fa-chart-bar me-2"></i> Visualisation
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="creation-tab" data-bs-toggle="tab" data-bs-target="#creation" type="button" role="tab">
                        <i class="fas fa-plus-circle me-2"></i> Créer des scellés
                    </button>
                </li>
            </ul>
        </div>

        <!-- Tab Content -->
        <div class="tab-content" id="mainTabContent">
            <!-- Visualization Tab -->
            <div class="tab-pane fade show active" id="visualization" role="tabpanel">

        <!-- Year Selection -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-6">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-calendar-alt me-2"></i>
                        Sélectionner l'année
                    </h4>

                    <div class="row align-items-end">
                        <div class="col-md-8">
                            <label for="yearSelect" class="form-label fw-bold">Année campagne :</label>
                            <select class="form-select year-select" id="yearSelect">
                                <option value="">-- Chargement des années... --</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="button" class="btn btn-load btn-lg w-100" id="loadBtn" onclick="loadSealedRanges()" disabled>
                                <i class="fas fa-sync-alt me-2"></i> Charger
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary Cards -->
        <div id="summarySection" style="display: none;">
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="summary-card">
                        <div class="summary-number" id="summaryTotal">0</div>
                        <div class="summary-label">Total scellés</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="summary-card" style="background: linear-gradient(135deg, #198754 0%, #20c997 100%);">
                        <div class="summary-number" id="summaryDelegations">0</div>
                        <div class="summary-label">Délégations</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="summary-card" style="background: linear-gradient(135deg, #0dcaf0 0%, #6610f2 100%);">
                        <div class="summary-number" id="summaryYear">-</div>
                        <div class="summary-label">Année campagne</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Results Section -->
        <div id="resultsSection" style="display: none;">
            <div class="main-card">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="mb-0">
                        <i class="fas fa-list me-2"></i>
                        Plages par délégation
                    </h4>
                    <button class="btn btn-success" id="exportBtn" onclick="exportToCSV()">
                        <i class="fas fa-file-csv me-1"></i> Exporter CSV
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-ranges" id="rangesTable">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Délégation</th>
                                <th>Plage début</th>
                                <th>Plage fin</th>
                                <th>Séquence</th>
                                <th>Total</th>
                                <th>Utilisés</th>
                                <th>Disponibles</th>
                                <th>Utilisation</th>
                            </tr>
                        </thead>
                        <tbody id="rangesTableBody">
                            <!-- Data will be loaded here -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Loading Indicator -->
        <div id="loadingIndicator" style="display: none;">
            <div class="row justify-content-center">
                <div class="col-lg-6">
                    <div class="main-card text-center">
                        <div class="spinner-border text-primary mb-3" role="status">
                            <span class="visually-hidden">Chargement...</span>
                        </div>
                        <p>Chargement des données de scellés...</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- No Data Message -->
        <div id="noDataMessage" style="display: none;">
            <div class="row justify-content-center">
                <div class="col-lg-6">
                    <div class="main-card text-center">
                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                        <h5>Aucune donnée disponible</h5>
                        <p class="text-muted">Aucun scellé trouvé pour l'année sélectionnée.</p>
                    </div>
                </div>
            </div>
        </div>

            </div> <!-- End Visualization Tab -->

            <!-- Creation Tab -->
            <div class="tab-pane fade" id="creation" role="tabpanel">
                <div class="row justify-content-center">
                    <div class="col-lg-8">
                        <!-- Creation Form -->
                        <div class="creation-card mb-4">
                            <h4 class="mb-4">
                                <i class="fas fa-plus-circle me-2 text-success"></i>
                                Créer une nouvelle plage de scellés
                            </h4>

                            <form id="createSealedForm">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="delegationSelect" class="form-label">
                                            <i class="fas fa-building me-1"></i> Délégation
                                        </label>
                                        <select class="form-select" id="delegationSelect" required>
                                            <option value="">-- Chargement... --</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="yearInput" class="form-label">
                                            <i class="fas fa-calendar me-1"></i> Année (format YYYY)
                                        </label>
                                        <input type="text" class="form-control" id="yearInput" placeholder="Ex: 2526 pour 2025/26" maxlength="4" pattern="[0-9]{4}" required>
                                        <small class="text-muted">Format: 2 chiffres année début + 2 chiffres année fin (ex: 2526 pour 2025/26)</small>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="startInput" class="form-label">
                                            <i class="fas fa-arrow-right me-1"></i> Numéro de début
                                        </label>
                                        <div class="input-group">
                                            <input type="number" class="form-control" id="startInput" placeholder="Ex: 1" min="1" max="999999" required>
                                            <button class="btn btn-outline-secondary" type="button" id="autoFillBtn" title="Remplir automatiquement avec le prochain numéro disponible">
                                                <i class="fas fa-magic"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="endInput" class="form-label">
                                            <i class="fas fa-flag-checkered me-1"></i> Numéro de fin
                                        </label>
                                        <input type="number" class="form-control" id="endInput" placeholder="Ex: 100000" min="1" max="999999" required>
                                    </div>
                                </div>

                                <div class="row mt-3">
                                    <div class="col-md-6">
                                        <button type="button" class="btn btn-validate w-100" id="validateBtn" onclick="validateCreation()">
                                            <i class="fas fa-check-circle me-2"></i> Valider la plage
                                        </button>
                                    </div>
                                    <div class="col-md-6">
                                        <button type="button" class="btn btn-create w-100" id="createBtn" onclick="startCreation()" disabled>
                                            <i class="fas fa-rocket me-2"></i> Créer les scellés
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <!-- Validation Preview -->
                            <div id="validationPreview" style="display: none;">
                                <div class="preview-card">
                                    <h5 class="mb-3"><i class="fas fa-eye me-2"></i> Aperçu de la création</h5>
                                    <div id="previewContent"></div>
                                </div>
                            </div>

                            <!-- Validation Error -->
                            <div id="validationError" class="alert alert-danger mt-3" style="display: none;">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <span id="validationErrorText"></span>
                            </div>
                        </div>

                        <!-- Progress Section -->
                        <div id="progressSection" class="progress-card" style="display: none;">
                            <h4 class="mb-4">
                                <i class="fas fa-tasks me-2 text-info"></i>
                                Progression de la création
                            </h4>

                            <!-- Status Message -->
                            <div id="progressStatus" class="progress-status status-queued">
                                <i class="fas fa-spinner fa-spin me-3"></i>
                                <span id="progressMessage">En attente...</span>
                            </div>

                            <!-- Progress Bar -->
                            <div class="progress progress-large">
                                <div id="progressBar" class="progress-bar bg-info" role="progressbar" style="width: 0%">
                                    0%
                                </div>
                            </div>

                            <!-- Progress Stats -->
                            <div class="progress-stats">
                                <div class="progress-stat">
                                    <div class="progress-stat-value" id="statCurrent">0</div>
                                    <div class="progress-stat-label">Créés</div>
                                </div>
                                <div class="progress-stat">
                                    <div class="progress-stat-value" id="statTotal">0</div>
                                    <div class="progress-stat-label">Total</div>
                                </div>
                                <div class="progress-stat">
                                    <div class="progress-stat-value" id="statPercent">0%</div>
                                    <div class="progress-stat-label">Progression</div>
                                </div>
                            </div>

                            <!-- Console Output -->
                            <div class="console-output" id="consoleOutput">
                                <div class="console-line info">En attente de démarrage...</div>
                            </div>

                            <!-- Close Button (shown when completed) -->
                            <div id="progressComplete" class="text-center mt-4" style="display: none;">
                                <button class="btn btn-success btn-lg" onclick="resetCreationForm()">
                                    <i class="fas fa-check me-2"></i> Terminé - Créer une autre plage
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div> <!-- End Creation Tab -->

        </div> <!-- End Tab Content -->
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let currentData = null;

        // Load available years on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadAvailableYears();
        });

        function loadAvailableYears() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.sealed-range.years") }}', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                const select = document.getElementById('yearSelect');

                if (data.success && data.years.length > 0) {
                    select.innerHTML = '<option value="">-- Sélectionner une année --</option>';

                    data.years.forEach((year, index) => {
                        const option = document.createElement('option');
                        option.value = year.value;
                        option.textContent = year.label;
                        select.appendChild(option);

                        // Auto-select the first (most recent) year
                        if (index === 0) {
                            option.selected = true;
                        }
                    });

                    document.getElementById('loadBtn').disabled = false;

                    // Auto-load data for the most recent year
                    if (data.years.length > 0) {
                        loadSealedRanges();
                    }
                } else {
                    select.innerHTML = '<option value="">-- Aucune année disponible --</option>';
                }
            })
            .catch(error => {
                console.error('Error loading years:', error);
                document.getElementById('yearSelect').innerHTML = '<option value="">-- Erreur de chargement --</option>';
            });
        }

        function loadSealedRanges() {
            const year = document.getElementById('yearSelect').value;

            if (!year) {
                alert('Veuillez sélectionner une année');
                return;
            }

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';
            document.getElementById('summarySection').style.display = 'none';
            document.getElementById('noDataMessage').style.display = 'none';

            const loadBtn = document.getElementById('loadBtn');
            loadBtn.disabled = true;
            loadBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Chargement...';

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.sealed-range.data") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ year: year })
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('loadingIndicator').style.display = 'none';
                loadBtn.disabled = false;
                loadBtn.innerHTML = '<i class="fas fa-sync-alt me-2"></i> Charger';

                if (data.success) {
                    currentData = data;

                    if (data.ranges.length === 0) {
                        document.getElementById('noDataMessage').style.display = 'block';
                        return;
                    }

                    displayResults(data);
                } else {
                    alert('Erreur: ' + (data.message || 'Erreur inconnue'));
                }
            })
            .catch(error => {
                document.getElementById('loadingIndicator').style.display = 'none';
                loadBtn.disabled = false;
                loadBtn.innerHTML = '<i class="fas fa-sync-alt me-2"></i> Charger';
                alert('Erreur: ' + error.message);
            });
        }

        function displayResults(data) {
            // Update summary
            document.getElementById('summarySection').style.display = 'block';
            document.getElementById('summaryTotal').textContent = formatNumber(data.total_sealeds);
            document.getElementById('summaryDelegations').textContent = data.ranges.length;
            document.getElementById('summaryYear').textContent = data.year_label;

            // Build table
            const tbody = document.getElementById('rangesTableBody');
            tbody.innerHTML = '';

            data.ranges.forEach(range => {
                const progressClass = range.usage_percent > 80 ? 'bg-danger' :
                                     range.usage_percent > 50 ? 'bg-warning' : 'bg-success';

                const row = document.createElement('tr');
                row.innerHTML = `
                    <td><span class="dept-code">${range.dept_code}</span></td>
                    <td class="delegation-name">${range.delegation_name}</td>
                    <td><span class="code-display">${range.min_code}</span></td>
                    <td><span class="code-display">${range.max_code}</span></td>
                    <td>
                        <small class="text-muted">${range.min_seq}</small>
                        <i class="fas fa-arrow-right mx-1 text-muted"></i>
                        <small class="text-muted">${range.max_seq}</small>
                    </td>
                    <td><span class="stat-badge stat-total">${formatNumber(range.total_count)}</span></td>
                    <td><span class="stat-badge stat-used">${formatNumber(range.used_count)}</span></td>
                    <td><span class="stat-badge stat-unused">${formatNumber(range.unused_count)}</span></td>
                    <td style="min-width: 150px;">
                        <div class="d-flex align-items-center">
                            <div class="progress progress-custom flex-grow-1 me-2">
                                <div class="progress-bar ${progressClass}" role="progressbar"
                                     style="width: ${range.usage_percent}%"
                                     aria-valuenow="${range.usage_percent}"
                                     aria-valuemin="0" aria-valuemax="100">
                                </div>
                            </div>
                            <small class="fw-bold">${range.usage_percent}%</small>
                        </div>
                    </td>
                `;
                tbody.appendChild(row);
            });

            document.getElementById('resultsSection').style.display = 'block';
        }

        function formatNumber(num) {
            return new Intl.NumberFormat('fr-FR').format(num);
        }

        function exportToCSV() {
            if (!currentData || !currentData.ranges.length) {
                alert('Aucune donnée à exporter');
                return;
            }

            // Prepare CSV data
            let csv = 'Code Département,Délégation,Code Début,Code Fin,Séquence Début,Séquence Fin,Total,Utilisés,Disponibles,Utilisation (%)\n';

            currentData.ranges.forEach(range => {
                csv += `"${range.dept_code}",`;
                csv += `"${range.delegation_name}",`;
                csv += `"${range.min_code}",`;
                csv += `"${range.max_code}",`;
                csv += `"${range.min_seq}",`;
                csv += `"${range.max_seq}",`;
                csv += `${range.total_count},`;
                csv += `${range.used_count},`;
                csv += `${range.unused_count},`;
                csv += `${range.usage_percent}\n`;
            });

            // Create download link
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);

            const fileName = `sealed_ranges_${currentData.year}_${new Date().toISOString().split('T')[0]}.csv`;

            link.setAttribute('href', url);
            link.setAttribute('download', fileName);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        // Auto-load when year selection changes
        document.getElementById('yearSelect').addEventListener('change', function() {
            if (this.value) {
                loadSealedRanges();
            }
        });

        // ========================================
        // SEALED CREATION FUNCTIONS
        // ========================================

        let delegationsData = [];
        let currentProgressKey = null;
        let progressInterval = null;
        let consoleLines = [];

        // Load delegations when page loads
        document.addEventListener('DOMContentLoaded', function() {
            loadDelegations();

            // Auto-fill button handler
            document.getElementById('autoFillBtn').addEventListener('click', autoFillNextSequence);
        });

        function loadDelegations() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.sealed-range.delegations") }}', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                const select = document.getElementById('delegationSelect');

                if (data.success && data.delegations.length > 0) {
                    delegationsData = data.delegations;
                    select.innerHTML = '<option value="">-- Sélectionner une délégation --</option>';

                    data.delegations.forEach(delegation => {
                        const option = document.createElement('option');
                        option.value = delegation.identifier;
                        option.textContent = `${delegation.name} (${delegation.dept_codes.join(', ')})`;
                        select.appendChild(option);
                    });
                } else {
                    select.innerHTML = '<option value="">-- Aucune délégation disponible --</option>';
                }
            })
            .catch(error => {
                console.error('Error loading delegations:', error);
                document.getElementById('delegationSelect').innerHTML = '<option value="">-- Erreur de chargement --</option>';
            });
        }

        function autoFillNextSequence() {
            const delegation = document.getElementById('delegationSelect').value;
            const year = document.getElementById('yearInput').value;

            if (!delegation || !year || year.length !== 4) {
                alert('Veuillez d\'abord sélectionner une délégation et saisir l\'année');
                return;
            }

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const btn = document.getElementById('autoFillBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

            fetch('{{ route("developer.sealed-range.next-sequence") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ delegation: delegation, year: year })
            })
            .then(response => response.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-magic"></i>';

                if (data.success) {
                    document.getElementById('startInput').value = data.next_sequence;
                    addConsoleLine(`Prochain numéro disponible: ${data.next_sequence} (préfixe: ${data.prefix})`, 'info');
                } else {
                    alert(data.message || 'Erreur lors de la récupération du prochain numéro');
                }
            })
            .catch(error => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-magic"></i>';
                alert('Erreur: ' + error.message);
            });
        }

        function validateCreation() {
            const delegation = document.getElementById('delegationSelect').value;
            const year = document.getElementById('yearInput').value;
            const start = document.getElementById('startInput').value;
            const end = document.getElementById('endInput').value;

            // Reset UI
            document.getElementById('validationPreview').style.display = 'none';
            document.getElementById('validationError').style.display = 'none';
            document.getElementById('createBtn').disabled = true;

            if (!delegation || !year || !start || !end) {
                showValidationError('Veuillez remplir tous les champs');
                return;
            }

            if (year.length !== 4 || !/^\d{4}$/.test(year)) {
                showValidationError('L\'année doit être au format 4 chiffres (ex: 2526)');
                return;
            }

            if (parseInt(start) > parseInt(end)) {
                showValidationError('Le numéro de début doit être inférieur au numéro de fin');
                return;
            }

            const validateBtn = document.getElementById('validateBtn');
            validateBtn.disabled = true;
            validateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Validation...';

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.sealed-range.validate") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    delegation: delegation,
                    year: year,
                    start: parseInt(start),
                    end: parseInt(end)
                })
            })
            .then(response => response.json())
            .then(data => {
                validateBtn.disabled = false;
                validateBtn.innerHTML = '<i class="fas fa-check-circle me-2"></i> Valider la plage';

                if (data.success && data.valid) {
                    showValidationPreview(data.preview);
                    document.getElementById('createBtn').disabled = false;
                } else {
                    showValidationError(data.message);
                    if (data.overlap_samples) {
                        let errorText = data.message + '<br><br>Exemples de codes existants:<br>';
                        data.overlap_samples.forEach(code => {
                            errorText += `<code>${code}</code><br>`;
                        });
                        document.getElementById('validationErrorText').innerHTML = errorText;
                    }
                }
            })
            .catch(error => {
                validateBtn.disabled = false;
                validateBtn.innerHTML = '<i class="fas fa-check-circle me-2"></i> Valider la plage';
                showValidationError('Erreur: ' + error.message);
            });
        }

        function showValidationPreview(preview) {
            const content = document.getElementById('previewContent');
            content.innerHTML = `
                <div class="preview-item">
                    <span class="preview-label">Délégation</span>
                    <span class="preview-value">${preview.delegation}</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label">Code département</span>
                    <span class="preview-value">${preview.dept_code}</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label">Année</span>
                    <span class="preview-value">20${preview.year.substring(0,2)}/20${preview.year.substring(2,4)}</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label">Premier code</span>
                    <span class="preview-value">${preview.start_code}</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label">Dernier code</span>
                    <span class="preview-value">${preview.end_code}</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label">Nombre à créer</span>
                    <span class="preview-value" style="color: #198754; font-size: 1.2rem;">${formatNumber(preview.total)}</span>
                </div>
            `;
            document.getElementById('validationPreview').style.display = 'block';
            document.getElementById('validationError').style.display = 'none';
        }

        function showValidationError(message) {
            document.getElementById('validationErrorText').innerHTML = message;
            document.getElementById('validationError').style.display = 'block';
            document.getElementById('validationPreview').style.display = 'none';
        }

        function startCreation() {
            const delegation = document.getElementById('delegationSelect').value;
            const year = document.getElementById('yearInput').value;
            const start = document.getElementById('startInput').value;
            const end = document.getElementById('endInput').value;

            if (!confirm(`Êtes-vous sûr de vouloir créer ${formatNumber(parseInt(end) - parseInt(start) + 1)} scellés?`)) {
                return;
            }

            // Disable form
            document.getElementById('createBtn').disabled = true;
            document.getElementById('validateBtn').disabled = true;
            document.querySelectorAll('#createSealedForm input, #createSealedForm select').forEach(el => el.disabled = true);

            // Show progress section
            document.getElementById('progressSection').style.display = 'block';
            document.getElementById('progressComplete').style.display = 'none';
            resetProgressUI();

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.sealed-range.create") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    delegation: delegation,
                    year: year,
                    start: parseInt(start),
                    end: parseInt(end)
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    currentProgressKey = data.progress_key;
                    addConsoleLine('Tâche de création démarrée...', 'success');
                    startProgressPolling();
                } else {
                    addConsoleLine('Erreur: ' + data.message, 'error');
                    enableForm();
                }
            })
            .catch(error => {
                addConsoleLine('Erreur: ' + error.message, 'error');
                enableForm();
            });
        }

        function startProgressPolling() {
            if (progressInterval) {
                clearInterval(progressInterval);
            }

            progressInterval = setInterval(checkProgress, 1000);
        }

        function checkProgress() {
            if (!currentProgressKey) {
                return;
            }

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch(`{{ route("developer.sealed-range.progress") }}?key=${currentProgressKey}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.progress) {
                    updateProgressUI(data.progress);

                    if (data.progress.status === 'completed' || data.progress.status === 'error') {
                        stopProgressPolling();
                        document.getElementById('progressComplete').style.display = 'block';

                        if (data.progress.status === 'completed') {
                            addConsoleLine('Création terminée avec succès!', 'success');
                        } else {
                            addConsoleLine('Erreur: ' + data.progress.message, 'error');
                        }
                    }
                }
            })
            .catch(error => {
                console.error('Progress check error:', error);
            });
        }

        function updateProgressUI(progress) {
            // Update status
            const statusEl = document.getElementById('progressStatus');
            statusEl.className = `progress-status status-${progress.status}`;
            document.getElementById('progressMessage').textContent = progress.message;

            // Update progress bar
            const percent = progress.percent || 0;
            const progressBar = document.getElementById('progressBar');
            progressBar.style.width = `${percent}%`;
            progressBar.textContent = `${percent}%`;

            if (progress.status === 'completed') {
                progressBar.classList.remove('bg-info');
                progressBar.classList.add('bg-success');
            } else if (progress.status === 'error') {
                progressBar.classList.remove('bg-info');
                progressBar.classList.add('bg-danger');
            }

            // Update stats
            document.getElementById('statCurrent').textContent = formatNumber(progress.current || 0);
            document.getElementById('statTotal').textContent = formatNumber(progress.total || 0);
            document.getElementById('statPercent').textContent = `${percent}%`;

            // Add console line for progress updates
            if (progress.last_code && progress.status === 'creating') {
                addConsoleLine(`Créé: ${progress.current}/${progress.total} - Dernier: ${progress.last_code}`, 'info');
            }
        }

        function resetProgressUI() {
            document.getElementById('progressStatus').className = 'progress-status status-queued';
            document.getElementById('progressMessage').textContent = 'En attente...';
            document.getElementById('progressBar').style.width = '0%';
            document.getElementById('progressBar').textContent = '0%';
            document.getElementById('progressBar').classList.remove('bg-success', 'bg-danger');
            document.getElementById('progressBar').classList.add('bg-info');
            document.getElementById('statCurrent').textContent = '0';
            document.getElementById('statTotal').textContent = '0';
            document.getElementById('statPercent').textContent = '0%';
            consoleLines = [];
            document.getElementById('consoleOutput').innerHTML = '<div class="console-line info">En attente de démarrage...</div>';
        }

        function stopProgressPolling() {
            if (progressInterval) {
                clearInterval(progressInterval);
                progressInterval = null;
            }
        }

        function addConsoleLine(message, type = 'info') {
            const consoleOutput = document.getElementById('consoleOutput');
            const timestamp = new Date().toLocaleTimeString('fr-FR');
            const line = document.createElement('div');
            line.className = `console-line ${type}`;
            line.textContent = `[${timestamp}] ${message}`;
            consoleOutput.appendChild(line);
            consoleOutput.scrollTop = consoleOutput.scrollHeight;

            // Keep only last 50 lines
            while (consoleOutput.children.length > 50) {
                consoleOutput.removeChild(consoleOutput.firstChild);
            }
        }

        function enableForm() {
            document.getElementById('createBtn').disabled = false;
            document.getElementById('validateBtn').disabled = false;
            document.querySelectorAll('#createSealedForm input, #createSealedForm select').forEach(el => el.disabled = false);
        }

        function resetCreationForm() {
            // Reset form
            document.getElementById('createSealedForm').reset();
            document.getElementById('validationPreview').style.display = 'none';
            document.getElementById('validationError').style.display = 'none';
            document.getElementById('progressSection').style.display = 'none';
            document.getElementById('createBtn').disabled = true;
            enableForm();

            // Reload data in visualization tab
            loadSealedRanges();
            loadDelegations();
        }
    </script>
</body>
</html>
