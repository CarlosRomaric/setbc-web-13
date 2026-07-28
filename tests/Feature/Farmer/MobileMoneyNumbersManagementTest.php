<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\MobileMoneyNumbers;
use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  GÉRER LES NUMÉROS MOBILE MONEY D'UN PRODUCTEUR (activer / désactiver)
 * ============================================================================
 *
 * Depuis la colonne « Actions » du tableau des producteurs, un bouton ouvre la
 * modale MobileMoneyNumbers. Elle liste l'historique des numéros et permet d'en
 * activer/désactiver un. La règle à protéger : UN SEUL numéro actif à la fois.
 *
 * Ces tests figent cette règle à deux niveaux — le modèle (qui la porte) et la
 * modale Livewire (qui l'expose) — et vérifient qu'on ne peut toucher qu'aux
 * numéros du bon producteur.
 */
class MobileMoneyNumbersManagementTest extends TestCase
{
    use DatabaseTransactions;

    /** Crée un numéro Mobile Money pour un producteur, avec le statut voulu. */
    private function makeNumber(Farmer $farmer, string $phone, string $status): FarmerMobileMoneyNumber
    {
        return FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => $phone,
            'status' => $status,
        ]);
    }

    // ------------------------------------------------------------------------
    //  Le modèle : la règle « un seul actif » vit ici
    // ------------------------------------------------------------------------

    /** Activer un numéro bascule l'ancien actif en inactif : il n'en reste qu'un. */
    public function test_activer_un_numero_desactive_le_precedent(): void
    {
        $farmer = Farmer::factory()->create();
        $ancien = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);
        $nouveau = $this->makeNumber($farmer, '0700000002', FarmerMobileMoneyNumber::STATUS_INACTIVE);

        $nouveau->activate();

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_ACTIVE, $nouveau->fresh()->status);
        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $ancien->fresh()->status);
        $this->assertSame(
            1,
            $farmer->mobileMoneyNumbers()->where('status', FarmerMobileMoneyNumber::STATUS_ACTIVE)->count(),
            "Un producteur ne doit avoir qu'un seul numéro actif."
        );
    }

    /** Désactiver le numéro actif laisse le producteur sans aucun numéro actif. */
    public function test_desactiver_laisse_le_producteur_sans_numero_actif(): void
    {
        $farmer = Farmer::factory()->create();
        $number = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        $number->deactivate();

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $number->fresh()->status);
        $this->assertNull($farmer->fresh()->activeMobileMoneyNumber);
    }

    // ------------------------------------------------------------------------
    //  La modale Livewire : ce que voit et fait l'utilisateur
    // ------------------------------------------------------------------------

    /** La modale active un numéro et rafraîchit le tableau. */
    public function test_la_modale_active_un_numero(): void
    {
        $farmer = Farmer::factory()->create();
        $actif = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);
        $autre = $this->makeNumber($farmer, '0700000002', FarmerMobileMoneyNumber::STATUS_INACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('activate', $autre->id)
            ->assertEmitted('refreshList');

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_ACTIVE, $autre->fresh()->status);
        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $actif->fresh()->status);
    }

    /** La modale désactive le numéro actif. */
    public function test_la_modale_desactive_un_numero(): void
    {
        $farmer = Farmer::factory()->create();
        $actif = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('deactivate', $actif->id)
            ->assertEmitted('refreshList');

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $actif->fresh()->status);
    }

    /** On ne peut pas activer le numéro d'un AUTRE producteur depuis cette modale. */
    public function test_on_ne_peut_pas_toucher_au_numero_d_un_autre_producteur(): void
    {
        $farmer = Farmer::factory()->create();
        $autreFarmer = Farmer::factory()->create();
        $numeroDeLAutre = $this->makeNumber($autreFarmer, '0700000009', FarmerMobileMoneyNumber::STATUS_INACTIVE);

        $this->expectException(ModelNotFoundException::class);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('activate', $numeroDeLAutre->id);
    }
}
