@extends('auth.two-factor.layout')

@section('contenu')
    <h1>Activer le second facteur</h1>
    <p class="sous-titre">Obligatoire pour accéder à l'administration (Nova).</p>

    <ol class="small ps-3">
        <li>Ouvrez Microsoft Authenticator ou Google Authenticator sur votre téléphone.</li>
        <li>Ajoutez un compte, puis scannez ce QR code.</li>
        <li>Saisissez le code à 6 chiffres affiché par l'application.</li>
    </ol>

    <div class="text-center my-3">{!! $qrCode !!}</div>

    <p class="small text-muted mb-1">Pas de lecture possible ? Saisissez cette clé à la main :</p>
    <p class="secret small">{{ $secretLisible }}</p>

    <form method="POST" action="{{ route('backend.two-factor.setup.confirm') }}">
        @csrf
        <label for="code" class="form-label">Code à 6 chiffres</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
               class="form-control code @error('code') is-invalid @enderror" autofocus required>
        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <button type="submit" class="btn btn-setbc mt-3">Activer</button>
    </form>
@endsection
