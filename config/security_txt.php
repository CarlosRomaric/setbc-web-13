<?php

/*
 * /.well-known/security.txt (RFC 9116) — pentest, point informatif.
 *
 * Le fichier n'est servi que si un contact est configuré : sans contact, la
 * route répond 404 plutôt que de publier une adresse inventée.
 */
return [
    // Adresse(s) de contact sécurité, séparées par des virgules :
    // « mailto:securite@exemple.ci » ou une URL https.
    'contacts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_TXT_CONTACT', ''))))),

    // Durée de validité annoncée (champ Expires obligatoire), en jours.
    'expires_days' => (int) env('SECURITY_TXT_EXPIRES_DAYS', 365),

    'preferred_languages' => env('SECURITY_TXT_LANGUAGES', 'fr, en'),

    // Optionnel : URL de la politique de divulgation.
    'policy' => env('SECURITY_TXT_POLICY'),
];
