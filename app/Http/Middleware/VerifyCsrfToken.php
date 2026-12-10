<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    /*
     * livewire/*, /api/openai, askai et qr-code-generator ne sont plus exemptées
     * (pentest, lot 3) : Livewire, Nova (axios) et les pages envoient le jeton.
     */
    protected $except = [
        'sign-up',
        'inscription',
        'inscription_',
        'signup-step-1',
        'signup-step-2',

    ];
}
