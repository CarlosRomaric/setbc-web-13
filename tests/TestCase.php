<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Les hôtes de confiance de Symfony sont STATIQUES : ils survivent à
     * l'application d'un test. Un test qui simule la production (le middleware
     * TrustHosts s'active alors) les posait pour tout le reste du processus,
     * et chaque test suivant tombait sur « Untrusted Host » (120 erreurs dans
     * tests/Feature/Api après MobileMoneyOtpSendTest). On les remet à zéro
     * après chaque test.
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        SymfonyRequest::setTrustedHosts([]);
    }
}
