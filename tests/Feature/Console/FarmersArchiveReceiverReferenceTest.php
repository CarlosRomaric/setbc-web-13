<?php

namespace Tests\Feature\Console;

use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ARCHIVE DES PRODUCTEURS PORTE LE NUMÉRO MOBILE MONEY ACTIF
 * ============================================================================
 *
 * La commande zip:farmer (téléchargée par /api/v1/farmers-archive) encode chaque
 * producteur via Farmer::toArchiveArray(). Cette représentation doit porter un
 * champ receiver_reference = le numéro Mobile Money ACTIF du producteur (ou null),
 * pour que le mobile sache vers quel numéro router un achat Mobile Money.
 *
 * On teste directement toArchiveArray() : la partie zip/fichier de la commande
 * dépend de l'extension zip (absente du PHP CLI de test) et n'a rien de métier.
 */
class FarmersArchiveReceiverReferenceTest extends TestCase
{
    use DatabaseTransactions;

    /** Avec un numéro actif, receiver_reference porte ce numéro. */
    public function test_receiver_reference_porte_le_numero_actif(): void
    {
        $farmer = Farmer::factory()->create();
        FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => '0700000201',
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
        ]);
        // Un ancien numéro inactif ne doit PAS être retenu.
        FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => '0500000202',
            'status' => FarmerMobileMoneyNumber::STATUS_INACTIVE,
        ]);

        $archive = $farmer->fresh()->toArchiveArray();

        $this->assertArrayHasKey('receiver_reference', $archive);
        $this->assertSame('0700000201', $archive['receiver_reference']);
        // La représentation garde aussi les colonnes du producteur.
        $this->assertSame($farmer->identifier, $archive['identifier']);
    }

    /** Sans numéro Mobile Money, receiver_reference vaut null. */
    public function test_receiver_reference_est_null_sans_numero_actif(): void
    {
        $farmer = Farmer::factory()->create();

        $archive = $farmer->toArchiveArray();

        $this->assertArrayHasKey('receiver_reference', $archive);
        $this->assertNull($archive['receiver_reference']);
    }

    /**
     * L'objet de la relation préchargée ne doit PAS fuiter dans l'archive.
     *
     * zip:farmer précharge activeMobileMoneyNumber pour des raisons de performance.
     * Sans précaution, Eloquent sérialise cette relation dans le JSON sous la clé
     * active_mobile_money_number, qui double receiver_reference et alourdit le
     * fichier téléchargé par le mobile. Ce test garantit qu'elle reste absente.
     */
    public function test_l_archive_ne_contient_pas_la_relation_active_mobile_money_number(): void
    {
        $farmer = Farmer::factory()->create();
        FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => '0700000203',
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
        ]);

        // On reproduit exactement ce que fait la commande : relation préchargée.
        $archive = Farmer::with('activeMobileMoneyNumber')->find($farmer->id)->toArchiveArray();

        $this->assertArrayNotHasKey('active_mobile_money_number', $archive);
        // Le numéro reste bien disponible, mais uniquement via receiver_reference.
        $this->assertSame('0700000203', $archive['receiver_reference']);
    }
}
