<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Developer Dashboard | SETBC</title>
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
            transform: translateY(-5px);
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

        .quick-link {
            display: block;
            padding: 15px 20px;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 10px;
            color: #333;
            text-decoration: none;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }

        .quick-link:hover {
            background: white;
            transform: translateX(5px);
            color: #667eea;
        }

        .quick-link i {
            margin-right: 10px;
            width: 20px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-code me-2"></i>
                SETBC Developer Dashboard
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
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('backend.auth.logout') }}">
                            <i class="fas fa-sign-out-alt me-1"></i> Logout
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
                <i class="fas fa-terminal me-3"></i>
                Developer Tools & Resources
            </h1>
            <p>Access to advanced development tools and system utilities</p>
        </div>

        <!-- Zip Farmer Tool -->
        <div class="row mb-5">
            <div class="col-lg-8 mx-auto">
                <div class="developer-card">
                    <div class="text-center mb-4">
                        <i class="fas fa-file-archive tool-icon"></i>
                        <h3>Zip Farmer by Delegation</h3>
                        <p class="text-muted">Create farmers zip files by department</p>
                    </div>

                    <form id="zipForm">
                        @csrf
                        <div class="row align-items-end">
                            <div class="col-md-8">
                                <label for="delegationSelect" class="form-label fw-bold">Select Delegation:</label>
                                <select class="form-select form-select-lg" id="delegationSelect" name="delegation" required>
                                    <option value="">-- Choose a delegation --</option>
                                    @foreach($delegations as $delegation)
                                        <option value="{{ $delegation->delegation_name }}">{{ $delegation->delegation_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-developer btn-lg w-100" id="zipBtn">
                                    <i class="fas fa-play me-2"></i> Start Zip
                                </button>
                            </div>
                        </div>
                    </form>

                    <!-- Output Console -->
                    <div id="outputContainer" class="mt-4" style="display: none;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="mb-0">
                                <i class="fas fa-terminal me-2"></i>
                                Command Output
                            </h5>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearOutput()">
                                <i class="fas fa-trash me-1"></i> Clear
                            </button>
                        </div>
                        <div id="outputConsole" style="background: #1a1d29; color: #00ff00; padding: 20px; border-radius: 10px; font-family: 'Courier New', monospace; height: 400px; overflow-y: auto; white-space: pre-wrap; word-wrap: break-word;">
                            <div id="outputText"></div>
                            <div id="statusIndicator" class="mt-2">
                                <span class="badge bg-info">
                                    <i class="fas fa-spinner fa-spin me-1"></i> Running...
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Developer Tools Grid -->
        <div class="row g-4">
            <!-- System Information -->
            <div class="col-md-6 col-lg-4">
                <div class="developer-card text-center">
                    <i class="fas fa-server tool-icon"></i>
                    <h3>System Information</h3>
                    <p class="text-muted">View system configuration and environment details</p>
                    <button class="btn btn-developer" onclick="alert('Feature coming soon!')">
                        View Details
                    </button>
                </div>
            </div>

            <!-- Database Tools -->
            <div class="col-md-6 col-lg-4">
                <div class="developer-card text-center">
                    <i class="fas fa-database tool-icon"></i>
                    <h3>Database Tools</h3>
                    <p class="text-muted">Database inspection and query tools</p>
                    <a href="/nova" class="btn btn-developer">
                        Open Nova
                    </a>
                </div>
            </div>

            <!-- API Testing -->
            <div class="col-md-6 col-lg-4">
                <div class="developer-card text-center">
                    <i class="fas fa-plug tool-icon"></i>
                    <h3>API Testing</h3>
                    <p class="text-muted">Test and debug API endpoints</p>
                    <button class="btn btn-developer" onclick="alert('Feature coming soon!')">
                        Launch Tester
                    </button>
                </div>
            </div>

            <!-- Log Viewer -->
            <div class="col-md-6 col-lg-4">
                <div class="developer-card text-center">
                    <i class="fas fa-file-alt tool-icon"></i>
                    <h3>Log Viewer</h3>
                    <p class="text-muted">View and analyze application logs</p>
                    <a href="/telescope" class="btn btn-developer">
                        Open Telescope
                    </a>
                </div>
            </div>

            <!-- Cache Management -->
            <div class="col-md-6 col-lg-4">
                <div class="developer-card text-center">
                    <i class="fas fa-bolt tool-icon"></i>
                    <h3>Cache Management</h3>
                    <p class="text-muted">Clear and manage application cache</p>
                    <button class="btn btn-developer" onclick="alert('Feature coming soon!')">
                        Manage Cache
                    </button>
                </div>
            </div>

            <!-- Queue Monitor -->
            <div class="col-md-6 col-lg-4">
                <div class="developer-card text-center">
                    <i class="fas fa-tasks tool-icon"></i>
                    <h3>Queue Monitor</h3>
                    <p class="text-muted">Monitor background jobs and queues</p>
                    <a href="/horizon" class="btn btn-developer">
                        Open Horizon
                    </a>
                </div>
            </div>
        </div>

        <!-- Quick Links Section -->
        <div class="row mt-5">
            <div class="col-lg-6">
                <div class="developer-card">
                    <h4 class="mb-4">
                        <i class="fas fa-link me-2"></i>
                        Quick Access
                    </h4>
                    <a href="{{ route('dev.password.reset') }}" class="quick-link" target="_self">
                        <i class="fas fa-key"></i> Password Reset Tool
                    </a>
                    <a href="{{ route('agribusiness.stats') }}" class="quick-link" target="_self">
                        <i class="fas fa-chart-bar"></i> Agribusiness Statistics
                    </a>
                    <a href="{{ route('support.tickets.visualization') }}" class="quick-link" target="_self">
                        <i class="fas fa-ticket-alt"></i> Support Tickets Visualization
                    </a>
                    <a href="{{ route('backend.logs.authentification') }}" class="quick-link" target="_self">
                        <i class="fas fa-sign-in-alt"></i> Authentication Logs
                    </a>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="developer-card">
                    <h4 class="mb-4">
                        <i class="fas fa-info-circle me-2"></i>
                        Environment Info
                    </h4>
                    <table class="table table-sm">
                        <tbody>
                            <tr>
                                <td><strong>PHP Version:</strong></td>
                                <td>{{ phpversion() }}</td>
                            </tr>
                            <tr>
                                <td><strong>Laravel Version:</strong></td>
                                <td>{{ app()->version() }}</td>
                            </tr>
                            <tr>
                                <td><strong>Environment:</strong></td>
                                <td>{{ app()->environment() }}</td>
                            </tr>
                            <tr>
                                <td><strong>Debug Mode:</strong></td>
                                <td>{{ config('app.debug') ? 'Enabled' : 'Disabled' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="container-fluid px-4 mt-5 pb-4">
        <div class="text-center text-white">
            <p class="mb-0">
                <i class="fas fa-code me-2"></i>
                SETBC Developer Dashboard - {{ date('Y') }}
            </p>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Zip Functionality Script -->
    <script>
        let pollingInterval = null;
        let currentProcessId = null;

        document.getElementById('zipForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const delegation = document.getElementById('delegationSelect').value;
            if (!delegation) {
                alert('Please select a delegation');
                return;
            }

            // Show output container
            document.getElementById('outputContainer').style.display = 'block';
            document.getElementById('outputText').innerHTML = '';
            document.getElementById('statusIndicator').innerHTML = '<span class="badge bg-info"><i class="fas fa-spinner fa-spin me-1"></i> Running...</span>';

            // Disable form
            document.getElementById('zipBtn').disabled = true;
            document.getElementById('delegationSelect').disabled = true;
            document.getElementById('zipBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Processing...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // Start the zip process
            fetch('{{ route("developer.zip.execute") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ delegation: delegation })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    currentProcessId = data.process_id;
                    appendOutput('> Starting zip process for delegation: ' + delegation + '\n');
                    appendOutput('> Process ID: ' + data.process_id + '\n\n');

                    // Start polling for output
                    startPolling();
                } else {
                    appendOutput('Error: ' + data.message + '\n');
                    resetForm();
                }
            })
            .catch(error => {
                appendOutput('Error: ' + error.message + '\n');
                resetForm();
            });
        });

        function startPolling() {
            if (pollingInterval) {
                clearInterval(pollingInterval);
            }

            pollingInterval = setInterval(function() {
                if (!currentProcessId) return;

                fetch('{{ route("developer.zip.output") }}?process_id=' + currentProcessId, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update output
                        if (data.output) {
                            document.getElementById('outputText').innerHTML = data.output;
                        }

                        // Auto scroll to bottom
                        const console = document.getElementById('outputConsole');
                        console.scrollTop = console.scrollHeight;

                        // Check if completed
                        if (data.completed) {
                            clearInterval(pollingInterval);
                            document.getElementById('statusIndicator').innerHTML = '<span class="badge bg-success"><i class="fas fa-check me-1"></i> Completed</span>';
                            resetForm();
                        }
                    } else {
                        appendOutput('\nError: ' + data.message + '\n');
                        clearInterval(pollingInterval);
                        resetForm();
                    }
                })
                .catch(error => {
                    console.error('Polling error:', error);
                });
            }, 1000); // Poll every 1 second
        }

        function appendOutput(text) {
            const outputText = document.getElementById('outputText');
            outputText.innerHTML += text;

            // Auto scroll to bottom
            const console = document.getElementById('outputConsole');
            console.scrollTop = console.scrollHeight;
        }

        function resetForm() {
            document.getElementById('zipBtn').disabled = false;
            document.getElementById('delegationSelect').disabled = false;
            document.getElementById('zipBtn').innerHTML = '<i class="fas fa-play me-2"></i> Start Zip';
        }

        function clearOutput() {
            document.getElementById('outputText').innerHTML = '';
            document.getElementById('outputContainer').style.display = 'none';

            if (pollingInterval) {
                clearInterval(pollingInterval);
                pollingInterval = null;
            }

            currentProcessId = null;
        }
    </script>
</body>
</html>
