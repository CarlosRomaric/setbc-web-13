<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agribusiness Manager | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

    <!-- Custom CSS -->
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

        .page-header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .section-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            border: 2px solid transparent;
            transition: all 0.3s ease;
        }

        .section-card:hover {
            border-color: #667eea;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.2);
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: #667eea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .badge-custom {
            font-size: 0.9rem;
            padding: 8px 12px;
            border-radius: 8px;
        }

        .list-item {
            background: #f8f9fa;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.2s ease;
        }

        .list-item:hover {
            background: #e9ecef;
            transform: translateX(5px);
        }

        .btn-gradient {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-gradient:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .action-btn {
            padding: 5px 10px;
            font-size: 0.85rem;
            border-radius: 5px;
        }

        .select2-container--bootstrap-5 .select2-selection {
            min-height: 45px;
            padding: 8px 12px;
        }

        .list-container {
            max-height: 500px;
            overflow-y: auto;
        }

        .list-container::-webkit-scrollbar {
            width: 8px;
        }

        .list-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .list-container::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 10px;
        }

        .list-container::-webkit-scrollbar-thumb:hover {
            background: #764ba2;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ route('backend.developer.dashboard') }}">
                <i class="fas fa-arrow-left me-2"></i>
                Back to Developer Dashboard
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('backend.dashboard') }}">
                            <i class="fas fa-home me-1"></i> Main Dashboard
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid px-4">
        <!-- Page Header -->
        <div class="page-header text-center">
            <h1>
                <i class="fas fa-building me-3"></i>
                Agribusiness List Manager
            </h1>
            <p>Manage agribusiness references for Duekoué, Agboville, and Soubré delegations</p>
        </div>

        <!-- Alert Container -->
        <div id="alertContainer"></div>

        <div class="row">
            <!-- Duekoué Section -->
            <div class="col-lg-4">
                <div class="section-card">
                    <div class="section-title">
                        <i class="fas fa-map-marker-alt"></i>
                        Duekoué
                        <span class="badge bg-primary badge-custom ms-auto" id="duekoue-count">0</span>
                    </div>

                    <!-- Add Form -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">Add Agribusiness:</label>
                        <div class="input-group">
                            <select class="form-select agribusiness-select" id="duekoue-select" data-list="duekoue">
                                <option value="">Select...</option>
                            </select>
                            <button class="btn btn-success" type="button" onclick="addAgribusiness('duekoue')">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>

                    <!-- List -->
                    <div class="list-container" id="duekoue-list">
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Agboville Section -->
            <div class="col-lg-4">
                <div class="section-card">
                    <div class="section-title">
                        <i class="fas fa-map-marker-alt"></i>
                        Agboville
                        <span class="badge bg-success badge-custom ms-auto" id="agboville-count">0</span>
                    </div>

                    <!-- Add Form -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">Add Agribusiness:</label>
                        <div class="input-group">
                            <select class="form-select agribusiness-select" id="agboville-select" data-list="agboville">
                                <option value="">Select...</option>
                            </select>
                            <button class="btn btn-success" type="button" onclick="addAgribusiness('agboville')">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>

                    <!-- List -->
                    <div class="list-container" id="agboville-list">
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Soubré Section -->
            <div class="col-lg-4">
                <div class="section-card">
                    <div class="section-title">
                        <i class="fas fa-map-marker-alt"></i>
                        Soubré
                        <span class="badge bg-info badge-custom ms-auto" id="soubre-count">0</span>
                    </div>

                    <!-- Add Form -->
                    <div class="mb-4">
                        <label class="form-label fw-bold">Add Agribusiness:</label>
                        <div class="input-group">
                            <select class="form-select agribusiness-select" id="soubre-select" data-list="soubre">
                                <option value="">Select...</option>
                            </select>
                            <button class="btn btn-success" type="button" onclick="addAgribusiness('soubre')">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>

                    <!-- List -->
                    <div class="list-container" id="soubre-list">
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Save Button -->
        <div class="text-center mt-4 mb-5">
            <button class="btn btn-gradient btn-lg" onclick="saveAllChanges()">
                <i class="fas fa-save me-2"></i>
                Save All Changes
            </button>
        </div>
    </div>

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        let agribusinessData = {
            duekoue: [],
            agboville: [],
            soubre: []
        };
        let allAgribusinesses = [];

        // Load data on page load
        $(document).ready(function() {
            loadAgribusinesses();
            loadLists();

            // Initialize Select2
            $('.agribusiness-select').select2({
                theme: 'bootstrap-5',
                placeholder: 'Search agribusiness...',
                allowClear: true,
                width: '100%'
            });
        });

        function loadAgribusinesses() {
            fetch('{{ route("backend.developer.agribusiness.all") }}', {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    allAgribusinesses = data.agribusinesses;
                    populateSelects();
                }
            })
            .catch(error => {
                console.error('Error loading agribusinesses:', error);
                showAlert('danger', 'Failed to load agribusinesses list');
            });
        }

        function populateSelects() {
            const selects = ['duekoue', 'agboville', 'soubre'];

            selects.forEach(listName => {
                const select = $(`#${listName}-select`);
                select.empty().append('<option value="">Select...</option>');

                allAgribusinesses.forEach(agri => {
                    // Don't show if already in the list
                    if (!agribusinessData[listName].includes(agri.reference)) {
                        select.append(`<option value="${agri.reference}">${agri.reference} - ${agri.name}</option>`);
                    }
                });
            });
        }

        function loadLists() {
            fetch('{{ route("backend.developer.agribusiness.lists") }}', {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    agribusinessData = data.lists;
                    renderLists();
                    populateSelects();
                }
            })
            .catch(error => {
                console.error('Error loading lists:', error);
                showAlert('danger', 'Failed to load agribusiness lists');
            });
        }

        function renderLists() {
            const lists = ['duekoue', 'agboville', 'soubre'];

            lists.forEach(listName => {
                const container = document.getElementById(`${listName}-list`);
                const items = agribusinessData[listName];
                const count = document.getElementById(`${listName}-count`);

                count.textContent = items.length;

                if (items.length === 0) {
                    container.innerHTML = `
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <p>No agribusinesses yet</p>
                        </div>
                    `;
                    return;
                }

                // Sort items
                items.sort();

                container.innerHTML = items.map(ref => {
                    const agri = allAgribusinesses.find(a => a.reference === ref);
                    const name = agri ? agri.name : 'Unknown';

                    return `
                        <div class="list-item">
                            <div>
                                <strong>${ref}</strong>
                                <br>
                                <small class="text-muted">${name}</small>
                            </div>
                            <button class="btn btn-danger btn-sm action-btn" onclick="removeAgribusiness('${listName}', '${ref}')">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    `;
                }).join('');
            });
        }

        function addAgribusiness(listName) {
            const select = $(`#${listName}-select`);
            const reference = select.val();

            if (!reference) {
                showAlert('warning', 'Please select an agribusiness');
                return;
            }

            // Check if already exists
            if (agribusinessData[listName].includes(reference)) {
                showAlert('warning', 'This agribusiness is already in the list');
                return;
            }

            // Add to list
            agribusinessData[listName].push(reference);
            agribusinessData[listName].sort();

            // Clear selection
            select.val('').trigger('change');

            // Re-render
            renderLists();
            populateSelects();

            showAlert('success', `Added ${reference} to ${listName} list`);
        }

        function removeAgribusiness(listName, reference) {
            if (!confirm(`Remove ${reference} from ${listName} list?`)) {
                return;
            }

            // Remove from list
            agribusinessData[listName] = agribusinessData[listName].filter(ref => ref !== reference);

            // Re-render
            renderLists();
            populateSelects();

            showAlert('info', `Removed ${reference} from ${listName} list`);
        }

        function saveAllChanges() {
            const btn = event.target.closest('button');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';

            fetch('{{ route("backend.developer.agribusiness.save") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    lists: agribusinessData
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert('success', data.message || 'Changes saved successfully!');
                } else {
                    showAlert('danger', data.message || 'Failed to save changes');
                }
            })
            .catch(error => {
                console.error('Error saving:', error);
                showAlert('danger', 'An error occurred while saving');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-save me-2"></i>Save All Changes';
            });
        }

        function showAlert(type, message) {
            const alertHtml = `
                <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'danger' ? 'exclamation-circle' : type === 'warning' ? 'exclamation-triangle' : 'info-circle'} me-2"></i>
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            `;

            const container = document.getElementById('alertContainer');
            container.innerHTML = alertHtml;

            // Auto dismiss after 5 seconds
            setTimeout(() => {
                const alert = container.querySelector('.alert');
                if (alert) {
                    bootstrap.Alert.getOrCreateInstance(alert).close();
                }
            }, 5000);

            // Scroll to top
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    </script>
</body>
</html>
