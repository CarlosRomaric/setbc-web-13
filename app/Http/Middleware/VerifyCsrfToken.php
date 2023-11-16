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
    protected $except = [
        'livewire/*',
        'sign-up',
        'inscription',
        'inscription_',
        'sign-up-step-1',
        'sign-up-step-2'

    ];
}
