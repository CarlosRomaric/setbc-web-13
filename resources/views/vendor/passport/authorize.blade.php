{{--
    L'écran de consentement OAuth de Passport, en français et avec ce qu'un
    utilisateur doit savoir avant d'accepter : QUI se connecte (son compte), À QUOI
    (les données SETBC de production), et que tout est journalisé.

    Il sert à tous les clients OAuth, mais en pratique seul le serveur MCP passe
    par lui (l'application mobile utilise des jetons personnels). Un utilisateur
    sans la permission MCP ACCES n'arrive jamais ici : GuardMcpOAuth le refuse avant.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} — Autoriser l'accès</title>
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css') }}">
</head>
<body style="background:#f2f5f6;">
<div class="container" style="max-width:560px; margin-top:60px;">
    <div class="card shadow-sm">
        <div class="card-header" style="background:#678635; color:#fff;">
            <b>Autoriser l'accès à SETBC</b>
        </div>
        <div class="card-body">
            <p><b>{{ $client->name }}</b> demande à accéder aux données SETBC <b>en votre nom</b>.</p>

            <p class="mb-1">Compte connecté :</p>
            <p><b>{{ $user->username }}</b>
                @if($user->firstname || $user->lastname)
                    ({{ trim($user->firstname . ' ' . $user->lastname) }})
                @endif
            </p>

            @if (count($scopes) > 0)
                <p class="mb-1">Cette application pourra :</p>
                <ul>
                    @foreach ($scopes as $scope)
                        <li>{{ $scope->description }}</li>
                    @endforeach
                </ul>
            @endif

            <div class="alert alert-warning small">
                Il s'agit des données de <b>production</b>. Chaque question posée et chaque réponse
                rendue sont <b>enregistrées</b> avec votre nom. Vous pouvez retirer cet accès à tout
                moment dans le back-office, menu <b>Connexions MCP</b>.
            </div>

            <div class="d-flex justify-content-center gap-3 mt-3">
                <form method="post" action="{{ route('passport.authorizations.approve') }}">
                    @csrf
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="btn btn-success">Autoriser</button>
                </form>

                <form method="post" action="{{ route('passport.authorizations.deny') }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button class="btn btn-outline-secondary">Refuser</button>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>
