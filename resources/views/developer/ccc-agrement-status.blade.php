<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>État des agréments CCC | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <style>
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
        }

        .stat {
            border-radius: 12px;
            padding: 16px 20px;
            background: #f4f6fb;
            border-left: 4px solid #2c5aa0;
        }

        .stat .n { font-size: 1.75rem; font-weight: 700; line-height: 1; }
        .stat .l { font-size: .8rem; text-transform: uppercase; letter-spacing: .05em; color: #6c757d; }
        .stat.alerte { border-left-color: #dc3545; background: #fdf2f3; }

        /* Une table de diagnostic se lit en diagonale : les colonnes de source
           sont etroites et centrees pour que l'oeil compare trois pastilles
           alignees plutot que de dechiffrer trois libelles. */
        .src { width: 90px; text-align: center; }
        table.diag { font-size: .875rem; }
        table.diag thead th { white-space: nowrap; }
        tr.ko { background: #fdf2f3 !important; }
        .motif { font-size: .8rem; color: #b02a37; }
        .muted { color: #adb5bd; }
        .code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark">
    <div class="container">
        <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
            <i class="fas fa-arrow-left me-2"></i> Tableau de bord développeur
        </a>
    </div>
</nav>

<div class="container py-4">
    <div class="main-card">

        <h2 class="mb-1">État des agréments CCC</h2>
        <p class="text-muted">
            Confronte les trois sources : la décision du Conseil dans <strong>SYDORE</strong>,
            ce que notre import en a retenu dans le <strong>miroir</strong>, et l'accès
            effectif dans <strong>SETBC</strong>. Un désaccord entre les deux premières
            signale un import en panne ; entre le miroir et SETBC, un alignement non joué.
        </p>

        @if ($erreurSydore)
            <div class="alert alert-warning">
                <strong>SYDORE injoignable.</strong> Les deux sources locales restent affichées.
                <div class="small mt-1 code">{{ \Illuminate\Support\Str::limit($erreurSydore, 300) }}</div>
            </div>
        @endif

        @if ($campagne <= 0)
            <div class="alert alert-danger">
                Aucune campagne. Renseignez <code>CCC_CAMPAGNE</code> ou ajoutez
                <code>?campagne=2026</code> à l'adresse.
            </div>
        @else

            <div class="row g-3 my-3">
                <div class="col-md-4">
                    <div class="stat">
                        <div class="n">{{ number_format($compte['total'], 0, ',', ' ') }}</div>
                        <div class="l">lignes au miroir</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat">
                        <div class="n">{{ number_format($compte['agrees'], 0, ',', ' ') }}</div>
                        <div class="l">agréées par le Conseil</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat {{ $compte['incoherentes'] > 0 ? 'alerte' : '' }}">
                        <div class="n">{{ number_format($compte['incoherentes'], 0, ',', ' ') }}</div>
                        <div class="l">incohérences</div>
                    </div>
                </div>
            </div>

            <form method="GET" class="row g-2 align-items-end mb-3">
                <div class="col-md-2">
                    <label class="form-label small">Campagne</label>
                    <input type="number" name="campagne" value="{{ $campagne }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Filtre</label>
                    <select name="filtre" class="form-select">
                        <option value="tous" @selected($filtre === 'tous')>Toutes les lignes</option>
                        <option value="incoherentes" @selected($filtre === 'incoherentes')>Incohérences seules</option>
                        <option value="agrees" @selected($filtre === 'agrees')>Agréées seules</option>
                        <option value="absentes" @selected($filtre === 'absentes')>Absentes de SETBC</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Recherche (matricule, sigle, nom)</label>
                    <input type="text" name="q" value="{{ $recherche }}" class="form-control" placeholder="SC0810…">
                </div>
                <div class="col-md-3">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="sydore" value="1"
                               id="sydore" @checked($avecSydore)>
                        <label class="form-check-label small" for="sydore">
                            Interroger SYDORE <span class="text-muted">(lent)</span>
                        </label>
                    </div>
                    <button class="btn btn-primary w-100"><i class="fas fa-rotate me-1"></i> Actualiser</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle diag">
                    <thead class="table-light">
                        <tr>
                            <th>Matricule</th>
                            <th>Coopérative</th>
                            <th class="src">SYDORE</th>
                            <th class="src">Miroir</th>
                            <th class="src">SETBC</th>
                            <th>État miroir</th>
                            <th>Vu le</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($lignes as $l)
                        <tr class="{{ $l['incoherence'] ? 'ko' : '' }}">
                            <td class="code">{{ $l['code_op'] }}</td>
                            <td>
                                @if ($l['existe_setbc'])
                                    <strong>{{ $l['sigle'] ?: '—' }}</strong>
                                    <div class="small text-muted">{{ \Illuminate\Support\Str::limit($l['nom'], 55) }}</div>
                                @else
                                    <span class="muted">absente de SETBC</span>
                                @endif
                                @if ($l['incoherence'])
                                    <div class="motif"><i class="fas fa-triangle-exclamation me-1"></i>{{ $l['incoherence'] }}</div>
                                @endif
                            </td>

                            <td class="src">
                                @if (! $avecSydore)
                                    <span class="muted" title="Cochez « Interroger SYDORE »">—</span>
                                @elseif ($l['presente_sydore'] === false)
                                    <span class="badge bg-secondary">absente</span>
                                @elseif ($l['agree_sydore'])
                                    <span class="badge bg-success">agréée</span>
                                @else
                                    <span class="badge bg-light text-dark">en attente</span>
                                @endif
                            </td>

                            <td class="src">
                                @if ($l['agree_miroir'])
                                    <span class="badge bg-success">agréée</span>
                                @else
                                    <span class="badge bg-light text-dark">en attente</span>
                                @endif
                            </td>

                            <td class="src">
                                @if (! $l['existe_setbc'])
                                    <span class="badge bg-secondary">absente</span>
                                @elseif ($l['statut_setbc'] === 1)
                                    <span class="badge bg-success">ouverte</span>
                                @else
                                    <span class="badge bg-danger">fermée</span>
                                @endif
                            </td>

                            <td>
                                <span class="badge bg-light text-dark">{{ $l['etat_miroir'] }}</span>
                                @if ($l['motif_miroir'])
                                    <div class="small text-muted">{{ $l['motif_miroir'] }}</div>
                                @endif
                            </td>

                            <td class="small text-muted">
                                {{ $l['derniere_vue_le'] ? \Carbon\Carbon::parse($l['derniere_vue_le'])->format('d/m H:i') : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Aucune ligne. Le miroir est-il alimenté ?
                                Lancez <code>php artisan ccc:import-agrements</code>.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <p class="small text-muted mb-0">
                {{ count($lignes) }} ligne(s) affichée(s). Les incohérences sont remontées en tête.
            </p>

        @endif
    </div>
</div>

</body>
</html>
