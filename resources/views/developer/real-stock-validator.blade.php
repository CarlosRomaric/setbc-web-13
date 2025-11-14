<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Real Stock Validator | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
            --danger-color: #dc3545;
            --success-color: #198754;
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

        .btn-validate {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-validate:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }

        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .stats-card .stats-number {
            font-size: 2rem;
            font-weight: bold;
            color: #667eea;
        }

        .stats-card .stats-label {
            color: #6c757d;
            font-size: 0.9rem;
            margin-top: 5px;
        }

        .discrepancy-card {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }

        .discrepancy-card.error {
            background: #f8d7da;
            border-left-color: #dc3545;
        }

        .discrepancy-card.success {
            background: #d1e7dd;
            border-left-color: #198754;
        }

        .breakdown-section {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-top: 20px;
            border: 1px solid #dee2e6;
        }

        .breakdown-item {
            padding: 15px;
            border-bottom: 1px solid #e9ecef;
            transition: background 0.2s;
        }

        .breakdown-item:hover {
            background: #f8f9fa;
        }

        .breakdown-item:last-child {
            border-bottom: none;
        }

        .badge-custom {
            padding: 5px 12px;
            border-radius: 5px;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .comparison-table {
            width: 100%;
            margin-top: 20px;
        }

        .comparison-table td {
            padding: 10px;
            border-bottom: 1px solid #e9ecef;
        }

        .comparison-table tr:last-child td {
            border-bottom: none;
        }

        .metric-value {
            font-size: 1.5rem;
            font-weight: bold;
        }

        .metric-value.positive {
            color: #198754;
        }

        .metric-value.negative {
            color: #dc3545;
        }

        .metric-value.neutral {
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
                    <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4">
        <!-- Page Header -->
        <div class="page-header text-center">
            <h1>
                <i class="fas fa-box-open me-3"></i>
                Real Stock Validator
            </h1>
            <p>Verify real stock calculations and investigate discrepancies between purchases and chargements</p>
        </div>

        <!-- Filter Form -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-filter me-2"></i>
                        Search Agribusiness
                    </h4>

                    <form id="validateForm">
                        @csrf
                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label for="agribusinessReference" class="form-label fw-bold">Agribusiness Reference:</label>
                                <input type="text" class="form-control form-control-lg" id="agribusinessReference"
                                       name="agribusiness_reference" placeholder="Enter agribusiness reference (e.g., COOP-001)" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12 text-center">
                                <button type="submit" class="btn btn-validate btn-lg px-5" id="validateBtn">
                                    <i class="fas fa-search me-2"></i> Validate Stock
                                </button>
                            </div>
                        </div>
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fas fa-info-circle me-1"></i>
                                Enter the cooperative/agribusiness reference to validate their real stock value
                            </small>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Results Section -->
        <div id="resultsSection" style="display: none;">
            <!-- Agribusiness Info -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-building me-2"></i>
                            Agribusiness Information
                        </h4>
                        <div id="agribusinessInfo"></div>
                    </div>
                </div>
            </div>

            <!-- Summary Statistics -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number neutral" id="totalPurchases">0</div>
                        <div class="stats-label">Total Purchase Items Weight (kg)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number neutral" id="totalCharged">0</div>
                        <div class="stats-label">Total Charged Items Weight (kg)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number" id="calculatedStock">0</div>
                        <div class="stats-label">Calculated Real Stock (kg)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number" id="dashboardStock">0</div>
                        <div class="stats-label">Dashboard Real Stock (kg)</div>
                    </div>
                </div>
            </div>

            <!-- Discrepancy Alert -->
            <div id="discrepancyAlert"></div>

            <!-- Detailed Breakdown -->
            <div class="row">
                <div class="col-lg-6">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-shopping-cart me-2 text-primary"></i>
                            Purchase Items Breakdown
                        </h4>
                        <div id="purchaseBreakdown"></div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-truck me-2 text-success"></i>
                            Chargement Items Breakdown
                        </h4>
                        <div id="chargementBreakdown"></div>
                    </div>
                </div>
            </div>

            <!-- Investigation Tools -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-search-plus me-2"></i>
                            Investigation Details
                        </h4>
                        <div id="investigationDetails"></div>
                    </div>
                </div>
            </div>

            <!-- Export Button -->
            <div class="row mt-3">
                <div class="col-12 text-center">
                    <button class="btn btn-success btn-lg" id="exportBtn" onclick="exportToExcel()" style="display: none;">
                        <i class="fas fa-file-excel me-2"></i> Export Detailed Report
                    </button>
                </div>
            </div>
        </div>

        <!-- Loading Indicator -->
        <div id="loadingIndicator" style="display: none;">
            <div class="row justify-content-center">
                <div class="col-lg-6">
                    <div class="main-card text-center">
                        <div class="spinner-border text-primary mb-3" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p>Validating stock data...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let currentResultsData = null;

        document.getElementById('validateForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const agribusinessReference = document.getElementById('agribusinessReference').value.trim();

            if (!agribusinessReference) {
                alert('Please enter an agribusiness reference');
                return;
            }

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';
            document.getElementById('validateBtn').disabled = true;

            // Change button text to show loading
            const originalText = document.getElementById('validateBtn').innerHTML;
            document.getElementById('validateBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Validating...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.real-stock.validate") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    agribusiness_reference: agribusinessReference
                })
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('loadingIndicator').style.display = 'none';
                document.getElementById('validateBtn').disabled = false;
                document.getElementById('validateBtn').innerHTML = originalText;

                if (data.success) {
                    displayResults(data);
                } else {
                    alert('Error: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                document.getElementById('loadingIndicator').style.display = 'none';
                document.getElementById('validateBtn').disabled = false;
                document.getElementById('validateBtn').innerHTML = originalText;
                alert('Error: ' + error.message);
            });
        });

        function displayResults(data) {
            currentResultsData = data;
            document.getElementById('resultsSection').style.display = 'block';

            // Display agribusiness info
            const agribusinessInfo = document.getElementById('agribusinessInfo');
            agribusinessInfo.innerHTML = `
                <table class="table table-borderless mb-0">
                    <tr>
                        <td><strong>Name:</strong></td>
                        <td>${data.agribusiness.name}</td>
                        <td><strong>Reference:</strong></td>
                        <td>${data.agribusiness.reference}</td>
                    </tr>
                    <tr>
                        <td><strong>Type:</strong></td>
                        <td>${data.agribusiness.type || 'N/A'}</td>
                        <td><strong>Department:</strong></td>
                        <td>${data.agribusiness.department || 'N/A'}</td>
                    </tr>
                </table>
            `;

            // Update statistics
            document.getElementById('totalPurchases').textContent = formatNumber(data.total_purchase_weight);
            document.getElementById('totalCharged').textContent = formatNumber(data.total_charged_weight);
            document.getElementById('calculatedStock').textContent = formatNumber(data.calculated_real_stock);
            document.getElementById('dashboardStock').textContent = formatNumber(data.dashboard_real_stock);

            // Determine discrepancy
            const discrepancy = data.calculated_real_stock - data.dashboard_real_stock;
            const hasDiscrepancy = Math.abs(discrepancy) > 0.01; // Allow for small floating point differences

            const calculatedStockEl = document.getElementById('calculatedStock');
            const dashboardStockEl = document.getElementById('dashboardStock');

            if (hasDiscrepancy) {
                calculatedStockEl.classList.add('negative');
                dashboardStockEl.classList.add('negative');
            } else {
                calculatedStockEl.classList.add('positive');
                dashboardStockEl.classList.add('positive');
            }

            // Display discrepancy alert
            const discrepancyAlert = document.getElementById('discrepancyAlert');
            if (hasDiscrepancy) {
                discrepancyAlert.innerHTML = `
                    <div class="discrepancy-card error">
                        <h5>
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Discrepancy Detected!
                        </h5>
                        <p class="mb-2">
                            <strong>Difference:</strong> <span class="badge bg-danger">${formatNumber(Math.abs(discrepancy))} kg</span>
                        </p>
                        <p class="mb-0">
                            The calculated real stock (${formatNumber(data.calculated_real_stock)} kg)
                            ${discrepancy > 0 ? 'is greater than' : 'is less than'}
                            the dashboard value (${formatNumber(data.dashboard_real_stock)} kg).
                        </p>
                    </div>
                `;
            } else {
                discrepancyAlert.innerHTML = `
                    <div class="discrepancy-card success">
                        <h5>
                            <i class="fas fa-check-circle me-2"></i>
                            Stock Values Match!
                        </h5>
                        <p class="mb-0">
                            The calculated real stock matches the dashboard value. No discrepancy detected.
                        </p>
                    </div>
                `;
            }

            // Display purchase breakdown
            displayPurchaseBreakdown(data.purchase_breakdown);

            // Display chargement breakdown
            displayChargementBreakdown(data.chargement_breakdown);

            // Display investigation details
            displayInvestigationDetails(data);

            // Show export button
            document.getElementById('exportBtn').style.display = 'inline-block';

            // Scroll to results
            document.getElementById('resultsSection').scrollIntoView({ behavior: 'smooth' });
        }

        function displayPurchaseBreakdown(breakdown) {
            const container = document.getElementById('purchaseBreakdown');

            if (!breakdown || breakdown.length === 0) {
                container.innerHTML = '<p class="text-muted">No purchase items found</p>';
                return;
            }

            let html = '<div class="breakdown-section">';
            html += `<div class="mb-3"><strong>Total Purchases:</strong> ${breakdown.length}</div>`;

            breakdown.forEach((purchase, index) => {
                html += `
                    <div class="breakdown-item">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <strong>${purchase.reference}</strong>
                                <br>
                                <small class="text-muted">Date: ${purchase.date}</small>
                                <br>
                                <small class="text-muted">Items: ${purchase.items_count}</small>
                            </div>
                            <div class="text-end">
                                <div class="metric-value neutral">${formatNumber(purchase.total_weight)} kg</div>
                            </div>
                        </div>
                    </div>
                `;
            });

            html += '</div>';
            container.innerHTML = html;
        }

        function displayChargementBreakdown(breakdown) {
            const container = document.getElementById('chargementBreakdown');

            if (!breakdown || breakdown.length === 0) {
                container.innerHTML = '<p class="text-muted">No chargement items found</p>';
                return;
            }

            let html = '<div class="breakdown-section">';
            html += `<div class="mb-3"><strong>Total Chargements:</strong> ${breakdown.length}</div>`;

            breakdown.forEach((chargement, index) => {
                html += `
                    <div class="breakdown-item">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <strong>${chargement.reference}</strong>
                                <br>
                                <small class="text-muted">Date: ${chargement.date}</small>
                                <br>
                                <small class="text-muted">Items: ${chargement.items_count}</small>
                            </div>
                            <div class="text-end">
                                <div class="metric-value neutral">${formatNumber(chargement.total_weight)} kg</div>
                            </div>
                        </div>
                    </div>
                `;
            });

            html += '</div>';
            container.innerHTML = html;
        }

        function displayInvestigationDetails(data) {
            const container = document.getElementById('investigationDetails');

            let html = '<div class="breakdown-section">';

            html += `
                <table class="comparison-table">
                    <tr>
                        <td><strong>Formula:</strong></td>
                        <td colspan="2">Real Stock = Total Purchase Items Weight - Total Charged Items Weight</td>
                    </tr>
                    <tr>
                        <td><strong>Calculation:</strong></td>
                        <td colspan="2">${formatNumber(data.total_purchase_weight)} kg - ${formatNumber(data.total_charged_weight)} kg = ${formatNumber(data.calculated_real_stock)} kg</td>
                    </tr>
                    <tr>
                        <td><strong>Dashboard Shows:</strong></td>
                        <td colspan="2">${formatNumber(data.dashboard_real_stock)} kg</td>
                    </tr>
                </table>

                <hr class="my-4">

                <h6 class="mb-3"><i class="fas fa-lightbulb me-2"></i>Possible Causes for Discrepancy:</h6>
                <ul class="mb-0">
                    <li>Purchase items may have been deleted or modified after chargement</li>
                    <li>Chargement items may reference deleted purchase items</li>
                    <li>Data synchronization issues between purchases and chargements</li>
                    <li>Cached values on the dashboard not reflecting recent changes</li>
                    <li>Items with null or invalid weight values</li>
                    <li>Duplicate purchase item codes affecting calculations</li>
                </ul>

                <hr class="my-4">

                <h6 class="mb-3"><i class="fas fa-tools me-2"></i>Investigation Checklist:</h6>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check1">
                    <label class="form-check-label" for="check1">
                        Verify all purchase items have valid weights (not null)
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check2">
                    <label class="form-check-label" for="check2">
                        Check for orphaned chargement items (referencing deleted purchases)
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check3">
                    <label class="form-check-label" for="check3">
                        Look for duplicate purchase item codes using duplicate checker tool
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check4">
                    <label class="form-check-label" for="check4">
                        Clear dashboard cache and recalculate real stock
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check5">
                    <label class="form-check-label" for="check5">
                        Review recent purchase/chargement modifications in audit logs
                    </label>
                </div>
            `;

            html += '</div>';
            container.innerHTML = html;
        }

        function formatNumber(num) {
            return parseFloat(num).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function exportToExcel() {
            if (!currentResultsData) {
                alert('No data to export');
                return;
            }

            // Prepare CSV data
            let csv = 'Real Stock Validation Report\n\n';

            csv += 'Agribusiness Information\n';
            csv += `Name,${currentResultsData.agribusiness.name}\n`;
            csv += `Reference,${currentResultsData.agribusiness.reference}\n`;
            csv += `Type,${currentResultsData.agribusiness.type || 'N/A'}\n`;
            csv += `Department,${currentResultsData.agribusiness.department || 'N/A'}\n\n`;

            csv += 'Stock Summary\n';
            csv += `Total Purchase Items Weight (kg),${currentResultsData.total_purchase_weight}\n`;
            csv += `Total Charged Items Weight (kg),${currentResultsData.total_charged_weight}\n`;
            csv += `Calculated Real Stock (kg),${currentResultsData.calculated_real_stock}\n`;
            csv += `Dashboard Real Stock (kg),${currentResultsData.dashboard_real_stock}\n`;
            csv += `Discrepancy (kg),${currentResultsData.calculated_real_stock - currentResultsData.dashboard_real_stock}\n\n`;

            csv += 'Purchase Items Breakdown\n';
            csv += 'Reference,Date,Items Count,Total Weight (kg)\n';
            currentResultsData.purchase_breakdown.forEach(purchase => {
                csv += `"${purchase.reference}","${purchase.date}",${purchase.items_count},${purchase.total_weight}\n`;
            });

            csv += '\nChargement Items Breakdown\n';
            csv += 'Reference,Date,Items Count,Total Weight (kg)\n';
            currentResultsData.chargement_breakdown.forEach(chargement => {
                csv += `"${chargement.reference}","${chargement.date}",${chargement.items_count},${chargement.total_weight}\n`;
            });

            // Create download link
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);

            const fileName = `real_stock_validation_${currentResultsData.agribusiness.reference}_${new Date().toISOString().split('T')[0]}.csv`;

            link.setAttribute('href', url);
            link.setAttribute('download', fileName);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
</body>
</html>
