<?php

namespace Tests\Unit\Auth;

use App\Services\Auth\Totp;
use PHPUnit\Framework\TestCase;

/**
 * Vecteurs de test de la RFC 6238 (annexe B), SHA-1, 8 chiffres.
 */
class TotpTest extends TestCase
{
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // « 12345678901234567890 »

    public function vecteursRfc(): array
    {
        return [
            [59, '94287082'],
            [1111111109, '07081804'],
            [1111111111, '14050471'],
            [1234567890, '89005924'],
            [2000000000, '69279037'],
            [20000000000, '65353130'],
        ];
    }

    /** @dataProvider vecteursRfc */
    public function test_les_codes_suivent_la_rfc_6238(int $time, string $attendu)
    {
        $this->assertSame($attendu, Totp::codeAt(self::SECRET, intdiv($time, 30), 'sha1', 8));
    }

    public function test_le_secret_base32_fait_l_aller_retour()
    {
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::SECRET));
        $this->assertSame(self::SECRET, Totp::base32Encode('12345678901234567890'));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::generateSecret());
    }

    public function test_verify_accepte_un_pas_de_tolerance_et_pas_plus()
    {
        $t = 1234567890;
        $step = intdiv($t, 30);
        $code = Totp::codeAt(self::SECRET, $step);

        $this->assertSame($step, Totp::verify(self::SECRET, $code, 1, $t));
        $this->assertSame($step, Totp::verify(self::SECRET, $code, 1, $t + 30));
        $this->assertNull(Totp::verify(self::SECRET, $code, 1, $t + 60));
        $this->assertNull(Totp::verify(self::SECRET, '12345', 1, $t));
        $this->assertNull(Totp::verify(self::SECRET, 'abcdef', 1, $t));
        $this->assertSame($step, Totp::verify(self::SECRET, substr($code, 0, 3) . ' ' . substr($code, 3), 1, $t));
    }

    public function test_l_adresse_otpauth_est_celle_que_lisent_les_applications()
    {
        $uri = Totp::provisioningUri(self::SECRET, 'kone@setbc.ci', 'SETBC');

        $this->assertStringStartsWith('otpauth://totp/SETBC:kone%40setbc.ci?', $uri);
        $this->assertStringContainsString('secret=' . self::SECRET, $uri);
        $this->assertStringContainsString('issuer=SETBC', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
