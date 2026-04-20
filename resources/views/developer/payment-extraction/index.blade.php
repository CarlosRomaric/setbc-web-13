<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Extraction des Paiements en Attente | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
            --danger-color: #dc3545;
            --success-color: #198754;
            --warning-color: #ffc107;
        }

        body {
            background: linear-gradient(135deg, #667eea  0%, #764ba2  100%);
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

        .btn-export {
            background: linear-gradient(135deg, #667eea  0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-export:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(30, 60, 114, 0.4);
        }

        .btn-check:checked + .btn-outline-primary {
            background: linear-gradient(135deg, #667eea  0%, #764ba2 100%);
            color: white;
            border-color: #667eea ;
        }

        .alert-info {
            background: white;
            border-left: 4px solid #667eea ;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .loading-spinner {
            display: none;
        }

        .loading-spinner.active {
            display: inline-block;
        }

        .stats-badge {
            display: inline-block;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 600;
            margin: 0.25rem;
        }

        .badge-type {
            background-color: #e3f2fd;
            color: #1976d2;
        }

        .badge-cooperative {
            background-color: #f3e5f5;
            color: #7b1fa2;
        }

        .badge-delegation {
            background-color: #e8f5e9;
            color: #388e3c;
        }

        .badge-date {
            background-color: #fff3e0;
            color: #e65100;
        }

         .stat-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }

        .stat-icon {
            font-size: 3rem;
            margin-bottom: 15px;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #6c757d;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="mb-4 navbar navbar-expand-lg navbar-dark">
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

    <div class="px-4 container-fluid">
        <!-- Page Header -->
        <div class="text-center page-header">
            <h1>
                <i class="fas fa-money-bill-wave me-3"></i>
                Extraction des Paiements en Attente
            </h1>
            <p>Extrayez la liste des achats (Purchases) ayant le statut <strong>IMPAYE</strong></p>
        </div>

        <!-- STATISTIQUES GLOBALES -->
        <div class="mb-4 row justify-content-center">
            <div class="mb-3 col-md-4 mb-md-0">
                <div class="text-center stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-receipt text-danger"></i>
                    </div>
                    <div class="stat-number" id="totalCount">{{ number_format($stats->total_count, 0, ',', ' ') }}</div>
                    <div class="stat-label">Nombre total de paiements en attente</div>
                    <div class="mt-2 progress-bar-custom">
                        <div class="progress-fill bg-danger" style="width: 100%"></div>
                    </div>
                </div>
            </div>
            <div class="mb-3 col-md-4 mb-md-0">
                <div class="text-center stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-coins text-warning"></i>
                    </div>
                    <div class="stat-number">{{ number_format($stats->total_amount, 0, ',', ' ') }} <small style="font-size: 0.9rem;">FCFA</small></div>
                    <div class="stat-label">Montant total des paiements en attente</div>
                    <div class="mt-2 progress-bar-custom">
                        <div class="progress-fill bg-warning" style="width: 100%"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Info Box -->
        <div class="mb-4 row justify-content-center">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-3">
                        <i class="fas fa-info-circle me-2" style="color: #667eea ;"></i>
                        Informations sur l'extraction
                    </h4>
                    <p class="mb-2">
                        Cet outil vous permet d'extraire la liste des paiements en attente (Status = IMPAYE) avec les informations suivantes :
                    </p>
                    <ul class="mb-0">
                        <li>Références (SETBC et Synchro)</li>
                        <li>Informations Producteur (ID, Nom, Prénom, Téléphone)</li>
                        <li>Coopérative et Délégation liées</li>
                        <li>Détails financiers (Montant, Poids total)</li>
                        <li>Dates et Campagne</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Formulaire de filtrage -->
        <div class="mb-4 row justify-content-center">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-filter me-2" style="color: #667eea ;"></i>
                        Filtres d'extraction
                    </h4>
                    <form id="extractionForm" action="{{ route('developer.payment-extraction.export') }}" method="POST">
                        @csrf

                        <!-- Type d'extraction -->
                        <div class="mb-4 row">
                            <div class="col-md-12">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-list me-1"></i>
                                    Type d'extraction
                                </label>
                                <div class="btn-group w-100" role="group">
                                    <input type="radio" class="btn-check" name="extraction_type"
                                           id="typeAll" value="all" checked>
                                    <label class="btn btn-outline-primary" for="typeAll">
                                        <i class="fas fa-globe me-1"></i>
                                        Tous les paiements
                                    </label>

                                    <input type="radio" class="btn-check" name="extraction_type"
                                           id="typeCooperative" value="cooperative">
                                    <label class="btn btn-outline-primary" for="typeCooperative">
                                        <i class="fas fa-building me-1"></i>
                                        Par coopérative
                                    </label>

                                    <input type="radio" class="btn-check" name="extraction_type"
                                           id="typeDelegation" value="delegation">
                                    <label class="btn btn-outline-primary" for="typeDelegation">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        Par délégation
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Filtres de date -->
                        <div class="mb-4 row">
                            <div class="col-md-6">
                                <label for="start_date" class="form-label fw-bold">
                                    <i class="fas fa-calendar-alt me-1"></i>
                                    Date de début
                                </label>
                                <input type="date" name="start_date" id="start_date" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label for="end_date" class="form-label fw-bold">
                                    <i class="fas fa-calendar-alt me-1"></i>
                                    Date de fin
                                </label>
                                <input type="date" name="end_date" id="end_date" class="form-control">
                            </div>
                        </div>

                        <!-- Filtre: Coopérative -->
                        <div id="cooperativeField" style="display: none;">
                            <div class="mb-3 row">
                                <div class="col-md-12">
                                    <label for="agribusiness_id" class="form-label fw-bold">
                                        <i class="fas fa-building me-1"></i>
                                        Coopérative
                                    </label>
                                    <select name="agribusiness_id" id="agribusiness_id" class="form-select select2-cooperative">
                                        <option value="">Sélectionner une coopérative</option>
                                        @foreach($agribusinesses as $agribusiness)
                                            <option value="{{ $agribusiness->id }}">
                                                {{ $agribusiness->name }} ({{ $agribusiness->reference }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Filtre: Délégation -->
                        <div id="delegationField" style="display: none;">
                            <div class="mb-3 row">
                                <div class="col-md-12">
                                    <label for="delegation_id" class="form-label fw-bold">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        Délégation Régionale
                                    </label>
                                    <select name="delegation_id" id="delegation_id" class="form-select select2-delegation">
                                        <option value="">Sélectionner une délégation</option>
                                        @foreach($delegations as $delegation)
                                            <option value="{{ $delegation->id }}">
                                                {{ $delegation->delegation_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Format d'export -->
                        <div class="mb-3 row">
                            <div class="col-md-12">
                                <label for="export_format" class="form-label fw-bold">
                                    <i class="fas fa-file me-1"></i>
                                    Format d'export
                                </label>
                                <select name="export_format" id="export_format" class="form-select">
                                    <option value="csv">CSV (recommandé)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Bouton d'export -->
                        <div class="mt-4 row">
                            <div class="text-center col-12">
                                <button type="submit" class="px-5 btn btn-export btn-lg" id="btnExport">
                                    <span class="loading-spinner spinner-border spinner-border-sm me-2" role="status" id="loadingSpinner"></span>
                                    <i class="fas fa-download me-2" id="btnIcon"></i>
                                    <span id="btnText">Exporter les paiements impayés</span>
                                </button>
                                <div class="mt-2">
                                    <small class="text-muted">
                                        <i class="fas fa-info-circle me-1"></i>
                                        Limite : 50 000 enregistrements par export
                                    </small>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Colonnes exportées -->
        <div class="mb-4 row justify-content-center">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-3" data-bs-toggle="collapse" data-bs-target="#columnsInfo" style="cursor: pointer;">
                        <i class="fas fa-table me-2" style="color: #667eea ;"></i>
                        Colonnes exportées
                        <i class="fas fa-chevron-down float-end"></i>
                    </h4>
                    <div id="columnsInfo" class="collapse show">
                        <div class="row">
                            <div class="mb-3 col-md-6">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-file-invoice me-1"></i>
                                    Références & Dates
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>Référence SETBC</code></li>

                                    <li><code>Date Création</code></li>
                                    <li><code>Campagne</code></li>
                                </ul>
                            </div>
                            <div class="mb-3 col-md-6">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-user me-1"></i>
                                    Producteur & Coopérative
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>Producteur (ID, Nom, Prénom, Tél)</code></li>
                                    <li><code>Coopérative (Nom, Sigle)</code></li>
                                    <li><code>Délégation</code></li>
                                </ul>
                            </div>
                        </div>
                        <div class="mt-2 row">
                            <div class="col-md-12">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-money-bill me-1"></i>
                                    Détails Paiement
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>Montant (FCFA)</code></li>
                                    <li><code>Poids Total (kg)</code></li>
                                    <li><code>Statut</code> (IMPAYE)</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filtres actifs -->
        <div class="mb-4 row justify-content-center" id="activeFiltersCard">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-3">
                        <i class="fas fa-tags me-2" style="color: #667eea ;"></i>
                        Filtres actifs
                    </h4>
                    <div id="activeFiltersContent" class="text-center">
                        <p class="mb-0 text-muted">
                            <i class="fas fa-info-circle me-2"></i>
                            Aucun filtre sélectionné
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="py-4 mt-5 text-center text-white">
        <div class="container">
            <small class="opacity-75">
                © {{ date('Y') }} SETBC - Outil d'extraction des Paiements en Attente
            </small>
        </div>
    </footer>

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Custom JS -->
    <script>
        $(document).ready(function() {
            $('.select2-cooperative, .select2-delegation').select2({
                theme: 'bootstrap-5',
                placeholder: "Sélectionner une option",
                allowClear: true,
                width: '100%'
            });

            const form = document.getElementById('extractionForm');
            const btnExport = document.getElementById('btnExport');
            const loadingSpinner = document.getElementById('loadingSpinner');
            const btnIcon = document.getElementById('btnIcon');
            const btnText = document.getElementById('btnText');

            $('input[name="extraction_type"]').on('change', function() {
                const cooperativeField = document.getElementById('cooperativeField');
                const delegationField = document.getElementById('delegationField');
                const val = $(this).val();

                cooperativeField.style.display = 'none';
                delegationField.style.display = 'none';

                if (val === 'cooperative') {
                    cooperativeField.style.display = 'block';
                } else if (val === 'delegation') {
                    delegationField.style.display = 'block';
                }

                updateActiveFilters();
            });

            $('#start_date, #end_date, .select2-cooperative, .select2-delegation').on('change', function() {
                updateActiveFilters();
            });

            form.addEventListener('submit', function(e) {
                e.preventDefault();

                btnExport.disabled = true;
                loadingSpinner.classList.add('active');
                btnIcon.style.display = 'none';
                btnText.textContent = 'Extraction en cours...';

                const formData = new FormData(form);

                fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                })
                .then(response => {
                    if (response.ok) return response.json();
                    return response.json().then(data => { throw new Error(data.error || 'Erreur lors de l\'extraction'); });
                })
                .then(data => {
                    if (data.success && data.filename) {
                        const downloadUrl = "{{ route('developer.payment-extraction.download', '') }}/" + data.filename;
                        window.location.href = downloadUrl;

                        resetButton();
                        btnText.textContent = '✓ Export réussi !';
                        setTimeout(() => resetButton(), 3000);
                    } else {
                        throw new Error(data.error || 'Une erreur est survenue');
                    }
                })
                .catch(error => {
                    alert('Erreur : ' + error.message);
                    resetButton();
                });
            });

            function resetButton() {
                btnExport.disabled = false;
                loadingSpinner.classList.remove('active');
                btnIcon.style.display = 'inline-block';
                btnText.textContent = 'Exporter les paiements impayés';
            }

            function updateActiveFilters() {
                const extractionType = document.querySelector('input[name="extraction_type"]:checked');
                const agribusiness = document.getElementById('agribusiness_id');
                const delegation = document.getElementById('delegation_id');
                const startDate = document.getElementById('start_date').value;
                const endDate = document.getElementById('end_date').value;

                const filters = [];

                if (extractionType) {
                    let typeText = 'Tous';
                    if (extractionType.value === 'cooperative') typeText = 'Par coopérative';
                    if (extractionType.value === 'delegation') typeText = 'Par délégation';
                    filters.push({ label: 'Type', value: typeText, class: 'badge-type' });
                }

                if (extractionType && extractionType.value === 'cooperative' && agribusiness.value) {
                    filters.push({ label: 'Coop', value: agribusiness.options[agribusiness.selectedIndex].text, class: 'badge-cooperative' });
                }

                if (extractionType && extractionType.value === 'delegation' && delegation.value) {
                    filters.push({ label: 'Délég.', value: delegation.options[delegation.selectedIndex].text, class: 'badge-delegation' });
                }

                if (startDate) filters.push({ label: 'Début', value: startDate, class: 'badge-date' });
                if (endDate) filters.push({ label: 'Fin', value: endDate, class: 'badge-date' });

                const content = document.getElementById('activeFiltersContent');
                if (filters.length > 0) {
                    content.innerHTML = filters.map(f => `<span class="stats-badge ${f.class}"><strong>${f.label}:</strong> ${f.value}</span>`).join('');
                } else {
                    content.innerHTML = '<p class="mb-0 text-muted"><i class="fas fa-info-circle me-2"></i>Aucun filtre sélectionné</p>';
                }
            }
        });
    </script>
</body>
</html>
