<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Duplicate Purchase Items Checker | SETBC</title>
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

        .duplicate-group {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }

        .duplicate-group.in-chargement {
            background: #f8d7da;
            border-left-color: #dc3545;
        }

        .item-card {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
        }

        .item-card.first {
            border-left: 4px solid #0d6efd;
        }

        .item-card.same-purchase {
            border-left: 4px solid #dc3545;
        }

        .badge-duplicate {
            background: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.875rem;
        }

        .badge-chargement {
            background: #198754;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.875rem;
            margin-left: 10px;
        }

        .badge-not-chargement {
            background: #6c757d;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.875rem;
            margin-left: 10px;
        }

        .badge-same-purchase {
            background: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.75rem;
            margin-left: 5px;
        }

        .btn-check-duplicates {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-check-duplicates:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }

        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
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
                <i class="fas fa-barcode me-3"></i>
                Duplicate Purchase Items Checker
            </h1>
            <p>Detect duplicate codes in purchase_items and check if they exist in chargement_items</p>
        </div>

        <!-- Filter Form -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-filter me-2"></i>
                        Filters
                    </h4>

                    <form id="checkForm">
                        @csrf
                        <div class="row mb-3">
                            <div class="col-md-3">
                                <label for="startDate" class="form-label fw-bold">Start Date:</label>
                                <input type="date" class="form-control form-control-lg" id="startDate"
                                       name="start_date" value="{{ $startDate ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label for="endDate" class="form-label fw-bold">End Date:</label>
                                <input type="date" class="form-control form-control-lg" id="endDate"
                                       name="end_date" value="{{ $endDate ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label for="chargementFilter" class="form-label fw-bold">Chargement Status:</label>
                                <select class="form-select form-select-lg" id="chargementFilter" name="chargement_filter">
                                    <option value="all">All</option>
                                    <option value="in_chargement">In Chargement Only</option>
                                    <option value="not_in_chargement">Not in Chargement Only</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="weightFilter" class="form-label fw-bold">Weight Filter:</label>
                                <select class="form-select form-select-lg" id="weightFilter" name="weight_filter">
                                    <option value="all">All</option>
                                    <option value="both_above_60kg">Both items > 60kg</option>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="samePurchaseFilter" class="form-label fw-bold">Purchase Filter:</label>
                                <select class="form-select form-select-lg" id="samePurchaseFilter" name="same_purchase_filter">
                                    <option value="all">All</option>
                                    <option value="same_purchase">Same Purchase Only</option>
                                    <option value="different_purchase">Different Purchases Only</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="cooperativeReference" class="form-label fw-bold">Cooperative Reference:</label>
                                <input type="text" class="form-control form-control-lg" id="cooperativeReference"
                                       name="cooperative_reference" placeholder="Enter cooperative reference">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12 text-center">
                                <button type="submit" class="btn btn-check-duplicates btn-lg px-5" id="checkBtn">
                                    <i class="fas fa-search me-2"></i> Check Duplicates
                                </button>
                            </div>
                        </div>
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fas fa-info-circle me-1"></i>
                                Leave dates empty to check all records
                            </small>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Results Section -->
        <div id="resultsSection" style="display: none;">
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-md-2">
                    <div class="stats-card text-center">
                        <div class="stats-number" id="totalDuplicateCodes">0</div>
                        <div class="stats-label">Duplicate Codes</div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stats-card text-center">
                        <div class="stats-number" id="totalItems">0</div>
                        <div class="stats-label">Total Items</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number text-success" id="inChargement">0</div>
                        <div class="stats-label">In Chargement</div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stats-card text-center">
                        <div class="stats-number text-danger" id="notInChargement">0</div>
                        <div class="stats-label">Not In Chargement</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number text-warning" id="totalWeight">0</div>
                        <div class="stats-label">Total Weight (Tonnes)</div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="main-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h4 class="mb-0">
                                <i class="fas fa-list me-2"></i>
                                Results
                            </h4>
                            <button class="btn btn-success btn-sm" id="exportBtn" onclick="exportToExcel()" style="display: none;">
                                <i class="fas fa-file-excel me-1"></i> Export to Excel
                            </button>
                        </div>

                        <div id="resultsContent">
                            <!-- Results will be loaded here -->
                        </div>
                    </div>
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
                        <p>Analyzing purchase items for duplicates...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        document.getElementById('checkForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const startDate = document.getElementById('startDate').value;
            const endDate = document.getElementById('endDate').value;
            const chargementFilter = document.getElementById('chargementFilter').value;
            const weightFilter = document.getElementById('weightFilter').value;
            const samePurchaseFilter = document.getElementById('samePurchaseFilter').value;
            const cooperativeReference = document.getElementById('cooperativeReference').value;

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';
            document.getElementById('checkBtn').disabled = true;

            // Change button text to show loading
            const originalText = document.getElementById('checkBtn').innerHTML;
            document.getElementById('checkBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Checking...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // Prepare request body
            const requestBody = {};
            if (startDate) requestBody.start_date = startDate;
            if (endDate) requestBody.end_date = endDate;
            if (chargementFilter && chargementFilter !== 'all') requestBody.chargement_filter = chargementFilter;
            if (weightFilter && weightFilter !== 'all') requestBody.weight_filter = weightFilter;
            if (samePurchaseFilter && samePurchaseFilter !== 'all') requestBody.same_purchase_filter = samePurchaseFilter;
            if (cooperativeReference) requestBody.cooperative_reference = cooperativeReference;

            fetch('{{ route("developer.duplicate.items.check") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(requestBody)
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('loadingIndicator').style.display = 'none';
                document.getElementById('checkBtn').disabled = false;
                document.getElementById('checkBtn').innerHTML = originalText;

                if (data.success) {
                    displayResults(data);
                } else {
                    alert('Error: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                document.getElementById('loadingIndicator').style.display = 'none';
                document.getElementById('checkBtn').disabled = false;
                document.getElementById('checkBtn').innerHTML = originalText;
                alert('Error: ' + error.message);
            });
        });

        let currentResultsData = null;

        function displayResults(data) {
            currentResultsData = data;
            document.getElementById('resultsSection').style.display = 'block';

            // Update statistics
            document.getElementById('totalDuplicateCodes').textContent = data.total_duplicate_codes;
            document.getElementById('totalItems').textContent = data.total_items;

            const inChargementCount = data.duplicates.filter(d => d.in_chargement).length;
            const notInChargementCount = data.duplicates.filter(d => !d.in_chargement).length;

            document.getElementById('inChargement').textContent = inChargementCount;
            document.getElementById('notInChargement').textContent = notInChargementCount;

            // Calculate total weight in tonnes
            let totalWeightKg = 0;
            data.duplicates.forEach(group => {
                group.items.forEach(item => {
                    totalWeightKg += parseFloat(item.weight) || 0;
                });
            });
            const totalWeightTonnes = (totalWeightKg / 1000).toFixed(2);
            document.getElementById('totalWeight').textContent = totalWeightTonnes;

            const resultsContent = document.getElementById('resultsContent');

            if (data.duplicates.length === 0) {
                document.getElementById('exportBtn').style.display = 'none';
                resultsContent.innerHTML = `
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        <strong>No duplicates found!</strong> All purchase item codes are unique.
                    </div>
                `;
                return;
            }

            // Show export button when duplicates found
            document.getElementById('exportBtn').style.display = 'inline-block';

            let html = `
                <div class="alert alert-warning mb-4">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Found <strong>${data.total_duplicate_codes}</strong> duplicate code(s) affecting <strong>${data.total_items}</strong> items
                </div>
            `;

            data.duplicates.forEach((group, groupIndex) => {
                const groupClass = group.in_chargement ? 'in-chargement' : '';
                const chargementBadge = group.in_chargement
                    ? '<span class="badge-chargement"><i class="fas fa-truck me-1"></i>In Chargement</span>'
                    : '<span class="badge-not-chargement"><i class="fas fa-warehouse me-1"></i>Not in Chargement</span>';

                // Check if items are from same purchase
                const purchaseIds = [...new Set(group.items.map(item => item.purchase_id))];
                const hasSamePurchaseWarning = purchaseIds.length < group.items.length;

                html += `
                    <div class="duplicate-group ${groupClass}">
                        <h5 class="mb-3">
                            <span class="badge-duplicate">
                                <i class="fas fa-barcode me-1"></i>
                                Code: ${group.code}
                            </span>
                            ${chargementBadge}
                            <small class="text-muted ms-2">${group.count} occurrences</small>
                            ${hasSamePurchaseWarning ? '<span class="badge-same-purchase"><i class="fas fa-exclamation-triangle me-1"></i>Same Purchase Detected</span>' : ''}
                        </h5>
                `;

                // Group items by purchase reference to detect same-purchase duplicates
                const itemsByPurchase = {};
                group.items.forEach(item => {
                    const key = item.purchase_reference;
                    if (!itemsByPurchase[key]) {
                        itemsByPurchase[key] = [];
                    }
                    itemsByPurchase[key].push(item);
                });

                group.items.forEach((item, index) => {
                    const isFirst = index === 0;
                    const isSamePurchase = itemsByPurchase[item.purchase_reference].length > 1;
                    const cardClass = isSamePurchase ? 'same-purchase' : (isFirst ? 'first' : '');

                    html += `
                        <div class="item-card ${cardClass}">
                            <div class="row">
                                <div class="col-md-6">
                                    <strong>Purchase:</strong> ${item.purchase_reference}
                                    ${isSamePurchase ? '<span class="badge bg-danger ms-2">Duplicate in same purchase</span>' : ''}
                                    <br>
                                    <strong>Date:</strong> ${item.created_at}<br>
                                    <strong>Code:</strong> ${group.code}
                                </div>
                                <div class="col-md-6">
                                    <strong>Weight:</strong> ${item.weight} kg<br>
                                    <strong>Amount:</strong> ${item.amount} FCFA
                                </div>
                            </div>
                    `;

                    if (item.cooperative) {
                        html += `
                            <div class="mt-2">
                                <strong>Cooperative:</strong> ${item.cooperative.name} (${item.cooperative.reference})
                            </div>
                        `;
                    }

                    if (item.farmer) {
                        html += `
                            <div class="mt-2">
                                <strong>Farmer:</strong> ${item.farmer.name} (${item.farmer.identifier})
                            </div>
                        `;
                    }

                    if (item.user) {
                        html += `
                            <div class="mt-1">
                                <strong>User:</strong> ${item.user.name} (${item.user.username})
                            </div>
                        `;
                    }

                    html += `</div>`;
                });

                html += `</div>`;
            });

            resultsContent.innerHTML = html;
        }

        function exportToExcel() {
            if (!currentResultsData || !currentResultsData.duplicates.length) {
                alert('No data to export');
                return;
            }

            // Prepare CSV data
            let csv = 'Code,In Chargement,Occurrence Count,Item ID,Purchase Reference,Date,Weight,Price,Amount,Cooperative Name,Cooperative Reference,Farmer Name,Farmer ID,User Name,Username\n';

            currentResultsData.duplicates.forEach((group) => {
                group.items.forEach((item) => {
                    csv += `"${group.code}",`;
                    csv += `"${group.in_chargement ? 'Yes' : 'No'}",`;
                    csv += `"${group.count}",`;
                    csv += `"${item.id}",`;
                    csv += `"${item.purchase_reference}",`;
                    csv += `"${item.created_at}",`;
                    csv += `"${item.weight}",`;
                    csv += `"${item.price}",`;
                    csv += `"${item.amount}",`;
                    csv += `"${item.cooperative ? item.cooperative.name : 'N/A'}",`;
                    csv += `"${item.cooperative ? item.cooperative.reference : 'N/A'}",`;
                    csv += `"${item.farmer ? item.farmer.name : 'N/A'}",`;
                    csv += `"${item.farmer ? item.farmer.identifier : 'N/A'}",`;
                    csv += `"${item.user ? item.user.name : 'N/A'}",`;
                    csv += `"${item.user ? item.user.username : 'N/A'}"\n`;
                });
            });

            // Create download link
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);

            const dateStr = currentResultsData.filters.start_date && currentResultsData.filters.end_date
                ? `_${currentResultsData.filters.start_date}_to_${currentResultsData.filters.end_date}`
                : '';
            const fileName = `duplicate_purchase_items${dateStr}_${new Date().toISOString().split('T')[0]}.csv`;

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
