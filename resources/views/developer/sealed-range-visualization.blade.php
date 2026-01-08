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
                Visualisation des plages de scellés
            </h1>
            <p>Consultez les plages de scellés disponibles par délégation régionale et par année</p>
        </div>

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
    </script>
</body>
</html>
