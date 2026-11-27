<?php

namespace Tests\Unit;

use App\Models\Farmer;
use PHPUnit\Framework\TestCase;

class FarmerKycSynchroPushTest extends TestCase
{
    private function ligne($groupe, $verifie = null)
    {
        return (object) ['customer_group_id' => $groupe, 'is_verified' => $verifie];
    }

    public function test_groupe_push_vers_kyc()
    {
        $this->assertSame('1', Farmer::kycDepuisLignePush($this->ligne('1')));
        $this->assertSame('0', Farmer::kycDepuisLignePush($this->ligne('3')));
        $this->assertSame('1', Farmer::kycDepuisLignePush($this->ligne(null, '1')));
        $this->assertSame('0', Farmer::kycDepuisLignePush($this->ligne(null, '0')));
        $this->assertSame('0', Farmer::kycDepuisLignePush($this->ligne(null, null)));
        $this->assertSame('-1', Farmer::kycDepuisLignePush($this->ligne(null, '7')));
    }

    /** Cas SORO GNININMA 07410206169 : déplafonnée sur SNT, remise à 0 par la synchro du 21/11/2026. */
    public function test_une_carte_deplafonnee_nest_jamais_retrogradee()
    {
        $this->assertSame('1', Farmer::kycApresSynchroPush('1', '0'));
        $this->assertSame('1', Farmer::kycApresSynchroPush(1, '0'));
        $this->assertSame('2', Farmer::kycApresSynchroPush('2', '1'));
        $this->assertSame('0', Farmer::kycApresSynchroPush('0', '-1'));
    }

    public function test_les_montees_et_les_fiches_sans_carte_suivent_push()
    {
        $this->assertSame('1', Farmer::kycApresSynchroPush('0', '1'));
        $this->assertSame('0', Farmer::kycApresSynchroPush('-2', '0'));
        $this->assertSame('0', Farmer::kycApresSynchroPush('-1', '0'));
        $this->assertSame('0', Farmer::kycApresSynchroPush(null, '0'));
        $this->assertSame('0', Farmer::kycApresSynchroPush('(NULL)', '0'));
        $this->assertSame('1', Farmer::kycApresSynchroPush('1', '1'));
    }
}
