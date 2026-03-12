<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Snapshot Tableau de Bord Coopérative | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --primary-color: #2c5aa0;
            --gradient-start: #667eea;
            --gradient-end: #764ba2;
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

        .developer-card {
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

        .page-header h1 {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .btn-developer {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-developer:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .btn-developer:disabled {
            opacity: 0.7;
            transform: none;
        }

        /* Stat cards */
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
            border-left: 5px solid;
            transition: transform 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }

        .stat-card.purchases  { border-color: #667eea; }
        .stat-card.chargement { border-color: #28a745; }
        .stat-card.stock      { border-color: #fd7e14; }
        .stat-card.bags       { border-color: #17a2b8; }
        .stat-card.transactions { border-color: #6c757d; }
        .stat-card.percent    { border-color: #e83e8c; }

        .stat-icon {
            font-size: 2rem;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 800;
            line-height: 1.1;
        }

        .stat-unit {
            font-size: 0.85rem;
            font-weight: 500;
            color: #6c757d;
        }

        .stat-label {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #6c757d;
            margin-bottom: 6px;
        }

        /* Agribusiness info header */
        .coop-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px;
            padding: 24px 30px;
            margin-bottom: 24px;
        }

        .coop-header .badge-status {
            background: rgba(255,255,255,0.2);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.78rem;
            font-weight: 600;
        }

        /* Year breakdown table */
        .year-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            font-weight: 600;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .year-table td {
            vertical-align: middle;
            font-size: 0.9rem;
        }

        .year-table tbody tr:hover {
            background-color: #f0f2ff;
        }

        .badge-active {
            background: #d4edda;
            color: #155724;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-inactive {
            background: #f8d7da;
            color: #721c24;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .pct-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 0.78rem;
            font-weight: 700;
        }

        .pct-low    { background: #f8d7da; color: #721c24; }
        .pct-medium { background: #fff3cd; color: #856404; }
        .pct-high   { background: #d4edda; color: #155724; }

        /* Form input styling */
        .form-control-lg, .form-select-lg {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            transition: border-color 0.2s;
        }

        .form-control-lg:focus, .form-select-lg:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.2);
        }

        /* Loading spinner */
        .spinner-wrapper {
            padding: 40px;
            text-align: center;
        }

        .spinner-wrapper .spinner-border {
            width: 3rem;
            height: 3rem;
            border-width: 4px;
        }

        /* Error / empty state */
        .state-box {
            border-radius: 16px;
            padding: 40px;
            text-align: center;
        }

        .state-box.error-state {
            background: #fff5f5;
            border: 2px dashed #f87171;
            color: #7f1d1d;
        }

        .state-box.empty-state {
            background: #f8f9ff;
            border: 2px dashed #a5b4fc;
            color: #3730a3;
        }

        /* Snapshot date banner */
        .snapshot-banner {
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            border: 1.5px solid #86efac;
            border-radius: 12px;
            padding: 14px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .snapshot-banner i {
            color: #16a34a;
            font-size: 1.2rem;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="mb-4 navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-code me-2"></i>
                Tableau de bord développeur SETBC
            </a>
            <div class="collapse navbar-collapse">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('developer.dashboard') }}">
                            <i class="fas fa-arrow-left me-1"></i> Retour aux outils
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('backend.dashboard') }}">
                            <i class="fas fa-home me-1"></i> Tableau de bord principal
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('backend.auth.logout') }}">
                            <i class="fas fa-sign-out-alt me-1"></i> Déconnexion
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="px-4 container-fluid">

        <!-- Page Header -->
        <div class="text-center page-header">
            <h1>
                <i class="fas fa-history me-3"></i>
                Snapshot Tableau de Bord Coopérative
            </h1>
            <p class="mb-0" style="opacity:0.9; font-size:1.05rem;">
                Consultez l'état d'une coopérative à une date donnée — achats, chargements et stocks cumulés jusqu'à cette date.
            </p>
        </div>

        <!-- Search Form -->
        <div class="mb-5 row">
            <div class="mx-auto col-lg-8">
                <div class="developer-card">
                    <div class="mb-4">
                        <h4 class="fw-bold mb-1">
                            <i class="fas fa-search me-2" style="color:#667eea"></i>
                            Paramètres de recherche
                        </h4>
                        <p class="text-muted mb-0">Saisissez la référence de la coopérative et choisissez une date limite.</p>
                    </div>

                    <form id="snapshotForm">
                        @csrf
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label for="referenceInput" class="form-label fw-bold">
                                    Référence coopérative
                                    <small class="text-muted fw-normal">(matricule)</small>
                                </label>
                                <input
                                    type="text"
                                    class="form-control form-control-lg"
                                    id="referenceInput"
                                    name="reference"
                                    placeholder="Ex : ABC123"
                                    required
                                    autocomplete="off"
                                    style="font-family: monospace; letter-spacing: 0.05em;"
                                >
                            </div>
                            <div class="col-md-3">
                                <label for="dateFromInput" class="form-label fw-bold">
                                    Du
                                </label>
                                <input
                                    type="date"
                                    class="form-control form-control-lg"
                                    id="dateFromInput"
                                    name="date_from"
                                    max="{{ date('Y-m-d') }}"
                                    required
                                >
                            </div>
                            <div class="col-md-3">
                                <label for="dateToInput" class="form-label fw-bold">
                                    Au
                                </label>
                                <input
                                    type="date"
                                    class="form-control form-control-lg"
                                    id="dateToInput"
                                    name="date_to"
                                    max="{{ date('Y-m-d') }}"
                                    value="{{ date('Y-m-d') }}"
                                    required
                                >
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-developer btn-lg w-100" id="searchBtn">
                                    <i class="fas fa-chart-line me-2"></i>
                                    Afficher
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Results Area -->
        <div id="resultsArea"></div>

    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const form      = document.getElementById('snapshotForm');
        const searchBtn = document.getElementById('searchBtn');
        const resultsArea = document.getElementById('resultsArea');

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            loadSnapshot();
        });

        function loadSnapshot() {
            const reference = document.getElementById('referenceInput').value.trim();
            const date_from = document.getElementById('dateFromInput').value;
            const date_to   = document.getElementById('dateToInput').value;

            if (!reference || !date_from || !date_to) return;

            // Show loading
            searchBtn.disabled = true;
            searchBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Chargement...';

            resultsArea.innerHTML = `
                <div class="row">
                    <div class="mx-auto col-lg-10">
                        <div class="developer-card">
                            <div class="spinner-wrapper">
                                <div class="spinner-border" style="color:#667eea" role="status"></div>
                                <p class="mt-3 text-muted mb-0">Récupération des données en cours...</p>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            fetch('{{ route("developer.agribusiness-snapshot.data") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ reference, date_from, date_to }),
            })
            .then(res => res.json().then(data => ({ ok: res.ok, data })))
            .then(({ ok, data }) => {
                if (!ok) {
                    showError(data.error || 'Une erreur est survenue.');
                    return;
                }
                renderDashboard(data);
            })
            .catch(() => {
                showError('Erreur réseau. Veuillez réessayer.');
            })
            .finally(() => {
                searchBtn.disabled = false;
                searchBtn.innerHTML = '<i class="fas fa-chart-line me-2"></i> Afficher';
            });
        }

        function showError(message) {
            resultsArea.innerHTML = `
                <div class="row">
                    <div class="mx-auto col-lg-10">
                        <div class="state-box error-state">
                            <i class="fas fa-exclamation-circle fa-3x mb-3" style="color:#f87171"></i>
                            <h5 class="fw-bold">Erreur</h5>
                            <p class="mb-0">${escapeHtml(message)}</p>
                        </div>
                    </div>
                </div>
            `;
        }

        function renderDashboard(data) {
            const { agribusiness, date_from, date_to, stats_per_year, totals } = data;

            // Build year rows
            const yearRows = stats_per_year.map(s => {
                const pctClass = s.charged_percentage >= 100 ? 'pct-high'
                               : s.charged_percentage >= 50  ? 'pct-medium'
                               :                               'pct-low';

                const statusBadge = s.is_active
                    ? '<span class="badge-active">Active</span>'
                    : '<span class="badge-inactive">Clôturée</span>';

                return `
                    <tr>
                        <td>
                            <strong>${escapeHtml(s.speculation_name)}</strong>
                            <div class="text-muted" style="font-size:0.78rem">${escapeHtml(s.year_name)} ${statusBadge}</div>
                        </td>
                        <td class="text-end">
                            <span class="fw-bold">${fmt(s.purchase_weight_t)}</span>
                            <small class="text-muted"> T</small>
                            <div class="text-muted" style="font-size:0.75rem">${fmtInt(s.purchase_weight_kg)} kg</div>
                        </td>
                        <td class="text-end">
                            <span class="fw-bold">${fmtInt(s.total_transactions)}</span>
                            <div class="text-muted" style="font-size:0.75rem">${fmtInt(s.total_bags)} sacs</div>
                        </td>
                        <td class="text-end">
                            <span class="fw-bold">${fmt(s.chargement_weight_t)}</span>
                            <small class="text-muted"> T</small>
                            <div class="text-muted" style="font-size:0.75rem">${fmtInt(s.total_chargements)} chargement(s)</div>
                        </td>
                        <td class="text-end">
                            <span class="fw-bold">${fmt(s.actual_stock_t)}</span>
                            <small class="text-muted"> T</small>
                        </td>
                        <td class="text-center">
                            <span class="pct-badge ${pctClass}">${s.charged_percentage} %</span>
                        </td>
                    </tr>
                `;
            }).join('');

            // Global pct badge color for totals
            const totalPctClass = totals.charged_percentage >= 100 ? 'pct-high'
                                : totals.charged_percentage >= 50  ? 'pct-medium'
                                :                                    'pct-low';

            resultsArea.innerHTML = `
                <div class="row mb-4">
                    <div class="mx-auto col-lg-10">

                        <!-- Date range banner -->
                        <div class="snapshot-banner">
                            <i class="fas fa-calendar-alt"></i>
                            <div>
                                <strong>Période :</strong>
                                du <strong>${escapeHtml(date_from)}</strong>
                                au <strong>${escapeHtml(date_to)}</strong>
                                &nbsp;&mdash;&nbsp;
                                Toutes les données affichées couvrent <strong>cette période incluse</strong>.
                            </div>
                        </div>

                        <!-- Coop header -->
                        <div class="coop-header d-flex flex-wrap gap-3 align-items-center justify-content-between">
                            <div>
                                <div style="font-size:0.8rem;opacity:0.8;text-transform:uppercase;letter-spacing:0.06em">Coopérative</div>
                                <h3 class="fw-bold mb-1">${escapeHtml(agribusiness.name)}</h3>
                                ${agribusiness.sigle ? `<span style="opacity:0.85;font-size:0.9rem">${escapeHtml(agribusiness.sigle)}</span>` : ''}
                            </div>
                            <div class="d-flex flex-wrap gap-4">
                                <div>
                                    <div style="font-size:0.75rem;opacity:0.75;text-transform:uppercase">Référence</div>
                                    <div class="fw-bold" style="font-family:monospace;font-size:1.05rem">${escapeHtml(agribusiness.reference)}</div>
                                </div>
                                <div>
                                    <div style="font-size:0.75rem;opacity:0.75;text-transform:uppercase">Délégation</div>
                                    <div class="fw-bold">${escapeHtml(agribusiness.delegation)}</div>
                                </div>
                                <div>
                                    <div style="font-size:0.75rem;opacity:0.75;text-transform:uppercase">Ville</div>
                                    <div class="fw-bold">${escapeHtml(agribusiness.city)}</div>
                                </div>
                                <div>
                                    <div style="font-size:0.75rem;opacity:0.75;text-transform:uppercase">Responsable</div>
                                    <div class="fw-bold">${escapeHtml(agribusiness.manager)}</div>
                                </div>
                                <div>
                                    <span class="badge-status">${escapeHtml(agribusiness.status)}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Global KPI Cards -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="stat-card purchases">
                                    <div class="stat-label"><i class="fas fa-weight-hanging me-1"></i> Stock campagne total</div>
                                    <div class="stat-value" style="color:#667eea">${fmt(totals.purchase_weight_t)} <span class="stat-unit">T</span></div>
                                    <div class="text-muted mt-1" style="font-size:0.8rem">${fmtInt(totals.purchase_weight_kg)} kg</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card chargement">
                                    <div class="stat-label"><i class="fas fa-truck me-1"></i> Stock chargé total</div>
                                    <div class="stat-value" style="color:#28a745">${fmt(totals.chargement_weight_t)} <span class="stat-unit">T</span></div>
                                    <div class="text-muted mt-1" style="font-size:0.8rem">${fmtInt(totals.chargement_weight_kg)} kg &bull; ${fmtInt(totals.total_chargements)} chargement(s)</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card stock">
                                    <div class="stat-label"><i class="fas fa-warehouse me-1"></i> Stock réel restant</div>
                                    <div class="stat-value" style="color:#fd7e14">${fmt(totals.actual_stock_t)} <span class="stat-unit">T</span></div>
                                    <div class="text-muted mt-1" style="font-size:0.8rem">${fmtInt(totals.actual_stock_kg)} kg</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card transactions">
                                    <div class="stat-label"><i class="fas fa-receipt me-1"></i> Nombre de transactions</div>
                                    <div class="stat-value" style="color:#6c757d">${fmtInt(totals.total_transactions)}</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card bags">
                                    <div class="stat-label"><i class="fas fa-shopping-bag me-1"></i> Nombre de sacs</div>
                                    <div class="stat-value" style="color:#17a2b8">${fmtInt(totals.total_bags)}</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card percent">
                                    <div class="stat-label"><i class="fas fa-percentage me-1"></i> Taux de chargement</div>
                                    <div class="stat-value" style="color:#e83e8c">
                                        ${totals.charged_percentage} <span class="stat-unit">%</span>
                                    </div>
                                    <div class="mt-1">
                                        <div class="progress" style="height:6px;border-radius:4px">
                                            <div class="progress-bar" role="progressbar"
                                                style="width:${Math.min(totals.charged_percentage, 100)}%;background:linear-gradient(135deg,#667eea,#764ba2)">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Breakdown per year/speculation -->
                        <div class="developer-card">
                            <h5 class="fw-bold mb-4">
                                <i class="fas fa-table me-2" style="color:#667eea"></i>
                                Détail par campagne et produit
                            </h5>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle year-table">
                                    <thead>
                                        <tr>
                                            <th>Campagne / Produit</th>
                                            <th class="text-end">Stock acheté</th>
                                            <th class="text-end">Transactions</th>
                                            <th class="text-end">Chargé</th>
                                            <th class="text-end">Stock réel</th>
                                            <th class="text-center">Taux</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${yearRows || '<tr><td colspan="6" class="text-center text-muted py-4">Aucune donnée pour cette coopérative.</td></tr>'}
                                    </tbody>
                                    <tfoot>
                                        <tr style="background:#f8f9ff; font-weight:700; border-top:2px solid #e0e4f7">
                                            <td><i class="fas fa-sigma me-1" style="color:#667eea"></i> Total toutes campagnes</td>
                                            <td class="text-end">
                                                ${fmt(totals.purchase_weight_t)} T
                                                <div class="text-muted" style="font-size:0.75rem;font-weight:400">${fmtInt(totals.purchase_weight_kg)} kg</div>
                                            </td>
                                            <td class="text-end">
                                                ${fmtInt(totals.total_transactions)}
                                                <div class="text-muted" style="font-size:0.75rem;font-weight:400">${fmtInt(totals.total_bags)} sacs</div>
                                            </td>
                                            <td class="text-end">
                                                ${fmt(totals.chargement_weight_t)} T
                                                <div class="text-muted" style="font-size:0.75rem;font-weight:400">${fmtInt(totals.total_chargements)} chargement(s)</div>
                                            </td>
                                            <td class="text-end">
                                                ${fmt(totals.actual_stock_t)} T
                                            </td>
                                            <td class="text-center">
                                                <span class="pct-badge ${totalPctClass}">${totals.charged_percentage} %</span>
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                    </div>
                </div>
            `;
        }

        /* Helpers */
        function fmt(n) {
            return Number(n).toLocaleString('fr-FR', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
        }

        function fmtInt(n) {
            return Number(n).toLocaleString('fr-FR');
        }

        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
    </script>
</body>
</html>
