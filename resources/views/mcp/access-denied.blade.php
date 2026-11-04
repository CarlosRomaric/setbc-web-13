{{-- Montré à la place de l'écran de consentement à un utilisateur sans MCP ACCES (GuardMcpOAuth). --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} — Accès refusé</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css') }}">
</head>
<body style="background:#f2f5f6;">
<div class="container" style="max-width:560px; margin-top:60px;">
    <div class="card shadow-sm">
        <div class="card-body">
            <h5>Accès refusé</h5>
            <p>Votre compte n'a pas la permission <b>{{ \App\Support\McpAccess::ACCESS }}</b>, nécessaire pour
                interroger les données SETBC depuis Claude.</p>
            <p class="mb-0">Demandez-la à un administrateur SETBC, puis recommencez la connexion depuis Claude.</p>
        </div>
    </div>
</div>
</body>
</html>
