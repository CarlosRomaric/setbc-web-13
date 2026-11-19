<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Support Tickets Visualization</title>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
            color: #333;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
        }

        .header {
            background: white;
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            font-size: 28px;
            color: #667eea;
            margin-bottom: 10px;
        }

        .header p {
            color: #666;
            font-size: 14px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-card .value {
            font-size: 32px;
            font-weight: bold;
            color: #667eea;
        }

        .filters {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .filters h2 {
            font-size: 18px;
            margin-bottom: 15px;
            color: #333;
        }

        .filter-group {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .filter-item {
            display: flex;
            flex-direction: column;
        }

        .filter-item label {
            font-size: 14px;
            color: #666;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .filter-item select,
        .filter-item input {
            padding: 10px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s ease;
        }

        .filter-item select:focus,
        .filter-item input:focus {
            outline: none;
            border-color: #667eea;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: #667eea;
            color: white;
            align-self: flex-end;
        }

        .btn-primary:hover {
            background: #5568d3;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(102, 126, 234, 0.3);
        }

        .btn-success {
            background: #10b981;
            color: white;
            align-self: flex-end;
        }

        .btn-success:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(16, 185, 129, 0.3);
        }

        .charts-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }

        @media (max-width: 1024px) {
            .charts-grid {
                grid-template-columns: 1fr;
            }
        }

        .chart-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            min-width: 0;
            overflow: hidden;
        }

        .chart-card h3 {
            font-size: 16px;
            margin-bottom: 15px;
            color: #333;
        }

        .chart-container {
            height: 500px;
            position: relative;
            overflow: visible;
        }

        .tickets-table {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            overflow-x: auto;
        }

        .tickets-table h2 {
            font-size: 18px;
            margin-bottom: 15px;
            color: #333;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f5f5f5;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #666;
            font-size: 14px;
            border-bottom: 2px solid #e0e0e0;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
            font-size: 14px;
        }

        tr:hover {
            background: #f9f9f9;
        }

        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-pending {
            background: #fff3cd;
            color: #856404;
        }

        .badge-done {
            background: #d4edda;
            color: #155724;
        }

        .badge-incoming {
            background: #d1ecf1;
            color: #0c5460;
        }

        .badge-outgoing {
            background: #e2e3e5;
            color: #383d41;
        }

        .badge-missed {
            background: #f8d7da;
            color: #721c24;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #667eea;
            font-size: 18px;
        }

        .spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 20px auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .chart-placeholder {
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f5f5f5;
            border-radius: 8px;
            color: #999;
            font-size: 14px;
        }

        .chart-bar-item {
            padding: 16px 20px;
            background: white;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
            border: 1px solid #f0f0f0;
        }

        .chart-bar-item:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
            transform: translateY(-2px);
            border-color: #e5e7eb;
        }

        .chart-bar-label {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            margin-bottom: 10px;
            gap: 20px;
        }

        .chart-bar-label-text {
            font-size: 15px;
            font-weight: 500;
            color: #374151;
            line-height: 1.5;
            flex: 1;
            overflow: hidden;
            text-overflow: ellipsis;
            word-break: break-word;
        }

        .chart-bar-value {
            font-size: 24px;
            font-weight: 700;
            color: #667eea;
            flex-shrink: 0;
        }

        .chart-bar-track {
            background: #f3f4f6;
            height: 8px;
            border-radius: 4px;
            overflow: hidden;
            position: relative;
        }

        .chart-bar-fill {
            height: 100%;
            transition: width 1.2s cubic-bezier(0.4, 0, 0.2, 1);
            border-radius: 4px;
        }

        .chart-content {
            max-height: 480px;
            overflow-y: auto;
            overflow-x: hidden;
            padding-right: 5px;
        }

        .chart-content::-webkit-scrollbar {
            width: 6px;
        }

        .chart-content::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 3px;
        }

        .chart-content::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 3px;
        }

        .chart-content::-webkit-scrollbar-thumb:hover {
            background: #555;
        }

        .line-chart-wrapper {
            height: 100%;
            padding: 10px;
            position: relative;
        }

        .line-chart-svg {
            width: 100%;
            height: 100%;
        }

        .line-chart-grid {
            stroke: #e0e0e0;
            stroke-width: 1;
            stroke-dasharray: 3, 3;
        }

        .line-chart-axis {
            stroke: #999;
            stroke-width: 1;
        }

        .line-chart-axis-label {
            font-size: 10px;
            fill: #666;
        }

        .line-chart-line {
            fill: none;
            stroke: #667eea;
            stroke-width: 2.5;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .line-chart-area {
            fill: url(#lineGradient);
            opacity: 0.3;
        }

        .line-chart-dot {
            fill: #667eea;
            stroke: white;
            stroke-width: 2;
            cursor: pointer;
            transition: r 0.2s ease;
        }

        .line-chart-dot:hover {
            r: 6;
        }

        .line-chart-tooltip {
            position: absolute;
            background: rgba(0, 0, 0, 0.8);
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 12px;
            pointer-events: none;
            opacity: 0;
            transition: opacity 0.2s ease;
            z-index: 1000;
        }

        .line-chart-tooltip.show {
            opacity: 1;
        }

        .chart-card.full-width {
            width: 100%;
            margin-bottom: 20px;
        }

        /* Modal Styles */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            z-index: 9999;
            animation: fadeIn 0.3s ease;
        }

        .modal-overlay.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: 16px;
            max-width: 800px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
        }

        .modal-header {
            padding: 24px;
            border-bottom: 2px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: white;
            z-index: 1;
            border-radius: 16px 16px 0 0;
        }

        .modal-header h2 {
            font-size: 20px;
            color: #111827;
            margin: 0;
            font-weight: 700;
        }

        .modal-close {
            background: #f3f4f6;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            font-size: 20px;
            color: #6b7280;
        }

        .modal-close:hover {
            background: #e5e7eb;
            color: #111827;
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 24px;
        }

        .ticket-detail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }

        .ticket-detail-item {
            background: #f9fafb;
            padding: 16px;
            border-radius: 10px;
            border-left: 4px solid #667eea;
        }

        .ticket-detail-label {
            font-size: 11px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .ticket-detail-value {
            font-size: 15px;
            color: #111827;
            font-weight: 600;
        }

        .ticket-section {
            margin-bottom: 24px;
        }

        .ticket-section-title {
            font-size: 14px;
            color: #374151;
            font-weight: 700;
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 2px solid #e5e7eb;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideUp {
            from {
                transform: translateY(20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .clickable-row {
            cursor: pointer;
            transition: background-color 0.2s ease;
        }

        .clickable-row:hover {
            background-color: #f3f4f6 !important;
        }

        /* Formulaire « Nouveau ticket » */
        .header-with-action {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .btn-new-ticket {
            font-size: 15px;
            padding: 12px 22px;
        }

        .btn-secondary {
            background: #f3f4f6;
            color: #374151;
        }

        .btn-secondary:hover {
            background: #e5e7eb;
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .ticket-form fieldset {
            border: none;
            margin-bottom: 20px;
        }

        .ticket-form legend {
            font-size: 13px;
            font-weight: 700;
            color: #667eea;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
        }

        .form-field {
            display: flex;
            flex-direction: column;
        }

        .form-field.full {
            grid-column: 1 / -1;
        }

        .form-field[hidden] {
            display: none;
        }

        .form-field label {
            font-size: 13px;
            color: #4b5563;
            margin-bottom: 5px;
            font-weight: 600;
        }

        .form-field label .required {
            color: #dc2626;
        }

        .form-field input,
        .form-field select,
        .form-field textarea {
            padding: 10px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            width: 100%;
        }

        .form-field textarea {
            min-height: 90px;
            resize: vertical;
        }

        .form-field input:focus,
        .form-field select:focus,
        .form-field textarea:focus {
            outline: none;
            border-color: #667eea;
        }

        .form-field.has-error input,
        .form-field.has-error select,
        .form-field.has-error textarea,
        .form-field.has-error .select2-selection {
            border-color: #dc2626;
        }

        .field-error {
            color: #dc2626;
            font-size: 12px;
            margin-top: 4px;
        }

        .form-hint {
            color: #6b7280;
            font-size: 12px;
            margin-top: 4px;
        }

        .choice-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .choice-group label {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border: 2px solid #e0e0e0;
            border-radius: 999px;
            cursor: pointer;
            font-weight: 500;
            margin: 0;
        }

        .choice-group input {
            width: auto;
            accent-color: #667eea;
        }

        .choice-group label:has(input:checked) {
            border-color: #667eea;
            background: #eef0fd;
            color: #3b4cc0;
        }

        .form-alert {
            padding: 12px 14px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 14px;
            display: none;
        }

        .form-alert.show {
            display: block;
        }

        .form-alert.error {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .form-alert.success {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 16px;
            border-top: 2px solid #e5e7eb;
        }

        #new-ticket-modal .select2-container {
            width: 100% !important;
        }

        #new-ticket-modal .select2-container .select2-selection--single {
            height: 42px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
        }

        #new-ticket-modal .select2-container .select2-selection__rendered {
            line-height: 38px;
            padding-left: 10px;
        }

        #new-ticket-modal .select2-container .select2-selection__arrow {
            height: 40px;
        }

        .select2-dropdown {
            z-index: 10000;
        }

        @media (max-width: 600px) {
            .btn-new-ticket {
                width: 100%;
            }

            .form-actions {
                flex-direction: column-reverse;
            }

            .form-actions .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header header-with-action">
            <div>
                <h1>📊 Support Tickets Visualization</h1>
                <p>Analyse et visualisation des tickets de support - Accès développeur</p>
            </div>
            <button type="button" class="btn btn-primary btn-new-ticket" onclick="openNewTicketModal()">＋ Nouveau ticket</button>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Tickets</h3>
                <div class="value" id="stat-total">-</div>
            </div>
            <div class="stat-card">
                <h3>En Attente</h3>
                <div class="value" id="stat-pending">-</div>
            </div>
            <div class="stat-card">
                <h3>Terminés</h3>
                <div class="value" id="stat-done">-</div>
            </div>
            <div class="stat-card">
                <h3>Entrants</h3>
                <div class="value" id="stat-incoming">-</div>
            </div>
            <div class="stat-card">
                <h3>Sortants</h3>
                <div class="value" id="stat-outgoing">-</div>
            </div>
            <div class="stat-card">
                <h3>Manqués</h3>
                <div class="value" id="stat-missed">-</div>
            </div>
            <div class="stat-card" title="Nombre de coopératives différentes ayant fait l'objet d'au moins un ticket">
                <h3>Coopératives</h3>
                <div class="value" id="stat-cooperatives">-</div>
            </div>
        </div>

        <div class="filters">
            <h2>Filtres</h2>
            <div class="filter-group">
                <div class="filter-item">
                    <label for="filter-status">Statut</label>
                    <select id="filter-status">
                        <option value="all">Tous</option>
                        <option value="pending">En attente</option>
                        <option value="done">Terminé</option>
                    </select>
                </div>
                <div class="filter-item">
                    <label for="filter-call-type">Type d'appel</label>
                    <select id="filter-call-type">
                        <option value="all">Tous</option>
                        <option value="incoming">Entrant</option>
                        <option value="outgoing">Sortant</option>
                        <option value="missed">Manqué</option>
                    </select>
                </div>
                <div class="filter-item">
                    <label for="filter-start-date">Date début</label>
                    <input type="date" id="filter-start-date">
                </div>
                <div class="filter-item">
                    <label for="filter-end-date">Date fin</label>
                    <input type="date" id="filter-end-date">
                </div>
                <div class="filter-item">
                    <label style="visibility: hidden;">Action</label>
                    <button class="btn btn-primary" onclick="applyFilters()">Appliquer</button>
                </div>
                <div class="filter-item">
                    <label style="visibility: hidden;">Export</label>
                    <button class="btn btn-success" onclick="exportToExcel()">
                        <svg xmlns="http://www.w3.org/2000/svg" style="width: 16px; height: 16px; display: inline-block; vertical-align: middle; margin-right: 6px;" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        Exporter Excel
                    </button>
                </div>
            </div>
        </div>

        <div class="chart-card full-width">
            <h3>📈 Tickets par jour (30 derniers jours) - Évolution de l'activité</h3>
            <div class="chart-container">
                <div class="chart-placeholder" id="chart-by-date">
                    Chargement des données...
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                    <h3 style="margin: 0;">🏢 Top 25 coopératives (depuis Oct 2025)</h3>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <label for="motif-filter" style="font-size: 13px; color: #666; white-space: nowrap;">Filtrer par motif:</label>
                        <select id="motif-filter" multiple="multiple" style="min-width: 300px;">
                        </select>
                    </div>
                </div>
                <!-- Legend -->
                <div style="display: flex; flex-wrap: wrap; gap: 15px; padding: 12px; background: #f9fafb; border-radius: 8px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <div style="width: 12px; height: 12px; background: #667eea; border-radius: 2px;"></div>
                        <span style="font-size: 12px; color: #4b5563; font-weight: 500;">Tickets Total</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <div style="width: 12px; height: 12px; background: #f59e0b; border-radius: 2px;"></div>
                        <span style="font-size: 12px; color: #4b5563; font-weight: 500;">En Attente</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <div style="width: 12px; height: 12px; background: #10b981; border-radius: 2px;"></div>
                        <span style="font-size: 12px; color: #4b5563; font-weight: 500;">Terminés</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <div style="width: 12px; height: 12px; background: #4facfe; border-radius: 2px;"></div>
                        <span style="font-size: 12px; color: #4b5563; font-weight: 500;">Achats</span>
                    </div>
                </div>
                <div class="chart-container">
                    <div class="chart-placeholder" id="chart-by-cooperative">
                        Chargement des données...
                    </div>
                </div>
            </div>

            <div class="chart-card">
                <h3>📞 Motifs d'appel les plus fréquents (Top 15)</h3>
                <div class="chart-container">
                    <div class="chart-placeholder" id="chart-by-motif">
                        Chargement des données...
                    </div>
                </div>
            </div>
        </div>

        <div class="tickets-table">
            <h2>Liste des tickets</h2>
            <div id="loading" class="loading">
                <div class="spinner"></div>
                Chargement des tickets...
            </div>
            <div id="table-container" style="display: none;">
                <table>
                    <thead>
                        <tr>
                            <th>Numéro</th>
                            <th>Statut</th>
                            <th>Type</th>
                            <th>Téléphone</th>
                            <th>Agent</th>
                            <th>Coopérative</th>
                            <th>Date d'appel</th>
                            <th>Durée</th>
                        </tr>
                    </thead>
                    <tbody id="tickets-tbody">
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal for ticket details -->
    <div id="ticket-modal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Détails du Ticket</h2>
                <button class="modal-close" onclick="closeTicketModal()">×</button>
            </div>
            <div class="modal-body" id="modal-ticket-details">
                <div class="loading">
                    <div class="spinner"></div>
                    Chargement des détails...
                </div>
            </div>
        </div>
    </div>

    <!-- Formulaire « Nouveau ticket » : mêmes champs que l'application mobile Support Call center -->
    <div id="new-ticket-modal" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="new-ticket-title">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="new-ticket-title">Nouveau ticket de support</h2>
                <button type="button" class="modal-close" onclick="closeNewTicketModal()" aria-label="Fermer">×</button>
            </div>
            <div class="modal-body">
                <div id="new-ticket-alert" class="form-alert" role="alert"></div>

                <form id="new-ticket-form" class="ticket-form" novalidate>
                    <fieldset>
                        <legend>Appel</legend>
                        <div class="form-grid">
                            <div class="form-field full" data-field="call_type">
                                <label>Type d'appel <span class="required">*</span></label>
                                <div class="choice-group">
                                    @foreach ($formOptions['call_types'] as $value => $label)
                                        <label><input type="radio" name="call_type" value="{{ $value }}" @if ($loop->first) checked @endif> {{ $label }}</label>
                                    @endforeach
                                </div>
                            </div>
                            <div class="form-field" data-field="phone_number">
                                <label for="nt-phone">Numéro de téléphone <span class="required">*</span></label>
                                <input type="tel" id="nt-phone" name="phone_number" inputmode="tel" placeholder="0700000000" autocomplete="off" required>
                            </div>
                            <div class="form-field" data-field="call_time">
                                <label for="nt-call-time">Date et heure <span class="required">*</span></label>
                                <input type="datetime-local" id="nt-call-time" name="call_time" required>
                            </div>
                            <div class="form-field" data-field="call_duration">
                                <label for="nt-duration">Durée (minutes)</label>
                                <input type="number" id="nt-duration" min="0" step="0.5" placeholder="ex. 3">
                                <span class="form-hint">Laisser vide pour un appel manqué.</span>
                            </div>
                            <div class="form-field" data-field="canal_contact">
                                <label for="nt-canal">Canal de contact <span class="required">*</span></label>
                                <select id="nt-canal" name="canal_contact" required>
                                    @foreach ($formOptions['canaux_contact'] as $canal)
                                        <option value="{{ $canal }}">{{ $canal }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>Appelant</legend>
                        <div class="form-grid">
                            <div class="form-field" data-field="fonction_appelant">
                                <label for="nt-fonction">Fonction de l'appelant <span class="required">*</span></label>
                                <select id="nt-fonction" name="fonction_appelant" required>
                                    <option value="">— Choisir —</option>
                                    @foreach ($formOptions['fonctions_appelant'] as $fonction)
                                        <option value="{{ $fonction }}">{{ $fonction }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field coop-only" data-field="cooperative" hidden>
                                <label for="nt-cooperative">Coopérative <span class="required">*</span></label>
                                <select id="nt-cooperative" name="cooperative">
                                    <option value="">— Choisir —</option>
                                    @foreach ($formOptions['cooperatives'] as $coop)
                                        <option value="{{ $coop['name'] }}" data-delegation="{{ $coop['delegation'] }}" data-reference="{{ $coop['reference'] }}">{{ $coop['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field coop-only" data-field="matricule" hidden>
                                <label for="nt-matricule">Matricule</label>
                                <select id="nt-matricule" name="matricule">
                                    <option value="">— Choisir —</option>
                                    @foreach ($formOptions['matricules'] as $coop)
                                        <option value="{{ $coop['reference'] }}" data-cooperative="{{ $coop['name'] }}">{{ $coop['reference'] }} — {{ $coop['name'] }}</option>
                                    @endforeach
                                </select>
                                <span class="form-hint">Référence SC de la coopérative ; se remplit avec elle.</span>
                            </div>
                            <div class="form-field" data-field="delegation_regionale">
                                <label for="nt-delegation">Délégation régionale</label>
                                <select id="nt-delegation" name="delegation_regionale">
                                    <option value="">— Aucune —</option>
                                    @foreach ($formOptions['delegations'] as $delegation)
                                        <option value="{{ $delegation }}">{{ $delegation }}</option>
                                    @endforeach
                                </select>
                                <span class="form-hint">Remplie d'après la coopérative choisie.</span>
                            </div>
                            <div class="form-field" data-field="localite">
                                <label for="nt-localite">Localité</label>
                                <input type="text" id="nt-localite" name="localite" maxlength="255">
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>Requête</legend>
                        <div class="form-grid">
                            <div class="form-field" data-field="motif_appel">
                                <label for="nt-motif">Motif de l'appel <span class="required">*</span></label>
                                <select id="nt-motif" name="motif_appel" required>
                                    <option value="">— Choisir —</option>
                                    @foreach ($formOptions['motifs_appel'] as $motif)
                                        <option value="{{ $motif }}">{{ $motif }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field" data-field="domaine_resolution">
                                <label for="nt-domaine">Domaine de résolution</label>
                                <select id="nt-domaine" name="domaine_resolution">
                                    <option value="">— Aucun —</option>
                                    @foreach ($formOptions['domaines_resolution'] as $domaine)
                                        <option value="{{ $domaine }}">{{ $domaine }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field full" data-field="notes">
                                <label for="nt-notes">Notes</label>
                                <textarea id="nt-notes" name="notes" maxlength="5000" placeholder="Ce que l'appelant demande, ce qui a été fait…"></textarea>
                            </div>
                            <div class="form-field full" data-field="attachments">
                                <label for="nt-attachments">Pièces jointes</label>
                                <input type="file" id="nt-attachments" name="attachments[]" multiple
                                       accept=".{{ str_replace(',', ',.', $formOptions['attachments']['mimes']) }}">
                                <span class="form-hint">{{ $formOptions['attachments']['max_files'] }} fichiers max, {{ intdiv($formOptions['attachments']['max_kb'], 1024) }} Mo chacun (images, PDF, Word).</span>
                            </div>
                            <div class="form-field full" data-field="status">
                                <label>Statut <span class="required">*</span></label>
                                <div class="choice-group">
                                    @foreach ($formOptions['statuses'] as $value => $label)
                                        <label><input type="radio" name="status" value="{{ $value }}" @if ($value === 'done') checked @endif> {{ $label }}</label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeNewTicketModal()">Annuler</button>
                        <button type="submit" class="btn btn-primary" id="nt-submit">Enregistrer le ticket</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Global data storage
        let ticketsData = null;

        // ---------- Formulaire « Nouveau ticket » ----------
        let newTicketSelect2Ready = false;

        function nowForDatetimeLocal() {
            const d = new Date();
            d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
            return d.toISOString().slice(0, 16);
        }

        function openNewTicketModal() {
            resetNewTicketForm();
            document.getElementById('new-ticket-modal').classList.add('show');

            if (!newTicketSelect2Ready) {
                // Coopérative et matricule (référence SC) se remplissent l'un l'autre ;
                // la délégation suit la coopérative. Marche avec select2 ou en liste simple.
                $('#nt-cooperative').on('change', function () {
                    const selected = $(this).find(':selected');
                    if (selected.data('delegation')) {
                        $('#nt-delegation').val(selected.data('delegation'));
                    }
                    const reference = selected.data('reference');
                    if ($(this).val() === '') {
                        setSelectValue('#nt-matricule', '');
                    } else if (reference && $('#nt-matricule').val() !== String(reference)) {
                        setSelectValue('#nt-matricule', String(reference));
                    } else if (!reference) {
                        // Nom porté par plusieurs coopératives : le matricule se choisit à part.
                        const current = $('#nt-matricule').find(':selected').data('cooperative');
                        if (current !== $(this).val()) setSelectValue('#nt-matricule', '');
                    }
                });
                $('#nt-matricule').on('change', function () {
                    const cooperative = $(this).find(':selected').data('cooperative');
                    if (cooperative && $('#nt-cooperative').val() !== cooperative) {
                        $('#nt-cooperative').val(cooperative).trigger('change');
                    }
                });
                $('#nt-fonction').on('change', toggleCooperativeFields);

                // Recherche dans les ~700 coopératives et matricules et ~40 motifs ; si le
                // CDN select2 ne répond pas, les listes simples restent utilisables.
                if ($.fn.select2) {
                    const parent = $('#new-ticket-modal');
                    $('#nt-cooperative').select2({ dropdownParent: parent, placeholder: '— Choisir —', allowClear: true, width: '100%' });
                    $('#nt-matricule').select2({ dropdownParent: parent, placeholder: '— Choisir —', allowClear: true, width: '100%' });
                    $('#nt-motif').select2({ dropdownParent: parent, width: '100%' });
                }
                newTicketSelect2Ready = true;
            }
            toggleCooperativeFields();

            setTimeout(() => document.getElementById('nt-phone').focus(), 50);
        }

        // Fonctions rattachées à une coopérative : coopérative obligatoire et visible.
        const FONCTIONS_COOPERATIVE = @json($formOptions['fonctions_cooperative']);

        // Change la valeur d'une liste sans relancer ses écouteurs 'change',
        // en tenant select2 à jour s'il est chargé.
        function setSelectValue(selector, value) {
            $(selector).val(value);
            if ($.fn.select2) $(selector).trigger('change.select2');
        }

        function toggleCooperativeFields() {
            const visible = FONCTIONS_COOPERATIVE.includes(document.getElementById('nt-fonction').value);
            document.querySelectorAll('#new-ticket-form .coop-only').forEach(field => {
                field.hidden = !visible;
            });
            document.getElementById('nt-cooperative').required = visible;
            if (!visible) {
                // Champs masqués : on ne les envoie pas avec une ancienne valeur.
                setSelectValue('#nt-cooperative', '');
                setSelectValue('#nt-matricule', '');
            }
        }

        function closeNewTicketModal() {
            document.getElementById('new-ticket-modal').classList.remove('show');
        }

        function resetNewTicketForm() {
            const form = document.getElementById('new-ticket-form');
            form.reset();
            document.getElementById('nt-call-time').value = nowForDatetimeLocal();
            document.getElementById('nt-call-time').max = nowForDatetimeLocal();
            $('#nt-cooperative, #nt-matricule, #nt-motif').val('');
            if ($.fn.select2) $('#nt-cooperative, #nt-matricule, #nt-motif').trigger('change.select2');
            toggleCooperativeFields();
            clearNewTicketErrors();
            showNewTicketAlert('', null);
        }

        function clearNewTicketErrors() {
            document.querySelectorAll('#new-ticket-form .form-field').forEach(field => {
                field.classList.remove('has-error');
                const err = field.querySelector('.field-error');
                if (err) err.remove();
            });
        }

        function showNewTicketAlert(message, type) {
            const alert = document.getElementById('new-ticket-alert');
            alert.textContent = message;
            alert.className = 'form-alert' + (type ? ' show ' + type : '');
        }

        function showNewTicketErrors(errors) {
            let first = null;
            Object.entries(errors).forEach(([name, messages]) => {
                const key = name.startsWith('attachments') ? 'attachments' : name;
                const field = document.querySelector(`#new-ticket-form [data-field="${key}"]`);
                if (!field) return;
                field.classList.add('has-error');
                if (!field.querySelector('.field-error')) {
                    const err = document.createElement('span');
                    err.className = 'field-error';
                    err.textContent = messages[0];
                    field.appendChild(err);
                }
                first = first || field;
            });
            if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        document.getElementById('new-ticket-form').addEventListener('submit', function (event) {
            event.preventDefault();
            clearNewTicketErrors();
            showNewTicketAlert('', null);

            const form = event.target;
            const data = new FormData(form);

            // La durée se saisit en minutes, l'API la stocke en secondes (comme le mobile).
            const minutes = document.getElementById('nt-duration').value;
            if (minutes !== '') {
                data.set('call_duration', Math.round(parseFloat(minutes) * 60));
            }

            const submit = document.getElementById('nt-submit');
            submit.disabled = true;
            submit.textContent = 'Enregistrement…';

            fetch('{{ route('support.tickets.store') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                },
                body: data,
            })
            .then(async response => {
                const body = await response.json().catch(() => ({}));
                if (response.status === 422) {
                    showNewTicketAlert('Le ticket n\'a pas été enregistré : corrigez les champs en rouge.', 'error');
                    showNewTicketErrors(body.errors || {});
                    return;
                }
                if (response.status === 419) {
                    showNewTicketAlert('Votre session a expiré : rechargez la page puis recommencez.', 'error');
                    return;
                }
                if (!response.ok) {
                    showNewTicketAlert(body.message && response.status === 403 ? body.message : 'Erreur serveur : le ticket n\'a pas été enregistré. Réessayez.', 'error');
                    return;
                }
                resetNewTicketForm();
                showNewTicketAlert((body.message || 'Ticket enregistré.') + ' Vous pouvez saisir le suivant.', 'success');
                applyFilters();
            })
            .catch(() => {
                showNewTicketAlert('Connexion impossible : le ticket n\'a pas été enregistré. Réessayez.', 'error');
            })
            .finally(() => {
                submit.disabled = false;
                submit.textContent = 'Enregistrer le ticket';
            });
        });

        document.getElementById('new-ticket-modal').addEventListener('click', function (event) {
            if (event.target === this) closeNewTicketModal();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') closeNewTicketModal();
        });
        // ---------- Fin formulaire « Nouveau ticket » ----------

        // Load data on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadData();
        });

        // Apply filters
        function applyFilters() {
            const status = document.getElementById('filter-status').value;
            const callType = document.getElementById('filter-call-type').value;
            const startDate = document.getElementById('filter-start-date').value;
            const endDate = document.getElementById('filter-end-date').value;

            const params = new URLSearchParams();
            if (status !== 'all') params.append('status', status);
            if (callType !== 'all') params.append('call_type', callType);
            if (startDate) params.append('start_date', startDate);
            if (endDate) params.append('end_date', endDate);

            loadData(params.toString());
        }

        // Export to Excel
        function exportToExcel() {
            const status = document.getElementById('filter-status').value;
            const callType = document.getElementById('filter-call-type').value;
            const startDate = document.getElementById('filter-start-date').value;
            const endDate = document.getElementById('filter-end-date').value;

            const params = new URLSearchParams();
            if (status !== 'all') params.append('status', status);
            if (callType !== 'all') params.append('call_type', callType);
            if (startDate) params.append('start_date', startDate);
            if (endDate) params.append('end_date', endDate);

            const exportUrl = '/support-tickets/export' + (params.toString() ? '?' + params.toString() : '');
            window.location.href = exportUrl;
        }

        // Load data from API
        function loadData(queryString = '') {
            const url = '/support-tickets/data' + (queryString ? '?' + queryString : '');

            fetch(url, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                ticketsData = data;
                updateStats(data.stats);
                updateCharts(data.charts);
                updateTable(data.tickets);
            })
            .catch(error => {
                console.error('Error loading data:', error);
                document.getElementById('loading').innerHTML = '<p style="color: red;">Erreur lors du chargement des données</p>';
            });
        }

        // Update statistics
        function updateStats(stats) {
            document.getElementById('stat-total').textContent = stats.total.toLocaleString();
            document.getElementById('stat-pending').textContent = stats.pending.toLocaleString();
            document.getElementById('stat-done').textContent = stats.done.toLocaleString();
            document.getElementById('stat-incoming').textContent = stats.incoming.toLocaleString();
            document.getElementById('stat-outgoing').textContent = stats.outgoing.toLocaleString();
            document.getElementById('stat-missed').textContent = stats.missed.toLocaleString();
            document.getElementById('stat-cooperatives').textContent = stats.cooperatives.toLocaleString();
        }

        // Update charts with improved rendering
        function updateCharts(charts) {
            // Store cooperative data globally for filtering
            window.cooperativeData = charts.byCooperative;

            // Populate motif filter dropdown
            populateMotifFilter(charts.byCooperative);

            // By Date Chart - Line Chart
            renderLineChart('chart-by-date', charts.byDate, {
                labelKey: 'date',
                valueKey: 'count',
                color: '#667eea',
                emptyMessage: 'Aucune donnée disponible'
            });

            // By Cooperative Chart - Multiple metrics
            renderCooperativeChart('chart-by-cooperative', charts.byCooperative, {
                labelKey: 'cooperative',
                ticketCountKey: 'ticket_count',
                pendingCountKey: 'pending_count',
                doneCountKey: 'done_count',
                purchaseCountKey: 'purchase_count',
                emptyMessage: 'Aucune donnée disponible'
            });

            // By Motif Chart
            renderBarChart('chart-by-motif', charts.byMotif, {
                labelKey: 'motif_appel',
                valueKey: 'count',
                color: '#4facfe',
                emptyMessage: 'Aucune donnée disponible'
            });
        }

        // Populate motif filter dropdown
        function populateMotifFilter(cooperativeData) {
            const motifFilter = $('#motif-filter');
            const allMotifs = new Set();

            // Collect all unique motifs from all cooperatives
            cooperativeData.forEach(coop => {
                if (coop.top_motifs && coop.top_motifs.length > 0) {
                    coop.top_motifs.forEach(m => {
                        allMotifs.add(m.motif);
                    });
                }
            });

            // Sort motifs alphabetically
            const sortedMotifs = Array.from(allMotifs).sort();

            // Clear existing options
            motifFilter.empty();

            // Add motif options
            sortedMotifs.forEach(motif => {
                const option = new Option(motif, motif, false, false);
                motifFilter.append(option);
            });

            // Initialize Select2
            motifFilter.select2({
                placeholder: 'Sélectionner un ou plusieurs motifs',
                allowClear: true,
                width: '100%',
                closeOnSelect: false
            });

            // Add event listener for filter change
            motifFilter.on('change', filterCooperativesByMotif);
        }

        // Filter cooperatives by selected motifs
        function filterCooperativesByMotif() {
            const selectedMotifs = $('#motif-filter').val();
            let filteredData = window.cooperativeData;

            if (selectedMotifs && selectedMotifs.length > 0) {
                // Filter cooperatives that have at least one of the selected motifs in their top_motifs
                filteredData = window.cooperativeData.filter(coop => {
                    if (!coop.top_motifs || coop.top_motifs.length === 0) {
                        return false;
                    }
                    return coop.top_motifs.some(m => selectedMotifs.includes(m.motif));
                });
            }

            // Re-render the cooperative chart with filtered data
            renderCooperativeChart('chart-by-cooperative', filteredData, {
                labelKey: 'cooperative',
                ticketCountKey: 'ticket_count',
                pendingCountKey: 'pending_count',
                doneCountKey: 'done_count',
                purchaseCountKey: 'purchase_count',
                emptyMessage: selectedMotifs && selectedMotifs.length > 0
                    ? `Aucune coopérative n'a les motifs sélectionnés`
                    : 'Aucune donnée disponible'
            });
        }

        // Line chart renderer for time series data
        function renderLineChart(containerId, data, options) {
            const container = document.getElementById(containerId);

            if (!data || data.length === 0) {
                container.innerHTML = `<div class="chart-placeholder">${options.emptyMessage}</div>`;
                return;
            }

            const width = container.offsetWidth - 40;
            const height = 280;
            const padding = { top: 20, right: 30, bottom: 40, left: 50 };
            const chartWidth = width - padding.left - padding.right;
            const chartHeight = height - padding.top - padding.bottom;

            // Get values
            const values = data.map(d => d[options.valueKey]);
            const labels = data.map(d => d[options.labelKey]);
            const maxValue = Math.max(...values);
            const minValue = Math.min(...values);
            const valueRange = maxValue - minValue || 1;

            // Create tooltip
            const tooltipId = `tooltip-${containerId}`;
            let tooltipHtml = `<div id="${tooltipId}" class="line-chart-tooltip"></div>`;

            // Create SVG
            let svgHtml = `
                <div class="line-chart-wrapper">
                    ${tooltipHtml}
                    <svg class="line-chart-svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}">
                        <defs>
                            <linearGradient id="lineGradient-${containerId}" x1="0%" y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" style="stop-color:${options.color};stop-opacity:0.5" />
                                <stop offset="100%" style="stop-color:${options.color};stop-opacity:0" />
                            </linearGradient>
                        </defs>
                        <g transform="translate(${padding.left}, ${padding.top})">
            `;

            // Draw horizontal grid lines
            const gridLines = 5;
            for (let i = 0; i <= gridLines; i++) {
                const y = (chartHeight / gridLines) * i;
                const value = Math.round(maxValue - (valueRange / gridLines) * i);
                svgHtml += `
                    <line class="line-chart-grid" x1="0" y1="${y}" x2="${chartWidth}" y2="${y}" />
                    <text class="line-chart-axis-label" x="-10" y="${y + 4}" text-anchor="end">${value}</text>
                `;
            }

            // Calculate points for line
            const points = data.map((d, i) => {
                const x = (chartWidth / (data.length - 1)) * i;
                const value = d[options.valueKey];
                const y = chartHeight - ((value - minValue) / valueRange) * chartHeight;
                return { x, y, value, label: d[options.labelKey] };
            });

            // Create area path
            let areaPath = `M 0,${chartHeight}`;
            points.forEach(p => {
                areaPath += ` L ${p.x},${p.y}`;
            });
            areaPath += ` L ${chartWidth},${chartHeight} Z`;

            // Create line path
            let linePath = `M ${points[0].x},${points[0].y}`;
            points.forEach((p, i) => {
                if (i > 0) {
                    linePath += ` L ${p.x},${p.y}`;
                }
            });

            // Draw area
            svgHtml += `<path class="line-chart-area" d="${areaPath}" fill="url(#lineGradient-${containerId})" />`;

            // Draw line
            svgHtml += `<path class="line-chart-line" d="${linePath}" />`;

            // Draw dots
            points.forEach((p, i) => {
                svgHtml += `
                    <circle
                        class="line-chart-dot"
                        cx="${p.x}"
                        cy="${p.y}"
                        r="4"
                        data-value="${p.value}"
                        data-label="${p.label}"
                        data-index="${i}"
                    />
                `;
            });

            // Draw X-axis labels (show every few labels to avoid crowding)
            const labelStep = Math.ceil(data.length / 10);
            data.forEach((d, i) => {
                if (i % labelStep === 0 || i === data.length - 1) {
                    const x = points[i].x;
                    const label = d[options.labelKey];
                    const shortLabel = label.substring(5); // Show MM-DD instead of YYYY-MM-DD
                    svgHtml += `
                        <text
                            class="line-chart-axis-label"
                            x="${x}"
                            y="${chartHeight + 20}"
                            text-anchor="middle"
                            transform="rotate(-45, ${x}, ${chartHeight + 20})"
                        >${shortLabel}</text>
                    `;
                }
            });

            svgHtml += `
                        </g>
                    </svg>
                </div>
            `;

            container.innerHTML = svgHtml;

            // Add tooltip interactivity
            const tooltip = document.getElementById(tooltipId);
            const dots = container.querySelectorAll('.line-chart-dot');

            dots.forEach(dot => {
                dot.addEventListener('mouseenter', function(e) {
                    const value = this.getAttribute('data-value');
                    const label = this.getAttribute('data-label');

                    tooltip.innerHTML = `
                        <div><strong>${label}</strong></div>
                        <div>${value} ticket${value > 1 ? 's' : ''}</div>
                    `;

                    const rect = this.getBoundingClientRect();
                    const containerRect = container.getBoundingClientRect();

                    tooltip.style.left = (rect.left - containerRect.left) + 'px';
                    tooltip.style.top = (rect.top - containerRect.top - 50) + 'px';
                    tooltip.classList.add('show');
                });

                dot.addEventListener('mouseleave', function() {
                    tooltip.classList.remove('show');
                });
            });
        }

        // Generic bar chart renderer
        function renderBarChart(containerId, data, options) {
            const container = document.getElementById(containerId);

            if (!data || data.length === 0) {
                container.innerHTML = `<div class="chart-placeholder">${options.emptyMessage}</div>`;
                return;
            }

            const maxCount = Math.max(...data.map(d => d[options.valueKey]));

            // Create gradient color based on base color
            const baseColor = options.color;

            const html = `
                <div class="chart-content">
                    ${data.map((item, index) => {
                        const label = item[options.labelKey] || 'N/A';
                        const value = item[options.valueKey];
                        const percentage = (value / maxCount) * 100;

                        // Truncate long labels
                        const displayLabel = label.length > 80 ? label.substring(0, 77) + '...' : label;

                        return `
                            <div class="chart-bar-item">
                                <div class="chart-bar-label">
                                    <div class="chart-bar-label-text" title="${label}">${displayLabel}</div>
                                    <span class="chart-bar-value">${value}</span>
                                </div>
                                <div class="chart-bar-track">
                                    <div class="chart-bar-fill" style="width: 0%; background: ${baseColor};" data-width="${percentage}"></div>
                                </div>
                            </div>
                        `;
                    }).join('')}
                </div>
            `;

            container.innerHTML = html;

            // Animate bars after render
            setTimeout(() => {
                const fills = container.querySelectorAll('.chart-bar-fill');
                fills.forEach(fill => {
                    const width = fill.getAttribute('data-width');
                    fill.style.width = width + '%';
                });
            }, 100);
        }

        // Helper function to adjust color brightness
        function adjustBrightness(color, percent) {
            const num = parseInt(color.replace('#', ''), 16);
            const amt = Math.round(2.55 * percent);
            const R = (num >> 16) + amt;
            const G = (num >> 8 & 0x00FF) + amt;
            const B = (num & 0x0000FF) + amt;
            return '#' + (0x1000000 + (R < 255 ? R < 1 ? 0 : R : 255) * 0x10000 +
                (G < 255 ? G < 1 ? 0 : G : 255) * 0x100 +
                (B < 255 ? B < 1 ? 0 : B : 255))
                .toString(16).slice(1);
        }

        // Update tickets table
        function updateTable(tickets) {
            const tbody = document.getElementById('tickets-tbody');

            if (tickets.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: #999;">Aucun ticket trouvé</td></tr>';
            } else {
                tbody.innerHTML = tickets.map(ticket => `
                    <tr class="clickable-row" onclick="showTicketDetails('${ticket.id}')" data-ticket-id="${ticket.id}">
                        <td>${ticket.ticket_number || '-'}</td>
                        <td><span class="badge badge-${ticket.status}">${ticket.status === 'pending' ? 'En attente' : 'Terminé'}</span></td>
                        <td><span class="badge badge-${ticket.call_type}">${ticket.call_type === 'incoming' ? 'Entrant' : ticket.call_type === 'outgoing' ? 'Sortant' : 'Manqué'}</span></td>
                        <td>${ticket.phone_number || '-'}</td>
                        <td>${ticket.support_user ? (ticket.support_user.firstname + ' ' + ticket.support_user.lastname) : '-'}</td>
                        <td>${ticket.cooperative || '-'}</td>
                        <td>${ticket.call_time ? new Date(ticket.call_time).toLocaleString('fr-FR') : '-'}</td>
                        <td>${ticket.call_duration ? ticket.call_duration + 's' : '-'}</td>
                    </tr>
                `).join('');
            }

            document.getElementById('loading').style.display = 'none';
            document.getElementById('table-container').style.display = 'block';
        }

        // Show ticket details in modal
        function showTicketDetails(ticketId) {
            const modal = document.getElementById('ticket-modal');
            const modalBody = document.getElementById('modal-ticket-details');

            // Show modal with loading state
            modal.classList.add('show');
            modalBody.innerHTML = `
                <div class="loading">
                    <div class="spinner"></div>
                    Chargement des détails...
                </div>
            `;

            // Fetch ticket details
            fetch(`/support-tickets/${ticketId}`, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                }
            })
            .then(response => response.json())
            .then(ticket => {
                renderTicketDetails(ticket);
            })
            .catch(error => {
                console.error('Error loading ticket details:', error);
                modalBody.innerHTML = '<p style="color: red; text-align: center;">Erreur lors du chargement des détails</p>';
            });
        }

        // Render ticket details in modal
        function renderTicketDetails(ticket) {
            const modalBody = document.getElementById('modal-ticket-details');

            const statusBadge = ticket.status === 'pending' ?
                '<span class="badge badge-pending">En attente</span>' :
                '<span class="badge badge-done">Terminé</span>';

            const callTypeBadge = ticket.call_type === 'incoming' ?
                '<span class="badge badge-incoming">Entrant</span>' :
                ticket.call_type === 'outgoing' ?
                '<span class="badge badge-outgoing">Sortant</span>' :
                '<span class="badge badge-missed">Manqué</span>';

            modalBody.innerHTML = `
                <div class="ticket-section">
                    <div class="ticket-section-title">Informations générales</div>
                    <div class="ticket-detail-grid">
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Numéro du Ticket</div>
                            <div class="ticket-detail-value">${ticket.ticket_number || 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Statut</div>
                            <div class="ticket-detail-value">${statusBadge}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Type d'appel</div>
                            <div class="ticket-detail-value">${callTypeBadge}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Numéro de téléphone</div>
                            <div class="ticket-detail-value">${ticket.phone_number || 'N/A'}</div>
                        </div>
                    </div>
                </div>

                <div class="ticket-section">
                    <div class="ticket-section-title">Détails de l'appel</div>
                    <div class="ticket-detail-grid">
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Date et heure de l'appel</div>
                            <div class="ticket-detail-value">${ticket.call_time ? new Date(ticket.call_time).toLocaleString('fr-FR', { dateStyle: 'long', timeStyle: 'medium' }) : 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Durée de l'appel</div>
                            <div class="ticket-detail-value">${ticket.call_duration ? ticket.call_duration + ' secondes' : 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Motif de l'appel</div>
                            <div class="ticket-detail-value">${ticket.motif_appel || 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Sous-motif</div>
                            <div class="ticket-detail-value">${ticket.sous_motif || 'N/A'}</div>
                        </div>
                    </div>
                </div>

                <div class="ticket-section">
                    <div class="ticket-section-title">Agent et Coopérative</div>
                    <div class="ticket-detail-grid">
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Agent de support</div>
                            <div class="ticket-detail-value">${ticket.support_user ? (ticket.support_user.firstname + ' ' + ticket.support_user.lastname) : 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Email de l'agent</div>
                            <div class="ticket-detail-value">${ticket.support_user?.email || 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Coopérative</div>
                            <div class="ticket-detail-value">${ticket.cooperative || 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">ID Agribusiness</div>
                            <div class="ticket-detail-value">${ticket.agribusiness_id || 'N/A'}</div>
                        </div>
                    </div>
                </div>

                ${ticket.notes ? `
                    <div class="ticket-section">
                        <div class="ticket-section-title">Notes</div>
                        <div style="background: #f9fafb; padding: 16px; border-radius: 10px; border-left: 4px solid #667eea;">
                            <p style="margin: 0; color: #374151; line-height: 1.6;">${ticket.notes}</p>
                        </div>
                    </div>
                ` : ''}

                <div class="ticket-section">
                    <div class="ticket-section-title">Informations système</div>
                    <div class="ticket-detail-grid">
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Créé le</div>
                            <div class="ticket-detail-value">${ticket.created_at ? new Date(ticket.created_at).toLocaleString('fr-FR') : 'N/A'}</div>
                        </div>
                        <div class="ticket-detail-item">
                            <div class="ticket-detail-label">Mis à jour le</div>
                            <div class="ticket-detail-value">${ticket.updated_at ? new Date(ticket.updated_at).toLocaleString('fr-FR') : 'N/A'}</div>
                        </div>
                    </div>
                </div>
            `;
        }

        // Close modal
        function closeTicketModal() {
            const modal = document.getElementById('ticket-modal');
            modal.classList.remove('show');
        }

        // Close modal when clicking outside
        document.addEventListener('click', function(event) {
            const modal = document.getElementById('ticket-modal');
            if (event.target === modal) {
                closeTicketModal();
            }
        });

        // Close modal with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeTicketModal();
            }
        });

        // Cooperative chart renderer with tickets and purchases
        function renderCooperativeChart(containerId, data, options) {
            const container = document.getElementById(containerId);

            if (!data || data.length === 0) {
                container.innerHTML = `<div class="chart-placeholder">${options.emptyMessage}</div>`;
                return;
            }

            const maxTickets = Math.max(...data.map(d => d[options.ticketCountKey]));
            const maxPurchases = Math.max(...data.map(d => d[options.purchaseCountKey]));

            const html = `
                <div class="chart-content">
                    ${data.map((item, index) => {
                        let label = item[options.labelKey] || 'N/A';
                        // Replace "Alyssa Bridges" with "Tickets Producteurs"
                        const isAlyssaBridges = label === 'Alyssa Bridges';
                        if (isAlyssaBridges) {
                            label = 'Tickets Producteurs';
                        }

                        const ticketCount = item[options.ticketCountKey];
                        const pendingCount = item[options.pendingCountKey];
                        const doneCount = item[options.doneCountKey];
                        const purchaseCount = item[options.purchaseCountKey];

                        const ticketPercentage = (ticketCount / maxTickets) * 100;
                        const purchasePercentage = (purchaseCount / maxPurchases) * 100;

                        const pendingPercent = ticketCount > 0 ? ((pendingCount / ticketCount) * 100).toFixed(0) : 0;
                        const donePercent = ticketCount > 0 ? ((doneCount / ticketCount) * 100).toFixed(0) : 0;

                        const displayLabel = label.length > 80 ? label.substring(0, 77) + '...' : label;
                        const topMotifs = item.top_motifs || [];
                        const agribusinessId = item.agribusiness_id;

                        const motifsHtml = topMotifs.length > 0 ? `
                            <div style="margin-top: 8px; padding-top: 8px; border-top: 1px solid #f0f0f0;">
                                <div style="font-size: 11px; color: #888; margin-bottom: 4px;">Top motifs:</div>
                                <div style="display: flex; flex-wrap: wrap; gap: 4px;">
                                    ${topMotifs.map(m => `
                                        <span style="font-size: 10px; background: #f3f4f6; padding: 2px 6px; border-radius: 4px; color: #6b7280;">
                                            ${m.motif.length > 25 ? m.motif.substring(0, 22) + '...' : m.motif} (${m.count})
                                        </span>
                                    `).join('')}
                                </div>
                            </div>
                        ` : '';

                        const cooperativeLink = agribusinessId && !isAlyssaBridges
                            ? `<a href="/admin/resources/agribusinesses/${agribusinessId}"
                                  class="chart-bar-label-text"
                                  title="${label}"
                                  style="cursor: pointer; text-decoration: none; color: #374151;"
                                  onmouseover="this.style.color='#667eea'; this.style.textDecoration='underline';"
                                  onmouseout="this.style.color='#374151'; this.style.textDecoration='none';"
                                  target="_blank">${displayLabel}</a>`
                            : `<div class="chart-bar-label-text" title="${label}">${displayLabel}</div>`;

                        return `
                            <div class="chart-bar-item">
                                ${cooperativeLink}
                                <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin-top: 8px;">
                                    <div style="display: flex; align-items: center; gap: 6px; background: #eef2ff; padding: 4px 10px; border-radius: 6px;">
                                        <div style="width: 12px; height: 12px; background: #667eea; border-radius: 2px;"></div>
                                        <span style="font-size: 11px; color: #6366f1; font-weight: 500;">Total:</span>
                                        <span style="font-size: 13px; font-weight: 700; color: #667eea;">${ticketCount}</span>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 6px; background: #fffbeb; padding: 4px 10px; border-radius: 6px;">
                                        <div style="width: 12px; height: 12px; background: #f59e0b; border-radius: 2px;"></div>
                                        <span style="font-size: 11px; color: #d97706; font-weight: 500;">En attente:</span>
                                        <span style="font-size: 12px; font-weight: 700; color: #f59e0b;">${pendingCount}</span>
                                        <span style="font-size: 10px; color: #92400e;">(${pendingPercent}%)</span>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 6px; background: #f0fdf4; padding: 4px 10px; border-radius: 6px;">
                                        <div style="width: 12px; height: 12px; background: #10b981; border-radius: 2px;"></div>
                                        <span style="font-size: 11px; color: #059669; font-weight: 500;">Terminés:</span>
                                        <span style="font-size: 12px; font-weight: 700; color: #10b981;">${doneCount}</span>
                                        <span style="font-size: 10px; color: #065f46;">(${donePercent}%)</span>
                                    </div>
                                    ${!isAlyssaBridges ? `
                                    <div style="display: flex; align-items: center; gap: 6px; background: #eff6ff; padding: 4px 10px; border-radius: 6px;">
                                        <div style="width: 12px; height: 12px; background: #4facfe; border-radius: 2px;"></div>
                                        <span style="font-size: 11px; color: #0284c7; font-weight: 500;">Achats:</span>
                                        <span style="font-size: 13px; font-weight: 700; color: #4facfe;">${purchaseCount}</span>
                                    </div>
                                    ` : ''}
                                </div>
                                ${!isAlyssaBridges ? `
                                <div style="margin-top: 10px; padding-top: 10px; border-top: 1px solid #e5e7eb;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div style="display: flex; flex-direction: column; gap: 2px;">
                                            <span style="font-size: 10px; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.5px;">Nombre de Tickets</span>
                                            <div style="display: flex; align-items: baseline; gap: 4px;">
                                                <span style="font-size: 18px; font-weight: 700; color: #667eea;">${ticketCount}</span>
                                                <span style="font-size: 10px; color: #9ca3af;">tickets</span>
                                            </div>
                                        </div>
                                        <div style="width: 2px; height: 30px; background: #e5e7eb;"></div>
                                        <div style="display: flex; flex-direction: column; gap: 2px;">
                                            <span style="font-size: 10px; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.5px;">Achats effectués</span>
                                            <div style="display: flex; align-items: baseline; gap: 4px;">
                                                <span style="font-size: 18px; font-weight: 700; color: #4facfe;">${purchaseCount}</span>
                                                <span style="font-size: 10px; color: #9ca3af;">achats</span>
                                            </div>
                                        </div>
                                        <div style="width: 2px; height: 30px; background: #e5e7eb;"></div>
                                        <div style="display: flex; flex-direction: column; gap: 2px;">
                                            <span style="font-size: 10px; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.5px;">Taux de support</span>
                                            <div style="display: flex; align-items: center; gap: 6px;">
                                                <span style="font-size: 18px; font-weight: 700; color: ${purchaseCount > 0 ? (ticketCount / purchaseCount >= 2 ? '#ef4444' : ticketCount / purchaseCount >= 1 ? '#f59e0b' : '#10b981') : '#9ca3af'};">
                                                    ${purchaseCount > 0 ? ((ticketCount / purchaseCount) * 100).toFixed(0) : '—'}
                                                </span>
                                                <span style="font-size: 11px; color: #9ca3af;">${purchaseCount > 0 ? '%' : ''}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                ` : ''}
                                ${motifsHtml}
                            </div>
                        `;
                    }).join('')}
                </div>
            `;

            container.innerHTML = html;

            // Animate bars after render
            setTimeout(() => {
                const fills = container.querySelectorAll('.chart-bar-fill');
                fills.forEach(fill => {
                    const width = fill.getAttribute('data-width');
                    fill.style.width = width + '%';
                });
            }, 100);
        }
    </script>
</body>
</html>
