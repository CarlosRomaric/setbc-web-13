<?php

namespace Tests\Unit\Auth;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginGuard;
use App\Services\Auth\LoginRule;
use PHPUnit\Framework\TestCase;

/**
 * Unitaire pur : le garde ne connaît que l'interface LoginRule, on lui injecte
 * donc des règles bouchons. Aucune base, aucun modèle persisté.
 */
class LoginGuardTest extends TestCase
{
    /** Règle bouchon : refuse toujours, avec le message donné. */
    private function ruleDenying(string $message): LoginRule
    {
        return new class($message) implements LoginRule {
            private $message;

            public function __construct(string $message)
            {
                $this->message = $message;
            }

            public function denialFor(User $user): ?LoginDenial
            {
                return LoginDenial::halting($this->message);
            }
        };
    }

    /** Règle bouchon : laisse toujours passer. */
    private function ruleAllowing(): LoginRule
    {
        return new class implements LoginRule {
            public function denialFor(User $user): ?LoginDenial
            {
                return null;
            }
        };
    }

    public function test_aucune_regle_ne_refuse_donc_la_connexion_est_autorisee(): void
    {
        $guard = new LoginGuard([$this->ruleAllowing(), $this->ruleAllowing()]);

        $this->assertNull($guard->denialFor(new User()));
    }

    public function test_sans_aucune_regle_la_connexion_est_autorisee(): void
    {
        $this->assertNull((new LoginGuard([]))->denialFor(new User()));
    }

    public function test_le_premier_refus_rencontre_l_emporte(): void
    {
        $guard = new LoginGuard([
            $this->ruleAllowing(),
            $this->ruleDenying('premier motif'),
            $this->ruleDenying('second motif'),
        ]);

        $denial = $guard->denialFor(new User());

        $this->assertNotNull($denial);
        $this->assertSame('premier motif', $denial->message());
    }

    public function test_un_refus_non_bloquant_est_transmis_tel_quel(): void
    {
        $regle = new class implements LoginRule {
            public function denialFor(User $user): ?LoginDenial
            {
                return LoginDenial::withoutHalting('motif non bloquant');
            }
        };

        $denial = (new LoginGuard([$regle]))->denialFor(new User());

        $this->assertFalse($denial->haltsLogin());
    }
}
