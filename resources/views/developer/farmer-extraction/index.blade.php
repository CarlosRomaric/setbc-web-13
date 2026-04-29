<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Extraction des Producteurs Pré-enregistrés | SETBC</title>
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

        .btn-export {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-export:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }

        .btn-check:checked + .btn-outline-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: #667eea;
        }

        .alert-info {
            background: white;
            border-left: 4px solid #667eea;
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

        .badge-period {
            background-color: #ede7f6;
            color: #4527a0;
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
                <i class="fas fa-users me-3"></i>
                Extraction des Producteurs Pré-enregistrés
            </h1>
            <p>Extrayez la liste des producteurs pré-enregistrés (KYC = -2) avec leurs informations</p>
        </div>

        <!-- Alert Messages -->
        @if(session('success'))
            <div class="mb-4 row justify-content-center">
                <div class="col-lg-8">
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                </div>
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 row justify-content-center">
                <div class="col-lg-8">
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Erreur :</strong>
                        <ul class="mt-2 mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                </div>
            </div>
        @endif

        <!-- Info Box -->
        <div class="mb-4 row justify-content-center">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-3">
                        <i class="fas fa-info-circle me-2" style="color: #667eea;"></i>
                        Informations sur l'extraction
                    </h4>
                    <p class="mb-2">
                        Cet outil vous permet d'extraire la liste des producteurs pré-enregistrés (KYC = -2) avec les informations suivantes :
                    </p>
                    <ul class="mb-0">
                        <li>Identifiant et informations personnelles (nom, prénom, civilité)</li>
                        <li>Coordonnées (téléphone principal et secondaires)</li>
                        <li>Localisation (sous-préfecture, lieu de naissance, résidence, délégation, département)</li>
                        <li>Coopérative liée (nom et référence)</li>
                        <li>Date de naissance et dates d'enregistrement</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Formulaire de filtrage -->
        <div class="mb-4 row justify-content-center">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-filter me-2" style="color: #667eea;"></i>
                        Filtres d'extraction
                    </h4>
                    <form id="extractionForm" action="{{ route('developer.farmer-extraction.export') }}" method="POST">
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
                                        Tous les producteurs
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

                        <!-- Filtre: Coopérative (affiché seulement si type = cooperative) -->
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
                                    <small class="form-text text-muted">
                                        Filtrer les producteurs par coopérative
                                    </small>
                                </div>
                            </div>
                        </div>

                        <!-- Filtre: Délégation (affiché seulement si type = delegation) -->
                        <div id="delegationField" style="display: none;">
                            <div class="mb-3 row">
                                <div class="col-md-12">
                                    <label for="delegation_id" class="form-label fw-bold">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        Délégation Régionale
                                    </label>
                                    <select name="delegation_id" id="delegation_id" class="form-select">
                                        <option value="">Sélectionner une délégation</option>
                                        @foreach($delegations as $delegation)
                                            <option value="{{ $delegation->id }}">
                                                {{ $delegation->delegation_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="form-text text-muted">
                                        Filtrer les producteurs par délégation régionale
                                    </small>
                                </div>
                            </div>
                        </div>

                        <!-- Filtre par période -->
                        <div class="mb-4 row">
                            <div class="col-md-12">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-calendar-alt me-1"></i>
                                    Filtre par période (date d'enregistrement)
                                </label>
                                <div class="btn-group w-100" role="group">
                                    <input type="radio" class="btn-check" name="period_filter"
                                           id="periodAll" value="all" checked>
                                    <label class="btn btn-outline-primary" for="periodAll">
                                        <i class="fas fa-infinity me-1"></i>
                                        Toutes les dates
                                    </label>

                                    <input type="radio" class="btn-check" name="period_filter"
                                           id="periodOn" value="period">
                                    <label class="btn btn-outline-primary" for="periodOn">
                                        <i class="fas fa-calendar me-1"></i>
                                        Par période
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Champs date (affichés seulement si period_filter = period) -->
                        <div id="periodFields" style="display: none;">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="start_date" class="form-label fw-bold">
                                        <i class="fas fa-calendar me-1"></i>
                                        Date de début
                                    </label>
                                    <input type="date" name="start_date" id="start_date"
                                           class="form-control">
                                    <small class="form-text text-muted">
                                        Date d'enregistrement du producteur
                                    </small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="end_date" class="form-label fw-bold">
                                        <i class="fas fa-calendar me-1"></i>
                                        Date de fin
                                    </label>
                                    <input type="date" name="end_date" id="end_date"
                                           class="form-control">
                                    <small class="form-text text-muted">
                                        Date d'enregistrement du producteur
                                    </small>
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
                                <small class="form-text text-muted">
                                    Format du fichier généré (compatible Excel)
                                </small>
                            </div>
                        </div>

                        <!-- Bouton d'export -->
                        <div class="mt-4 row">
                            <div class="text-center col-12">
                                <button type="submit" class="px-5 btn btn-export btn-lg" id="btnExport">
                                    <span class="loading-spinner spinner-border spinner-border-sm me-2" role="status" id="loadingSpinner"></span>
                                    <i class="fas fa-download me-2" id="btnIcon"></i>
                                    <span id="btnText">Exporter les données</span>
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
                        <i class="fas fa-table me-2" style="color: #667eea;"></i>
                        Colonnes exportées
                        <i class="fas fa-chevron-down float-end"></i>
                    </h4>
                    <div id="columnsInfo" class="collapse show">
                        <div class="row">
                            <div class="mb-3 col-md-6">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-user me-1"></i>
                                    Informations Producteur
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>nom</code> - Nom</li>
                                    <li><code>prénom</code> - Prénom</li>
                                    <li><code>civilité</code> - Civilité</li>
                                    <li><code>téléphone</code> - Téléphone principal</li>
                                    <li><code>date de naissance</code> - Date de naissance</li>
                                </ul>
                            </div>
                            <div class="mb-3 col-md-6">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-map-marker-alt me-1"></i>
                                    Localisation & Coopérative
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>sous-préfecture</code> - Sous-préfecture</li>
                                    <li><code>lieu de naissance</code> - Lieu de naissance</li>
                                    <li><code>lieu de résidence</code> - Lieu de résidence</li>
                                    <li><code>délégation</code> - Délégation</li>
                                    <li><code>département</code> - Département</li>
                                    <li><code>coopérative</code> - Nom coopérative</li>
                                    <li><code>sigle</code> - Sigle coopérative</li>
                                </ul>
                            </div>
                        </div>
                        <div class="mt-2 row">
                            <div class="col-md-12">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-clock me-1"></i>
                                    Dates
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>date de création</code> - Date de création</li>
                                    <li><code>date de modification</code> - Date de dernière modification</li>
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
                        <i class="fas fa-tags me-2" style="color: #667eea;"></i>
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
                © {{ date('Y') }} SETBC - Outil d'extraction des Producteurs Pré-enregistrés
            </small>
        </div>
    </footer>

    <!-- jQuery (nécessaire pour Select2) -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Custom JS -->
    <script>
        $(document).ready(function() {
            // Initialisation de Select2 pour les coopératives
            $('.select2-cooperative').select2({
                theme: 'bootstrap-5',
                placeholder: "Rechercher une coopérative...",
                allowClear: true,
                width: '100%'
            });

            // Initialisation de Select2 pour les délégations
            $('#delegation_id').select2({
                theme: 'bootstrap-5',
                placeholder: "Sélectionner une délégation",
                allowClear: true,
                width: '100%'
            });

            const form = document.getElementById('extractionForm');
            const btnExport = document.getElementById('btnExport');
            const loadingSpinner = document.getElementById('loadingSpinner');
            const btnIcon = document.getElementById('btnIcon');
            const btnText = document.getElementById('btnText');

            // Afficher/masquer les champs selon le type d'extraction
            $('input[name="extraction_type"]').on('change', function() {
                const cooperativeField = document.getElementById('cooperativeField');
                const delegationField = document.getElementById('delegationField');
                const val = $(this).val();

                // Cacher tous les champs
                cooperativeField.style.display = 'none';
                delegationField.style.display = 'none';

                // Afficher le champ correspondant
                if (val === 'cooperative') {
                    cooperativeField.style.display = 'block';
                } else if (val === 'delegation') {
                    delegationField.style.display = 'block';
                }

                updateActiveFilters();
            });

            // Afficher/masquer les champs date selon le filtre de période
            $('input[name="period_filter"]').on('change', function() {
                const periodFields = document.getElementById('periodFields');
                periodFields.style.display = $(this).val() === 'period' ? 'block' : 'none';
                updateActiveFilters();
            });

            // Mettre à jour les filtres actifs quand les dates changent
            ['start_date', 'end_date'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.addEventListener('change', updateActiveFilters);
            });

            // Réinitialiser le bouton au chargement
            resetButton();

            // Gestion de la soumission du formulaire via AJAX
            form.addEventListener('submit', function(e) {
                e.preventDefault();

                // Afficher le chargement
                btnExport.disabled = true;
                loadingSpinner.classList.add('active');
                btnIcon.style.display = 'none';
                btnText.textContent = 'Export en cours...';

                // Récupérer les données du formulaire
                const formData = new FormData(form);

                // Envoyer la requête AJAX
                fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                })
                .then(response => {
                    if (response.ok) {
                        return response.json();
                    }
                    // Pour 422 et 500, on essaie de lire le message d'erreur du serveur
                    return response.json()
                        .catch(() => ({ error: 'Erreur lors de l\'export' }))
                        .then(data => {
                            throw new Error(data.error || data.message || 'Erreur lors de l\'export');
                        });
                })
                .then(data => {
                    if (data.success && data.filename) {
                        // Télécharger le fichier
                        const downloadUrl = "{{ route('developer.farmer-extraction.download', '') }}/" + data.filename;
                        window.location.href = downloadUrl;

                        // Réinitialiser le bouton
                        resetButton();
                        btnText.textContent = '✓ Export réussi !';

                        // Réinitialiser après 3 secondes
                        setTimeout(() => {
                            resetButton();
                        }, 3000);
                    } else if (data.error) {
                        alert('Erreur : ' + data.error);
                        resetButton();
                    } else {
                        resetButton();
                    }
                })
                .catch(error => {
                    alert('Erreur : ' + error.message);
                    resetButton();
                });
            });

            // Fonction pour réinitialiser le bouton
            function resetButton() {
                btnExport.disabled = false;
                loadingSpinner.classList.remove('active');
                btnIcon.style.display = 'inline-block';
                btnText.textContent = 'Exporter les données';
            }

            // Mettre à jour les filtres actifs lors des changements sur Select2
            $('.select2-cooperative, #delegation_id').on('change', function() {
                updateActiveFilters();
            });

            function updateActiveFilters() {
                const extractionType = document.querySelector('input[name="extraction_type"]:checked');
                const agribusiness = document.getElementById('agribusiness_id');
                const delegation = document.getElementById('delegation_id');

                const filters = [];

                if (extractionType) {
                    let typeText = 'Tous les producteurs';
                    if (extractionType.value === 'cooperative') typeText = 'Par coopérative';
                    if (extractionType.value === 'delegation') typeText = 'Par délégation';
                    filters.push({
                        label: 'Type',
                        value: typeText,
                        class: 'badge-type'
                    });
                }

                if (extractionType && extractionType.value === 'cooperative' && agribusiness.value) {
                    filters.push({
                        label: 'Coopérative',
                        value: agribusiness.options[agribusiness.selectedIndex].text,
                        class: 'badge-cooperative'
                    });
                }

                if (extractionType && extractionType.value === 'delegation' && delegation.value) {
                    filters.push({
                        label: 'Délégation',
                        value: delegation.options[delegation.selectedIndex].text,
                        class: 'badge-delegation'
                    });
                }

                // Filtre période
                const periodFilter = document.querySelector('input[name="period_filter"]:checked');
                const startDate = document.getElementById('start_date');
                const endDate = document.getElementById('end_date');
                if (periodFilter && periodFilter.value === 'period' && startDate.value && endDate.value) {
                    filters.push({
                        label: 'Période',
                        value: `${startDate.value} → ${endDate.value}`,
                        class: 'badge-period'
                    });
                }

                const activeFiltersContent = document.getElementById('activeFiltersContent');

                if (filters.length > 0) {
                    let html = '<div class="text-center">';
                    filters.forEach(filter => {
                        html += `<span class="stats-badge ${filter.class}">
                            <strong>${filter.label}:</strong> ${filter.value}
                        </span>`;
                    });
                    html += '</div>';
                    activeFiltersContent.innerHTML = html;
                } else {
                    activeFiltersContent.innerHTML = `
                        <p class="mb-0 text-muted">
                            <i class="fas fa-info-circle me-2"></i>
                            Aucun filtre sélectionné
                        </p>
                    `;
                }
            }
        });
    </script>
</body>
</html>
