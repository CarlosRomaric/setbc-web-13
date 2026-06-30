<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Diagnostic — Codes de sacs partagés Cacao / Café</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; margin: 24px; color: #1f2937; }
        h1 { font-size: 20px; margin-bottom: 4px; }
        .lead { color: #4b5563; margin: 0 0 16px; }
        .badge { display: inline-block; background: #678635; color: #fff; padding: 2px 10px;
                 border-radius: 12px; font-weight: 700; }
        table { border-collapse: collapse; width: 100%; margin-top: 16px; font-size: 14px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 10px; text-align: left; }
        th { background: #f3f4f6; }
        tr:nth-child(even) td { background: #fafafa; }
        .code { font-family: "Courier New", monospace; font-weight: 700; }
        .muted { color: #6b7280; }
    </style>
</head>
<body>
    <h1>Codes de sacs présents dans plusieurs spéculations</h1>
    <p class="lead">
        Campagnes actives (<code>state = 1</code>) uniquement. Ces codes sont comptés
        dans chaque total par spéculation mais une seule fois dans « TOUT »
        (<code>COUNT(DISTINCT purchase_items.code)</code>), ce qui explique
        l'écart « Cacao + Café &gt; TOUT » de la card « Nombre de sacs ».
    </p>

    <p>Nombre de codes partagés : <span class="badge">{{ $total }}</span></p>

    @if ($total === 0)
        <p class="muted">Aucun code partagé entre spéculations sur les campagnes actives.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Code du sac</th>
                    <th>Spéculations / campagnes concernées</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($details as $code => $rows)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td class="code">{{ $code }}</td>
                        <td>
                            @foreach ($rows->unique(fn ($r) => $r->speculation_name.'|'.$r->year_name) as $r)
                                {{ $r->speculation_name }}
                                <span class="muted">({{ $r->year_name }}
                                    @if ($r->purchase_reference) — réf. {{ $r->purchase_reference }} @endif)</span>
                                @if (!$loop->last) <br> @endif
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
