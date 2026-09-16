<!DOCTYPE html>
<html lang="fr">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>
    <title>Scellés créés à l'usage</title>
</head>
<body style="margin:0; padding:20px; background:#f6f6f6; font-family:Helvetica, Arial, sans-serif; font-size:14px; color:#333;">
<div style="max-width:720px; margin:0 auto; background:#fff; border:1px solid #e9e9e9; border-radius:3px; padding:20px;">

    <h2 style="margin-top:0; color:#678635;">Scellés créés à l'usage</h2>

    @if(count($carnets))
        <p>
            Ces carnets ont été utilisés alors que leur lot n'existe pas dans SETBC. Les scellés ont été
            créés au moment du scan pour ne pas bloquer les achats. <strong>Créez le lot de la livraison
            concernée</strong> (sealed:create) : les scellés déjà créés y seront rattachés automatiquement.
        </p>
        <p>
            « Hors plage » : carnet très au-delà de tout lot connu pour ce préfixe, probablement une erreur
            de lecture du code plutôt qu'une vraie livraison.
        </p>

        <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; font-size:13px;">
            <tr style="background:#f0f4ea; text-align:left;">
                <th>Carnet</th>
                <th>Scellés</th>
                <th>Premier scan</th>
                <th>Dernier scan</th>
                <th></th>
            </tr>
            @foreach($carnets as $carnet)
                <tr style="border-top:1px solid #eee;">
                    <td>{{ $carnet['premier_code'] }} → {{ $carnet['dernier_code'] }}</td>
                    <td>{{ $carnet['nb'] }}</td>
                    <td>{{ $carnet['premier'] }}</td>
                    <td>{{ $carnet['dernier'] }}</td>
                    <td style="color:#c0392b;">{{ $carnet['hors_plage'] ? 'Hors plage' : '' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if($inconnus->isNotEmpty())
        <h3 style="margin-top:24px;">Scellés inconnus refusés (24 dernières heures)</h3>
        <p>Code non conforme (DR ou campagne inexistante) : le sac a été enregistré, le scellé n'a pas été créé.</p>

        <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; font-size:13px;">
            <tr style="background:#f0f4ea; text-align:left;">
                <th>Code scanné</th>
                <th>Agent</th>
                <th>Date</th>
            </tr>
            @foreach($inconnus as $inconnu)
                <tr style="border-top:1px solid #eee;">
                    <td>{{ $inconnu->code }}</td>
                    <td>{{ optional($inconnu->user)->lastname }} {{ optional($inconnu->user)->firstname }}</td>
                    <td>{{ $inconnu->created_at }}</td>
                </tr>
            @endforeach
        </table>
    @endif

</div>
</body>
</html>
