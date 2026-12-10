<?php

/*
 * Second facteur (TOTP, RFC 6238) exigé sur Nova — pentest V3 / V8.
 * Voir App\Services\Auth\TwoFactor et App\Http\Middleware\EnsureNovaTwoFactor.
 */
return [
    // Coupe-circuit d'exploitation (ex. téléphone perdu de tous les admins).
    // ⚠️ À false, Nova n'est plus protégé que par le mot de passe.
    'nova_enabled' => (bool) env('TWO_FACTOR_NOVA_ENABLED', true),

    // Nom affiché dans l'application d'authentification.
    'issuer' => env('TWO_FACTOR_ISSUER', 'SETBC'),

    // « Faire confiance à cet appareil » : durée en jours ; 0 désactive l'option.
    'trust_days' => (int) env('TWO_FACTOR_TRUST_DAYS', 30),

    // Tolérance d'horloge : nombre de pas de 30 s acceptés avant/après.
    'window' => 1,

    // Nombre de codes de secours remis à l'activation.
    'recovery_codes' => 8,

    // Essais de code par minute et par utilisateur.
    'attempts_per_minute' => 5,

    // Plafond horaire : au-delà, plus d'essai pendant une heure et un mail
    // prévient le titulaire (revue appsec : essai lent sur plusieurs jours).
    'attempts_per_hour' => 20,
];
