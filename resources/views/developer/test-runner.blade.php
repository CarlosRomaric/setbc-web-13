{{--
    ============================================================================
     PAGE « LANCEUR DE TESTS » — /developer/tests
    ============================================================================

    Le contenu de cette page (les groupes, les tests, leurs explications) n'est PAS
    écrit ici : il vient de config/dev-tests.php. Pour ajouter un test à la page, on
    ajoute une entrée dans ce fichier de configuration, et rien d'autre.

    Pourquoi ce détour ? Parce qu'une vue doit AFFICHER, pas DÉCIDER. Si on écrivait
    la liste des tests en dur dans le HTML, il faudrait la maintenir à deux endroits
    (ici et dans le catalogue) — et les deux finiraient par diverger.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lanceur de tests | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

    <style>
        :root {
            --ink: #0f172a;
            --muted: #64748b;
            --line: #e2e8f0;
            --green: #16a34a;
            --red: #dc2626;
            --amber: #d97706;
            --violet: #7c3aed;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--ink);
            padding-bottom: 4rem;
        }

        .navbar {
            background: rgba(0, 0, 0, .3);
            backdrop-filter: blur(10px);
        }

        .panel {
            background: rgba(255, 255, 255, .97);
            border-radius: 18px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, .12);
            padding: 26px;
            margin-bottom: 24px;
        }

        /* --- Bandeau de synthèse -------------------------------------------- */
        .kpi {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
        }

        .kpi-tile {
            flex: 1 1 160px;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 16px 18px;
            background: #fff;
        }

        .kpi-tile .val {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.1;
        }

        .kpi-tile .lbl {
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: var(--muted);
        }

        .val-green { color: var(--green); }
        .val-red   { color: var(--red); }
        .val-violet{ color: var(--violet); }

        /* --- Fiche d'un test ------------------------------------------------- */
        .test-card {
            border: 1px solid var(--line);
            border-left: 4px solid var(--line);
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 14px;
            background: #fff;
            transition: box-shadow .18s, transform .18s;
        }

        .test-card:hover {
            box-shadow: 0 6px 20px rgba(0, 0, 0, .08);
            transform: translateY(-2px);
        }

        .test-card.is-pass { border-left-color: var(--green); }
        .test-card.is-fail { border-left-color: var(--red); }
        .test-card.is-busy { border-left-color: var(--amber); }

        .test-title {
            font-weight: 650;
            font-size: 1.05rem;
            margin: 0;
        }

        .test-file {
            font-family: ui-monospace, Consolas, monospace;
            font-size: .76rem;
            color: var(--muted);
        }

        .badge-unit    { background: #ede9fe; color: #6d28d9; }
        .badge-feature { background: #dbeafe; color: #1d4ed8; }
        .badge-mixte   { background: #fef3c7; color: #b45309; }

        .block {
            font-size: .9rem;
            margin-top: 10px;
        }

        .block b {
            display: block;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--muted);
            margin-bottom: 2px;
        }

        .guards {
            margin: 10px 0 0;
            padding-left: 18px;
            font-size: .87rem;
            color: #334155;
        }

        .guards li { margin-bottom: 4px; }

        /* --- Console de sortie ----------------------------------------------- */
        .console {
            background: #0b1120;
            color: #cbd5e1;
            font-family: ui-monospace, Consolas, monospace;
            font-size: .78rem;
            border-radius: 12px;
            padding: 16px;
            max-height: 460px;
            overflow: auto;
            white-space: pre-wrap;
            margin: 0;
        }

        .spin { animation: sp 1s linear infinite; }
        @keyframes sp { to { transform: rotate(360deg); } }
    </style>
</head>
<body>

<nav class="navbar navbar-dark mb-4">
    <div class="container">
        <span class="navbar-brand fw-semibold">
            <i class="fa-solid fa-flask-vial me-2"></i>Lanceur de tests
        </span>
        <a href="{{ route('developer.dashboard') }}" class="btn btn-sm btn-outline-light">
            <i class="fa-solid fa-arrow-left me-1"></i> Espace développeur
        </a>
    </div>
</nav>

<div class="container">

    {{-- ================= SYNTHÈSE + ÉVOLUTION ================= --}}
    <div class="panel">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <h4 class="mb-1">Suite de tests SETBC</h4>
                <p class="text-muted mb-0" style="max-width: 640px; font-size:.92rem;">
                    Chaque test décrit un comportement que l'application <b>doit</b> respecter. Tant qu'ils sont
                    verts, on peut réorganiser le code sans crainte : c'est ce filet qui a permis de déplacer
                    plus de 2 000 lignes sans rien casser.
                </p>
            </div>
            <button id="run-all" class="btn btn-lg btn-primary">
                <i class="fa-solid fa-play me-2"></i>Lancer toute la suite
            </button>
        </div>

        @php
            // Total des tests annoncés par le catalogue (config/dev-tests.php).
            $catalogTotal = 0;
            foreach ($groups as $g) {
                foreach ($g['tests'] as $t) { $catalogTotal += $t['count']; }
            }
            $last = empty($history) ? null : end($history);
        @endphp

        <div class="kpi mb-4">
            <div class="kpi-tile">
                <div class="val val-green" id="kpi-passed">{{ $last['passed'] ?? '—' }}</div>
                <div class="lbl">Tests verts</div>
            </div>
            <div class="kpi-tile">
                <div class="val val-red" id="kpi-failed">{{ $last['failed'] ?? '—' }}</div>
                <div class="lbl">En échec</div>
            </div>
            <div class="kpi-tile">
                <div class="val val-violet">{{ count($groups) }}</div>
                <div class="lbl">Domaines couverts</div>
            </div>
            <div class="kpi-tile">
                <div class="val" id="kpi-duration">{{ isset($last['duration']) ? $last['duration'] . 's' : '—' }}</div>
                <div class="lbl">Durée du dernier passage</div>
            </div>
            <div class="kpi-tile">
                <div class="val" style="font-size:1rem; padding-top:.6rem;" id="kpi-date">
                    {{ $last['at'] ?? 'Jamais lancé' }}
                </div>
                <div class="lbl">Dernière exécution</div>
            </div>
        </div>

        {{-- Courbe d'évolution : uniquement les passages COMPLETS, sinon la
             comparaison n'aurait aucun sens (14 tests filtrés vs 126 au total). --}}
        <h6 class="text-muted text-uppercase" style="font-size:.75rem; letter-spacing:.05em;">
            Évolution du nombre de tests verts
        </h6>

        @if (count($history) < 2)
            <p class="text-muted small mb-0">
                <i class="fa-regular fa-clock me-1"></i>
                La courbe apparaîtra après deux exécutions complètes.
            </p>
        @else
            <canvas id="chart" height="90"></canvas>
        @endif
    </div>

    {{-- ================= GROUPES DE TESTS ================= --}}
    @foreach ($groups as $groupKey => $group)
        <div class="panel">
            <h5 class="mb-1">
                <i class="fa-solid {{ $group['icon'] }} me-2 text-primary"></i>{{ $group['label'] }}
            </h5>
            <p class="text-muted" style="font-size:.9rem;">{{ $group['summary'] }}</p>

            @foreach ($group['tests'] as $key => $test)
                <div class="test-card" id="card-{{ $key }}">
                    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                        <div style="flex:1 1 420px;">
                            <p class="test-title">
                                {{ $test['name'] }}
                                <span class="badge rounded-pill badge-{{ $test['type'] }} ms-1"
                                      style="font-size:.68rem;">{{ $test['type'] }}</span>
                                <span class="badge rounded-pill bg-light text-dark border"
                                      style="font-size:.68rem;">{{ $test['count'] }} tests</span>
                            </p>
                            <div class="test-file">{{ $test['file'] }}</div>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <span class="result-badge" id="badge-{{ $key }}"></span>
                            <button class="btn btn-sm btn-outline-primary run-one" data-key="{{ $key }}">
                                <i class="fa-solid fa-play me-1"></i>Lancer
                            </button>
                        </div>
                    </div>

                    <div class="block">
                        <b>Ce qu'il vérifie</b>
                        {{ $test['what'] }}
                    </div>

                    <div class="block">
                        <b>Pourquoi il existe</b>
                        {{ $test['why'] }}
                    </div>

                    @if (!empty($test['guards']))
                        <div class="block">
                            <b>Ce qu'il empêche de casser</b>
                            <ul class="guards">
                                @foreach ($test['guards'] as $guard)
                                    <li>{{ $guard }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endforeach

    {{-- ================= SORTIE BRUTE ================= --}}
    <div class="panel" id="output-panel" style="display:none;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0"><i class="fa-solid fa-terminal me-2"></i>Sortie de PHPUnit</h5>
            <span id="exit-code" class="badge bg-secondary"></span>
        </div>
        <pre class="console" id="console"></pre>
    </div>

</div>

<script>
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;
    const RUN_URL = "{{ route('developer.tests.run') }}";

    /**
     * Lance un test et met à jour la fiche correspondante.
     * key = 'all' pour toute la suite, sinon la clé du catalogue.
     */
    async function runTest(key, button) {
        const card = document.getElementById('card-' + key);
        const badge = document.getElementById('badge-' + key);
        const original = button.innerHTML;

        button.disabled = true;
        button.innerHTML = '<i class="fa-solid fa-circle-notch spin me-1"></i>En cours…';
        if (card) { card.classList.remove('is-pass', 'is-fail'); card.classList.add('is-busy'); }
        if (badge) badge.innerHTML = '';

        try {
            const response = await fetch(RUN_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ key: key }),
            });

            if (!response.ok) throw new Error('HTTP ' + response.status);

            const result = await response.json();
            showOutput(result);

            if (card) {
                card.classList.remove('is-busy');
                card.classList.add(result.success ? 'is-pass' : 'is-fail');
            }

            if (badge) {
                badge.innerHTML = result.success
                    ? `<span class="badge bg-success"><i class="fa-solid fa-check me-1"></i>${result.passed} verts · ${result.duration}s</span>`
                    : `<span class="badge bg-danger"><i class="fa-solid fa-xmark me-1"></i>${result.failed} en échec</span>`;
            }

            if (key === 'all') updateKpis(result);

        } catch (error) {
            if (card) { card.classList.remove('is-busy'); card.classList.add('is-fail'); }
            if (badge) badge.innerHTML = '<span class="badge bg-danger">Erreur</span>';
            document.getElementById('output-panel').style.display = 'block';
            document.getElementById('console').textContent = 'Échec de l\'appel : ' + error.message;
        } finally {
            button.disabled = false;
            button.innerHTML = original;
        }
    }

    function showOutput(result) {
        document.getElementById('output-panel').style.display = 'block';
        document.getElementById('console').textContent = result.output || '(aucune sortie)';

        const exit = document.getElementById('exit-code');
        exit.textContent = 'Code de sortie : ' + result.exit_code;
        exit.className = 'badge ' + (result.success ? 'bg-success' : 'bg-danger');

        document.getElementById('output-panel').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function updateKpis(result) {
        document.getElementById('kpi-passed').textContent = result.passed;
        document.getElementById('kpi-failed').textContent = result.failed;
        document.getElementById('kpi-duration').textContent = result.duration + 's';
        document.getElementById('kpi-date').textContent = result.ran_at;
    }

    document.querySelectorAll('.run-one').forEach(btn => {
        btn.addEventListener('click', () => runTest(btn.dataset.key, btn));
    });

    document.getElementById('run-all').addEventListener('click', function () {
        runTest('all', this);
    });

    // --- Courbe d'évolution -------------------------------------------------
    @if (count($history) >= 2)
    new Chart(document.getElementById('chart'), {
        type: 'line',
        data: {
            labels: @json(array_column($history, 'at')),
            datasets: [
                {
                    label: 'Tests verts',
                    data: @json(array_column($history, 'passed')),
                    borderColor: '#16a34a',
                    backgroundColor: 'rgba(22,163,74,.12)',
                    fill: true,
                    tension: .3,
                    pointRadius: 3,
                },
                {
                    label: 'En échec',
                    data: @json(array_column($history, 'failed')),
                    borderColor: '#dc2626',
                    backgroundColor: 'rgba(220,38,38,.10)',
                    fill: true,
                    tension: .3,
                    pointRadius: 3,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } },
                x: { ticks: { maxTicksLimit: 8, font: { size: 10 } } },
            },
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } },
        },
    });
    @endif
</script>

</body>
</html>
