{{-- Montré à la place de l'écran de consentement pour un client MCP pas encore approuvé (GuardMcpOAuth, pentest V5). --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} — Connexion en attente</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css') }}">
</head>
<body style="background:#f2f5f6;">
<div class="container" style="max-width:560px; margin-top:60px;">
    <div class="card shadow-sm">
        <div class="card-body">
            <h5>Connexion en attente d'approbation</h5>
            {{-- Nom choisi par le client lui-même : tronqué (revue appsec). --}}
            <p>L'application <b>{{ \Illuminate\Support\Str::limit($clientName ?: 'inconnue', 40) }}</b> demande à accéder aux données SETBC.
                Elle doit d'abord être approuvée par un administrateur SETBC.</p>
            <p class="mb-0">Si c'est bien vous qui l'avez installée, prévenez un administrateur, puis
                recommencez la connexion depuis Claude une fois l'approbation faite. Sinon, fermez cette page.</p>
        </div>
    </div>
</div>
</body>
</html>
