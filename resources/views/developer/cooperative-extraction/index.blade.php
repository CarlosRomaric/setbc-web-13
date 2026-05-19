<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Extraction des Coopératives | SETBC</title>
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

        .badge-delegation {
            background-color: #f3e5f5;
            color: #7b1fa2;
        }

        .badge-period {
            background-color: #e8f5e9;
            color: #388e3c;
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
                <i class="fas fa-building me-3"></i>
                Extraction des Coopératives
            </h1>
            <p>Extrayez la liste des coopératives avec leurs statistiques (producteurs, achats, montants)</p>
        </div>

        <!-- Alert Messages -->
        @if(session('success'))
            <div class="row justify-content-center mb-4">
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
            <div class="row justify-content-center mb-4">
                <div class="col-lg-8">
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Erreur :</strong>
                        <ul class="mb-0 mt-2">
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
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-3">
                        <i class="fas fa-info-circle me-2" style="color: #667eea;"></i>
                        Informations sur l'extraction
                    </h4>
                    <p class="mb-2">
                        Cet outil vous permet d'extraire la liste des coopératives (agribusiness) avec les informations suivantes :
                    </p>
                    <ul class="mb-0">
                        <li>Informations générales (nom, sigle, référence)</li>
                        <li>Contact (email, téléphone)</li>
                        <li>Localisation (département)</li>
                        <li>Responsable (manager)</li>
                        <li>Identifiant point de vente (pos_id)</li>
                        <li>Statut et dates (création, modification)</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Formulaire de filtrage -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-4">
                        <i class="fas fa-filter me-2" style="color: #667eea;"></i>
                        Filtres d'extraction
                    </h4>
                    <form id="extractionForm" action="{{ route('developer.cooperative-extraction.export') }}" method="POST">
                        @csrf

                        <!-- Type d'extraction -->
                        <div class="row mb-4">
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
                                        Toutes les coopératives
                                    </label>

                                    <input type="radio" class="btn-check" name="extraction_type"
                                           id="typePeriod" value="period">
                                    <label class="btn btn-outline-primary" for="typePeriod">
                                        <i class="fas fa-calendar-alt me-1"></i>
                                        Par période
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Période (affiché seulement si type = period) -->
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
                                        Date de création de la coopérative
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
                                        Date de création de la coopérative
                                    </small>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <!-- Filtre: Délégation -->
                            <div class="col-md-6 mb-3">
                                <label for="delegation_id" class="form-label fw-bold">
                                    <i class="fas fa-map-marker-alt me-1"></i>
                                    Délégation Régionale (optionnel)
                                </label>
                                <select name="delegation_id" id="delegation_id" class="form-select">
                                    <option value="">Toutes les délégations</option>
                                    @foreach($delegations as $delegation)
                                        <option value="{{ $delegation->id }}">
                                            {{ $delegation->delegation_name }}
                                        </option>
                                    @endforeach
                                </select>
                                <small class="form-text text-muted">
                                    Filtrer les coopératives par délégation régionale
                                </small>
                            </div>

                            <!-- Format d'export -->
                            <div class="col-md-6 mb-3">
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
                        <div class="row mt-4">
                            <div class="col-12 text-center">
                                <button type="submit" class="btn btn-export btn-lg px-5" id="btnExport">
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
        <div class="row justify-content-center mb-4">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-3" data-bs-toggle="collapse" data-bs-target="#columnsInfo" style="cursor: pointer;">
                        <i class="fas fa-table me-2" style="color: #667eea;"></i>
                        Colonnes exportées
                        <i class="fas fa-chevron-down float-end"></i>
                    </h4>
                    <div id="columnsInfo" class="collapse show">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-building me-1"></i>
                                    Informations Coopérative
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>name</code> - Nom de la coopérative</li>
                                    <li><code>reference</code> - Référence unique</li>
                                    <li><code>sigle</code> - Sigle</li>
                                    <li><code>email</code> - Adresse email</li>
                                    <li><code>created_year</code> - Année de création</li>
                                    <li><code>departement</code> - Département</li>
                                </ul>
                            </div>
                            <div class="col-md-6 mb-3">
                                <h6 class="text-primary fw-bold">
                                    <i class="fas fa-phone me-1"></i>
                                    Contact & Dates
                                </h6>
                                <ul class="list-unstyled">
                                    <li><code>phone</code> - Téléphone</li>
                                    <li><code>manager</code> - Responsable</li>
                                    <li><code>pos_id</code> - ID Point de vente</li>
                                    <li><code>status</code> - Statut (1=actif)</li>
                                    <li><code>created_at</code> - Date de création</li>
                                    <li><code>updated_at</code> - Date de dernière modification</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filtres actifs -->
        <div class="row justify-content-center mb-4" id="activeFiltersCard">
            <div class="col-lg-8">
                <div class="main-card">
                    <h4 class="mb-3">
                        <i class="fas fa-tags me-2" style="color: #667eea;"></i>
                        Filtres actifs
                    </h4>
                    <div id="activeFiltersContent" class="text-center">
                        <p class="text-muted mb-0">
                            <i class="fas fa-info-circle me-2"></i>
                            Aucun filtre sélectionné
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="text-white text-center py-4 mt-5">
        <div class="container">
            <small class="opacity-75">
                © {{ date('Y') }} SETBC - Outil d'extraction des Coopératives
            </small>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Custom JS -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('extractionForm');
            const btnExport = document.getElementById('btnExport');
            const loadingSpinner = document.getElementById('loadingSpinner');
            const btnIcon = document.getElementById('btnIcon');
            const btnText = document.getElementById('btnText');

            // Afficher/masquer les champs de période
            document.querySelectorAll('input[name="extraction_type"]').forEach(radio => {
                radio.addEventListener('change', function() {
                    const periodFields = document.getElementById('periodFields');
                    if (this.value === 'period') {
                        periodFields.style.display = 'block';
                    } else {
                        periodFields.style.display = 'none';
                    }
                    updateActiveFilters();
                });
            });

            // Réinitialiser le bouton au chargement de la page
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
                .then(async response => {
                    let data;
                    try {
                        data = await response.json();
                    } catch (e) {
                        throw new Error('Réponse serveur invalide (statut ' + response.status + ')');
                    }
                    if (!response.ok) {
                        throw new Error(data.error || ('Erreur lors de l\'export (statut ' + response.status + ')'));
                    }
                    return data;
                })
                .then(data => {
                    if (data.success && data.filename) {
                        // Télécharger le fichier
                        const downloadUrl = "{{ route('developer.cooperative-extraction.download', '') }}/" + data.filename;
                        window.location.href = downloadUrl;

                        // Réinitialiser le bouton
                        resetButton();
                        btnText.textContent = '✓ Export réussi !';

                        // Réinitialiser après 3 secondes
                        setTimeout(() => {
                            resetButton();
                        }, 3000);
                    } else if (data.error) {
                        // Afficher l'erreur et réinitialiser
                        alert('Erreur : ' + data.error);
                        resetButton();
                    } else {
                        resetButton();
                        window.location.reload();
                    }
                })
                .catch(error => {
                    // Afficher l'erreur et réinitialiser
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

            // Afficher les filtres actifs quand on change les valeurs
            const selects = form.querySelectorAll('select');
            const radios = form.querySelectorAll('input[type="radio"]');
            
            selects.forEach(select => {
                select.addEventListener('change', updateActiveFilters);
            });

            function updateActiveFilters() {
                const extractionType = document.querySelector('input[name="extraction_type"]:checked');
                const delegation = document.getElementById('delegation_id');
                const startDate = document.getElementById('start_date');
                const endDate = document.getElementById('end_date');

                const filters = [];

                // Type d'extraction
                if (extractionType) {
                    const typeText = extractionType.value === 'all' ? 'Toutes les coopératives' : 'Par période';
                    filters.push({
                        label: 'Type',
                        value: typeText,
                        class: 'badge-type'
                    });
                }

                // Période
                if (extractionType && extractionType.value === 'period' && startDate.value && endDate.value) {
                    filters.push({
                        label: 'Période',
                        value: `${startDate.value} → ${endDate.value}`,
                        class: 'badge-period'
                    });
                }

                // Délégation
                if (delegation.value) {
                    filters.push({
                        label: 'Délégation',
                        value: delegation.options[delegation.selectedIndex].text,
                        class: 'badge-delegation'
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
                        <p class="text-muted mb-0">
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
