<?php

namespace Tests\Unit\Auth;

use App\Services\Auth\CredentialResolver;
use PHPUnit\Framework\TestCase;

/** Unitaire pur : ni base, ni HTTP, ni conteneur. */
class CredentialResolverTest extends TestCase
{
    private function resolve(?string $login): array
    {
        return (new CredentialResolver())->resolve($login, 'secret');
    }

    public function test_un_login_numerique_est_traite_comme_un_telephone(): void
    {
        $this->assertSame(
            ['phone' => '0700000000', 'password' => 'secret'],
            $this->resolve('0700000000')
        );
    }

    public function test_une_adresse_valide_est_traitee_comme_un_email(): void
    {
        $this->assertSame(
            ['email' => 'jean@example.com', 'password' => 'secret'],
            $this->resolve('jean@example.com')
        );
    }

    public function test_tout_le_reste_est_traite_comme_un_nom_d_utilisateur(): void
    {
        $this->assertSame(
            ['username' => 'jdupont', 'password' => 'secret'],
            $this->resolve('jdupont')
        );
    }

    /** Une adresse malformée n'est pas un email : elle retombe sur username. */
    public function test_une_adresse_malformee_retombe_sur_le_nom_d_utilisateur(): void
    {
        $this->assertSame(
            ['username' => 'jean@@example', 'password' => 'secret'],
            $this->resolve('jean@@example')
        );
    }
}
