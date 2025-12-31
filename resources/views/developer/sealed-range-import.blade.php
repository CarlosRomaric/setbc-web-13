<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import massif des plages de scellés | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
            --secondary-color: #f8f9fa;
            --success-color: #198754;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #0dcaf0;
            --dark-bg: #1a1d29;
            --card-bg: #242730;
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
            transition: all 0.3s ease;
        }

        .developer-card:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }

        .tool-icon {
            font-size: 3rem;
            margin-bottom: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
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

        .page-header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .drop-zone {
            border: 3px dashed #667eea;
            border-radius: 15px;
            padding: 60px 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: rgba(102, 126, 234, 0.05);
        }

        .drop-zone:hover,
        .drop-zone.drag-over {
            border-color: #764ba2;
            background: rgba(102, 126, 234, 0.15);
        }

        .drop-zone-icon {
            font-size: 4rem;
            color: #667eea;
            margin-bottom: 20px;
        }

        .file-list {
            max-height: 200px;
            overflow-y: auto;
        }

        .file-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 15px;
            background: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .file-item:last-child {
            margin-bottom: 0;
        }

        .step-indicator {
            display: flex;
            justify-content: center;
            margin-bottom: 30px;
        }

        .step {
            display: flex;
            align-items: center;
            color: rgba(255, 255, 255, 0.5);
        }

        .step.active {
            color: white;
        }

        .step.completed {
            color: #28a745;
        }

        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }

        .step.active .step-number {
            background: white;
            color: #667eea;
        }

        .step.completed .step-number {
            background: #28a745;
            color: white;
        }

        .step-line {
            width: 100px;
            height: 3px;
            background: rgba(255, 255, 255, 0.2);
            margin: 0 20px;
        }

        .step-line.completed {
            background: #28a745;
        }

        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            margin-bottom: 15px;
        }

        .stats-card h3 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stats-card p {
            margin-bottom: 0;
            opacity: 0.9;
        }

        .preview-table {
            max-height: 400px;
            overflow-y: auto;
        }

        .range-badge {
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 4px;
        }

        .range-badge.new {
            background: #198754;
            color: white;
        }

        .range-badge.existing {
            background: #6c757d;
            color: white;
        }

        .output-console {
            background: #1a1d29;
            color: #00ff00;
            padding: 20px;
            border-radius: 10px;
            font-family: 'Courier New', monospace;
            max-height: 300px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-wrap: break-word;
        }

        .delegation-badge {
            font-size: 0.85rem;
            padding: 5px 12px;
            border-radius: 20px;
            background: #e9ecef;
            color: #495057;
            display: inline-block;
            margin: 3px;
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
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('developer.dashboard') }}">
                            <i class="fas fa-arrow-left me-1"></i> Retour
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('backend.dashboard') }}">
                            <i class="fas fa-home me-1"></i> Tableau de bord principal
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="px-4 container-fluid">
        <!-- Page Header -->
        <div class="text-center page-header">
            <h1>
                <i class="fas fa-file-import me-3"></i>
                Import massif des plages de scellés
            </h1>
            <p>Téléchargez des fichiers Excel pour importer les plages de scellés en masse</p>
        </div>

        <!-- Step Indicator -->
        <div class="step-indicator" id="stepIndicator">
            <div class="step active" id="step1">
                <div class="step-number">1</div>
                <span>Télécharger</span>
            </div>
            <div class="step-line" id="line1"></div>
            <div class="step" id="step2">
                <div class="step-number">2</div>
                <span>Prévisualiser</span>
            </div>
            <div class="step-line" id="line2"></div>
            <div class="step" id="step3">
                <div class="step-number">3</div>
                <span>Importer</span>
            </div>
        </div>

        <!-- Step 1: Upload -->
        <div class="row" id="uploadSection">
            <div class="mx-auto col-lg-10">
                <div class="developer-card">
                    <div class="text-center mb-4">
                        <i class="fas fa-cloud-upload-alt tool-icon"></i>
                        <h3>Étape 1 : Télécharger les fichiers Excel</h3>
                        <p class="text-muted">Sélectionnez ou déposez vos fichiers Excel (.xlsx, .xls) contenant les plages de scellés</p>
                    </div>

                    <div class="drop-zone" id="dropZone" onclick="document.getElementById('fileInput').click()">
                        <i class="fas fa-file-excel drop-zone-icon"></i>
                        <h4>Cliquez ou déposez vos fichiers ici</h4>
                        <p class="text-muted">Formats acceptés : .xlsx, .xls (max 50 MB par fichier)</p>
                    </div>

                    <input type="file" id="fileInput" multiple accept=".xlsx,.xls" style="display: none;">

                    <!-- File List -->
                    <div id="fileListContainer" class="mt-4" style="display: none;">
                        <h5><i class="fas fa-list me-2"></i>Fichiers sélectionnés</h5>
                        <div class="file-list" id="fileList"></div>
                        <div class="mt-3 text-end">
                            <button type="button" class="btn btn-outline-danger me-2" onclick="clearFiles()">
                                <i class="fas fa-trash me-1"></i> Effacer tout
                            </button>
                            <button type="button" class="btn btn-developer" onclick="processFiles()" id="processBtn">
                                <i class="fas fa-cog me-1"></i> Traiter les fichiers
                            </button>
                        </div>
                    </div>

                    <!-- Processing Progress -->
                    <div id="processingProgress" class="mt-4" style="display: none;">
                        <div class="text-center">
                            <div class="spinner-border text-primary mb-3" role="status">
                                <span class="visually-hidden">Traitement en cours...</span>
                            </div>
                            <h5>Traitement des fichiers Excel en cours...</h5>
                            <p class="text-muted">Veuillez patienter pendant l'extraction des données</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Step 2: Preview -->
        <div class="row" id="previewSection" style="display: none;">
            <div class="mx-auto col-lg-12">
                <div class="developer-card">
                    <div class="text-center mb-4">
                        <i class="fas fa-eye tool-icon"></i>
                        <h3>Étape 2 : Prévisualiser les données</h3>
                        <p class="text-muted">Vérifiez les données extraites avant l'importation</p>
                    </div>

                    <!-- Statistics -->
                    <div class="row mb-4" id="statsContainer">
                        <div class="col-md-3">
                            <div class="stats-card">
                                <h3 id="statCooperatives">0</h3>
                                <p>Coopératives</p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stats-card">
                                <h3 id="statRanges">0</h3>
                                <p>Plages de scellés</p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stats-card">
                                <h3 id="statSC">0</h3>
                                <p>Références SC</p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stats-card">
                                <h3 id="statA">0</h3>
                                <p>Références A</p>
                            </div>
                        </div>
                    </div>

                    <!-- Delegation Distribution -->
                    <div class="mb-4">
                        <h5><i class="fas fa-map-marker-alt me-2"></i>Répartition par délégation</h5>
                        <div id="delegationDistribution"></div>
                    </div>

                    <!-- Preview Table -->
                    <div class="mb-4">
                        <h5><i class="fas fa-table me-2"></i>Aperçu des données (<span id="previewCount">0</span> entrées)</h5>
                        <div class="preview-table">
                            <table class="table table-striped table-hover">
                                <thead class="table-dark sticky-top">
                                    <tr>
                                        <th>#</th>
                                        <th>Référence</th>
                                        <th>Délégation</th>
                                        <th>Plages de scellés</th>
                                    </tr>
                                </thead>
                                <tbody id="previewTableBody">
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="text-end">
                        <button type="button" class="btn btn-outline-secondary me-2" onclick="backToUpload()">
                            <i class="fas fa-arrow-left me-1"></i> Retour
                        </button>
                        <button type="button" class="btn btn-developer" onclick="startImport()" id="importBtn">
                            <i class="fas fa-database me-1"></i> Lancer l'importation
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Step 3: Import -->
        <div class="row" id="importSection" style="display: none;">
            <div class="mx-auto col-lg-10">
                <div class="developer-card">
                    <div class="text-center mb-4">
                        <i class="fas fa-check-circle tool-icon"></i>
                        <h3>Étape 3 : Résultat de l'importation</h3>
                    </div>

                    <!-- Import Progress -->
                    <div id="importProgress" class="text-center mb-4">
                        <div class="spinner-border text-primary mb-3" role="status">
                            <span class="visually-hidden">Importation en cours...</span>
                        </div>
                        <h5>Importation en cours...</h5>
                        <p class="text-muted">Veuillez patienter pendant l'enregistrement des données</p>
                    </div>

                    <!-- Import Result -->
                    <div id="importResult" style="display: none;">
                        <div class="alert" id="importAlert">
                        </div>

                        <h5><i class="fas fa-terminal me-2"></i>Sortie de la commande</h5>
                        <div class="output-console" id="importOutput">
                        </div>

                        <div class="mt-4 text-center">
                            <button type="button" class="btn btn-outline-secondary me-2" onclick="resetAll()">
                                <i class="fas fa-redo me-1"></i> Nouvelle importation
                            </button>
                            <a href="{{ route('developer.agribusiness.manager') }}" class="btn btn-developer">
                                <i class="fas fa-building me-1"></i> Voir le gestionnaire d'agribusiness
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="px-4 pb-4 mt-5 container-fluid">
        <div class="text-center text-white">
            <p class="mb-0">
                <i class="fas fa-code me-2"></i>
                Tableau de bord développeur SETBC - {{ date('Y') }}
            </p>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        let selectedFiles = [];
        let processedData = null;

        // File Input Handler
        document.getElementById('fileInput').addEventListener('change', function(e) {
            addFiles(e.target.files);
        });

        // Drag and Drop Handlers
        const dropZone = document.getElementById('dropZone');

        dropZone.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.classList.add('drag-over');
        });

        dropZone.addEventListener('dragleave', function(e) {
            e.preventDefault();
            this.classList.remove('drag-over');
        });

        dropZone.addEventListener('drop', function(e) {
            e.preventDefault();
            this.classList.remove('drag-over');
            addFiles(e.dataTransfer.files);
        });

        function addFiles(files) {
            for (let file of files) {
                if (file.name.match(/\.(xlsx|xls)$/i)) {
                    // Check if file is already in the list
                    if (!selectedFiles.some(f => f.name === file.name && f.size === file.size)) {
                        selectedFiles.push(file);
                    }
                }
            }
            updateFileList();
        }

        function updateFileList() {
            const container = document.getElementById('fileListContainer');
            const list = document.getElementById('fileList');

            if (selectedFiles.length === 0) {
                container.style.display = 'none';
                return;
            }

            container.style.display = 'block';
            list.innerHTML = '';

            selectedFiles.forEach((file, index) => {
                const div = document.createElement('div');
                div.className = 'file-item';
                div.innerHTML = `
                    <div>
                        <i class="fas fa-file-excel text-success me-2"></i>
                        <strong>${file.name}</strong>
                        <small class="text-muted ms-2">(${formatFileSize(file.size)})</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeFile(${index})">
                        <i class="fas fa-times"></i>
                    </button>
                `;
                list.appendChild(div);
            });
        }

        function removeFile(index) {
            selectedFiles.splice(index, 1);
            updateFileList();
        }

        function clearFiles() {
            selectedFiles = [];
            document.getElementById('fileInput').value = '';
            updateFileList();
        }

        function formatFileSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }

        function processFiles() {
            if (selectedFiles.length === 0) {
                alert('Veuillez sélectionner au moins un fichier');
                return;
            }

            document.getElementById('processBtn').disabled = true;
            document.getElementById('processingProgress').style.display = 'block';

            const formData = new FormData();
            selectedFiles.forEach((file, index) => {
                formData.append('files[]', file);
            });

            fetch('{{ route("developer.sealed-range.process") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('processBtn').disabled = false;
                document.getElementById('processingProgress').style.display = 'none';

                if (data.success) {
                    processedData = data.data;
                    showPreview(data.data, data.stats);
                } else {
                    alert('Erreur: ' + data.message);
                }
            })
            .catch(error => {
                document.getElementById('processBtn').disabled = false;
                document.getElementById('processingProgress').style.display = 'none';
                alert('Erreur: ' + error.message);
            });
        }

        function showPreview(data, stats) {
            // Update step indicator
            document.getElementById('step1').classList.remove('active');
            document.getElementById('step1').classList.add('completed');
            document.getElementById('line1').classList.add('completed');
            document.getElementById('step2').classList.add('active');

            // Hide upload section, show preview section
            document.getElementById('uploadSection').style.display = 'none';
            document.getElementById('previewSection').style.display = 'block';

            // Update statistics
            document.getElementById('statCooperatives').textContent = stats.total_cooperatives;
            document.getElementById('statRanges').textContent = stats.total_ranges;
            document.getElementById('statSC').textContent = stats.sc_count;
            document.getElementById('statA').textContent = stats.a_count;
            document.getElementById('previewCount').textContent = data.length;

            // Update delegation distribution
            const delegationContainer = document.getElementById('delegationDistribution');
            delegationContainer.innerHTML = '';
            for (const [delegation, count] of Object.entries(stats.by_delegation)) {
                const badge = document.createElement('span');
                badge.className = 'delegation-badge';
                badge.innerHTML = `${delegation}: <strong>${count}</strong>`;
                delegationContainer.appendChild(badge);
            }

            // Update preview table
            const tbody = document.getElementById('previewTableBody');
            tbody.innerHTML = '';

            data.forEach((item, index) => {
                const tr = document.createElement('tr');
                const rangesHtml = item.ranges.map(r =>
                    `<span class="badge bg-secondary me-1">${r.start_range} - ${r.end_range}</span>`
                ).join('');

                tr.innerHTML = `
                    <td>${index + 1}</td>
                    <td><strong>${item.reference}</strong></td>
                    <td>${item.delegation || '<span class="text-muted">N/A</span>'}</td>
                    <td>${rangesHtml}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        function backToUpload() {
            // Reset step indicator
            document.getElementById('step1').classList.add('active');
            document.getElementById('step1').classList.remove('completed');
            document.getElementById('line1').classList.remove('completed');
            document.getElementById('step2').classList.remove('active');

            // Show upload section, hide preview section
            document.getElementById('uploadSection').style.display = 'block';
            document.getElementById('previewSection').style.display = 'none';
        }

        function startImport() {
            if (!processedData || processedData.length === 0) {
                alert('Aucune donnée à importer');
                return;
            }

            // Update step indicator
            document.getElementById('step2').classList.remove('active');
            document.getElementById('step2').classList.add('completed');
            document.getElementById('line2').classList.add('completed');
            document.getElementById('step3').classList.add('active');

            // Hide preview section, show import section
            document.getElementById('previewSection').style.display = 'none';
            document.getElementById('importSection').style.display = 'block';

            // Disable import button
            document.getElementById('importBtn').disabled = true;

            // Start import
            fetch('{{ route("developer.sealed-range.import") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ data: processedData })
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('importProgress').style.display = 'none';
                document.getElementById('importResult').style.display = 'block';

                const alert = document.getElementById('importAlert');
                const output = document.getElementById('importOutput');

                if (data.success) {
                    alert.className = 'alert alert-success';
                    alert.innerHTML = '<i class="fas fa-check-circle me-2"></i>Importation réussie !';
                } else {
                    alert.className = 'alert alert-danger';
                    alert.innerHTML = '<i class="fas fa-times-circle me-2"></i>Erreur lors de l\'importation: ' + data.message;
                }

                output.textContent = data.output || 'Aucune sortie disponible';
            })
            .catch(error => {
                document.getElementById('importProgress').style.display = 'none';
                document.getElementById('importResult').style.display = 'block';

                const alert = document.getElementById('importAlert');
                alert.className = 'alert alert-danger';
                alert.innerHTML = '<i class="fas fa-times-circle me-2"></i>Erreur: ' + error.message;
            });
        }

        function resetAll() {
            // Reset step indicator
            document.getElementById('step1').classList.add('active');
            document.getElementById('step1').classList.remove('completed');
            document.getElementById('step2').classList.remove('active');
            document.getElementById('step2').classList.remove('completed');
            document.getElementById('step3').classList.remove('active');
            document.getElementById('line1').classList.remove('completed');
            document.getElementById('line2').classList.remove('completed');

            // Reset data
            selectedFiles = [];
            processedData = null;
            document.getElementById('fileInput').value = '';
            updateFileList();

            // Reset import section
            document.getElementById('importProgress').style.display = 'block';
            document.getElementById('importResult').style.display = 'none';
            document.getElementById('importBtn').disabled = false;

            // Show upload section, hide others
            document.getElementById('uploadSection').style.display = 'block';
            document.getElementById('previewSection').style.display = 'none';
            document.getElementById('importSection').style.display = 'none';
        }
    </script>
</body>
</html>
