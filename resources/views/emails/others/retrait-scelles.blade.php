<!DOCTYPE html>
<html lang="fr">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>
    <title>Retrait de scellés</title>
</head>
<body style="margin:0; padding:20px; background:#f6f6f6; font-family:Helvetica, Arial, sans-serif; font-size:14px; color:#333;">
<div style="max-width:720px; margin:0 auto; background:#fff; border:1px solid #e9e9e9; border-radius:3px; padding:20px;">

    <h2 style="margin-top:0; color:#678635;">
        {{ $retrait->mode === 'achat' ? 'Scellés supprimés de leur achat' : 'Scellés retirés du chargement' }}
    </h2>

    <p>
        <strong>{{ $analyse['resume']['ok'] }} scellé(s)</strong>, soit
        <strong>{{ number_format($analyse['resume']['poids'], 2, ',', ' ') }} kg</strong>,
        ont été traités depuis le portail développeur.
    </p>

    <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; font-size:13px;">
        <tr><td style="width:170px; color:#777;">Auteur</td><td>{{ $auteur->name }} ({{ $auteur->email }})</td></tr>
        <tr><td style="color:#777;">Date</td><td>{{ now()->format('d/m/Y H:i') }}</td></tr>
        <tr><td style="color:#777;">Opération</td><td>{{ $retrait->mode_label }}</td></tr>
        <tr><td style="color:#777; vertical-align:top;">Motif</td><td>{!! nl2br(e($retrait->reason)) !!}</td></tr>
    </table>

    @if(count($analyse['chargements']))
        <h3 style="margin-top:24px;">Chargements</h3>
        <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; font-size:13px;">
            <tr style="background:#f0f4ea; text-align:left;">
                <th>Chargement</th>
                <th>Coopérative</th>
                <th>Statut</th>
                <th>Sacs</th>
                <th>Poids (kg)</th>
            </tr>
            @foreach($analyse['chargements'] as $chargement)
                <tr style="border-top:1px solid #eee;">
                    <td>{{ $chargement['reference'] }}</td>
                    <td>{{ $chargement['coop'] }}</td>
                    <td>{{ $chargement['statut'] }}</td>
                    <td>{{ $chargement['sacs_avant'] }} → {{ $chargement['sacs_apres'] }}</td>
                    <td>{{ number_format($chargement['poids_avant'], 2, ',', ' ') }} → {{ number_format($chargement['poids_apres'], 2, ',', ' ') }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if(count($analyse['achats']))
        <h3 style="margin-top:24px;">Achats</h3>
        <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; font-size:13px;">
            <tr style="background:#f0f4ea; text-align:left;">
                <th>Achat</th>
                <th>Sacs</th>
                <th>Poids (kg)</th>
                <th></th>
            </tr>
            @foreach($analyse['achats'] as $achat)
                <tr style="border-top:1px solid #eee;">
                    <td>{{ $achat['reference'] }}</td>
                    <td>{{ $achat['sacs_avant'] }} → {{ $achat['sacs_apres'] }}</td>
                    <td>{{ number_format($achat['poids_avant'], 2, ',', ' ') }} → {{ number_format($achat['poids_apres'], 2, ',', ' ') }}</td>
                    <td style="color:#c0392b;">{{ $achat['supprime'] ? 'Achat supprimé' : '' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if(count($analyse['avertissements']))
        <h3 style="margin-top:24px;">Points d'attention</h3>
        <ul>
            @foreach($analyse['avertissements'] as $avertissement)
                <li>{{ $avertissement }}</li>
            @endforeach
        </ul>
    @endif

    <h3 style="margin-top:24px;">Scellés traités</h3>
    <p style="font-family:Consolas, Menlo, monospace; font-size:12px; line-height:1.7;">
        @foreach($analyse['lignes'] as $ligne)
            @if($ligne['etat'] === 'ok'){{ $ligne['code'] }} @endif
        @endforeach
    </p>

    @if($analyse['resume']['bloques'] > 0)
        <h3 style="margin-top:24px;">Scellés refusés ({{ $analyse['resume']['bloques'] }})</h3>
        <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; font-size:13px;">
            @foreach($analyse['lignes'] as $ligne)
                @if($ligne['etat'] !== 'ok')
                    <tr style="border-top:1px solid #eee;">
                        <td style="font-family:Consolas, Menlo, monospace;">{{ $ligne['code'] }}</td>
                        <td>{{ $ligne['motif'] }}</td>
                    </tr>
                @endif
            @endforeach
        </table>
    @endif

    <p style="margin-top:24px; color:#999; font-size:12px;">
        Opération n° {{ $retrait->id }} — les lignes d'origine sont conservées dans le journal des retraits.
    </p>
</div>
</body>
</html>
