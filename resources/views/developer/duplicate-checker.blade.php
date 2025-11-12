<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Duplicate Purchase Checker | SETBC</title>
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

        .purchase-card {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
        }

        .purchase-card.first {
            border-left: 4px solid #dc3545;
        }

        .badge-duplicate {
            background: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.875rem;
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
                <i class="fas fa-search me-3"></i>
                Duplicate Purchase Checker
            </h1>
            <p>Detect duplicate purchases for a cooperative</p>
        </div>

        <!-- Selection Form -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-building me-2"></i>
                        Select Cooperative
                    </h4>

                    <form id="checkForm">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-bold">Search Method:</label>
                            <div class="btn-group w-100" role="group">
                                <input type="radio" class="btn-check" name="searchMethod" id="searchDropdown" value="dropdown" checked>
                                <label class="btn btn-outline-primary" for="searchDropdown">Select from Dropdown</label>

                                <input type="radio" class="btn-check" name="searchMethod" id="searchReference" value="reference">
                                <label class="btn btn-outline-primary" for="searchReference">Search by Reference</label>
                            </div>
                        </div>

                        <!-- Dropdown Selection -->
                        <div id="dropdownSection">
                            <div class="mb-3">
                                <label for="agribusinessSelect" class="form-label fw-bold">Cooperative:</label>
                                <select class="form-select form-select-lg" id="agribusinessSelect" name="agribusiness_id">
                                    <option value="">-- Choose a cooperative --</option>
                                    @foreach($agribusinesses as $agri)
                                        <option value="{{ $agri->id }}" {{ $agribusiness && $agribusiness->id == $agri->id ? 'selected' : '' }}>
                                            {{ $agri->name }} ({{ $agri->reference }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="text-center">
                                <button type="submit" class="btn btn-check-duplicates btn-lg px-5" id="checkBtn">
                                    <i class="fas fa-search me-2"></i> Check Duplicates
                                </button>
                            </div>
                        </div>

                        <!-- Reference Search -->
                        <div id="referenceSection" style="display: none;">
                            <div class="mb-3">
                                <label for="referenceInput" class="form-label fw-bold">Cooperative Reference:</label>
                                <input type="text" class="form-control form-control-lg" id="referenceInput"
                                       name="reference" placeholder="Enter cooperative reference (e.g., CI-CI-XXX-XX-XXXXX)" value="{{ request('reference') }}">
                                <small class="text-muted">Enter the exact reference of the cooperative</small>
                            </div>
                            <div class="text-center">
                                <button type="submit" class="btn btn-check-duplicates btn-lg px-5" id="checkBtnRef">
                                    <i class="fas fa-search me-2"></i> Check Duplicates
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Results Section -->
        <div id="resultsSection" style="display: none;">
            <div class="row">
                <div class="col-12">
                    <div class="main-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h4 class="mb-0">
                                <i class="fas fa-list me-2"></i>
                                Results
                            </h4>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-info me-2" id="totalPurchases">0 purchases</span>
                                <span class="badge bg-danger me-2" id="totalDuplicates">0 duplicate groups</span>
                                <button class="btn btn-success btn-sm" id="exportBtn" onclick="exportToExcel()" style="display: none;">
                                    <i class="fas fa-file-excel me-1"></i> Export to Excel
                                </button>
                            </div>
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
                        <p>Analyzing purchases for duplicates...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Toggle between dropdown and reference search
        document.querySelectorAll('input[name="searchMethod"]').forEach(radio => {
            radio.addEventListener('change', function() {
                if (this.value === 'dropdown') {
                    document.getElementById('dropdownSection').style.display = 'block';
                    document.getElementById('referenceSection').style.display = 'none';
                    document.getElementById('agribusinessSelect').required = true;
                    document.getElementById('referenceInput').required = false;
                } else {
                    document.getElementById('dropdownSection').style.display = 'none';
                    document.getElementById('referenceSection').style.display = 'block';
                    document.getElementById('agribusinessSelect').required = false;
                    document.getElementById('referenceInput').required = true;
                }
            });
        });

        document.getElementById('checkForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const searchMethod = document.querySelector('input[name="searchMethod"]:checked').value;
            let agribusinessId = null;
            let reference = null;

            if (searchMethod === 'dropdown') {
                agribusinessId = document.getElementById('agribusinessSelect').value;
                if (!agribusinessId) {
                    alert('Please select a cooperative');
                    return;
                }
            } else {
                reference = document.getElementById('referenceInput').value.trim();
                if (!reference) {
                    alert('Please enter a cooperative reference');
                    return;
                }
            }

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';
            document.getElementById('checkBtn').disabled = true;
            document.getElementById('checkBtnRef').disabled = true;

            // Change button text to show loading
            const activeBtn = searchMethod === 'dropdown' ? document.getElementById('checkBtn') : document.getElementById('checkBtnRef');
            const originalText = activeBtn.innerHTML;
            activeBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Checking...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // Prepare request body
            const requestBody = {};
            if (agribusinessId) {
                requestBody.agribusiness_id = agribusinessId;
            }
            if (reference) {
                requestBody.reference = reference;
            }

            fetch('{{ route("developer.duplicate.check") }}', {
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
                document.getElementById('checkBtnRef').disabled = false;
                activeBtn.innerHTML = originalText;

                if (data.success) {
                    displayResults(data);
                } else {
                    alert('Error: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                document.getElementById('loadingIndicator').style.display = 'none';
                document.getElementById('checkBtn').disabled = false;
                document.getElementById('checkBtnRef').disabled = false;
                activeBtn.innerHTML = originalText;
                alert('Error: ' + error.message);
            });
        });

        let currentResultsData = null;

        function displayResults(data) {
            currentResultsData = data; // Store for export
            document.getElementById('resultsSection').style.display = 'block';
            document.getElementById('totalPurchases').textContent = data.total_purchases + ' purchases';
            document.getElementById('totalDuplicates').textContent = data.total_duplicates + ' duplicate group(s)';

            const resultsContent = document.getElementById('resultsContent');

            if (data.duplicate_groups.length === 0) {
                document.getElementById('exportBtn').style.display = 'none';
                resultsContent.innerHTML = `
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        <strong>No duplicates found!</strong> All purchases are unique for <strong>${data.agribusiness.name}</strong>.
                    </div>
                `;
                return;
            }

            // Show export button when duplicates found
            document.getElementById('exportBtn').style.display = 'inline-block';

            let html = `
                <div class="alert alert-warning mb-4">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Found <strong>${data.total_duplicates}</strong> duplicate group(s) in <strong>${data.agribusiness.name}</strong>
                </div>
            `;

            data.duplicate_groups.forEach((group, groupIndex) => {
                html += `
                    <div class="duplicate-group">
                        <h5 class="mb-3">
                            <span class="badge-duplicate">Duplicate Group ${groupIndex + 1}</span>
                            <small class="text-muted ms-2">${group.count} purchases</small>
                        </h5>
                `;

                group.purchases.forEach((purchase, index) => {
                    const isFirst = index === 0;
                    html += `
                        <div class="purchase-card ${isFirst ? 'first' : ''}">
                            <div class="row">
                                <div class="col-md-6">
                                    <strong>Reference:</strong> ${purchase.reference}<br>
                                    <strong>Date:</strong> ${purchase.created_at}<br>
                                    <strong>User:</strong> ${purchase.user.name} (${purchase.user.username})
                                </div>
                                <div class="col-md-6">
                                    <strong>Farmer:</strong> ${purchase.farmer.name} (${purchase.farmer.identifier})<br>
                                    <strong>Amount Push:</strong> ${purchase.amount_push} FCFA<br>
                                    <strong>Cash Amount:</strong> ${purchase.cash_amount} FCFA
                                </div>
                            </div>
                            <div class="mt-2">
                                <strong>Items:</strong>
                                <ul class="mb-0 mt-1">
                    `;

                    purchase.items.forEach(item => {
                        html += `<li>${item.speculation}: ${item.weight} kg × ${item.price} FCFA = ${item.amount} FCFA</li>`;
                    });

                    html += `
                                </ul>
                            </div>
                            ${isFirst ? '<small class="text-danger"><i class="fas fa-arrow-down me-1"></i>Original purchase</small>' : ''}
                        </div>
                    `;
                });

                html += `</div>`;
            });

            resultsContent.innerHTML = html;
        }

        function exportToExcel() {
            if (!currentResultsData || !currentResultsData.duplicate_groups.length) {
                alert('No data to export');
                return;
            }

            // Prepare CSV data
            let csv = 'Cooperative,Duplicate Group,Purchase ID,Reference,Date,User,User Username,Farmer,Farmer ID,Amount Push,Cash Amount,Items\n';

            currentResultsData.duplicate_groups.forEach((group, groupIndex) => {
                group.purchases.forEach((purchase, purchaseIndex) => {
                    const items = purchase.items.map(item =>
                        `${item.speculation}: ${item.weight}kg × ${item.price} = ${item.amount}`
                    ).join(' | ');

                    csv += `"${currentResultsData.agribusiness.name}",`;
                    csv += `"Group ${groupIndex + 1}",`;
                    csv += `"${purchase.id}",`;
                    csv += `"${purchase.reference}",`;
                    csv += `"${purchase.created_at}",`;
                    csv += `"${purchase.user.name}",`;
                    csv += `"${purchase.user.username}",`;
                    csv += `"${purchase.farmer.name}",`;
                    csv += `"${purchase.farmer.identifier}",`;
                    csv += `"${purchase.amount_push}",`;
                    csv += `"${purchase.cash_amount}",`;
                    csv += `"${items}"\n`;
                });
            });

            // Create download link
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);

            const fileName = `duplicate_purchases_${currentResultsData.agribusiness.reference}_${new Date().toISOString().split('T')[0]}.csv`;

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
