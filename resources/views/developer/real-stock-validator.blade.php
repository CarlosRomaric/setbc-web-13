<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Validateur de Stock Réel | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- QRCode.js Library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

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

        .scrollable-list {
            max-height: 400px;
            overflow-y: auto;
            overflow-x: hidden;
        }

        .scrollable-list::-webkit-scrollbar {
            width: 8px;
        }

        .scrollable-list::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .scrollable-list::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 10px;
        }

        .scrollable-list::-webkit-scrollbar-thumb:hover {
            background: #555;
        }

        .duplicate-badge {
            background: #dc3545;
            color: white;
            padding: 4px 10px;
            border-radius: 5px;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .duplicate-section {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }

        .duplicate-group {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            border: 1px solid #dee2e6;
        }

        .duplicate-item {
            background: #f8f9fa;
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 5px;
            border-left: 3px solid #ffc107;
        }

        .collapse-btn {
            cursor: pointer;
            transition: transform 0.3s;
        }

        .collapse-btn.collapsed {
            transform: rotate(-90deg);
        }

        .qr-code-container {
            text-align: center;
            padding: 15px;
            background: white;
            border-radius: 8px;
            border: 2px solid #dee2e6;
            margin-top: 10px;
        }

        .qr-code-container canvas {
            margin: 0 auto;
            display: block;
        }

        .qr-code-label {
            margin-top: 10px;
            font-weight: bold;
            color: #495057;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-code me-2"></i>
                Outils Développeur SETBC
            </a>
            <div class="ms-auto">
                <a class="btn btn-sm btn-outline-light" href="{{ route('developer.dashboard') }}">
                    <i class="fas fa-arrow-left me-1"></i> Retour au Tableau de Bord
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4">
        <!-- Page Header -->
        <div class="page-header text-center">
            <h1>
                <i class="fas fa-box-open me-3"></i>
                Validateur de Stock Réel
            </h1>
            <p>Vérifier les calculs de stock réel et enquêter sur les écarts entre les achats et les chargements</p>
        </div>

        <!-- Filter Form -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-filter me-2"></i>
                        Rechercher une Coopérative
                    </h4>

                    <form id="validateForm">
                        @csrf
                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label for="agribusinessReference" class="form-label fw-bold">Référence de la Coopérative :</label>
                                <input type="text" class="form-control form-control-lg" id="agribusinessReference"
                                       name="agribusiness_reference" placeholder="Saisir la référence de la coopérative (ex: COOP-001)" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12 text-center">
                                <button type="submit" class="btn btn-validate btn-lg px-5" id="validateBtn">
                                    <i class="fas fa-search me-2"></i> Valider le Stock
                                </button>
                            </div>
                        </div>
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fas fa-info-circle me-1"></i>
                                Saisir la référence de la coopérative pour valider la valeur de son stock réel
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
                            Informations sur la Coopérative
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
                        <div class="stats-label">Poids Total des Achats (kg)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number neutral" id="totalCharged">0</div>
                        <div class="stats-label">Poids Total Chargé (kg)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number" id="calculatedStock">0</div>
                        <div class="stats-label">Stock Réel Calculé (kg)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card text-center">
                        <div class="stats-number" id="dashboardStock">0</div>
                        <div class="stats-label">Stock Réel Tableau de Bord (kg)</div>
                    </div>
                </div>
            </div>

            <!-- Campaign Breakdown Section -->
            <div class="row mb-4" id="campaignBreakdownSection" style="display: none;">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-calendar-alt me-2 text-info"></i>
                            Répartition par Campagne
                        </h4>
                        <div id="campaignInfo" class="mb-3"></div>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="stats-card text-center">
                                    <div class="stats-number text-warning" id="weightBeforeCampaign">0</div>
                                    <div class="stats-label">Poids Avant Campagne (kg)</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stats-card text-center">
                                    <div class="stats-number text-success" id="weightAfterCampaign">0</div>
                                    <div class="stats-label">Poids Après Campagne (kg)</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stats-card text-center">
                                    <div class="stats-number text-warning" id="countBeforeCampaign">0</div>
                                    <div class="stats-label">Articles Avant Campagne</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stats-card text-center">
                                    <div class="stats-number text-success" id="countAfterCampaign">0</div>
                                    <div class="stats-label">Articles Après Campagne</div>
                                </div>
                            </div>
                        </div>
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
                            Détail des Achats
                        </h4>
                        <div class="row mb-3">
                            <div class="col-md-5">
                                <label class="form-label"><small>Date Début:</small></label>
                                <input type="date" class="form-control form-control-sm" id="purchaseStartDate">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label"><small>Date Fin:</small></label>
                                <input type="date" class="form-control form-control-sm" id="purchaseEndDate">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button class="btn btn-sm btn-secondary w-100" onclick="resetPurchaseFilter()">
                                    <i class="fas fa-redo"></i>
                                </button>
                            </div>
                        </div>
                        <div id="purchaseBreakdown"></div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-truck me-2 text-success"></i>
                            Détail des Chargements
                        </h4>
                        <div class="row mb-3">
                            <div class="col-md-5">
                                <label class="form-label"><small>Date Début:</small></label>
                                <input type="date" class="form-control form-control-sm" id="chargementStartDate">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label"><small>Date Fin:</small></label>
                                <input type="date" class="form-control form-control-sm" id="chargementEndDate">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button class="btn btn-sm btn-secondary w-100" onclick="resetChargementFilter()">
                                    <i class="fas fa-redo"></i>
                                </button>
                            </div>
                        </div>
                        <div id="chargementBreakdown"></div>
                    </div>
                </div>
            </div>

            <!-- Duplicate Purchases Section -->
            <div class="row mt-4" id="duplicatePurchasesSection" style="display: none;">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-copy me-2 text-warning"></i>
                            Achats en Double
                        </h4>
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Début:</small></label>
                                <input type="date" class="form-control form-control-sm" id="dupPurchaseStartDate">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Fin:</small></label>
                                <input type="date" class="form-control form-control-sm" id="dupPurchaseEndDate">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button class="btn btn-sm btn-secondary w-100" onclick="resetDupPurchaseFilter()">
                                    <i class="fas fa-redo me-1"></i> Réinitialiser
                                </button>
                            </div>
                        </div>
                        <div id="duplicatePurchases"></div>
                    </div>
                </div>
            </div>

            <!-- Duplicate Purchase Items Section -->
            <div class="row mt-4" id="duplicatePurchaseItemsSection" style="display: none;">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-barcode me-2 text-warning"></i>
                            Articles d'Achat en Double
                        </h4>
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Début:</small></label>
                                <input type="date" class="form-control form-control-sm" id="dupItemStartDate">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Fin:</small></label>
                                <input type="date" class="form-control form-control-sm" id="dupItemEndDate">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button class="btn btn-sm btn-secondary w-100" onclick="resetDupItemFilter()">
                                    <i class="fas fa-redo me-1"></i> Réinitialiser
                                </button>
                            </div>
                        </div>
                        <div id="duplicatePurchaseItems"></div>
                    </div>
                </div>
            </div>

            <!-- Uncharged Purchases Section -->
            <div class="row mt-4" id="unchargedPurchasesSection" style="display: none;">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-truck-loading me-2 text-info"></i>
                            Achats avec Articles Non Chargés
                        </h4>
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Début:</small></label>
                                <input type="date" class="form-control form-control-sm" id="unchargedPurchaseStartDate">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Fin:</small></label>
                                <input type="date" class="form-control form-control-sm" id="unchargedPurchaseEndDate">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button class="btn btn-sm btn-secondary w-100" onclick="resetUnchargedPurchaseFilter()">
                                    <i class="fas fa-redo me-1"></i> Réinitialiser
                                </button>
                            </div>
                        </div>
                        <div id="unchargedPurchases"></div>
                    </div>
                </div>
            </div>

            <!-- Uncharged Purchase Items Section -->
            <div class="row mt-4" id="unchargedItemsSection" style="display: none;">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-boxes me-2 text-primary"></i>
                            Articles d'Achat Non Chargés
                        </h4>
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Début:</small></label>
                                <input type="date" class="form-control form-control-sm" id="unchargedItemStartDate">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><small>Date Fin:</small></label>
                                <input type="date" class="form-control form-control-sm" id="unchargedItemEndDate">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button class="btn btn-sm btn-secondary w-100" onclick="resetUnchargedItemFilter()">
                                    <i class="fas fa-redo me-1"></i> Réinitialiser
                                </button>
                            </div>
                        </div>
                        <div id="unchargedItems"></div>
                    </div>
                </div>
            </div>

            <!-- Investigation Tools -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="main-card">
                        <h4 class="mb-3">
                            <i class="fas fa-search-plus me-2"></i>
                            Détails de l'Enquête
                        </h4>
                        <div id="investigationDetails"></div>
                    </div>
                </div>
            </div>

            <!-- Export Button -->
            <div class="row mt-3">
                <div class="col-12 text-center">
                    <button class="btn btn-success btn-lg" id="exportBtn" onclick="exportToExcel()" style="display: none;">
                        <i class="fas fa-file-excel me-2"></i> Exporter le Rapport Détaillé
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
                            <span class="visually-hidden">Chargement...</span>
                        </div>
                        <p>Validation des données de stock en cours...</p>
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
                alert('Veuillez saisir une référence de coopérative');
                return;
            }

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';
            document.getElementById('validateBtn').disabled = true;

            // Change button text to show loading
            const originalText = document.getElementById('validateBtn').innerHTML;
            document.getElementById('validateBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Validation en cours...';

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
                    alert('Erreur : ' + (data.message || 'Erreur inconnue'));
                }
            })
            .catch(error => {
                document.getElementById('loadingIndicator').style.display = 'none';
                document.getElementById('validateBtn').disabled = false;
                document.getElementById('validateBtn').innerHTML = originalText;
                alert('Erreur : ' + error.message);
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
                        <td><strong>Nom :</strong></td>
                        <td>${data.agribusiness.name}</td>
                        <td><strong>Référence :</strong></td>
                        <td>${data.agribusiness.reference}</td>
                    </tr>
                </table>
            `;

            // Display campaign breakdown if available
            if (data.campaign_info && data.campaign_breakdown) {
                document.getElementById('campaignBreakdownSection').style.display = 'block';

                const campaignInfo = document.getElementById('campaignInfo');
                campaignInfo.innerHTML = `
                    <div class="alert alert-info">
                        <strong><i class="fas fa-info-circle me-2"></i>Campagne Actuelle :</strong> ${data.campaign_info.name} (${data.campaign_info.year}) - ${data.campaign_info.speculation}
                        <br>
                        <strong>Date de Début :</strong> ${data.campaign_info.start_date}
                    </div>
                `;

                document.getElementById('weightBeforeCampaign').textContent = formatNumber(data.campaign_breakdown.weight_before_campaign);
                document.getElementById('weightAfterCampaign').textContent = formatNumber(data.campaign_breakdown.weight_after_campaign);
                document.getElementById('countBeforeCampaign').textContent = data.campaign_breakdown.count_before_campaign.toLocaleString('fr-FR');
                document.getElementById('countAfterCampaign').textContent = data.campaign_breakdown.count_after_campaign.toLocaleString('fr-FR');
            } else {
                document.getElementById('campaignBreakdownSection').style.display = 'none';
            }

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
                            Écart Détecté !
                        </h5>
                        <p class="mb-2">
                            <strong>Différence :</strong> <span class="badge bg-danger">${formatNumber(Math.abs(discrepancy))} kg</span>
                        </p>
                        <p class="mb-0">
                            Le stock réel calculé (${formatNumber(data.calculated_real_stock)} kg)
                            ${discrepancy > 0 ? 'est supérieur à' : 'est inférieur à'}
                            la valeur du tableau de bord (${formatNumber(data.dashboard_real_stock)} kg).
                        </p>
                    </div>
                `;
            } else {
                discrepancyAlert.innerHTML = `
                    <div class="discrepancy-card success">
                        <h5>
                            <i class="fas fa-check-circle me-2"></i>
                            Les Valeurs de Stock Correspondent !
                        </h5>
                        <p class="mb-0">
                            Le stock réel calculé correspond à la valeur du tableau de bord. Aucun écart détecté.
                        </p>
                    </div>
                `;
            }

            // Display purchase breakdown
            displayPurchaseBreakdown(data.purchase_breakdown);

            // Display chargement breakdown
            displayChargementBreakdown(data.chargement_breakdown);

            // Display duplicate purchases
            if (data.duplicate_purchases) {
                displayDuplicatePurchases(data.duplicate_purchases);
            }

            // Display duplicate purchase items
            if (data.duplicate_purchase_items) {
                displayDuplicatePurchaseItems(data.duplicate_purchase_items);
            }

            // Display uncharged purchases
            if (data.purchases_with_uncharged_items) {
                displayUnchargedPurchases(data.purchases_with_uncharged_items);
            }

            // Display uncharged purchase items
            if (data.uncharged_purchase_items) {
                displayUnchargedItems(data.uncharged_purchase_items);
            }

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
                container.innerHTML = '<p class="text-muted">Aucun achat trouvé</p>';
                return;
            }

            let html = '<div class="breakdown-section">';
            html += `<div class="mb-3">
                <strong>Total des Achats :</strong> ${breakdown.length}
                <span class="ms-3 text-muted">|</span>
                <strong class="ms-3">Total des Articles :</strong> ${currentResultsData.total_purchase_items_count || 0}
            </div>`;
            html += '<div class="scrollable-list">';

            breakdown.forEach((purchase, index) => {
                html += `
                    <div class="breakdown-item">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <strong>${purchase.reference}</strong>
                                <br>
                                <small class="text-muted"><i class="fas fa-calendar me-1"></i>Créé le : ${purchase.date}</small>
                                <br>
                                <small class="text-muted"><i class="fas fa-boxes me-1"></i>Articles : ${purchase.items_count}</small>
                            </div>
                            <div class="text-end">
                                <div class="metric-value neutral">${formatNumber(purchase.total_weight)} kg</div>
                            </div>
                        </div>
                    </div>
                `;
            });

            html += '</div></div>';
            container.innerHTML = html;
        }

        function displayChargementBreakdown(breakdown) {
            const container = document.getElementById('chargementBreakdown');

            if (!breakdown || breakdown.length === 0) {
                container.innerHTML = '<p class="text-muted">Aucun chargement trouvé</p>';
                return;
            }

            let html = '<div class="breakdown-section">';
            html += `<div class="mb-3">
                <strong>Total des Chargements :</strong> ${breakdown.length}
                <span class="ms-3 text-muted">|</span>
                <strong class="ms-3">Total des Articles :</strong> ${currentResultsData.total_chargement_items_count || 0}
            </div>`;
            html += '<div class="scrollable-list">';

            breakdown.forEach((chargement, index) => {
                html += `
                    <div class="breakdown-item">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <strong>${chargement.reference}</strong>
                                <br>
                                <small class="text-muted"><i class="fas fa-calendar me-1"></i>Créé le : ${chargement.date}</small>
                                <br>
                                <small class="text-muted"><i class="fas fa-boxes me-1"></i>Articles : ${chargement.items_count}</small>
                            </div>
                            <div class="text-end">
                                <div class="metric-value neutral">${formatNumber(chargement.total_weight)} kg</div>
                            </div>
                        </div>
                    </div>
                `;
            });

            html += '</div></div>';
            container.innerHTML = html;
        }

        function displayDuplicatePurchases(duplicateData) {
            const section = document.getElementById('duplicatePurchasesSection');
            const container = document.getElementById('duplicatePurchases');

            if (!duplicateData || !duplicateData.summary || duplicateData.summary.groups_count === 0) {
                section.style.display = 'none';
                return;
            }

            section.style.display = 'block';

            let html = '<div class="duplicate-section">';
            html += '<h5 class="mb-3">Résumé</h5>';
            html += '<div class="row mb-3">';
            html += `
                <div class="col-md-4">
                    <strong>Groupes de Doublons :</strong>
                    <span class="duplicate-badge ms-2">${duplicateData.summary.groups_count}</span>
                </div>
                <div class="col-md-4">
                    <strong>Total des Doublons :</strong>
                    <span class="duplicate-badge ms-2">${duplicateData.summary.duplicate_count}</span>
                </div>
                <div class="col-md-4">
                    <strong>Poids Total :</strong>
                    <span class="duplicate-badge ms-2">${formatNumber(duplicateData.summary.total_weight)} kg</span>
                </div>
            `;
            html += '</div>';
            html += '</div>';

            if (duplicateData.groups && duplicateData.groups.length > 0) {
                html += '<div class="scrollable-list mt-3">';

                duplicateData.groups.forEach((group, groupIndex) => {
                    const collapseId = `duplicatePurchaseGroup${groupIndex}`;
                    // Calculate total weight for the group by summing all purchase items weights
                    let groupTotalWeight = 0;
                    group.purchases.forEach(purchase => {
                        purchase.items.forEach(item => {
                            groupTotalWeight += parseFloat(item.weight);
                        });
                    });
                    html += `
                        <div class="duplicate-group">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0">
                                    <i class="fas fa-chevron-down collapse-btn me-2" data-bs-toggle="collapse" data-bs-target="#${collapseId}"></i>
                                    Groupe de Doublons #${groupIndex + 1}
                                    <span class="badge bg-warning text-dark ms-2">${group.count} achats</span>
                                </h6>
                                <span class="text-muted">${formatNumber(groupTotalWeight)} kg</span>
                            </div>
                            <div class="collapse show" id="${collapseId}">
                    `;

                    group.purchases.forEach((purchase, purchaseIndex) => {
                        html += `
                            <div class="duplicate-item">
                                <div class="row">
                                    <div class="col-md-6">
                                        <strong>Achat #${purchaseIndex + 1} :</strong> ${purchase.reference}
                                        <br>
                                        <small class="text-muted"><i class="fas fa-calendar me-1"></i>Créé le : ${purchase.created_at}</small>
                                        <br>
                                        <small class="text-muted"><i class="fas fa-user me-1"></i>Utilisateur : ${purchase.user.name} (${purchase.user.username})</small>
                                    </div>
                                    <div class="col-md-6">
                                        <small><strong><i class="fas fa-seedling me-1"></i>Producteur :</strong> ${purchase.farmer.name} (${purchase.farmer.identifier})</small>
                                        <br>
                                        <small><strong>Montant Push :</strong> ${purchase.amount_push} FCFA</small>
                                        <br>
                                        <small><strong>Montant Espèces :</strong> ${purchase.cash_amount} FCFA</small>
                                    </div>
                                </div>
                                <div class="mt-2">
                                    <strong>Articles (${purchase.items.length}) :</strong>
                                    <div class="ms-3">
                        `;

                        purchase.items.forEach(item => {
                            html += `
                                <small class="d-block">
                                    Code : ${item.code} | Poids : ${item.weight} kg | Prix : ${item.price} FCFA/kg | Montant : ${item.amount} FCFA
                                </small>
                            `;
                        });

                        html += `
                                    </div>
                                </div>
                            </div>
                        `;
                    });

                    html += `
                            </div>
                        </div>
                    `;
                });

                html += '</div>';
            }

            container.innerHTML = html;

            // Add event listeners for collapse icons
            document.querySelectorAll('.collapse-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    this.classList.toggle('collapsed');
                });
            });
        }

        function displayDuplicatePurchaseItems(duplicateData) {
            const section = document.getElementById('duplicatePurchaseItemsSection');
            const container = document.getElementById('duplicatePurchaseItems');

            if (!duplicateData || !duplicateData.summary || duplicateData.summary.codes_count === 0) {
                section.style.display = 'none';
                return;
            }

            section.style.display = 'block';

            let html = '<div class="duplicate-section">';
            html += '<h5 class="mb-3">Résumé</h5>';
            html += '<div class="row mb-3">';
            html += `
                <div class="col-md-4">
                    <strong>Codes en Double :</strong>
                    <span class="duplicate-badge ms-2">${duplicateData.summary.codes_count}</span>
                </div>
                <div class="col-md-4">
                    <strong>Total des Articles :</strong>
                    <span class="duplicate-badge ms-2">${duplicateData.summary.duplicate_count}</span>
                </div>
                <div class="col-md-4">
                    <strong>Poids Total :</strong>
                    <span class="duplicate-badge ms-2">${formatNumber(duplicateData.summary.total_weight)} kg</span>
                </div>
            `;
            html += '</div>';
            html += '</div>';

            if (duplicateData.groups && duplicateData.groups.length > 0) {
                html += '<div class="scrollable-list mt-3">';

                duplicateData.groups.forEach((group, groupIndex) => {
                    const collapseId = `duplicateItemGroup${groupIndex}`;
                    // Calculate total weight for the group
                    const groupTotalWeight = group.items.reduce((sum, item) => sum + parseFloat(item.weight), 0);
                    html += `
                        <div class="duplicate-group">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0">
                                    <i class="fas fa-chevron-down collapse-btn me-2" data-bs-toggle="collapse" data-bs-target="#${collapseId}"></i>
                                    Code : <code>${group.code}</code>
                                    <span class="badge bg-warning text-dark ms-2">${group.count} occurrences</span>
                                    ${group.in_chargement ? '<span class="badge bg-info ms-2">Dans Chargement</span>' : ''}
                                    ${group.has_same_purchase ? '<span class="badge bg-danger ms-2">Même Achat</span>' : ''}
                                </h6>
                                <span class="text-muted">${formatNumber(groupTotalWeight)} kg</span>
                            </div>
                            <div class="collapse show" id="${collapseId}">
                    `;

                    group.items.forEach((item, itemIndex) => {
                        html += `
                            <div class="duplicate-item">
                                <div class="row">
                                    <div class="col-md-6">
                                        <strong>Article #${itemIndex + 1}</strong>
                                        <br>
                                        <small class="text-muted"><i class="fas fa-shopping-cart me-1"></i>Achat : ${item.purchase_reference}</small>
                                        <br>
                                        <small class="text-muted"><i class="fas fa-calendar me-1"></i>Créé le : ${item.created_at}</small>
                                    </div>
                                    <div class="col-md-6">
                                        <small><strong><i class="fas fa-weight me-1"></i>Poids :</strong> ${item.weight} kg</small>
                                        <br>
                                        <small><strong>Prix :</strong> ${item.price} FCFA/kg</small>
                                        <br>
                                        <small><strong>Montant :</strong> ${item.amount} FCFA</small>
                                    </div>
                                </div>
                        `;

                        if (item.cooperative) {
                            html += `
                                <div class="mt-2">
                                    <small><strong>Coopérative :</strong> ${item.cooperative.name} (${item.cooperative.reference})</small>
                                </div>
                            `;
                        }

                        if (item.farmer) {
                            html += `
                                <div class="mt-1">
                                    <small><strong>Producteur :</strong> ${item.farmer.name} (${item.farmer.identifier})</small>
                                </div>
                            `;
                        }

                        if (item.user) {
                            html += `
                                <div class="mt-1">
                                    <small><strong>Utilisateur :</strong> ${item.user.name} (${item.user.username})</small>
                                </div>
                            `;
                        }

                        html += `</div>`;
                    });

                    html += `
                            </div>
                        </div>
                    `;
                });

                html += '</div>';
            }

            container.innerHTML = html;

            // Add event listeners for collapse icons
            document.querySelectorAll('.collapse-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    this.classList.toggle('collapsed');
                });
            });
        }

        function displayInvestigationDetails(data) {
            const container = document.getElementById('investigationDetails');

            let html = '<div class="breakdown-section">';

            html += `
                <table class="comparison-table">
                    <tr>
                        <td><strong>Formule :</strong></td>
                        <td colspan="2">Stock Réel = Poids Total des Achats - Poids Total Chargé</td>
                    </tr>
                    <tr>
                        <td><strong>Calcul :</strong></td>
                        <td colspan="2">${formatNumber(data.total_purchase_weight)} kg - ${formatNumber(data.total_charged_weight)} kg = ${formatNumber(data.calculated_real_stock)} kg</td>
                    </tr>
                    <tr>
                        <td><strong>Tableau de Bord Affiche :</strong></td>
                        <td colspan="2">${formatNumber(data.dashboard_real_stock)} kg</td>
                    </tr>
                </table>

                <hr class="my-4">

                <h6 class="mb-3"><i class="fas fa-lightbulb me-2"></i>Causes Possibles de l'Écart :</h6>
                <ul class="mb-0">
                    <li>Des articles d'achat peuvent avoir été supprimés ou modifiés après le chargement</li>
                    <li>Des articles de chargement peuvent référencer des achats supprimés</li>
                    <li>Problèmes de synchronisation des données entre les achats et les chargements</li>
                    <li>Valeurs en cache sur le tableau de bord ne reflétant pas les changements récents</li>
                    <li>Articles avec des valeurs de poids nulles ou invalides</li>
                    <li>Codes d'articles d'achat en double affectant les calculs</li>
                </ul>

                <hr class="my-4">

                <h6 class="mb-3"><i class="fas fa-tools me-2"></i>Liste de Vérification :</h6>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check1">
                    <label class="form-check-label" for="check1">
                        Vérifier que tous les articles d'achat ont des poids valides (non nuls)
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check2">
                    <label class="form-check-label" for="check2">
                        Vérifier les articles de chargement orphelins (référençant des achats supprimés)
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check3">
                    <label class="form-check-label" for="check3">
                        Rechercher les codes d'articles d'achat en double avec l'outil de vérification
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="check4">
                    <label class="form-check-label" for="check4">
                        Vider le cache du tableau de bord et recalculer le stock réel
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check5">
                    <label class="form-check-label" for="check5">
                        Examiner les modifications récentes d'achat/chargement dans les journaux d'audit
                    </label>
                </div>
            `;

            html += '</div>';
            container.innerHTML = html;
        }

        function displayUnchargedPurchases(unchargedData) {
            const section = document.getElementById('unchargedPurchasesSection');
            const container = document.getElementById('unchargedPurchases');

            if (!unchargedData || !unchargedData.summary || unchargedData.summary.total_purchases === 0) {
                section.style.display = 'none';
                return;
            }

            section.style.display = 'block';

            let html = '<div class="uncharged-section">';
            html += '<h5 class="mb-3">Résumé</h5>';
            html += '<div class="row mb-3">';
            html += `
                <div class="col-md-6">
                    <strong>Total des Achats :</strong>
                    <span class="badge bg-info ms-2">${unchargedData.summary.total_purchases}</span>
                </div>
                <div class="col-md-6">
                    <strong>Poids Total Non Chargé :</strong>
                    <span class="badge bg-info ms-2">${formatNumber(unchargedData.summary.total_weight)} kg</span>
                </div>
            `;
            html += '</div>';
            html += '</div>';

            if (unchargedData.purchases && unchargedData.purchases.length > 0) {
                html += '<div class="scrollable-list mt-3">';

                unchargedData.purchases.forEach((purchase, index) => {
                    const collapseId = `unchargedPurchase${index}`;
                    html += `
                        <div class="duplicate-group">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0">
                                    <i class="fas fa-chevron-down collapse-btn me-2" data-bs-toggle="collapse" data-bs-target="#${collapseId}"></i>
                                    Achat : <code>${purchase.reference}</code>
                                    <span class="badge bg-warning text-dark ms-2">${purchase.uncharged_items} / ${purchase.total_items} articles non chargés</span>
                                </h6>
                                <span class="text-muted">${formatNumber(purchase.uncharged_weight)} kg non chargé</span>
                            </div>
                            <div class="collapse show" id="${collapseId}">
                                <div class="duplicate-item">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <small><strong><i class="fas fa-calendar me-1"></i>Créé le :</strong> ${purchase.created_at}</small>
                                            <br>
                                            <small><strong><i class="fas fa-weight me-1"></i>Poids Total :</strong> ${formatNumber(purchase.total_weight)} kg</small>
                                            <br>
                                            <small><strong>Poids Non Chargé :</strong> ${formatNumber(purchase.uncharged_weight)} kg</small>
                                        </div>
                                        <div class="col-md-6">
                                            <small><strong><i class="fas fa-boxes me-1"></i>Total Articles :</strong> ${purchase.total_items}</small>
                                            <br>
                                            <small><strong>Articles Non Chargés :</strong> ${purchase.uncharged_items}</small>
                                        </div>
                                    </div>
                    `;

                    if (purchase.farmer) {
                        html += `
                            <div class="mt-2">
                                <small><strong>Producteur :</strong> ${purchase.farmer.name} (${purchase.farmer.identifier})</small>
                            </div>
                        `;
                    }

                    if (purchase.user) {
                        html += `
                            <div class="mt-1">
                                <small><strong>Délégué :</strong> ${purchase.user.name} (${purchase.user.username})</small>
                            </div>
                        `;
                    }

                    html += `
                                </div>
                            </div>
                        </div>
                    `;
                });

                html += '</div>';
            }

            container.innerHTML = html;

            // Add event listeners for collapse icons
            document.querySelectorAll('.collapse-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    this.classList.toggle('collapsed');
                });
            });
        }

        function displayUnchargedItems(unchargedData) {
            const section = document.getElementById('unchargedItemsSection');
            const container = document.getElementById('unchargedItems');

            if (!unchargedData || !unchargedData.summary || unchargedData.summary.total_items === 0) {
                section.style.display = 'none';
                return;
            }

            section.style.display = 'block';

            let html = '<div class="uncharged-section">';
            html += '<h5 class="mb-3">Résumé</h5>';
            html += '<div class="row mb-3">';
            html += `
                <div class="col-md-6">
                    <strong>Total des Articles :</strong>
                    <span class="badge bg-primary ms-2">${unchargedData.summary.total_items}</span>
                </div>
                <div class="col-md-6">
                    <strong>Poids Total :</strong>
                    <span class="badge bg-primary ms-2">${formatNumber(unchargedData.summary.total_weight)} kg</span>
                </div>
            `;
            html += '</div>';
            html += '</div>';

            if (unchargedData.items && unchargedData.items.length > 0) {
                html += '<div class="scrollable-list mt-3">';
                html += '<div class="alert alert-info">';
                html += '<i class="fas fa-info-circle me-2"></i>';
                html += `Affichage de ${unchargedData.items.length} article(s) non chargé(s) dans un chargement`;
                html += '</div>';

                unchargedData.items.forEach((item, index) => {
                    const collapseId = `unchargedItem${index}`;
                    const qrCodeId = `qrcode-uncharged-${index}`;
                    html += `
                        <div class="duplicate-group">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0">
                                    <i class="fas fa-chevron-down collapse-btn me-2" data-bs-toggle="collapse" data-bs-target="#${collapseId}"></i>
                                    Code : <code>${item.code}</code>
                                    <span class="badge bg-secondary ms-2">Non Chargé</span>
                                </h6>
                                <span class="text-muted">${formatNumber(item.weight)} kg</span>
                            </div>
                            <div class="collapse show" id="${collapseId}">
                                <div class="duplicate-item">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <small><strong><i class="fas fa-shopping-cart me-1"></i>Achat :</strong> ${item.purchase_reference}</small>
                                            <br>
                                            <small><strong><i class="fas fa-calendar me-1"></i>Créé le :</strong> ${item.created_at}</small>
                                            <br>
                                            <small><strong><i class="fas fa-weight me-1"></i>Poids :</strong> ${formatNumber(item.weight)} kg</small>
                                        </div>
                                        <div class="col-md-6">
                                            <small><strong>Montant :</strong> ${item.amount} FCFA</small>
                                        </div>
                                    </div>
                                    <div class="row mt-3">
                                        <div class="col-md-12">
                                            <div class="qr-code-container">
                                                <div id="${qrCodeId}"></div>
                                                <div class="qr-code-label">${item.code}</div>
                                            </div>
                                        </div>
                                    </div>
                    `;

                    if (item.farmer) {
                        html += `
                            <div class="mt-2">
                                <small><strong>Producteur :</strong> ${item.farmer.name} (${item.farmer.identifier})</small>
                            </div>
                        `;
                    }

                    if (item.user) {
                        html += `
                            <div class="mt-1">
                                <small><strong>Délégué :</strong> ${item.user.name} (${item.user.username})</small>
                            </div>
                        `;
                    }

                    html += `
                                </div>
                            </div>
                        </div>
                    `;
                });

                html += '</div>';
            }

            container.innerHTML = html;

            // Generate QR codes for each uncharged item
            if (unchargedData.items && unchargedData.items.length > 0) {
                unchargedData.items.forEach((item, index) => {
                    const qrCodeId = `qrcode-uncharged-${index}`;
                    const qrElement = document.getElementById(qrCodeId);

                    if (qrElement) {
                        // Clear any existing QR code
                        qrElement.innerHTML = '';

                        // Generate new QR code
                        new QRCode(qrElement, {
                            text: item.code,
                            width: 150,
                            height: 150,
                            colorDark: "#000000",
                            colorLight: "#ffffff",
                            correctLevel: QRCode.CorrectLevel.H
                        });
                    }
                });
            }

            // Add event listeners for collapse icons
            document.querySelectorAll('.collapse-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    this.classList.toggle('collapsed');
                });
            });
        }

        function formatNumber(num) {
            return parseFloat(num).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function exportToExcel() {
            if (!currentResultsData) {
                alert('Aucune donnée à exporter');
                return;
            }

            // Prepare CSV data
            let csv = 'Rapport de Validation du Stock Réel\n\n';

            csv += 'Informations sur la Coopérative\n';
            csv += `Nom,${currentResultsData.agribusiness.name}\n`;
            csv += `Référence,${currentResultsData.agribusiness.reference}\n\n`;

            csv += 'Résumé du Stock\n';
            csv += `Poids Total des Achats (kg),${currentResultsData.total_purchase_weight}\n`;
            csv += `Poids Total Chargé (kg),${currentResultsData.total_charged_weight}\n`;
            csv += `Stock Réel Calculé (kg),${currentResultsData.calculated_real_stock}\n`;
            csv += `Stock Réel Tableau de Bord (kg),${currentResultsData.dashboard_real_stock}\n`;
            csv += `Écart (kg),${currentResultsData.calculated_real_stock - currentResultsData.dashboard_real_stock}\n\n`;

            csv += 'Détail des Achats\n';
            csv += 'Référence,Date,Nombre d\'Articles,Poids Total (kg)\n';
            currentResultsData.purchase_breakdown.forEach(purchase => {
                csv += `"${purchase.reference}","${purchase.date}",${purchase.items_count},${purchase.total_weight}\n`;
            });

            csv += '\nDétail des Chargements\n';
            csv += 'Référence,Date,Nombre d\'Articles,Poids Total (kg)\n';
            currentResultsData.chargement_breakdown.forEach(chargement => {
                csv += `"${chargement.reference}","${chargement.date}",${chargement.items_count},${chargement.total_weight}\n`;
            });

            // Add duplicate purchases if available
            if (currentResultsData.duplicate_purchases && currentResultsData.duplicate_purchases.summary) {
                csv += '\nRésumé des Achats en Double\n';
                csv += `Total Groupes de Doublons,${currentResultsData.duplicate_purchases.summary.groups_count}\n`;
                csv += `Total Achats en Double,${currentResultsData.duplicate_purchases.summary.duplicate_count}\n`;
                csv += `Poids Total (kg),${currentResultsData.duplicate_purchases.summary.total_weight}\n\n`;

                if (currentResultsData.duplicate_purchases.groups && currentResultsData.duplicate_purchases.groups.length > 0) {
                    csv += 'Détails des Achats en Double\n';
                    csv += 'Groupe,Référence Achat,Date,Utilisateur,Producteur,Montant Push,Montant Espèces\n';
                    currentResultsData.duplicate_purchases.groups.forEach((group, groupIndex) => {
                        group.purchases.forEach(purchase => {
                            csv += `${groupIndex + 1},"${purchase.reference}","${purchase.created_at}","${purchase.user.name} (${purchase.user.username})","${purchase.farmer.name} (${purchase.farmer.identifier})","${purchase.amount_push}","${purchase.cash_amount}"\n`;
                        });
                    });
                }
            }

            // Add duplicate purchase items if available
            if (currentResultsData.duplicate_purchase_items && currentResultsData.duplicate_purchase_items.summary) {
                csv += '\nRésumé des Articles d\'Achat en Double\n';
                csv += `Total Codes en Double,${currentResultsData.duplicate_purchase_items.summary.codes_count}\n`;
                csv += `Total Articles en Double,${currentResultsData.duplicate_purchase_items.summary.duplicate_count}\n`;
                csv += `Poids Total (kg),${currentResultsData.duplicate_purchase_items.summary.total_weight}\n\n`;

                if (currentResultsData.duplicate_purchase_items.groups && currentResultsData.duplicate_purchase_items.groups.length > 0) {
                    csv += 'Détails des Articles d\'Achat en Double\n';
                    csv += 'Code,Occurrences,Dans Chargement,Même Achat,Référence Achat,Date,Poids,Prix,Montant,Coopérative,Producteur,Utilisateur\n';
                    currentResultsData.duplicate_purchase_items.groups.forEach(group => {
                        group.items.forEach(item => {
                            csv += `"${group.code}",${group.count},${group.in_chargement ? 'Oui' : 'Non'},${group.has_same_purchase ? 'Oui' : 'Non'},"${item.purchase_reference}","${item.created_at}",${item.weight},${item.price},"${item.amount}","${item.cooperative ? item.cooperative.name + ' (' + item.cooperative.reference + ')' : 'N/A'}","${item.farmer ? item.farmer.name + ' (' + item.farmer.identifier + ')' : 'N/A'}","${item.user ? item.user.name + ' (' + item.user.username + ')' : 'N/A'}"\n`;
                        });
                    });
                }
            }

            // Add uncharged purchases if available
            if (currentResultsData.purchases_with_uncharged_items && currentResultsData.purchases_with_uncharged_items.summary) {
                csv += '\nRésumé des Achats avec Articles Non Chargés\n';
                csv += `Total Achats,${currentResultsData.purchases_with_uncharged_items.summary.total_purchases}\n`;
                csv += `Poids Total Non Chargé (kg),${currentResultsData.purchases_with_uncharged_items.summary.total_weight}\n\n`;

                if (currentResultsData.purchases_with_uncharged_items.purchases && currentResultsData.purchases_with_uncharged_items.purchases.length > 0) {
                    csv += 'Détails des Achats avec Articles Non Chargés\n';
                    csv += 'Référence Achat,Date,Total Articles,Articles Non Chargés,Poids Total,Poids Non Chargé,Producteur,Délégué\n';
                    currentResultsData.purchases_with_uncharged_items.purchases.forEach(purchase => {
                        csv += `"${purchase.reference}","${purchase.created_at}",${purchase.total_items},${purchase.uncharged_items},${purchase.total_weight},${purchase.uncharged_weight},"${purchase.farmer ? purchase.farmer.name + ' (' + purchase.farmer.identifier + ')' : 'N/A'}","${purchase.user ? purchase.user.name + ' (' + purchase.user.username + ')' : 'N/A'}"\n`;
                    });
                }
            }

            // Add uncharged purchase items if available
            if (currentResultsData.uncharged_purchase_items && currentResultsData.uncharged_purchase_items.summary) {
                csv += '\nRésumé des Articles d\'Achat Non Chargés\n';
                csv += `Total Articles,${currentResultsData.uncharged_purchase_items.summary.total_items}\n`;
                csv += `Poids Total (kg),${currentResultsData.uncharged_purchase_items.summary.total_weight}\n\n`;

                if (currentResultsData.uncharged_purchase_items.items && currentResultsData.uncharged_purchase_items.items.length > 0) {
                    csv += 'Détails des Articles d\'Achat Non Chargés\n';
                    csv += 'Code,Référence Achat,Date,Poids,Montant,Producteur,Délégué\n';
                    currentResultsData.uncharged_purchase_items.items.forEach(item => {
                        csv += `"${item.code}","${item.purchase_reference}","${item.created_at}",${item.weight},"${item.amount}","${item.farmer ? item.farmer.name + ' (' + item.farmer.identifier + ')' : 'N/A'}","${item.user ? item.user.name + ' (' + item.user.username + ')' : 'N/A'}"\n`;
                    });
                }
            }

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

        // Date filtering utility function
        function filterByDate(items, startDateInput, endDateInput, dateField = 'date') {
            const startDate = document.getElementById(startDateInput).value;
            const endDate = document.getElementById(endDateInput).value;

            if (!startDate && !endDate) {
                return items;
            }

            return items.filter(item => {
                const itemDate = item[dateField] ? new Date(item[dateField].split(' ')[0]) : null;
                if (!itemDate) return true;

                if (startDate && endDate) {
                    return itemDate >= new Date(startDate) && itemDate <= new Date(endDate);
                } else if (startDate) {
                    return itemDate >= new Date(startDate);
                } else if (endDate) {
                    return itemDate <= new Date(endDate);
                }
                return true;
            });
        }

        // Purchase breakdown filter
        function filterPurchaseBreakdown() {
            if (!currentResultsData || !currentResultsData.purchase_breakdown) return;
            const filtered = filterByDate(currentResultsData.purchase_breakdown, 'purchaseStartDate', 'purchaseEndDate', 'date');
            displayPurchaseBreakdown(filtered);
        }

        function resetPurchaseFilter() {
            document.getElementById('purchaseStartDate').value = '';
            document.getElementById('purchaseEndDate').value = '';
            if (currentResultsData) {
                displayPurchaseBreakdown(currentResultsData.purchase_breakdown);
            }
        }

        // Chargement breakdown filter
        function filterChargementBreakdown() {
            if (!currentResultsData || !currentResultsData.chargement_breakdown) return;
            const filtered = filterByDate(currentResultsData.chargement_breakdown, 'chargementStartDate', 'chargementEndDate', 'date');
            displayChargementBreakdown(filtered);
        }

        function resetChargementFilter() {
            document.getElementById('chargementStartDate').value = '';
            document.getElementById('chargementEndDate').value = '';
            if (currentResultsData) {
                displayChargementBreakdown(currentResultsData.chargement_breakdown);
            }
        }

        // Duplicate purchases filter
        function filterDuplicatePurchases() {
            if (!currentResultsData || !currentResultsData.duplicate_purchases) return;

            const startDate = document.getElementById('dupPurchaseStartDate').value;
            const endDate = document.getElementById('dupPurchaseEndDate').value;

            if (!startDate && !endDate) {
                displayDuplicatePurchases(currentResultsData.duplicate_purchases);
                return;
            }

            const filteredGroups = currentResultsData.duplicate_purchases.groups.map(group => {
                const filteredPurchases = group.purchases.filter(purchase => {
                    const purchaseDate = new Date(purchase.created_at.split(' ')[0]);
                    if (startDate && endDate) {
                        return purchaseDate >= new Date(startDate) && purchaseDate <= new Date(endDate);
                    } else if (startDate) {
                        return purchaseDate >= new Date(startDate);
                    } else if (endDate) {
                        return purchaseDate <= new Date(endDate);
                    }
                    return true;
                });
                return { ...group, purchases: filteredPurchases };
            }).filter(group => group.purchases.length > 0);

            const filteredData = {
                ...currentResultsData.duplicate_purchases,
                groups: filteredGroups
            };

            displayDuplicatePurchases(filteredData);
        }

        function resetDupPurchaseFilter() {
            document.getElementById('dupPurchaseStartDate').value = '';
            document.getElementById('dupPurchaseEndDate').value = '';
            if (currentResultsData) {
                displayDuplicatePurchases(currentResultsData.duplicate_purchases);
            }
        }

        // Duplicate items filter
        function filterDuplicateItems() {
            if (!currentResultsData || !currentResultsData.duplicate_purchase_items) return;

            const startDate = document.getElementById('dupItemStartDate').value;
            const endDate = document.getElementById('dupItemEndDate').value;

            if (!startDate && !endDate) {
                displayDuplicatePurchaseItems(currentResultsData.duplicate_purchase_items);
                return;
            }

            const filteredGroups = currentResultsData.duplicate_purchase_items.groups.map(group => {
                const filteredItems = group.items.filter(item => {
                    const itemDate = new Date(item.created_at.split(' ')[0]);
                    if (startDate && endDate) {
                        return itemDate >= new Date(startDate) && itemDate <= new Date(endDate);
                    } else if (startDate) {
                        return itemDate >= new Date(startDate);
                    } else if (endDate) {
                        return itemDate <= new Date(endDate);
                    }
                    return true;
                });
                return { ...group, items: filteredItems };
            }).filter(group => group.items.length > 0);

            const filteredData = {
                ...currentResultsData.duplicate_purchase_items,
                groups: filteredGroups
            };

            displayDuplicatePurchaseItems(filteredData);
        }

        function resetDupItemFilter() {
            document.getElementById('dupItemStartDate').value = '';
            document.getElementById('dupItemEndDate').value = '';
            if (currentResultsData) {
                displayDuplicatePurchaseItems(currentResultsData.duplicate_purchase_items);
            }
        }

        // Uncharged purchases filter (server-side)
        function filterUnchargedPurchases() {
            if (!currentResultsData || !currentResultsData.agribusiness) return;

            const startDate = document.getElementById('unchargedPurchaseStartDate').value;
            const endDate = document.getElementById('unchargedPurchaseEndDate').value;

            if (!startDate && !endDate) {
                displayUnchargedPurchases(currentResultsData.purchases_with_uncharged_items);
                return;
            }

            // Show loading indicator
            const container = document.getElementById('unchargedPurchases');
            container.innerHTML = '<div class="text-center p-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Chargement...</span></div></div>';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // Make server request
            fetch('{{ route("developer.real-stock.filter-uncharged-purchases") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    agribusiness_id: currentResultsData.agribusiness.id,
                    start_date: startDate || null,
                    end_date: endDate || null
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayUnchargedPurchases(data.data);
                } else {
                    container.innerHTML = '<div class="alert alert-danger">Erreur: ' + (data.message || 'Erreur inconnue') + '</div>';
                }
            })
            .catch(error => {
                container.innerHTML = '<div class="alert alert-danger">Erreur: ' + error.message + '</div>';
            });
        }

        function resetUnchargedPurchaseFilter() {
            document.getElementById('unchargedPurchaseStartDate').value = '';
            document.getElementById('unchargedPurchaseEndDate').value = '';
            if (currentResultsData) {
                displayUnchargedPurchases(currentResultsData.purchases_with_uncharged_items);
            }
        }

        // Uncharged items filter (server-side)
        function filterUnchargedItems() {
            if (!currentResultsData || !currentResultsData.agribusiness) return;

            const startDate = document.getElementById('unchargedItemStartDate').value;
            const endDate = document.getElementById('unchargedItemEndDate').value;

            if (!startDate && !endDate) {
                displayUnchargedItems(currentResultsData.uncharged_purchase_items);
                return;
            }

            // Show loading indicator
            const container = document.getElementById('unchargedItems');
            container.innerHTML = '<div class="text-center p-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Chargement...</span></div></div>';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // Make server request
            fetch('{{ route("developer.real-stock.filter-uncharged-items") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    agribusiness_id: currentResultsData.agribusiness.id,
                    start_date: startDate || null,
                    end_date: endDate || null
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayUnchargedItems(data.data);
                } else {
                    container.innerHTML = '<div class="alert alert-danger">Erreur: ' + (data.message || 'Erreur inconnue') + '</div>';
                }
            })
            .catch(error => {
                container.innerHTML = '<div class="alert alert-danger">Erreur: ' + error.message + '</div>';
            });
        }

        function resetUnchargedItemFilter() {
            document.getElementById('unchargedItemStartDate').value = '';
            document.getElementById('unchargedItemEndDate').value = '';
            if (currentResultsData) {
                displayUnchargedItems(currentResultsData.uncharged_purchase_items);
            }
        }

        // Attach event listeners after DOM is loaded
        document.addEventListener('DOMContentLoaded', function() {
            // Purchase breakdown filters
            document.getElementById('purchaseStartDate')?.addEventListener('change', filterPurchaseBreakdown);
            document.getElementById('purchaseEndDate')?.addEventListener('change', filterPurchaseBreakdown);

            // Chargement breakdown filters
            document.getElementById('chargementStartDate')?.addEventListener('change', filterChargementBreakdown);
            document.getElementById('chargementEndDate')?.addEventListener('change', filterChargementBreakdown);

            // Duplicate purchases filters
            document.getElementById('dupPurchaseStartDate')?.addEventListener('change', filterDuplicatePurchases);
            document.getElementById('dupPurchaseEndDate')?.addEventListener('change', filterDuplicatePurchases);

            // Duplicate items filters
            document.getElementById('dupItemStartDate')?.addEventListener('change', filterDuplicateItems);
            document.getElementById('dupItemEndDate')?.addEventListener('change', filterDuplicateItems);

            // Uncharged purchases filters
            document.getElementById('unchargedPurchaseStartDate')?.addEventListener('change', filterUnchargedPurchases);
            document.getElementById('unchargedPurchaseEndDate')?.addEventListener('change', filterUnchargedPurchases);

            // Uncharged items filters
            document.getElementById('unchargedItemStartDate')?.addEventListener('change', filterUnchargedItems);
            document.getElementById('unchargedItemEndDate')?.addEventListener('change', filterUnchargedItems);
        });
    </script>
</body>
</html>
