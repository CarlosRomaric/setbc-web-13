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

        .btn-delete-delegation {
            background: transparent;
            color: #dc2626;
            border: 1px solid #dc2626;
            padding: 0.4rem 0.75rem;
            border-radius: 6px;
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }

        .btn-delete-delegation:hover {
            background: #dc2626;
            color: white;
        }

        .delegation-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
            transition: all 0.2s ease;
            cursor: pointer;
            border: 2px solid transparent;
        }

        .delegation-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
            border-color: #4f46e5;
        }

        .delegation-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .delegation-card-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #1e293b;
            margin: 0;
        }

        .delegation-card-meta {
            display: flex;
            gap: 1rem;
            color: #64748b;
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }

        .delegation-card-meta-item {
            display: flex;
            align-items: center;
            gap: 0.375rem;
        }

        .delegation-card-count {
            font-size: 2rem;
            font-weight: 700;
            color: #4f46e5;
        }

        .delegation-card-label {
            color: #64748b;
            font-size: 0.875rem;
        }

        .btn-back {
            background: #f1f5f9;
            color: #475569;
            border: none;
            padding: 0.625rem 1.25rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-back:hover {
            background: #e2e8f0;
            transform: translateX(-2px);
        }

        .view-list {
            display: block;
        }

        .view-detail {
            display: none;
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
        <!-- Alert Container -->
        <div id="alertContainer"></div>

        <!-- LIST VIEW -->
        <div id="list-view" class="view-list">
            <!-- Page Header -->
            <div class="page-header">
                <h1>
                    <i class="fas fa-map-marked-alt me-2"></i>
                    Delegation List
                </h1>
                <p>Select a delegation to manage its agribusiness assignments</p>
            </div>

            <!-- Statistics Cards -->
            <div class="stats-cards">
                <div class="stat-card">
                    <div class="stat-card-icon primary">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                    <div class="stat-card-value" id="total-delegations">0</div>
                    <div class="stat-card-label">Total Delegations</div>
                </div>
                <div class="stat-card">
                    <div class="stat-card-icon success">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="stat-card-value" id="total-assignments">0</div>
                    <div class="stat-card-label">Total Assignments</div>
                </div>
            </div>

            <!-- Delegations List -->
            <div class="row" id="delegations-list">
                <div class="col-12 text-center py-5">
                    <i class="fas fa-spinner fa-spin fa-3x text-primary"></i>
                    <p class="mt-3 text-muted">Loading delegations...</p>
                </div>
            </div>
        </div>

        <!-- DETAIL VIEW -->
        <div id="detail-view" class="view-detail">
            <!-- Back Button -->
            <div class="mb-4">
                <button class="btn btn-back" onclick="showListView()">
                    <i class="fas fa-arrow-left me-2"></i>
                    Back to Delegations
                </button>
            </div>

            <!-- Page Header -->
            <div class="page-header">
                <h1>
                    <i class="fas fa-building me-2"></i>
                    <span id="detail-delegation-name">Delegation</span>
                </h1>
                <p id="detail-delegation-info">Manage agribusiness assignments</p>
            </div>

            <!-- Statistics -->
            <div class="stats-cards mb-4">
                <div class="stat-card">
                    <div class="stat-card-icon primary">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="stat-card-value" id="detail-count">0</div>
                    <div class="stat-card-label">Assigned Agribusinesses</div>
                </div>
            </div>

            <!-- Add Form -->
            <div class="section-card">
                <div class="add-form">
                    <label class="form-label">Add Agribusiness:</label>
                    <div class="input-group">
                        <select class="form-select" id="detail-select">
                            <option value="">Search agribusiness...</option>
                        </select>
                        <button class="btn btn-add" type="button" onclick="addAgribusinessToDetail()">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>

                <!-- List -->
                <div class="list-container" id="detail-list">
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>No agribusinesses assigned yet</p>
                    </div>
                </div>
            </div>

            <!-- Sealed Ranges Section -->
            <div class="section-card" id="sealed-ranges-section" style="display: none;">
                <div class="section-header">
                    <h3 class="section-title">
                        <i class="fas fa-barcode"></i>
                        Sealed Ranges for <span id="selected-agribusiness-name"></span>
                    </h3>
                    <button class="btn btn-sm btn-back" onclick="closeSealedRanges()">
                        <i class="fas fa-times me-1"></i>
                        Close
                    </button>
                </div>

                <!-- Add Range Form -->
                <div class="add-form">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Start Range:</label>
                            <input type="text" class="form-control" id="start-range-input" placeholder="e.g., 1000">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">End Range:</label>
                            <input type="text" class="form-control" id="end-range-input" placeholder="e.g., 2000">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button class="btn btn-add w-100" onclick="addSealedRange()">
                                <i class="fas fa-plus me-1"></i>
                                Add
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Ranges List -->
                <div class="list-container" id="sealed-ranges-list">
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>No sealed ranges added yet</p>
                    </div>
                </div>
            </div>

            <!-- Save Button -->
            <div class="text-center mt-4 mb-5">
                <button class="btn btn-save-all" onclick="saveDetailChanges()">
                    <i class="fas fa-save me-2"></i>
                    Save Changes
                </button>
            </div>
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
        let allAgribusinesses = [];
        let allDelegations = [];
        let currentDelegation = null;
        let currentAgribusinesses = [];
        let agribusinessesWithRanges = {};
        let selectedAgribusiness = null;

        // Load data on page load
        $(document).ready(function() {
            loadAgribusinesses();
            loadDelegations();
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
                }
            })
            .catch(error => {
                console.error('Error loading agribusinesses:', error);
                showAlert('danger', 'Failed to load agribusinesses list');
            });
        }

        function loadDelegations() {
            fetch('{{ route("developer.agribusiness.lists") }}', {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    allDelegations = data.delegations;
                    renderDelegationsList();
                }
            })
            .catch(error => {
                console.error('Error loading delegations:', error);
                showAlert('danger', 'Failed to load delegations');
            });
        }

        function renderDelegationsList() {
            const container = document.getElementById('delegations-list');
            const totalDelegationsEl = document.getElementById('total-delegations');
            const totalAssignmentsEl = document.getElementById('total-assignments');

            if (!allDelegations || allDelegations.length === 0) {
                container.innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-inbox fa-3x text-muted"></i>
                        <p class="mt-3 text-muted">No delegations found</p>
                    </div>
                `;
                return;
            }

            let totalAssignments = 0;
            container.innerHTML = '';

            allDelegations.forEach(delegation => {
                totalAssignments += delegation.agribusiness_count;

                const card = `
                    <div class="col-md-6 col-lg-4">
                        <div class="delegation-card" onclick="showDetailView('${delegation.name}')">
                            <div class="delegation-card-header">
                                <div>
                                    <h3 class="delegation-card-title">${delegation.name}</h3>
                                    <div class="delegation-card-meta">
                                        <div class="delegation-card-meta-item">
                                            <i class="fas fa-city"></i>
                                            ${delegation.city || 'N/A'}
                                        </div>
                                        ${delegation.manager ? `
                                        <div class="delegation-card-meta-item">
                                            <i class="fas fa-user"></i>
                                            ${delegation.manager}
                                        </div>
                                        ` : ''}
                                    </div>
                                </div>
                            </div>
                            <div class="mt-3">
                                <div class="delegation-card-count">${delegation.agribusiness_count}</div>
                                <div class="delegation-card-label">Assigned Agribusinesses</div>
                            </div>
                        </div>
                    </div>
                `;
                container.insertAdjacentHTML('beforeend', card);
            });

            totalDelegationsEl.textContent = allDelegations.length;
            totalAssignmentsEl.textContent = totalAssignments;
        }

        function showDetailView(delegationName) {
            // Find delegation
            const delegation = allDelegations.find(d => d.name === delegationName);
            if (!delegation) return;

            currentDelegation = delegation;
            currentAgribusinesses = [...delegation.agribusinesses];
            agribusinessesWithRanges = delegation.agribusinesses_with_ranges || {};

            // Update UI
            document.getElementById('detail-delegation-name').textContent = delegation.name;
            document.getElementById('detail-delegation-info').textContent = `City: ${delegation.city || 'N/A'}${delegation.manager ? ` • Manager: ${delegation.manager}` : ''}`;

            // Switch views
            document.getElementById('list-view').style.display = 'none';
            document.getElementById('detail-view').style.display = 'block';
            document.getElementById('sealed-ranges-section').style.display = 'none';

            // Initialize Select2
            $('#detail-select').select2({
                theme: 'bootstrap-5',
                placeholder: 'Search agribusiness...',
                allowClear: true,
                width: '100%'
            });

            // Populate and render
            populateDetailSelect();
            renderDetailList();
        }

        function showListView() {
            document.getElementById('list-view').style.display = 'block';
            document.getElementById('detail-view').style.display = 'none';
            currentDelegation = null;
            currentAgribusinesses = [];

            // Reload delegations to get updated counts
            loadDelegations();
        }

        function populateDetailSelect() {
            const select = $('#detail-select');
            select.empty().append('<option value="">Search agribusiness...</option>');

            allAgribusinesses.forEach(agri => {
                // Don't show if already assigned
                if (!currentAgribusinesses.includes(agri.reference)) {
                    select.append(`<option value="${agri.reference}">${agri.reference} - ${agri.name}</option>`);
                }
            });
        }

        function renderDetailList() {
            const container = document.getElementById('detail-list');
            const countEl = document.getElementById('detail-count');

            countEl.textContent = currentAgribusinesses.length;

            if (currentAgribusinesses.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>No agribusinesses assigned yet</p>
                    </div>
                `;
                return;
            }

            // Sort
            currentAgribusinesses.sort();

            container.innerHTML = currentAgribusinesses.map(ref => {
                const agri = allAgribusinesses.find(a => a.reference === ref);
                const name = agri ? agri.name : 'Unknown';
                const rangesData = agribusinessesWithRanges[ref];
                const rangesCount = rangesData && rangesData.sealed_ranges ? rangesData.sealed_ranges.length : 0;

                return `
                    <div class="list-item">
                        <div class="list-item-content">
                            <div class="list-item-reference">${ref}</div>
                            <div class="list-item-name">${name}</div>
                            ${rangesCount > 0 ? `<div class="text-muted small mt-1"><i class="fas fa-barcode me-1"></i>${rangesCount} sealed range(s)</div>` : ''}
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-sm" style="background: #e0e7ff; color: #4f46e5; border: none; padding: 0.5rem 0.75rem; border-radius: 6px; font-size: 0.875rem;" onclick="openSealedRanges('${ref}')">
                                <i class="fas fa-barcode me-1"></i>
                                Ranges
                            </button>
                            <button class="btn btn-remove" onclick="removeAgribusinessFromDetail('${ref}')">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function addAgribusinessToDetail() {
            const select = $('#detail-select');
            const reference = select.val();

            if (!reference) {
                showAlert('warning', 'Please select an agribusiness');
                return;
            }

            // Check if already exists
            if (currentAgribusinesses.includes(reference)) {
                showAlert('warning', 'This agribusiness is already assigned');
                return;
            }

            // Add to list
            currentAgribusinesses.push(reference);
            currentAgribusinesses.sort();

            // Clear selection
            select.val('').trigger('change');

            // Re-render
            renderDetailList();
            populateDetailSelect();

            showAlert('success', `Added ${reference}`);
        }

        function removeAgribusinessFromDetail(reference) {
            if (!confirm(`Remove ${reference} from this delegation?`)) {
                return;
            }

            // Remove from list
            currentAgribusinesses = currentAgribusinesses.filter(ref => ref !== reference);

            // Re-render
            renderDetailList();
            populateDetailSelect();

            showAlert('info', `Removed ${reference}`);
        }

        function saveDetailChanges() {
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
                    delegation_name: currentDelegation.name,
                    agribusinesses: currentAgribusinesses
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert('success', data.message || 'Changes saved successfully!');
                    // Update the delegation in allDelegations
                    const delegationIndex = allDelegations.findIndex(d => d.name === currentDelegation.name);
                    if (delegationIndex !== -1) {
                        allDelegations[delegationIndex].agribusinesses = [...currentAgribusinesses];
                        allDelegations[delegationIndex].agribusiness_count = currentAgribusinesses.length;
                    }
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
                btn.innerHTML = '<i class="fas fa-save me-2"></i>Save Changes';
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

        // Sealed Ranges Management
        function openSealedRanges(agribusinessRef) {
            selectedAgribusiness = agribusinessesWithRanges[agribusinessRef];
            if (!selectedAgribusiness) {
                showAlert('danger', 'Agribusiness data not found');
                return;
            }

            const agri = allAgribusinesses.find(a => a.reference === agribusinessRef);
            const agriName = agri ? agri.name : 'Unknown';

            document.getElementById('selected-agribusiness-name').textContent = `${agribusinessRef} - ${agriName}`;
            document.getElementById('sealed-ranges-section').style.display = 'block';
            document.getElementById('start-range-input').value = '';
            document.getElementById('end-range-input').value = '';

            renderSealedRanges();

            // Scroll to sealed ranges section
            document.getElementById('sealed-ranges-section').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function closeSealedRanges() {
            document.getElementById('sealed-ranges-section').style.display = 'none';
            selectedAgribusiness = null;
            renderDetailList(); // Refresh to show updated counts
        }

        function renderSealedRanges() {
            const container = document.getElementById('sealed-ranges-list');

            if (!selectedAgribusiness || !selectedAgribusiness.sealed_ranges || selectedAgribusiness.sealed_ranges.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>No sealed ranges added yet</p>
                    </div>
                `;
                return;
            }

            container.innerHTML = selectedAgribusiness.sealed_ranges.map(range => {
                return `
                    <div class="list-item">
                        <div class="list-item-content">
                            <div class="list-item-reference">
                                <i class="fas fa-barcode me-2"></i>
                                Range: ${range.start_range} - ${range.end_range}
                            </div>
                        </div>
                        <button class="btn btn-remove" onclick="deleteSealedRange(${range.id})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                `;
            }).join('');
        }

        function addSealedRange() {
            const startRange = document.getElementById('start-range-input').value.trim();
            const endRange = document.getElementById('end-range-input').value.trim();

            if (!startRange || !endRange) {
                showAlert('warning', 'Please enter both start and end range');
                return;
            }

            if (!selectedAgribusiness || !selectedAgribusiness.mapping_id) {
                showAlert('danger', 'Invalid agribusiness selected');
                return;
            }

            fetch('{{ route("developer.agribusiness.sealed-range.add") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    mapping_id: selectedAgribusiness.mapping_id,
                    start_range: startRange,
                    end_range: endRange
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert('success', data.message || 'Sealed range added successfully!');

                    // Add to local data
                    if (!selectedAgribusiness.sealed_ranges) {
                        selectedAgribusiness.sealed_ranges = [];
                    }
                    selectedAgribusiness.sealed_ranges.push(data.range);

                    // Clear inputs
                    document.getElementById('start-range-input').value = '';
                    document.getElementById('end-range-input').value = '';

                    // Re-render
                    renderSealedRanges();
                } else {
                    showAlert('danger', data.message || 'Failed to add sealed range');
                }
            })
            .catch(error => {
                console.error('Error adding sealed range:', error);
                showAlert('danger', 'An error occurred while adding sealed range');
            });
        }

        function deleteSealedRange(rangeId) {
            if (!confirm('Are you sure you want to delete this sealed range?')) {
                return;
            }

            fetch(`{{ url('/developer/agribusiness/sealed-range') }}/${rangeId}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert('success', data.message || 'Sealed range deleted successfully!');

                    // Remove from local data
                    if (selectedAgribusiness && selectedAgribusiness.sealed_ranges) {
                        selectedAgribusiness.sealed_ranges = selectedAgribusiness.sealed_ranges.filter(r => r.id !== rangeId);
                    }

                    // Re-render
                    renderSealedRanges();
                } else {
                    showAlert('danger', data.message || 'Failed to delete sealed range');
                }
            })
            .catch(error => {
                console.error('Error deleting sealed range:', error);
                showAlert('danger', 'An error occurred while deleting sealed range');
            });
        }
    </script>
</body>
</html>
