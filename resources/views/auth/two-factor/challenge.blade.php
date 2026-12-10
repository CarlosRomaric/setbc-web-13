@extends('auth.two-factor.layout')

@section('contenu')
    <h1>Vérification en deux étapes</h1>
    <p class="sous-titre">Saisissez le code affiché par votre application d'authentification.</p>

    <form method="POST" action="{{ route('backend.two-factor.challenge.verify') }}">
        @csrf
        <div id="bloc-code">
            <label for="code" class="form-label">Code à 6 chiffres</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                   class="form-control code @error('code') is-invalid @enderror" autofocus>
        </div>

        <details class="mt-3 small">
            <summary>Téléphone indisponible ? Utiliser un code de secours</summary>
            <input name="recovery_code" type="text" autocomplete="off" maxlength="20"
                   class="form-control mt-2" placeholder="XXXXX-XXXXX">
        </details>

        @error('code')<div class="text-danger small mt-2">{{ $message }}</div>@enderror

        @if($trustDays > 0)
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="trust" value="1" id="trust">
                <label class="form-check-label small" for="trust">
                    Faire confiance à cet appareil pendant {{ $trustDays }} jours
                    <span class="text-muted">(à ne pas cocher sur un poste partagé)</span>
                </label>
            </div>
        @endif

        <button type="submit" class="btn btn-setbc mt-3">Vérifier</button>
    </form>
@endsection
