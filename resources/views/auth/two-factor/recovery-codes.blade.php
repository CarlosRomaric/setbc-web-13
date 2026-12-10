@extends('auth.two-factor.layout')

@section('contenu')
    <h1>Codes de secours</h1>
    <p class="sous-titre">Le second facteur est activé.</p>

    <div class="alert alert-warning small">
        Notez ces codes et gardez-les en lieu sûr : ils ne seront <strong>plus jamais affichés</strong>.
        Chacun remplace une seule fois le code de l'application si vous perdez votre téléphone.
    </div>

    <ul class="codes list-unstyled row">
        @foreach($codes as $code)
            <li class="col-6 mb-1">{{ $code }}</li>
        @endforeach
    </ul>

    <a href="{{ url(config('nova.path', '/admin')) }}" class="btn btn-setbc mt-2">J'ai noté mes codes, continuer</a>
@endsection
