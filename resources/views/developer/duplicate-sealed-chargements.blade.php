<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Duplicate Sealed Analysis | SETBC Developer</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --success-color: #198754;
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

        .content-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }

        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            height: 100%;
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 10px 0;
        }

        .stat-card .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }

        .stat-card.danger {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
        }

        .stat-card.warning {
            background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%);
        }

        .stat-card.success {
            background: linear-gradient(135deg, #198754 0%, #157347 100%);
        }

        .stat-card.info {
            background: linear-gradient(135deg, #0dcaf0 0%, #0891b2 100%);
        }

        .page-header {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            color: white;
        }

        .duplicate-item {
            border-left: 4px solid var(--danger-color);
            transition: all 0.3s ease;
        }

        .duplicate-item:hover {
            background-color: #f8f9fa;
            transform: translateX(5px);
        }

        .duplicate-item.race-condition {
            border-left-color: var(--warning-color);
            background-color: #fff3cd;
        }

        .badge-race-condition {
            background-color: var(--warning-color);
            color: #000;
        }

        .chargement-badge {
            display: inline-block;
            margin: 2px;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.85rem;
        }

        .table-actions button {
            padding: 5px 10px;
            font-size: 0.85rem;
        }

        #duplicatesChart {
            max-height: 300px;
        }

        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }

        .loading-overlay.active {
            display: flex;
        }

        .spinner-container {
            text-align: center;
            color: white;
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="spinner-container">
            <div class="spinner-border text-light" role="status" style="width: 3rem; height: 3rem;">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-3 fs-5">Loading data...</p>
        </div>
    </div>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-code me-2"></i>
                SETBC Developer
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('developer.dashboard') }}">
                            <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid px-4">
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-clone me-3"></i>
                Duplicate Sealed Chargement Items Analysis
            </h1>
            <p class="mb-0">Analyze and manage duplicate sealed_id entries in chargement_items table</p>
        </div>

        <!-- Statistics Cards -->
        <div class="row g-3 mb-4" id="statisticsContainer">
            <div class="col-md-3">
                <div class="stat-card danger">
                    <i class="fas fa-exclamation-triangle fa-2x mb-2"></i>
                    <div class="stat-number" id="statTotalSealed">-</div>
                    <div class="stat-label">Sealed IDs with Duplicates</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card warning">
                    <i class="fas fa-copy fa-2x mb-2"></i>
                    <div class="stat-number" id="statTotalRecords">-</div>
                    <div class="stat-label">Total Duplicate Records</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card info">
                    <i class="fas fa-trash fa-2x mb-2"></i>
                    <div class="stat-number" id="statToRemove">-</div>
                    <div class="stat-label">Records to Remove</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <i class="fas fa-bolt fa-2x mb-2"></i>
                    <div class="stat-number" id="statRaceConditions">-</div>
                    <div class="stat-label">Likely Race Conditions</div>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-md-6">
                <div class="stat-card success">
                    <i class="fas fa-truck-loading fa-2x mb-2"></i>
                    <div class="stat-number" id="statAffectedChargements">-</div>
                    <div class="stat-label">Affected Chargements</div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="stat-card warning">
                    <i class="fas fa-calendar-week fa-2x mb-2"></i>
                    <div class="stat-number" id="statRecent7Days">-</div>
                    <div class="stat-label">Recent Duplicates (7 days)</div>
                </div>
            </div>
        </div>

        <!-- Charts -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="content-card">
                    <h4 class="mb-3">
                        <i class="fas fa-chart-bar me-2"></i>
                        Duplicate Distribution
                    </h4>
                    <canvas id="duplicatesChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="content-card">
                    <h4 class="mb-3">
                        <i class="fas fa-filter me-2"></i>
                        Filters
                    </h4>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="raceConditionFilter" class="form-label fw-bold">Race Condition:</label>
                            <select id="raceConditionFilter" class="form-select" onchange="applyFilters()">
                                <option value="">All Records</option>
                                <option value="yes">Only Race Conditions (≤5s)</option>
                                <option value="no">Exclude Race Conditions (>5s)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="chargementStatusFilter" class="form-label fw-bold">Chargement Status:</label>
                            <select id="chargementStatusFilter" class="form-select" onchange="applyFilters()">
                                <option value="">All Statuses</option>
                                <!-- Populated dynamically -->
                            </select>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button class="btn btn-secondary w-100" onclick="clearFilters()">
                                <i class="fas fa-times me-2"></i>
                                Clear Filters
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="content-card">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <h4 class="mb-0">
                            <i class="fas fa-tools me-2"></i>
                            Actions
                        </h4>
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-danger" onclick="previewDeletion()">
                                <i class="fas fa-trash-alt me-2"></i>
                                Delete Duplicates (Keep First)
                            </button>
                            <button class="btn btn-success" onclick="exportDuplicates()">
                                <i class="fas fa-download me-2"></i>
                                Export to CSV
                            </button>
                            <button class="btn btn-primary" onclick="loadDuplicates()">
                                <i class="fas fa-sync-alt me-2"></i>
                                Refresh Data
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Duplicates Table -->
        <div class="row">
            <div class="col-12">
                <div class="content-card">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4 class="mb-0">
                            <i class="fas fa-list me-2"></i>
                            Duplicate Records
                        </h4>
                        <div>
                            <label for="perPageSelect" class="me-2">Records per page:</label>
                            <select id="perPageSelect" class="form-select form-select-sm d-inline-block w-auto" onchange="changePerPage()">
                                <option value="10">10</option>
                                <option value="20" selected>20</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </div>
                    </div>

                    <div id="duplicatesTableContainer">
                        <!-- Table will be loaded here -->
                    </div>

                    <!-- Pagination -->
                    <div id="paginationContainer" class="mt-3">
                        <!-- Pagination will be loaded here -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="container-fluid px-4 mt-5 pb-4">
        <div class="text-center text-white">
            <p class="mb-0">
                <i class="fas fa-shield-alt me-2"></i>
                Duplicate Sealed Analysis Tool - {{ date('Y') }}
            </p>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Main Script -->
    <script>
        let currentPage = 1;
        let perPage = 20;
        let chartInstance = null;
        let raceConditionFilter = '';
        let chargementStatusFilter = '';

        document.addEventListener('DOMContentLoaded', function() {
            loadStatistics();
            loadChargementStatuses();
            loadDuplicates();
        });

        function showLoading() {
            document.getElementById('loadingOverlay').classList.add('active');
        }

        function hideLoading() {
            document.getElementById('loadingOverlay').classList.remove('active');
        }

        function loadStatistics() {
            fetch('{{ route("developer.sealed-duplicates.stats") }}', {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const stats = data.statistics;
                    document.getElementById('statTotalSealed').textContent = stats.total_sealed_with_duplicates;
                    document.getElementById('statTotalRecords').textContent = stats.total_duplicate_records;
                    document.getElementById('statToRemove').textContent = stats.records_to_remove;
                    document.getElementById('statRaceConditions').textContent = stats.likely_race_conditions;
                    document.getElementById('statAffectedChargements').textContent = stats.affected_chargements;
                    document.getElementById('statRecent7Days').textContent = stats.recent_duplicates_7days;

                    // Draw chart
                    drawChart(data.distribution);
                }
            })
            .catch(error => {
                console.error('Error loading statistics:', error);
            });
        }

        function drawChart(distribution) {
            const ctx = document.getElementById('duplicatesChart');

            if (chartInstance) {
                chartInstance.destroy();
            }

            const labels = distribution.map(d => `${d.dup_count} duplicates`);
            const values = distribution.map(d => d.sealed_count);

            chartInstance = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Number of Sealed IDs',
                        data: values,
                        backgroundColor: 'rgba(102, 126, 234, 0.7)',
                        borderColor: 'rgba(102, 126, 234, 1)',
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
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
                            display: true,
                            position: 'top'
                        },
                        title: {
                            display: true,
                            text: 'Distribution of Duplicates by Count'
                        }
                    }
                }
            });
        }

        function loadChargementStatuses() {
            fetch('{{ route("developer.sealed-duplicates.statuses") }}', {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const select = document.getElementById('chargementStatusFilter');
                    data.statuses.forEach(status => {
                        const option = document.createElement('option');
                        option.value = status;
                        option.textContent = status;
                        select.appendChild(option);
                    });
                }
            })
            .catch(error => {
                console.error('Error loading statuses:', error);
            });
        }

        function applyFilters() {
            raceConditionFilter = document.getElementById('raceConditionFilter').value;
            chargementStatusFilter = document.getElementById('chargementStatusFilter').value;
            loadDuplicates(1);
        }

        function clearFilters() {
            document.getElementById('raceConditionFilter').value = '';
            document.getElementById('chargementStatusFilter').value = '';
            raceConditionFilter = '';
            chargementStatusFilter = '';
            loadDuplicates(1);
        }

        function loadDuplicates(page = 1) {
            showLoading();
            currentPage = page;

            // Build query string with filters
            let queryParams = `page=${page}&perPage=${perPage}`;
            if (raceConditionFilter) {
                queryParams += `&race_condition=${raceConditionFilter}`;
            }
            if (chargementStatusFilter) {
                queryParams += `&chargement_status=${encodeURIComponent(chargementStatusFilter)}`;
            }

            fetch(`{{ route("developer.sealed-duplicates.data") }}?${queryParams}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    renderTable(data.data);
                    renderPagination(data.data);
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error loading duplicates:', error);
                alert('Error loading duplicates: ' + error.message);
            });
        }

        function renderTable(paginatedData) {
            const container = document.getElementById('duplicatesTableContainer');
            const items = paginatedData.data;

            if (items.length === 0) {
                container.innerHTML = '<div class="alert alert-info">No duplicate records found.</div>';
                return;
            }

            let html = '<div class="table-responsive"><table class="table table-hover">';
            html += '<thead class="table-dark">';
            html += '<tr>';
            html += '<th>Sealed Code</th>';
            html += '<th>Count</th>';
            html += '<th>Chargements</th>';
            html += '<th>Weights</th>';
            html += '<th>Time Info</th>';
            html += '<th>Actions</th>';
            html += '</tr>';
            html += '</thead>';
            html += '<tbody>';

            items.forEach(item => {
                const raceClass = item.is_race_condition ? 'duplicate-item race-condition' : 'duplicate-item';
                html += `<tr class="${raceClass}">`;

                // Sealed Code
                html += `<td><strong>${item.sealed_code}</strong><br><small class="text-muted">${item.sealed_id}</small></td>`;

                // Count
                html += `<td>`;
                html += `<span class="badge bg-danger">${item.duplicate_count} copies</span>`;
                if (item.is_race_condition) {
                    html += `<br><span class="badge badge-race-condition mt-1"><i class="fas fa-bolt"></i> Race Condition</span>`;
                }
                html += `</td>`;

                // Chargements
                html += `<td>`;
                item.chargements_info.forEach(chrg => {
                    const statusColor = chrg.status === 'Terminé' ? 'success' : 'warning';
                    html += `<div class="chargement-badge bg-${statusColor} bg-opacity-25 border border-${statusColor}">`;
                    html += `<strong>${chrg.reference}</strong><br>`;
                    html += `<small>${chrg.status}</small>`;
                    html += `</div>`;
                });
                html += `</td>`;

                // Weights
                html += `<td>`;
                item.weights_array.forEach((weight, idx) => {
                    html += `<div>${parseFloat(weight).toFixed(2)} kg</div>`;
                });
                html += `</td>`;

                // Time Info
                html += `<td>`;
                html += `<small><strong>First:</strong> ${item.first_created}</small><br>`;
                html += `<small><strong>Last:</strong> ${item.last_created}</small><br>`;
                html += `<small class="text-muted">Δ ${item.time_diff_seconds}s</small>`;
                html += `</td>`;

                // Actions
                html += `<td class="table-actions">`;
                html += `<button class="btn btn-sm btn-info" onclick='viewDetails(${JSON.stringify(item)})'>`;
                html += `<i class="fas fa-eye"></i> View`;
                html += `</button>`;
                html += `</td>`;

                html += `</tr>`;
            });

            html += '</tbody></table></div>';

            container.innerHTML = html;
        }

        function renderPagination(paginatedData) {
            const container = document.getElementById('paginationContainer');

            if (paginatedData.last_page <= 1) {
                container.innerHTML = '';
                return;
            }

            let html = '<nav><ul class="pagination justify-content-center">';

            // Previous button
            if (paginatedData.current_page > 1) {
                html += `<li class="page-item"><a class="page-link" href="#" onclick="loadDuplicates(${paginatedData.current_page - 1}); return false;">Previous</a></li>`;
            }

            // Page numbers
            for (let i = 1; i <= paginatedData.last_page; i++) {
                if (i === paginatedData.current_page) {
                    html += `<li class="page-item active"><span class="page-link">${i}</span></li>`;
                } else {
                    html += `<li class="page-item"><a class="page-link" href="#" onclick="loadDuplicates(${i}); return false;">${i}</a></li>`;
                }
            }

            // Next button
            if (paginatedData.current_page < paginatedData.last_page) {
                html += `<li class="page-item"><a class="page-link" href="#" onclick="loadDuplicates(${paginatedData.current_page + 1}); return false;">Next</a></li>`;
            }

            html += '</ul></nav>';
            container.innerHTML = html;
        }

        function changePerPage() {
            perPage = document.getElementById('perPageSelect').value;
            loadDuplicates(1);
        }

        function viewDetails(item) {
            let detailsHtml = `<div class="modal fade" id="detailsModal" tabindex="-1">`;
            detailsHtml += `<div class="modal-dialog modal-lg">`;
            detailsHtml += `<div class="modal-content">`;
            detailsHtml += `<div class="modal-header bg-primary text-white">`;
            detailsHtml += `<h5 class="modal-title">Duplicate Details: ${item.sealed_code}</h5>`;
            detailsHtml += `<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>`;
            detailsHtml += `</div>`;
            detailsHtml += `<div class="modal-body">`;

            detailsHtml += `<h6>Sealed Information</h6>`;
            detailsHtml += `<table class="table table-sm table-bordered">`;
            detailsHtml += `<tr><th>Sealed ID:</th><td>${item.sealed_id}</td></tr>`;
            detailsHtml += `<tr><th>Sealed Code:</th><td>${item.sealed_code}</td></tr>`;
            detailsHtml += `<tr><th>Duplicate Count:</th><td>${item.duplicate_count}</td></tr>`;
            detailsHtml += `<tr><th>Is Race Condition:</th><td>${item.is_race_condition ? '<span class="badge badge-race-condition">Yes</span>' : 'No'}</td></tr>`;
            detailsHtml += `</table>`;

            detailsHtml += `<h6 class="mt-4">Chargement Items</h6>`;
            detailsHtml += `<table class="table table-sm table-striped">`;
            detailsHtml += `<thead><tr><th>Item ID</th><th>Chargement</th><th>Weight</th><th>Action</th></tr></thead>`;
            detailsHtml += `<tbody>`;

            item.item_ids_array.forEach((itemId, idx) => {
                const chrg = item.chargements_info[idx] || {};
                const weight = item.weights_array[idx];

                detailsHtml += `<tr>`;
                detailsHtml += `<td><small>${itemId}</small></td>`;
                detailsHtml += `<td>${chrg.reference || 'N/A'}<br><small>${chrg.status || ''}</small></td>`;
                detailsHtml += `<td>${parseFloat(weight).toFixed(2)} kg</td>`;
                detailsHtml += `<td>`;
                detailsHtml += `<button class="btn btn-sm btn-danger" onclick="deleteDuplicate('${itemId}', '${item.sealed_id}')">`;
                detailsHtml += `<i class="fas fa-trash"></i> Delete`;
                detailsHtml += `</button>`;
                detailsHtml += `</td>`;
                detailsHtml += `</tr>`;
            });

            detailsHtml += `</tbody></table>`;
            detailsHtml += `</div>`;
            detailsHtml += `<div class="modal-footer">`;
            detailsHtml += `<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>`;
            detailsHtml += `</div>`;
            detailsHtml += `</div></div></div>`;

            // Remove existing modal if any
            const existingModal = document.getElementById('detailsModal');
            if (existingModal) {
                existingModal.remove();
            }

            document.body.insertAdjacentHTML('beforeend', detailsHtml);
            const modal = new bootstrap.Modal(document.getElementById('detailsModal'));
            modal.show();
        }

        function deleteDuplicate(itemId, sealedId) {
            if (!confirm('Are you sure you want to delete this duplicate item?')) {
                return;
            }

            showLoading();

            fetch('{{ route("developer.sealed-duplicates.delete") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ item_id: itemId })
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    alert(data.message);
                    // Close modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('detailsModal'));
                    if (modal) modal.hide();
                    // Reload data
                    loadStatistics();
                    loadDuplicates(currentPage);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                hideLoading();
                alert('Error deleting item: ' + error.message);
            });
        }

        function previewDeletion() {
            showLoading();

            // Build query string with filters
            let queryParams = '';
            if (raceConditionFilter) {
                queryParams += `&race_condition=${raceConditionFilter}`;
            }
            if (chargementStatusFilter) {
                queryParams += `&chargement_status=${encodeURIComponent(chargementStatusFilter)}`;
            }

            fetch(`{{ route("developer.sealed-duplicates.items-to-delete") }}?${queryParams}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showDeleteConfirmationModal(data);
                } else {
                    alert('Error loading items to delete');
                }
            })
            .catch(error => {
                hideLoading();
                alert('Error: ' + error.message);
            });
        }

        function showDeleteConfirmationModal(data) {
            const totalToDelete = data.total_to_delete;
            const totalSealedIds = data.total_sealed_ids;

            if (totalToDelete === 0) {
                alert('No duplicate items to delete with current filters.');
                return;
            }

            // Create modal HTML
            let modalHtml = `<div class="modal fade" id="deleteConfirmationModal" tabindex="-1">`;
            modalHtml += `<div class="modal-dialog modal-xl">`;
            modalHtml += `<div class="modal-content">`;
            modalHtml += `<div class="modal-header bg-danger text-white">`;
            modalHtml += `<h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Confirm Bulk Deletion</h5>`;
            modalHtml += `<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>`;
            modalHtml += `</div>`;
            modalHtml += `<div class="modal-body">`;

            // Summary
            modalHtml += `<div class="alert alert-warning">`;
            modalHtml += `<h5><i class="fas fa-info-circle me-2"></i>Deletion Summary</h5>`;
            modalHtml += `<p class="mb-2"><strong>Total Sealed IDs with duplicates:</strong> ${totalSealedIds}</p>`;
            modalHtml += `<p class="mb-2"><strong>Total items to DELETE:</strong> <span class="text-danger fs-5 fw-bold">${totalToDelete}</span></p>`;
            modalHtml += `<p class="mb-0"><strong>Strategy:</strong> Keep the FIRST (oldest) occurrence, delete all subsequent duplicates</p>`;
            modalHtml += `</div>`;

            // Applied Filters
            if (raceConditionFilter || chargementStatusFilter) {
                modalHtml += `<div class="alert alert-info">`;
                modalHtml += `<h6><i class="fas fa-filter me-2"></i>Active Filters:</h6>`;
                if (raceConditionFilter) {
                    const filterText = raceConditionFilter === 'yes' ? 'Only Race Conditions (≤5s)' : 'Exclude Race Conditions (>5s)';
                    modalHtml += `<p class="mb-1"><strong>Race Condition:</strong> ${filterText}</p>`;
                }
                if (chargementStatusFilter) {
                    modalHtml += `<p class="mb-0"><strong>Chargement Status:</strong> ${chargementStatusFilter}</p>`;
                }
                modalHtml += `</div>`;
            }

            // Show preview of items (first 50)
            modalHtml += `<h6>Items to be DELETED (showing first 50):</h6>`;
            modalHtml += `<div style="max-height: 400px; overflow-y: auto;">`;
            modalHtml += `<table class="table table-sm table-striped table-bordered">`;
            modalHtml += `<thead class="table-danger sticky-top"><tr>`;
            modalHtml += `<th>Item ID</th><th>Sealed ID</th><th>Chargement ID</th><th>Weight</th><th>Created At</th>`;
            modalHtml += `</tr></thead><tbody>`;

            const itemsToShow = data.items_to_delete.slice(0, 50);
            itemsToShow.forEach(item => {
                modalHtml += `<tr>`;
                modalHtml += `<td><small>${item.id}</small></td>`;
                modalHtml += `<td><small>${item.sealed_id}</small></td>`;
                modalHtml += `<td><small>${item.chargement_id}</small></td>`;
                modalHtml += `<td>${parseFloat(item.weight).toFixed(2)} kg</td>`;
                modalHtml += `<td><small>${item.created_at}</small></td>`;
                modalHtml += `</tr>`;
            });

            if (data.items_to_delete.length > 50) {
                modalHtml += `<tr><td colspan="5" class="text-center text-muted">... and ${data.items_to_delete.length - 50} more items</td></tr>`;
            }

            modalHtml += `</tbody></table></div>`;

            // Warning
            modalHtml += `<div class="alert alert-danger mt-3">`;
            modalHtml += `<h6><i class="fas fa-exclamation-circle me-2"></i>WARNING</h6>`;
            modalHtml += `<p class="mb-0">This action will <strong>PERMANENTLY DELETE ${totalToDelete} records</strong>. This cannot be undone!</p>`;
            modalHtml += `</div>`;

            modalHtml += `</div>`;
            modalHtml += `<div class="modal-footer">`;
            modalHtml += `<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>`;
            modalHtml += `<button type="button" class="btn btn-danger" onclick="confirmBulkDelete()">`;
            modalHtml += `<i class="fas fa-trash-alt me-2"></i>Yes, Delete ${totalToDelete} Items`;
            modalHtml += `</button>`;
            modalHtml += `</div>`;
            modalHtml += `</div></div></div>`;

            // Remove existing modal if any
            const existingModal = document.getElementById('deleteConfirmationModal');
            if (existingModal) {
                existingModal.remove();
            }

            document.body.insertAdjacentHTML('beforeend', modalHtml);
            const modal = new bootstrap.Modal(document.getElementById('deleteConfirmationModal'));
            modal.show();
        }

        function confirmBulkDelete() {
            // Close the modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('deleteConfirmationModal'));
            if (modal) modal.hide();

            showLoading();

            // Build query string with filters
            let queryParams = '';
            if (raceConditionFilter) {
                queryParams += `&race_condition=${raceConditionFilter}`;
            }
            if (chargementStatusFilter) {
                queryParams += `&chargement_status=${encodeURIComponent(chargementStatusFilter)}`;
            }

            fetch(`{{ route("developer.sealed-duplicates.bulk-delete") }}?${queryParams}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    alert(`✓ Success!\n\n${data.message}`);
                    // Reload data
                    loadStatistics();
                    loadDuplicates(1);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                hideLoading();
                alert('Error during deletion: ' + error.message);
            });
        }

        function exportDuplicates() {
            showLoading();
            window.location.href = '{{ route("developer.sealed-duplicates.export") }}';
            setTimeout(hideLoading, 2000);
        }
    </script>
</body>
</html>
