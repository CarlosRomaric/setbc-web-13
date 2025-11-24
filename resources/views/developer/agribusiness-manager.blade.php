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
            background: #f5f7fa;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .navbar {
            background: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
            padding: 1rem 0;
        }

        .navbar-brand {
            color: #2c5aa0 !important;
            font-weight: 600;
        }

        .navbar-brand:hover {
            color: #1e3a6b !important;
        }

        .page-header {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
        }

        .page-header h1 {
            font-size: 1.75rem;
            font-weight: 700;
            color: #1e293b;
            margin: 0;
        }

        .page-header p {
            color: #64748b;
            margin: 0.5rem 0 0 0;
            font-size: 0.95rem;
        }

        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
            transition: all 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.12);
        }

        .stat-card-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }

        .stat-card-icon.primary { background: #e0e7ff; color: #4f46e5; }
        .stat-card-icon.success { background: #d1fae5; color: #059669; }
        .stat-card-icon.info { background: #dbeafe; color: #0284c7; }
        .stat-card-icon.warning { background: #fef3c7; color: #d97706; }

        .stat-card-value {
            font-size: 2rem;
            font-weight: 700;
            color: #1e293b;
            line-height: 1;
        }

        .stat-card-label {
            color: #64748b;
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }

        .section-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
        }

        .section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #f1f5f9;
        }

        .section-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin: 0;
        }

        .section-title i {
            color: #4f46e5;
        }

        .section-badge {
            font-size: 0.875rem;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
        }

        .add-form {
            background: #f8fafc;
            border: 2px dashed #cbd5e1;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .add-form label {
            font-weight: 600;
            color: #475569;
            font-size: 0.875rem;
            margin-bottom: 0.5rem;
        }

        .list-item {
            background: #f8fafc;
            padding: 1rem 1.25rem;
            border-radius: 8px;
            margin-bottom: 0.75rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.2s ease;
            border: 1px solid #e2e8f0;
        }

        .list-item:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
            transform: translateX(4px);
        }

        .list-item-content {
            flex: 1;
        }

        .list-item-reference {
            font-weight: 600;
            color: #1e293b;
            font-size: 0.95rem;
        }

        .list-item-name {
            color: #64748b;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }

        .btn-add {
            background: #059669;
            border: none;
            color: white;
            padding: 0.625rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-add:hover {
            background: #047857;
            transform: translateY(-1px);
        }

        .btn-remove {
            background: #fee2e2;
            color: #dc2626;
            border: none;
            padding: 0.5rem 0.75rem;
            border-radius: 6px;
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }

        .btn-remove:hover {
            background: #fecaca;
        }

        .btn-save-all {
            background: #4f46e5;
            border: none;
            color: white;
            padding: 1rem 2.5rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.2s ease;
            box-shadow: 0 4px 6px rgba(79, 70, 229, 0.2);
        }

        .btn-save-all:hover {
            background: #4338ca;
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(79, 70, 229, 0.3);
        }

        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            color: #94a3b8;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state p {
            margin: 0;
            font-size: 0.95rem;
        }

        .select2-container--bootstrap-5 .select2-selection {
            min-height: 42px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
        }

        .list-container {
            max-height: 600px;
            overflow-y: auto;
            padding-right: 0.5rem;
        }

        .list-container::-webkit-scrollbar {
            width: 6px;
        }

        .list-container::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 10px;
        }

        .list-container::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        .list-container::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .alert {
            border-radius: 10px;
            border: none;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        @media (max-width: 992px) {
            .stats-cards {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 576px) {
            .stats-cards {
                grid-template-columns: 1fr;
            }

            .section-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg">
        <div class="container-fluid px-4">
            <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-arrow-left me-2"></i>
                Back to Developer Dashboard
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid px-4 py-4">
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-building me-2"></i>
                Agribusiness List Manager
            </h1>
            <p>Manage agribusiness references for Duekoué, Agboville, and Soubré delegations</p>
        </div>

        <!-- Alert Container -->
        <div id="alertContainer"></div>

        <!-- Statistics Cards -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-card-icon primary">
                    <i class="fas fa-building"></i>
                </div>
                <div class="stat-card-value" id="total-count">0</div>
                <div class="stat-card-label">Total Agribusinesses</div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon info">
                    <i class="fas fa-map-marker-alt"></i>
                </div>
                <div class="stat-card-value" id="duekoue-stat">0</div>
                <div class="stat-card-label">Duekoué</div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon success">
                    <i class="fas fa-map-marker-alt"></i>
                </div>
                <div class="stat-card-value" id="agboville-stat">0</div>
                <div class="stat-card-label">Agboville</div>
            </div>
            <div class="stat-card">
                <div class="stat-card-icon warning">
                    <i class="fas fa-map-marker-alt"></i>
                </div>
                <div class="stat-card-value" id="soubre-stat">0</div>
                <div class="stat-card-label">Soubré</div>
            </div>
        </div>

        <div class="row">
            <!-- Duekoué Section -->
            <div class="col-lg-4">
                <div class="section-card">
                    <div class="section-header">
                        <h2 class="section-title">
                            <i class="fas fa-map-marker-alt"></i>
                            Duekoué
                        </h2>
                        <span class="badge bg-primary section-badge" id="duekoue-count">0</span>
                    </div>

                    <!-- Add Form -->
                    <div class="add-form">
                        <label class="form-label">Add Agribusiness:</label>
                        <div class="input-group">
                            <select class="form-select agribusiness-select" id="duekoue-select" data-list="duekoue">
                                <option value="">Search agribusiness...</option>
                            </select>
                            <button class="btn btn-add" type="button" onclick="addAgribusiness('duekoue')">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>

                    <!-- List -->
                    <div class="list-container" id="duekoue-list">
                        <div class="empty-state">
                            <i class="fas fa-spinner fa-spin"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Agboville Section -->
            <div class="col-lg-4">
                <div class="section-card">
                    <div class="section-header">
                        <h2 class="section-title">
                            <i class="fas fa-map-marker-alt"></i>
                            Agboville
                        </h2>
                        <span class="badge bg-success section-badge" id="agboville-count">0</span>
                    </div>

                    <!-- Add Form -->
                    <div class="add-form">
                        <label class="form-label">Add Agribusiness:</label>
                        <div class="input-group">
                            <select class="form-select agribusiness-select" id="agboville-select" data-list="agboville">
                                <option value="">Search agribusiness...</option>
                            </select>
                            <button class="btn btn-add" type="button" onclick="addAgribusiness('agboville')">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>

                    <!-- List -->
                    <div class="list-container" id="agboville-list">
                        <div class="empty-state">
                            <i class="fas fa-spinner fa-spin"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Soubré Section -->
            <div class="col-lg-4">
                <div class="section-card">
                    <div class="section-header">
                        <h2 class="section-title">
                            <i class="fas fa-map-marker-alt"></i>
                            Soubré
                        </h2>
                        <span class="badge bg-info section-badge" id="soubre-count">0</span>
                    </div>

                    <!-- Add Form -->
                    <div class="add-form">
                        <label class="form-label">Add Agribusiness:</label>
                        <div class="input-group">
                            <select class="form-select agribusiness-select" id="soubre-select" data-list="soubre">
                                <option value="">Search agribusiness...</option>
                            </select>
                            <button class="btn btn-add" type="button" onclick="addAgribusiness('soubre')">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                    </div>

                    <!-- List -->
                    <div class="list-container" id="soubre-list">
                        <div class="empty-state">
                            <i class="fas fa-spinner fa-spin"></i>
                            <p>Loading...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Save Button -->
        <div class="text-center mt-4 mb-5">
            <button class="btn btn-save-all" onclick="saveAllChanges()">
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
            fetch('{{ route("developer.agribusiness.all") }}', {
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
            fetch('{{ route("developer.agribusiness.lists") }}', {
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
            let totalCount = 0;

            lists.forEach(listName => {
                const container = document.getElementById(`${listName}-list`);
                const items = agribusinessData[listName];
                const count = document.getElementById(`${listName}-count`);
                const statCount = document.getElementById(`${listName}-stat`);

                count.textContent = items.length;
                statCount.textContent = items.length;
                totalCount += items.length;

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
                            <div class="list-item-content">
                                <div class="list-item-reference">${ref}</div>
                                <div class="list-item-name">${name}</div>
                            </div>
                            <button class="btn btn-remove" onclick="removeAgribusiness('${listName}', '${ref}')">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    `;
                }).join('');
            });

            // Update total count
            document.getElementById('total-count').textContent = totalCount;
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

            fetch('{{ route("developer.agribusiness.save") }}', {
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
            const iconMap = {
                'success': 'check-circle',
                'danger': 'exclamation-circle',
                'warning': 'exclamation-triangle',
                'info': 'info-circle'
            };

            const alertHtml = `
                <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                    <i class="fas fa-${iconMap[type]} me-2"></i>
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
