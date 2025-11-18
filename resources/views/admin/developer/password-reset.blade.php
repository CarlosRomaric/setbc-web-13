<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Developer - Password Reset Tool</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-width: 500px;
            width: 100%;
            padding: 40px;
            animation: slideIn 0.4s ease-out;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .dev-badge {
            display: inline-block;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 15px;
        }

        h1 {
            color: #2d3748;
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #718096;
            font-size: 14px;
        }

        .warning-box {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 25px;
            display: flex;
            align-items: start;
            gap: 10px;
        }

        .warning-icon {
            color: #ffc107;
            font-size: 20px;
            flex-shrink: 0;
        }

        .warning-text {
            color: #856404;
            font-size: 13px;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 25px;
        }

        label {
            display: block;
            color: #2d3748;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .input-wrapper {
            position: relative;
        }

        input[type="text"] {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
            outline: none;
        }

        input[type="text"]:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        input[type="text"]:disabled {
            background: #f7fafc;
            cursor: not-allowed;
        }

        .btn {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
        }

        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .timer-container {
            display: none;
            text-align: center;
            margin-top: 25px;
            padding: 20px;
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            border-radius: 15px;
            animation: pulse 2s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.02);
            }
        }

        .timer-container.active {
            display: block;
        }

        .timer-label {
            color: white;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .timer-display {
            font-size: 72px;
            font-weight: 700;
            color: white;
            text-shadow: 0 4px 10px rgba(0, 0, 0, 0.2);
            font-family: 'Courier New', monospace;
        }

        .timer-info {
            color: rgba(255, 255, 255, 0.9);
            font-size: 13px;
            margin-top: 10px;
        }

        .result-box {
            display: none;
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            animation: slideIn 0.3s ease-out;
        }

        .result-box.show {
            display: block;
        }

        .result-box.success {
            background: #d4edda;
            border-left: 4px solid #28a745;
            color: #155724;
        }

        .result-box.error {
            background: #f8d7da;
            border-left: 4px solid #dc3545;
            color: #721c24;
        }

        .user-info {
            margin-top: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            font-size: 14px;
        }

        .user-info-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .user-info-label {
            font-weight: 600;
            color: #495057;
        }

        .user-info-value {
            color: #212529;
        }

        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 0.8s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 25px;
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: color 0.3s ease;
        }

        .back-link:hover {
            color: #764ba2;
        }

        @media (max-width: 480px) {
            .container {
                padding: 30px 20px;
            }

            h1 {
                font-size: 24px;
            }

            .timer-display {
                font-size: 56px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="dev-badge">🔧 Developer Tools</div>
            <h1>Réinitialisation Temporaire</h1>
            <p class="subtitle">Outil de réinitialisation de mot de passe pour développeurs</p>
        </div>

        <div class="warning-box">
            <div class="warning-icon">⚠️</div>
            <div class="warning-text">
                <strong>Attention:</strong> Le mot de passe sera temporairement changé à <strong>12345678</strong> pendant 10 secondes, puis restauré automatiquement.
            </div>
        </div>

        <form id="resetForm">
            <div class="form-group">
                <label for="phone">Numéro de téléphone de l'utilisateur</label>
                <div class="input-wrapper">
                    <input
                        type="text"
                        id="phone"
                        name="phone"
                        placeholder="Ex: 0123456789"
                        required
                        autocomplete="off"
                    >
                </div>
            </div>

            <button type="submit" class="btn btn-primary" id="submitBtn">
                Réinitialiser le mot de passe
            </button>
        </form>

        <div class="timer-container" id="timerContainer">
            <div class="timer-label">Temps restant</div>
            <div class="timer-display" id="timerDisplay">10</div>
            <div class="timer-info">Le mot de passe sera restauré automatiquement</div>
        </div>

        <div class="result-box" id="resultBox"></div>

        <a href="{{ route('backend.dashboard') }}" class="back-link">← Retour au tableau de bord</a>
    </div>

    <script>
        const form = document.getElementById('resetForm');
        const phoneInput = document.getElementById('phone');
        const submitBtn = document.getElementById('submitBtn');
        const timerContainer = document.getElementById('timerContainer');
        const timerDisplay = document.getElementById('timerDisplay');
        const resultBox = document.getElementById('resultBox');
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        let countdownInterval = null;

        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const phone = phoneInput.value.trim();

            if (!phone) {
                showResult('error', 'Veuillez entrer un numéro de téléphone');
                return;
            }

            // Disable form
            submitBtn.disabled = true;
            phoneInput.disabled = true;
            submitBtn.innerHTML = '<span class="spinner"></span> Réinitialisation en cours...';

            // Hide previous results
            resultBox.classList.remove('show');

            try {
                const response = await fetch('{{ route('dev.password.reset.execute') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ phone })
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    showResult('success', '✓ Réinitialisation réussie!', data.user);
                    startCountdown();
                } else {
                    showResult('error', data.error || 'Une erreur est survenue');
                    resetForm();
                }
            } catch (error) {
                showResult('error', 'Erreur de connexion au serveur');
                resetForm();
            }
        });

        function startCountdown() {
            let timeLeft = 10;
            timerDisplay.textContent = timeLeft;
            timerContainer.classList.add('active');

            countdownInterval = setInterval(() => {
                timeLeft--;
                timerDisplay.textContent = timeLeft;

                if (timeLeft <= 0) {
                    clearInterval(countdownInterval);
                    timerContainer.classList.remove('active');
                    showResult('success', '✓ Mot de passe restauré avec succès!');
                    resetForm();
                }
            }, 1000);
        }

        function showResult(type, message, user = null) {
            resultBox.className = 'result-box show ' + type;

            let html = `<strong>${message}</strong>`;

            if (user) {
                html += `
                    <div class="user-info">
                        <div class="user-info-item">
                            <span class="user-info-label">Nom:</span>
                            <span class="user-info-value">${user.name}</span>
                        </div>
                        <div class="user-info-item">
                            <span class="user-info-label">Téléphone:</span>
                            <span class="user-info-value">${user.username}</span>
                        </div>
                        <div class="user-info-item">
                            <span class="user-info-label">Mot de passe temporaire:</span>
                            <span class="user-info-value">12345678</span>
                        </div>
                    </div>
                `;
            }

            resultBox.innerHTML = html;
        }

        function resetForm() {
            submitBtn.disabled = false;
            phoneInput.disabled = false;
            submitBtn.innerHTML = 'Réinitialiser le mot de passe';
            phoneInput.value = '';
        }

        // Clear countdown on page unload
        window.addEventListener('beforeunload', () => {
            if (countdownInterval) {
                clearInterval(countdownInterval);
            }
        });
    </script>
</body>
</html>
