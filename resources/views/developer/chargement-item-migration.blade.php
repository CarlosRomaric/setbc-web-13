<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Migration des Elements de Chargement | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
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

        .chargement-card {
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
        }

        .chargement-card.source {
            background: #fff3cd;
            border-left: 5px solid #ffc107;
        }

        .chargement-card.target {
            background: #d1e7dd;
            border-left: 5px solid #198754;
        }

        .weight-badge {
            font-size: 1.5rem;
            font-weight: bold;
            padding: 10px 20px;
            border-radius: 10px;
            display: inline-block;
        }

        .weight-badge.current {
            background: #e2e3e5;
            color: #41464b;
        }

        .weight-badge.after {
            color: white;
        }

        .weight-badge.after.decrease {
            background: #dc3545;
        }

        .weight-badge.after.increase {
            background: #198754;
        }

        .arrow-icon {
            font-size: 2rem;
            color: #667eea;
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

        .btn-preview {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-preview:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .btn-migrate {
            background: linear-gradient(135deg, #198754 0%, #157347 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-migrate:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(25, 135, 84, 0.4);
            color: white;
        }

        .item-row {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 12px 15px;
            margin-bottom: 8px;
            transition: background 0.2s;
        }

        .item-row:hover {
            background: #f8f9fa;
        }

        .migration-arrow {
            text-align: center;
            padding: 20px 0;
        }

        .migration-arrow i {
            font-size: 3rem;
            color: #667eea;
            animation: bounce 2s infinite;
        }

        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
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
                    <i class="fas fa-arrow-left me-1"></i> Retour au Dashboard
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4">
        <!-- Page Header -->
        <div class="page-header text-center">
            <h1>
                <i class="fas fa-exchange-alt me-3"></i>
                Migration des Elements de Chargement
            </h1>
            <p>Deplacer des elements d'un chargement vers un autre en fonction d'une plage de dates</p>
        </div>

        <!-- Input Form -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-10">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-cogs me-2"></i>
                        Configuration de la Migration
                    </h4>

                    <form id="previewForm">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="sourceReference" class="form-label fw-bold">
                                    <i class="fas fa-sign-out-alt text-warning me-1"></i>
                                    Reference Chargement Source:
                                </label>
                                <input type="text" class="form-control form-control-lg" id="sourceReference"
                                       name="source_reference" placeholder="Ex: CHG-2024-001" required>
                                <small class="text-muted">Chargement d'ou les elements seront retires</small>
                            </div>
                            <div class="col-md-6">
                                <label for="targetReference" class="form-label fw-bold">
                                    <i class="fas fa-sign-in-alt text-success me-1"></i>
                                    Reference Chargement Destination:
                                </label>
                                <input type="text" class="form-control form-control-lg" id="targetReference"
                                       name="target_reference" placeholder="Ex: CHG-2024-002" required>
                                <small class="text-muted">Chargement qui recevra les elements</small>
                            </div>
                            <div class="col-md-4">
                                <label for="dateFrom" class="form-label fw-bold">
                                    <i class="fas fa-calendar-alt me-1"></i>
                                    Date Debut:
                                </label>
                                <input type="datetime-local" class="form-control form-control-lg" id="dateFrom"
                                       name="date_from" required>
                            </div>
                            <div class="col-md-4">
                                <label for="dateTo" class="form-label fw-bold">
                                    <i class="fas fa-calendar-alt me-1"></i>
                                    Date Fin:
                                </label>
                                <input type="datetime-local" class="form-control form-control-lg" id="dateTo"
                                       name="date_to" required>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button type="submit" class="btn btn-preview btn-lg w-100" id="previewBtn">
                                    <i class="fas fa-eye me-2"></i> Apercu
                                </button>
                            </div>
                        </div>
                    </form>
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
                        <p>Analyse en cours...</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Results Section -->
        <div id="resultsSection" style="display: none;">

            <!-- Chargement Comparison -->
            <div class="row justify-content-center mb-4">
                <!-- Source Chargement -->
                <div class="col-lg-5">
                    <div class="chargement-card source">
                        <h5 class="mb-3">
                            <i class="fas fa-sign-out-alt me-2"></i>
                            Source: <span id="sourceRef"></span>
                        </h5>
                        <div class="mb-2"><strong>Speculation:</strong> <span id="sourceSpeculation"></span></div>
                        <div class="mb-2"><strong>Statut:</strong> <span id="sourceStatus"></span></div>
                        <div class="mb-2"><strong>Quantite prevue:</strong> <span id="sourceQuantity"></span> Kg</div>
                        <div class="mb-2"><strong>Nb elements:</strong> <span id="sourceItemsCount"></span> <i class="fas fa-arrow-right mx-1"></i> <span id="sourceItemsCountAfter" class="fw-bold text-danger"></span></div>
                        <hr>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Poids actuel</small><br>
                                <span class="weight-badge current" id="sourceCurrentWeight">0 Kg</span>
                            </div>
                            <i class="fas fa-arrow-right arrow-icon"></i>
                            <div>
                                <small class="text-muted">Poids apres migration</small><br>
                                <span class="weight-badge after decrease" id="sourceWeightAfter">0 Kg</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Arrow -->
                <div class="col-lg-2 d-flex align-items-center justify-content-center">
                    <div class="migration-arrow">
                        <i class="fas fa-arrow-right"></i>
                        <br>
                        <span class="badge bg-primary fs-6 mt-2" id="migrationWeight">0 Kg</span>
                        <br>
                        <small class="text-white" id="migrationCount">0 elements</small>
                    </div>
                </div>

                <!-- Target Chargement -->
                <div class="col-lg-5">
                    <div class="chargement-card target">
                        <h5 class="mb-3">
                            <i class="fas fa-sign-in-alt me-2"></i>
                            Destination: <span id="targetRef"></span>
                        </h5>
                        <div class="mb-2"><strong>Speculation:</strong> <span id="targetSpeculation"></span></div>
                        <div class="mb-2"><strong>Statut:</strong> <span id="targetStatus"></span></div>
                        <div class="mb-2"><strong>Quantite prevue:</strong> <span id="targetQuantity"></span> Kg</div>
                        <div class="mb-2"><strong>Nb elements:</strong> <span id="targetItemsCount"></span> <i class="fas fa-arrow-right mx-1"></i> <span id="targetItemsCountAfter" class="fw-bold text-success"></span></div>
                        <hr>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Poids actuel</small><br>
                                <span class="weight-badge current" id="targetCurrentWeight">0 Kg</span>
                            </div>
                            <i class="fas fa-arrow-right arrow-icon"></i>
                            <div>
                                <small class="text-muted">Poids apres migration</small><br>
                                <span class="weight-badge after increase" id="targetWeightAfter">0 Kg</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Items List -->
            <div class="row justify-content-center mb-4">
                <div class="col-lg-12">
                    <div class="main-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h4 class="mb-0">
                                <i class="fas fa-list me-2"></i>
                                Elements a Migrer (<span id="itemsTotal">0</span>)
                            </h4>
                            <button class="btn btn-migrate btn-lg" id="migrateBtn" onclick="executeMigration()">
                                <i class="fas fa-exchange-alt me-2"></i> Executer la Migration
                            </button>
                        </div>

                        <!-- Table -->
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Code Scelle</th>
                                        <th>Poids (Kg)</th>
                                        <th>Magasin</th>
                                        <th>Utilisateur</th>
                                        <th>Date Creation</th>
                                    </tr>
                                </thead>
                                <tbody id="itemsTableBody">
                                </tbody>
                            </table>
                        </div>

                        <div id="noItemsMessage" style="display: none;">
                            <div class="alert alert-info text-center">
                                <i class="fas fa-info-circle me-2"></i>
                                Aucun element trouve dans la plage de dates specifiee.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let currentPreviewData = null;

        document.getElementById('previewForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const sourceRef = document.getElementById('sourceReference').value.trim();
            const targetRef = document.getElementById('targetReference').value.trim();
            const dateFrom = document.getElementById('dateFrom').value;
            const dateTo = document.getElementById('dateTo').value;

            if (!sourceRef || !targetRef || !dateFrom || !dateTo) {
                alert('Veuillez remplir tous les champs.');
                return;
            }

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';

            const previewBtn = document.getElementById('previewBtn');
            previewBtn.disabled = true;
            const originalText = previewBtn.innerHTML;
            previewBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Analyse...';

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.chargement-item-migration.preview") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    source_reference: sourceRef,
                    target_reference: targetRef,
                    date_from: dateFrom,
                    date_to: dateTo
                })
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('loadingIndicator').style.display = 'none';
                previewBtn.disabled = false;
                previewBtn.innerHTML = originalText;

                if (data.success) {
                    currentPreviewData = data;
                    displayPreview(data);
                } else {
                    alert('Erreur: ' + (data.message || 'Erreur inconnue'));
                }
            })
            .catch(error => {
                document.getElementById('loadingIndicator').style.display = 'none';
                previewBtn.disabled = false;
                previewBtn.innerHTML = originalText;
                alert('Erreur: ' + error.message);
            });
        });

        function displayPreview(data) {
            document.getElementById('resultsSection').style.display = 'block';

            // Source info
            document.getElementById('sourceRef').textContent = data.source.reference;
            document.getElementById('sourceSpeculation').textContent = data.source.speculation;
            document.getElementById('sourceStatus').textContent = data.source.status;
            document.getElementById('sourceQuantity').textContent = data.source.quantity.toFixed(2);
            document.getElementById('sourceItemsCount').textContent = data.source.items_count;
            document.getElementById('sourceItemsCountAfter').textContent = data.source.items_count_after;
            document.getElementById('sourceCurrentWeight').textContent = data.source.current_weight.toFixed(2) + ' Kg';
            document.getElementById('sourceWeightAfter').textContent = data.source.weight_after.toFixed(2) + ' Kg';

            // Target info
            document.getElementById('targetRef').textContent = data.target.reference;
            document.getElementById('targetSpeculation').textContent = data.target.speculation;
            document.getElementById('targetStatus').textContent = data.target.status;
            document.getElementById('targetQuantity').textContent = data.target.quantity.toFixed(2);
            document.getElementById('targetItemsCount').textContent = data.target.items_count;
            document.getElementById('targetItemsCountAfter').textContent = data.target.items_count_after;
            document.getElementById('targetCurrentWeight').textContent = data.target.current_weight.toFixed(2) + ' Kg';
            document.getElementById('targetWeightAfter').textContent = data.target.weight_after.toFixed(2) + ' Kg';

            // Migration info
            document.getElementById('migrationWeight').textContent = data.migration.total_weight.toFixed(2) + ' Kg';
            document.getElementById('migrationCount').textContent = data.migration.items_count + ' elements';
            document.getElementById('itemsTotal').textContent = data.migration.items_count;

            // Items table
            const tbody = document.getElementById('itemsTableBody');
            const noItems = document.getElementById('noItemsMessage');
            const migrateBtn = document.getElementById('migrateBtn');

            if (data.migration.items.length === 0) {
                tbody.innerHTML = '';
                noItems.style.display = 'block';
                migrateBtn.style.display = 'none';
                return;
            }

            noItems.style.display = 'none';
            migrateBtn.style.display = 'inline-block';

            let html = '';
            data.migration.items.forEach(function(item, index) {
                html += `
                    <tr>
                        <td>${index + 1}</td>
                        <td><code>${item.sealed_code}</code></td>
                        <td><strong>${item.weight.toFixed(2)}</strong></td>
                        <td>${item.storage}</td>
                        <td>${item.user}</td>
                        <td>${item.created_at}</td>
                    </tr>
                `;
            });

            tbody.innerHTML = html;
        }

        function executeMigration() {
            if (!currentPreviewData) {
                alert('Veuillez d\'abord effectuer un apercu.');
                return;
            }

            if (currentPreviewData.migration.items_count === 0) {
                alert('Aucun element a migrer.');
                return;
            }

            const msg = `Etes-vous sur de vouloir migrer ${currentPreviewData.migration.items_count} elements (${currentPreviewData.migration.total_weight.toFixed(2)} Kg) du chargement ${currentPreviewData.source.reference} vers ${currentPreviewData.target.reference} ?`;

            if (!confirm(msg)) {
                return;
            }

            const migrateBtn = document.getElementById('migrateBtn');
            migrateBtn.disabled = true;
            const originalText = migrateBtn.innerHTML;
            migrateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Migration en cours...';

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.chargement-item-migration.migrate") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    source_reference: document.getElementById('sourceReference').value.trim(),
                    target_reference: document.getElementById('targetReference').value.trim(),
                    date_from: document.getElementById('dateFrom').value,
                    date_to: document.getElementById('dateTo').value
                })
            })
            .then(response => response.json())
            .then(data => {
                migrateBtn.disabled = false;
                migrateBtn.innerHTML = originalText;

                if (data.success) {
                    alert(data.message);
                    // Refresh preview to show updated state
                    document.getElementById('previewForm').dispatchEvent(new Event('submit'));
                } else {
                    alert('Erreur: ' + (data.message || 'Erreur inconnue'));
                }
            })
            .catch(error => {
                migrateBtn.disabled = false;
                migrateBtn.innerHTML = originalText;
                alert('Erreur: ' + error.message);
            });
        }
    </script>
</body>
</html>
