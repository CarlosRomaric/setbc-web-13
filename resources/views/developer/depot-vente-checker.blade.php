<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vérificateur Dépôt-Vente | SETBC</title>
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
            --warning-color: #ffc107;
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

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card.danger {
            border-left: 4px solid #dc3545;
        }

        .stat-card.warning {
            border-left: 4px solid #ffc107;
        }

        .stat-card.success {
            border-left: 4px solid #198754;
        }

        .stat-card.info {
            border-left: 4px solid #0dcaf0;
        }

        .stat-card .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #333;
        }

        .stat-card .stat-label {
            font-size: 0.9rem;
            color: #666;
        }

        .transaction-card {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }

        .transaction-card:hover {
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .transaction-card.expired {
            border-left: 4px solid #dc3545;
            background: #fff5f5;
        }

        .transaction-card.warning {
            border-left: 4px solid #ffc107;
            background: #fffbf0;
        }

        .transaction-card.normal {
            border-left: 4px solid #0dcaf0;
        }

        .transaction-card.safe {
            border-left: 4px solid #198754;
        }

        .btn-check-depot {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-check-depot:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .progress-limit {
            height: 25px;
            border-radius: 12px;
            overflow: hidden;
        }

        .expiry-badge {
            font-size: 0.75rem;
            padding: 4px 10px;
            border-radius: 20px;
        }

        .expiry-badge.expired {
            background: #dc3545;
            color: white;
        }

        .expiry-badge.warning {
            background: #ffc107;
            color: #333;
        }

        .expiry-badge.normal {
            background: #0dcaf0;
            color: white;
        }

        .expiry-badge.safe {
            background: #198754;
            color: white;
        }

        .expiry-badge.unknown {
            background: #6c757d;
            color: white;
        }

        .agri-info {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .limit-info {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-code me-2"></i>
                Outils développeur SETBC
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
                <i class="fas fa-hand-holding-usd me-3"></i>
                Vérificateur Dépôt-Vente
            </h1>
            <p>Consulter les transactions dépôt-vente non payées d'une coopérative</p>
        </div>

        <!-- Search Form -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-search me-2"></i>
                        Rechercher une coopérative
                    </h4>

                    <form id="checkForm">
                        @csrf
                        <div class="mb-3">
                            <label for="referenceInput" class="form-label fw-bold">Référence de la coopérative :</label>
                            <input type="text" class="form-control form-control-lg" id="referenceInput"
                                   name="reference" placeholder="Entrer la référence (ex: CI-CI-XXX-XX-XXXXX)" autofocus>
                            <small class="text-muted">Entrez la référence exacte de la coopérative pour consulter ses dépôts-ventes impayés</small>
                        </div>
                        <div class="text-center">
                            <button type="submit" class="btn btn-check-depot btn-lg px-5" id="checkBtn">
                                <i class="fas fa-search me-2"></i> Vérifier les dépôts-ventes
                            </button>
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
                        <p>Recherche des dépôts-ventes impayés...</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Results Section -->
        <div id="resultsSection" style="display: none;">
            <!-- Agribusiness Info -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="agri-info" id="agriInfo">
                        <!-- Filled by JS -->
                    </div>
                </div>
            </div>

            <!-- Solde Section -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="main-card" id="soldeSection">
                        <!-- Filled by JS -->
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row g-4 mb-4" id="statsCards">
                <!-- Filled by JS -->
            </div>

            <!-- Limit Progress -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="main-card" id="limitSection">
                        <!-- Filled by JS -->
                    </div>
                </div>
            </div>

            <!-- Transactions List -->
            <div class="row">
                <div class="col-12">
                    <div class="main-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h4 class="mb-0">
                                <i class="fas fa-list me-2"></i>
                                Transactions dépôt-vente non payées
                            </h4>
                            <div class="d-flex align-items-center gap-2">
                                <button class="btn btn-success btn-sm" id="exportBtn" onclick="exportToExcel()">
                                    <i class="fas fa-file-excel me-1"></i> Exporter en Excel
                                </button>
                            </div>
                        </div>

                        <div id="transactionsContent">
                            <!-- Filled by JS -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="container-fluid px-4 pb-4 mt-5">
        <div class="text-center text-white">
            <p class="mb-0">
                <i class="fas fa-code me-2"></i>
                Outils développeur SETBC - {{ date('Y') }}
            </p>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let currentResultsData = null;

        document.getElementById('checkForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const reference = document.getElementById('referenceInput').value.trim();
            if (!reference) {
                alert('Veuillez entrer une référence de coopérative');
                return;
            }

            // Show loading
            document.getElementById('loadingIndicator').style.display = 'block';
            document.getElementById('resultsSection').style.display = 'none';
            document.getElementById('checkBtn').disabled = true;

            const originalText = document.getElementById('checkBtn').innerHTML;
            document.getElementById('checkBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Recherche...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('{{ route("developer.depot-vente.check") }}', {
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
                    currentResultsData = data;
                    displayResults(data);
                } else {
                    alert('Erreur: ' + (data.message || 'Erreur inconnue'));
                }
            })
            .catch(error => {
                document.getElementById('loadingIndicator').style.display = 'none';
                document.getElementById('checkBtn').disabled = false;
                document.getElementById('checkBtn').innerHTML = originalText;
                alert('Erreur: ' + error.message);
            });
        });

        function displayResults(data) {
            document.getElementById('resultsSection').style.display = 'block';

            // Agribusiness Info
            document.getElementById('agriInfo').innerHTML = `
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h3 class="mb-2"><i class="fas fa-building me-2"></i>${data.agribusiness.name}</h3>
                        <p class="mb-0">
                            <span class="me-4"><i class="fas fa-hashtag me-1"></i> ${data.agribusiness.reference}</span>
                            <span><i class="fas fa-map-marker-alt me-1"></i> ${data.agribusiness.delegation}</span>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark fs-6">
                            ${data.statistics.total_transactions} transaction(s) impayée(s)
                        </span>
                    </div>
                </div>
            `;

            // Solde Section
            const solde = data.solde;
            let soldeHtml = `<h5 class="mb-3"><i class="fas fa-wallet me-2"></i>Solde de la coopérative</h5>`;

            if (solde.available) {
                soldeHtml += `
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="p-3 rounded" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-user-tie fa-2x me-3"></i>
                                    <div>
                                        <div class="small opacity-75">Solde Manager</div>
                                        <div class="h4 mb-0">${solde.manager_balance_formatted}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color: white;">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-users fa-2x me-3"></i>
                                    <div>
                                        <div class="small opacity-75">Solde Délégués</div>
                                        <div class="h4 mb-0">${solde.delegue_balance_formatted}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white;">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-coins fa-2x me-3"></i>
                                    <div>
                                        <div class="small opacity-75">Solde Total</div>
                                        <div class="h4 mb-0">${solde.total_balance_formatted}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;

                // Show accounts details if available
                if (solde.accounts && solde.accounts.length > 0) {
                    soldeHtml += `
                        <div class="mt-3">
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#accountsDetail">
                                <i class="fas fa-eye me-1"></i> Voir les détails des comptes (${solde.accounts.length})
                            </button>
                            <div class="collapse mt-2" id="accountsDetail">
                                <table class="table table-sm table-striped">
                                    <thead>
                                        <tr>
                                            <th>Utilisateur</th>
                                            <th>Type</th>
                                            <th class="text-end">Solde</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                    `;
                    solde.accounts.forEach(account => {
                        soldeHtml += `
                            <tr>
                                <td>${account.username}</td>
                                <td><span class="badge ${account.is_manager ? 'bg-primary' : 'bg-secondary'}">${account.is_manager ? 'Manager' : 'Délégué'}</span></td>
                                <td class="text-end">${account.balance_formatted}</td>
                            </tr>
                        `;
                    });
                    soldeHtml += `
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `;
                }
            } else {
                soldeHtml += `
                    <div class="alert alert-warning mb-0">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Solde indisponible - Impossible de récupérer les informations de solde pour cette coopérative.
                    </div>
                `;
            }
            document.getElementById('soldeSection').innerHTML = soldeHtml;

            // Statistics Cards
            const stats = data.statistics;
            document.getElementById('statsCards').innerHTML = `
                <div class="col-md-3">
                    <div class="stat-card info">
                        <div class="stat-value">${stats.total_transactions}</div>
                        <div class="stat-label">Transactions impayées</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card success">
                        <div class="stat-value">${stats.total_amount_formatted}</div>
                        <div class="stat-label">Montant total à payer</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card warning">
                        <div class="stat-value">${stats.near_expiry_count}</div>
                        <div class="stat-label">Échéance proche (< 7j)</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card danger">
                        <div class="stat-value">${stats.expired_count}</div>
                        <div class="stat-label">Échéance dépassée</div>
                    </div>
                </div>
            `;

            // Limit Progress
            const limit = stats.limit;
            const progressClass = limit.percentage > 80 ? 'bg-danger' : limit.percentage > 60 ? 'bg-warning' : 'bg-success';
            document.getElementById('limitSection').innerHTML = `
                <h5 class="mb-3"><i class="fas fa-balance-scale me-2"></i>Limite de dépôt-vente (40 tonnes)</h5>
                <div class="row align-items-center mb-3">
                    <div class="col-md-4">
                        <strong>Utilisé:</strong> ${limit.used_formatted}
                    </div>
                    <div class="col-md-4">
                        <strong>Restant:</strong> ${limit.remaining_formatted}
                    </div>
                    <div class="col-md-4 text-end">
                        <strong>${limit.percentage}%</strong> de la limite
                    </div>
                </div>
                <div class="progress progress-limit">
                    <div class="progress-bar ${progressClass}" role="progressbar"
                         style="width: ${limit.percentage}%"
                         aria-valuenow="${limit.percentage}"
                         aria-valuemin="0"
                         aria-valuemax="100">
                        ${limit.used_formatted} / ${limit.max_formatted}
                    </div>
                </div>
                ${limit.percentage > 80 ? '<p class="text-danger mt-2 mb-0"><i class="fas fa-exclamation-triangle me-1"></i> Attention: La limite de dépôt-vente est presque atteinte!</p>' : ''}
            `;

            // Transactions
            const transactionsContent = document.getElementById('transactionsContent');

            if (data.transactions.length === 0) {
                document.getElementById('exportBtn').style.display = 'none';
                transactionsContent.innerHTML = `
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        <strong>Aucun dépôt-vente impayé!</strong> Toutes les transactions ont été réglées pour cette coopérative.
                    </div>
                `;
                return;
            }

            document.getElementById('exportBtn').style.display = 'inline-block';

            let html = '';
            data.transactions.forEach((transaction, index) => {
                const statusClass = transaction.status;
                const expiryText = getExpiryText(transaction.days_until_expiry, transaction.status);

                html += `
                    <div class="transaction-card ${statusClass}">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h6 class="mb-0">
                                        <i class="fas fa-receipt me-2"></i>
                                        ${transaction.reference}
                                    </h6>
                                    <span class="expiry-badge ${statusClass}">${expiryText}</span>
                                </div>
                                <p class="mb-1">
                                    <i class="fas fa-user me-1 text-muted"></i>
                                    <strong>Producteur:</strong> ${transaction.farmer.name}
                                    ${transaction.farmer.phone ? `<span class="text-muted">(${transaction.farmer.phone})</span>` : ''}
                                </p>
                                <p class="mb-1">
                                    <i class="fas fa-id-card me-1 text-muted"></i>
                                    <strong>ID:</strong> ${transaction.farmer.identifier}
                                </p>
                            </div>
                            <div class="col-md-6">
                                <p class="mb-1">
                                    <i class="fas fa-calendar me-1 text-muted"></i>
                                    <strong>Date:</strong> ${transaction.date}
                                </p>
                                <p class="mb-1">
                                    <i class="fas fa-clock me-1 text-muted"></i>
                                    <strong>Échéance:</strong> ${transaction.due_date}
                                </p>
                                <p class="mb-1">
                                    <i class="fas fa-money-bill-wave me-1 text-muted"></i>
                                    <strong>Montant:</strong> <span class="text-success fw-bold">${formatAmount(transaction.amount)} FCFA</span>
                                </p>
                                <p class="mb-0">
                                    <i class="fas fa-weight me-1 text-muted"></i>
                                    <strong>Poids:</strong> ${transaction.weight} kg
                                </p>
                            </div>
                        </div>
                        ${transaction.items.length > 0 ? `
                        <hr class="my-2">
                        <div class="small">
                            <strong><i class="fas fa-boxes me-1"></i>Articles:</strong>
                            <ul class="mb-0 mt-1">
                                ${transaction.items.map(item => `
                                    <li>${item.code}: ${item.weight} kg × ${formatAmount(item.price)} FCFA = ${formatAmount(item.amount)} FCFA</li>
                                `).join('')}
                            </ul>
                        </div>
                        ` : ''}
                    </div>
                `;
            });

            transactionsContent.innerHTML = html;
        }

        function getExpiryText(daysUntilExpiry, status) {
            if (daysUntilExpiry === null) {
                return 'Date non définie';
            }
            if (daysUntilExpiry < 0) {
                return `Expiré (${Math.abs(daysUntilExpiry)} jour(s))`;
            }
            if (daysUntilExpiry === 0) {
                return 'Expire aujourd\'hui';
            }
            if (daysUntilExpiry === 1) {
                return 'Expire demain';
            }
            return `${daysUntilExpiry} jour(s) restant(s)`;
        }

        function formatAmount(amount) {
            return new Intl.NumberFormat('fr-FR').format(amount);
        }

        function exportToExcel() {
            if (!currentResultsData || !currentResultsData.transactions.length) {
                alert('Aucune donnée à exporter');
                return;
            }

            const data = currentResultsData;

            // Prepare CSV data with BOM for Excel
            let csv = '\uFEFF'; // BOM for UTF-8
            csv += 'Coopérative,Référence Coop,Délégation,Référence Transaction,Date,Producteur,ID Producteur,Téléphone,Montant (FCFA),Poids (kg),Date Échéance,Jours Restants,Statut\n';

            data.transactions.forEach(transaction => {
                csv += `"${data.agribusiness.name}",`;
                csv += `"${data.agribusiness.reference}",`;
                csv += `"${data.agribusiness.delegation}",`;
                csv += `"${transaction.reference}",`;
                csv += `"${transaction.date}",`;
                csv += `"${transaction.farmer.name}",`;
                csv += `"${transaction.farmer.identifier}",`;
                csv += `"${transaction.farmer.phone || ''}",`;
                csv += `"${transaction.amount}",`;
                csv += `"${transaction.weight}",`;
                csv += `"${transaction.due_date}",`;
                csv += `"${transaction.days_until_expiry !== null ? transaction.days_until_expiry : 'N/A'}",`;
                csv += `"${getStatusText(transaction.status)}"\n`;
            });

            // Add summary
            csv += '\n';
            csv += '"RÉSUMÉ"\n';
            csv += `"Total Transactions","${data.statistics.total_transactions}"\n`;
            csv += `"Montant Total","${data.statistics.total_amount_formatted}"\n`;
            csv += `"Poids Total","${data.statistics.total_weight_formatted}"\n`;
            csv += `"Transactions Expirées","${data.statistics.expired_count}"\n`;
            csv += `"Transactions Échéance Proche","${data.statistics.near_expiry_count}"\n`;
            csv += `"Limite Utilisée","${data.statistics.limit.used_formatted}"\n`;
            csv += `"Limite Restante","${data.statistics.limit.remaining_formatted}"\n`;

            // Create download link
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);

            const fileName = `depot_vente_${data.agribusiness.reference}_${new Date().toISOString().split('T')[0]}.csv`;

            link.setAttribute('href', url);
            link.setAttribute('download', fileName);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        function getStatusText(status) {
            switch(status) {
                case 'expired': return 'Expiré';
                case 'warning': return 'Échéance proche';
                case 'normal': return 'Normal';
                case 'safe': return 'OK';
                default: return 'Non défini';
            }
        }
    </script>
</body>
</html>
