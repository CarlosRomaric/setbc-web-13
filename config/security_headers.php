<?php

/*
 * En-têtes de sécurité HTTP posés par App\Http\Middleware\SecurityHeaders
 * sur toutes les réponses (pentest du 09/12/2026, V14).
 *
 * La politique CSP est en deux parties :
 *  - « enforced » : directives sans risque pour les pages actuelles (aucune
 *    iframe, aucun <object>/<embed> dans les vues), appliquées tout de suite ;
 *  - « report_only » : la politique complète, observée sans rien bloquer. Les
 *    violations s'affichent dans la console du navigateur (et vont à
 *    CSP_REPORT_URI si elle est renseignée). Une fois les pages vérifiées,
 *    passer CSP_ENFORCE=true pour l'appliquer.
 *
 * Hôtes externes relevés dans les vues : cdn.jsdelivr.net, cdnjs.cloudflare.com,
 * unpkg.com, code.jquery.com, cdn.datatables.net, stackpath.bootstrapcdn.com,
 * fonts.googleapis.com / fonts.gstatic.com, tuiles OpenStreetMap.
 */

$cdn = 'https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://unpkg.com https://code.jquery.com https://cdn.datatables.net https://stackpath.bootstrapcdn.com';

return [

    'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),

    /*
     * HSTS : envoyé seulement sur une requête HTTPS. includeSubDomains est
     * désactivé par défaut : il imposerait HTTPS à tous les sous-domaines de
     * setbc.ci, y compris ceux qui ne sont pas gérés par cette application.
     */
    'hsts' => [
        'enabled' => (bool) env('HSTS_ENABLED', true),
        'max_age' => (int) env('HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('HSTS_INCLUDE_SUBDOMAINS', false),
    ],

    'frame_options' => 'SAMEORIGIN',

    'referrer_policy' => 'strict-origin-when-cross-origin',

    // Aucune page n'utilise la caméra, le micro ni la géolocalisation du navigateur.
    'permissions_policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',

    'csp' => [
        'enforced' => "frame-ancestors 'self'; object-src 'none'; base-uri 'self'",

        // 'unsafe-inline' et 'unsafe-eval' : scripts inline dans les vues, Alpine.js
        // et Livewire. À resserrer (nonces) une fois la politique appliquée.
        'policy' => implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' {$cdn}",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com {$cdn}",
            "font-src 'self' data: https://fonts.gstatic.com {$cdn}",
            "img-src 'self' data: blob: https:",
            "connect-src 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]),

        'enforce' => (bool) env('CSP_ENFORCE', false),

        'report_uri' => env('CSP_REPORT_URI'),
    ],

];
