<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chargement Duplicate Remover | SETBC</title>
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

        .item-card {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
        }

        .item-card.first {
            border-left: 4px solid #198754;
            background: #d1e7dd;
        }

        .item-card.to-remove {
            border-left: 4px solid #dc3545;
            background: #f8d7da;
        }

        .badge-duplicate {
            background: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.875rem;
        }

        .badge-keep {
            background: #198754;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.75rem;
        }

        .badge-remove {
            background: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.75rem;
        }

        .btn-check {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-check:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }

        .btn-remove-duplicates {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-remove-duplicates:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(220, 53, 69, 0.4);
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
                <i class="fas fa-truck-loading me-3"></i>
                Chargement Duplicate Item Remover
            </h1>
            <p>Remove duplicate items from a chargement based on sealed_id and weight</p>
        </div>

        <!-- Input Form -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-search me-2"></i>
                        Check Chargement
                    </h4>

                    <form id="checkForm">
                        @csrf
                        <div class="row align-items-end">
                            <div class="col-md-8">
                                <label for="chargementReference" class="form-label fw-bold">Chargement Reference:</label>
                                <input type="text" class="form-control form-control-lg" id="chargementReference"
                                       name="reference" placeholder="Enter chargement reference" required>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Enter the reference of the chargement to check for duplicates
                                </small>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-check btn-lg w-100" id="checkBtn">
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
            <!-- Chargement Info -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="main-card">
                        <h5 class="mb-3"><i class="fas fa-info-circle me-2"></i>Chargement Information</h5>
                        <div class="row">
                            <div class="col-md-3">
                                <strong>Reference:</strong> <span id="chargementRef"></span>
                            </div>
                            <div class="col-md-3">
                                <strong>ID:</strong> <span id="chargementId"></span>
                            </div>
                            <div class="col-md-3">
                                <strong>Speculation:</strong> <span id="chargementSpeculation"></span>
                            </div>
                            <div class="col-md-3">
                                <strong>Created:</strong> <span id="chargementDate"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number" id="totalItems">0</div>
                        <div class="stats-label">Total Items</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number text-warning" id="duplicateGroups">0</div>
                        <div class="stats-label">Duplicate Groups</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number text-danger" id="duplicateItems">0</div>
                        <div class="stats-label">Items to Remove</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number text-success" id="itemsToKeep">0</div>
                        <div class="stats-label">Items to Keep</div>
                    </div>
                </div>
            </div>

            <!-- Duplicates List -->
            <div class="row">
                <div class="col-12">
                    <div class="main-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h4 class="mb-0">
                                <i class="fas fa-list me-2"></i>
                                Duplicate Items
                            </h4>
                            <button class="btn btn-remove-duplicates" id="removeBtn" style="display: none;" onclick="removeDuplicates()">
                                <i class="fas fa-trash-alt me-2"></i> Remove Duplicates
                            </button>
                        </div>

                        <div id="duplicatesContent">
                            <!-- Duplicates will be loaded here -->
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
                        <p>Checking for duplicates...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let currentChargementReference = null;
        let currentDuplicatesData = null;

        document.getElementById('checkForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const reference = document.getElementById('chargementReference').value.trim();

            if (!reference) {
                alert('Please enter a chargement reference');
                return;
            }

            currentChargementReference = reference;

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';
            document.getElementById('checkBtn').disabled = true;

            // Change button text
            const originalText = document.getElementById('checkBtn').innerHTML;
            document.getElementById('checkBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Checking...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.chargement.duplicates.check") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ reference: reference })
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

        function displayResults(data) {
            currentDuplicatesData = data;
            document.getElementById('resultsSection').style.display = 'block';

            // Update chargement info
            document.getElementById('chargementRef').textContent = data.chargement.reference;
            document.getElementById('chargementId').textContent = data.chargement.id;
            document.getElementById('chargementSpeculation').textContent = data.chargement.speculation || 'N/A';
            document.getElementById('chargementDate').textContent = data.chargement.created_at;

            // Update statistics
            document.getElementById('totalItems').textContent = data.total_items;
            document.getElementById('duplicateGroups').textContent = data.total_duplicate_groups;
            document.getElementById('duplicateItems').textContent = data.total_duplicate_items;
            document.getElementById('itemsToKeep').textContent = data.total_items - data.total_duplicate_items;

            const duplicatesContent = document.getElementById('duplicatesContent');

            if (data.duplicates.length === 0) {
                document.getElementById('removeBtn').style.display = 'none';
                duplicatesContent.innerHTML = `
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        <strong>No duplicates found!</strong> All items in this chargement are unique.
                    </div>
                `;
                return;
            }

            // Show remove button
            document.getElementById('removeBtn').style.display = 'inline-block';

            let html = `
                <div class="alert alert-warning mb-4">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Found <strong>${data.total_duplicate_groups}</strong> duplicate group(s) with <strong>${data.total_duplicate_items}</strong> items to be removed
                </div>
            `;

            data.duplicates.forEach((group, groupIndex) => {
                html += `
                    <div class="duplicate-group">
                        <h5 class="mb-3">
                            <span class="badge-duplicate">
                                <i class="fas fa-barcode me-1"></i>
                                Code: ${group.sealed_code}
                            </span>
                            <small class="text-muted ms-2">Weight: ${group.weight} kg | Occurrences: ${group.count}</small>
                        </h5>
                `;

                group.items.forEach((item, index) => {
                    const cardClass = item.is_first ? 'first' : 'to-remove';
                    const badge = item.is_first
                        ? '<span class="badge-keep"><i class="fas fa-check me-1"></i>Will Keep</span>'
                        : '<span class="badge-remove"><i class="fas fa-times me-1"></i>Will Remove</span>';

                    html += `
                        <div class="item-card ${cardClass}">
                            <div class="row">
                                <div class="col-md-6">
                                    <strong>Item ID:</strong> ${item.id}
                                    ${badge}
                                    <br>
                                    <strong>Sealed Code:</strong> ${item.sealed_code}<br>
                                    <strong>Weight:</strong> ${item.weight} kg
                                </div>
                                <div class="col-md-6">
                                    <strong>Storage:</strong> ${item.storage}<br>
                                    <strong>User:</strong> ${item.user}<br>
                                    <strong>Created:</strong> ${item.created_at}
                                </div>
                            </div>
                        </div>
                    `;
                });

                html += `</div>`;
            });

            duplicatesContent.innerHTML = html;
        }

        function removeDuplicates() {
            if (!currentChargementReference) {
                alert('No chargement reference available');
                return;
            }

            if (!currentDuplicatesData || currentDuplicatesData.total_duplicate_items === 0) {
                alert('No duplicates to remove');
                return;
            }

            if (!confirm(`Are you sure you want to remove ${currentDuplicatesData.total_duplicate_items} duplicate items from chargement ${currentChargementReference}?`)) {
                return;
            }

            // Disable button
            const removeBtn = document.getElementById('removeBtn');
            removeBtn.disabled = true;
            const originalText = removeBtn.innerHTML;
            removeBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Removing...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.chargement.duplicates.remove") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ reference: currentChargementReference })
            })
            .then(response => response.json())
            .then(data => {
                removeBtn.disabled = false;
                removeBtn.innerHTML = originalText;

                if (data.success) {
                    alert(`Success! ${data.items_removed} duplicate items have been removed.`);

                    // Refresh the check to show updated results
                    document.getElementById('checkForm').dispatchEvent(new Event('submit'));
                } else {
                    alert('Error: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                removeBtn.disabled = false;
                removeBtn.innerHTML = originalText;
                alert('Error: ' + error.message);
            });
        }
    </script>
</body>
</html>
