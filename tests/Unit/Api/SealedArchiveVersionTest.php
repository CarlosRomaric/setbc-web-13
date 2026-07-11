<?php

namespace Tests\Unit\Api;

use App\Http\Controllers\API\SealedArchiveController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Test de caractérisation de la porte de version qui décide de la forme de
 * réponse de l'endpoint /api/v1/scelles-series/infos.
 *
 * On fige le comportement actuel de SealedArchiveController::isVersionOld() :
 *  - versions < 1.27.0            => ancienne app  (base renvoyée en chaîne)
 *  - versions >= 1.27.0           => nouvelle app  (base renvoyée en tableau)
 *  - chaîne sans version parsable => considérée nouvelle (false)
 *
 * La méthode est privée : on l'invoque par réflexion pour la tester telle quelle,
 * sans modifier le code de production (test de caractérisation).
 */
class SealedArchiveVersionTest extends TestCase
{
    private function isVersionOld(string $versionString): bool
    {
        $method = new ReflectionMethod(SealedArchiveController::class, 'isVersionOld');
        $method->setAccessible(true);

        // La méthode n'utilise pas $this : instance sans booter le conteneur.
        $controller = (new \ReflectionClass(SealedArchiveController::class))
            ->newInstanceWithoutConstructor();

        return $method->invoke($controller, $versionString);
    }

    /**
     * @dataProvider versionProvider
     */
    public function test_version_gate(string $input, bool $expectedOld): void
    {
        $this->assertSame(
            $expectedOld,
            $this->isVersionOld($input),
            "Version « {$input} » mal classée par isVersionOld()"
        );
    }

    public function versionProvider(): array
    {
        return [
            'ancienne 1.26.1 avec préfixe' => ['V 1.26.1 PROD', true],
            'ancienne 1.26.9'              => ['1.26.9', true],
            'ancienne 1.0.0'               => ['1.0.0', true],
            'pivot exact 1.27.0'           => ['V 1.27.0 PROD', false],
            'nouvelle 1.27.1'              => ['1.27.1', false],
            'nouvelle 2.0.0'               => ['2.0.0', false],
            'chaîne vide => nouvelle'      => ['', false],
            'chaîne non parsable'          => ['garbage', false],
        ];
    }
}
