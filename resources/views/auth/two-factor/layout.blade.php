<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} - Second facteur</title>
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css') }}">
    <style>
        body { background: #f4f6f2; font-family: "Poppins", system-ui, sans-serif; }
        .carte { max-width: 460px; margin: 6vh auto; background: #fff; border-radius: 10px; padding: 32px; box-shadow: 0 2px 12px rgba(0, 0, 0, .08); }
        h1 { color: #004156; font-size: 1.35rem; font-weight: 700; margin-bottom: 6px; }
        .sous-titre { color: #768801; font-size: .9rem; margin-bottom: 20px; }
        .btn-setbc { background: #004156; color: #fff; width: 100%; }
        .btn-setbc:hover { background: #00303f; color: #fff; }
        .code { font-size: 1.6rem; letter-spacing: .4rem; text-align: center; }
        .secret { font-family: monospace; background: #f1f3f5; padding: 6px 10px; border-radius: 4px; word-break: break-all; }
        .codes li { font-family: monospace; font-size: 1.05rem; }
    </style>
</head>
<body>
<div class="carte">
    @yield('contenu')
    <p class="mt-4 mb-0 text-center"><a href="{{ route('backend.auth.logout') }}" class="text-muted small">Se déconnecter</a></p>
</div>
</body>
</html>
