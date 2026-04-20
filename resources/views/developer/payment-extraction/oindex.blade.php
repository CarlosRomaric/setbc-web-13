<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Extraction des paiements en attente | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- DataTables CSS -->
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">

    <style>
        :root {
            --primary-color: #2c5aa0;
            --secondary-color: #f8f9fa;
            --success-color: #198754;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #0dcaf0;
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

        .page-header {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            color: white;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 10px;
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

        .extraction-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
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
            opacity: 0.6;
            transform: none;
        }

        .alert-custom {
            border-radius: 10px;
            border-left: 4px solid;
        }

        .table-details {
            font-size: 0.9rem;
        }

        .table-details th {
            background-color: #f8f9fa;
        }

        .badge-payment {
            background-color: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
        }

        .progress-bar-custom {
            height: 8px;
            border-radius: 4px;
            background-color: #e9ecef;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            border-radius: 4px;
            transition: width 0.3s ease;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="mb-4 navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-code me-2"></i>
                Extraction des paiements en attente
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('developer.dashboard') }}">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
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
                <i class="fas fa-money-bill-wave me-3"></i>
                Extraction des paiements en attente
            </h1>
            <p>Exportez la liste des paiements en attente (statut IMPAYE) par coopérative ou délégation</p>
        </div>



        <!-- RÉPARTITION PAR COOPÉRATIVE -->
        <div class="mb-4">
            <div class="extraction-card">
                <div class="mb-3 d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">
                        <i class="fas fa-building me-2 text-primary"></i>
                        Répartition par coopérative
                    </h4>
                    <span class="badge bg-secondary">{{ $stats->by_agribusiness->count() }} coopérative(s)</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-details" id="cooperativeTable">
                        <thead>
                            <tr>
                                <th>Coopérative</th>
                                <th class="text-center">Nombre de paiements</th>
                                <th class="text-end">Montant total (FCFA)</th>
                                <th class="text-center">% du total</th>
                            </th>
                        </thead>
                        <tbody>
                            @foreach($stats->by_agribusiness as $item)
                            @php
                                $percentage = $stats->total_amount > 0 ? ($item->total_amount / $stats->total_amount) * 100 : 0;
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $item->name }}</strong>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-danger">{{ number_format($item->total_count, 0, ',', ' ') }}</span>
                                </td>
                                <td class="text-end">
                                    {{ number_format($item->total_amount, 0, ',', ' ') }} FCFA
                                </td>
                                <td class="text-center">
                                    <div class="d-flex align-items-center justify-content-center">
                                        <span class="me-2">{{ number_format($percentage, 1) }}%</span>
                                        <div class="progress-bar-custom" style="width: 80px;">
                                            <div class="progress-fill bg-primary" style="width: {{ $percentage }}%"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- RÉPARTITION PAR DÉLÉGATION -->
        <div class="mb-4">
            <div class="extraction-card">
                <div class="mb-3 d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">
                        <i class="fas fa-map-marker-alt me-2 text-success"></i>
                        Répartition par délégation
                    </h4>
                    <span class="badge bg-secondary">{{ $stats->by_delegation->count() }} délégation(s)</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-details" id="delegationTable">
                        <thead>
                            <tr>
                                <th>Délégation</th>
                                <th class="text-center">Nombre de paiements</th>
                                <th class="text-end">Montant total (FCFA)</th>
                                <th class="text-center">% du total</th>
                            </th>
                        </thead>
                        <tbody>
                            @foreach($stats->by_delegation as $item)
                            @php
                                $percentage = $stats->total_amount > 0 ? ($item->total_amount / $stats->total_amount) * 100 : 0;
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $item->delegation_name }}</strong>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-danger">{{ number_format($item->total_count, 0, ',', ' ') }}</span>
                                </td>
                                <td class="text-end">
                                    {{ number_format($item->total_amount, 0, ',', ' ') }} FCFA
                                </td>
                                <td class="text-center">
                                    <div class="d-flex align-items-center justify-content-center">
                                        <span class="me-2">{{ number_format($percentage, 1) }}%</span>
                                        <div class="progress-bar-custom" style="width: 80px;">
                                            <div class="progress-fill bg-success" style="width: {{ $percentage }}%"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- FORMULAIRE D'EXTRACTION -->
        <div class="mb-5">
            <div class="extraction-card">
                <h4 class="mb-4">
                    <i class="fas fa-download me-2 text-info"></i>
                    Paramètres d'extraction
                </h4>

                <div id="alertContainer"></div>

                <form id="extractionForm">
                    @csrf

                    <div class="mb-4">
                        <label class="form-label fw-bold">Type d'extraction *</label>
                        <div class="row">
                            <div class="mb-2 col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="extraction_type" id="typeAll" value="all" checked>
                                    <label class="form-check-label" for="typeAll">
                                        <i class="fas fa-globe me-1"></i> Toutes les coopératives
                                    </label>
                                </div>
                            </div>
                            <div class="mb-2 col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="extraction_type" id="typeCooperative" value="cooperative">
                                    <label class="form-check-label" for="typeCooperative">
                                        <i class="fas fa-building me-1"></i> Par coopérative
                                    </label>
                                </div>
                            </div>
                            <div class="mb-2 col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="extraction_type" id="typeDelegation" value="delegation">
                                    <label class="form-check-label" for="typeDelegation">
                                        <i class="fas fa-map-marker-alt me-1"></i> Par délégation
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4" id="cooperativeContainer" style="display: none;">
                        <label for="agribusiness_id" class="form-label fw-bold">
                            <i class="fas fa-building me-1"></i> Coopérative *
                        </label>
                        <select class="form-select" id="agribusiness_id" name="agribusiness_id">
                            <option value="">-- Sélectionner une coopérative --</option>
                            @foreach($agribusinesses as $agribusiness)
                                <option value="{{ $agribusiness->id }}">{{ $agribusiness->name }} ({{ $agribusiness->reference }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-4" id="delegationContainer" style="display: none;">
                        <label for="delegation_id" class="form-label fw-bold">
                            <i class="fas fa-map-marker-alt me-1"></i> Délégation *
                        </label>
                        <select class="form-select" id="delegation_id" name="delegation_id">
                            <option value="">-- Sélectionner une délégation --</option>
                            @foreach($delegations as $delegation)
                                <option value="{{ $delegation->id }}">{{ $delegation->delegation_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row">
                        <div class="mb-4 col-md-6">
                            <label for="start_date" class="form-label">
                                <i class="fas fa-calendar-alt me-1"></i> Date de début
                            </label>
                            <input type="date" class="form-control" id="start_date" name="start_date">
                        </div>
                        <div class="mb-4 col-md-6">
                            <label for="end_date" class="form-label">
                                <i class="fas fa-calendar-alt me-1"></i> Date de fin
                            </label>
                            <input type="date" class="form-control" id="end_date" name="end_date">
                        </div>
                    </div>

                    <div class="gap-2 d-grid d-md-flex justify-content-md-end">
                        <button type="submit" class="btn btn-developer" id="exportBtn">
                            <i class="fas fa-file-export me-2"></i> Exporter en CSV
                        </button>
                    </div>
                </form>

                <!-- Progress Bar -->
                <div id="progressContainer" style="display: none;" class="mt-4">
                    <div class="mb-2 d-flex justify-content-between">
                        <span><i class="fas fa-spinner fa-spin me-2"></i> Export en cours...</span>
                        <span id="progressCount">0</span>
                    </div>
                    <div class="progress">
                        <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function() {
            // Initialisation DataTables
            $('#cooperativeTable').DataTable({
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/fr-FR.json'
                },
                order: [[2, 'desc']],
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Tous"]]
            });

            $('#delegationTable').DataTable({
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/fr-FR.json'
                },
                order: [[2, 'desc']],
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Tous"]]
            });

            // Gestion de l'affichage des champs conditionnels
            $('input[name="extraction_type"]').change(function() {
                const value = $(this).val();
                $('#cooperativeContainer').hide();
                $('#delegationContainer').hide();

                if (value === 'cooperative') {
                    $('#cooperativeContainer').slideDown();
                } else if (value === 'delegation') {
                    $('#delegationContainer').slideDown();
                }
            });

            // Soumission du formulaire
            $('#extractionForm').on('submit', function(e) {
                e.preventDefault();

                const extractionType = $('input[name="extraction_type"]:checked').val();
                const agribusinessId = $('#agribusiness_id').val();
                const delegationId = $('#delegation_id').val();
                const startDate = $('#start_date').val();
                const endDate = $('#end_date').val();

                // Validation
                if (extractionType === 'cooperative' && !agribusinessId) {
                    showAlert('Veuillez sélectionner une coopérative', 'danger');
                    return;
                }

                if (extractionType === 'delegation' && !delegationId) {
                    showAlert('Veuillez sélectionner une délégation', 'danger');
                    return;
                }

                // Désactiver le bouton et afficher la progression
                $('#exportBtn').prop('disabled', true);
                $('#exportBtn').html('<i class="fas fa-spinner fa-spin me-2"></i> Export en cours...');
                $('#progressContainer').show();
                $('#progressBar').css('width', '50%');

                // Préparer les données
                const formData = {
                    extraction_type: extractionType,
                    agribusiness_id: agribusinessId,
                    delegation_id: delegationId,
                    start_date: startDate,
                    end_date: endDate,
                    export_format: 'csv',
                    _token: $('meta[name="csrf-token"]').attr('content')
                };

                // Envoyer la requête
                $.ajax({
                    url: '{{ route("developer.payment-extraction.export") }}',
                    method: 'POST',
                    data: formData,
                    success: function(response) {
                        if (response.success) {
                            $('#progressBar').css('width', '100%');
                            showAlert(response.message, 'success');

                            // Télécharger le fichier
                            window.location.href = '{{ route("developer.payment-extraction.download", "") }}/' + response.filename;

                            // Réinitialiser après 2 secondes
                            setTimeout(function() {
                                resetForm();
                            }, 2000);
                        } else {
                            showAlert(response.error, 'danger');
                            resetForm();
                        }
                    },
                    error: function(xhr) {
                        let errorMsg = 'Une erreur est survenue lors de l\'export';
                        if (xhr.responseJSON && xhr.responseJSON.error) {
                            errorMsg = xhr.responseJSON.error;
                        }
                        showAlert(errorMsg, 'danger');
                        resetForm();
                    }
                });
            });

            function showAlert(message, type) {
                const alertHtml = `
                    <div class="alert alert-${type} alert-dismissible fade show alert-custom" role="alert">
                        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i>
                        ${message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                `;
                $('#alertContainer').html(alertHtml);

                // Auto fermeture après 5 secondes
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 5000);
            }

            function resetForm() {
                $('#exportBtn').prop('disabled', false);
                $('#exportBtn').html('<i class="fas fa-file-export me-2"></i> Exporter en CSV');
                $('#progressContainer').hide();
                $('#progressBar').css('width', '0%');
            }
        });
    </script>
</body>
</html>
