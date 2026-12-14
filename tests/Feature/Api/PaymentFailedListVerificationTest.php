<?php

namespace Tests\Feature\Api;

use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Year;
use App\Services\Push\PushPaymentSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE MOBILE NE REÇOIT QUE DES PAIEMENTS RELANÇABLES
 * ============================================================================
 *
 * Un paiement en échec, c'est Push qui REFUSE (solde insuffisant, compte…).
 * Un paiement en vérification, c'est Push qui n'a PAS RÉPONDU : il a peut-être
 * payé. Montrer le second dans « Paiement en attente » inviterait le délégué à
 * relancer un versement déjà fait. Il n'y descend donc pas, et il ne compte pas
 * non plus dans la fenêtre des 2 derniers visibles.
 */
class PaymentFailedListVerificationTest extends TestCase
{
    use DatabaseTransactions;

    private User $delegue;
    private Farmer $farmer;
    private Year $year;

    protected function setUp(): void
    {
        parent::setUp();

        $this->delegue = User::factory()->create(['type' => 'DELEGUE', 'phone' => '0505050506']);
        $this->farmer = Farmer::factory()->create(['phone' => '0700000032', 'identifier' => 'MAT-LIST-1']);
        $this->year = Year::factory()->create();

        $this->actingAs($this->delegue, 'api');
    }

    private function ligne(string $reference, bool $enVerification, int $minutesAgo = 0): PaiementFailed
    {
        Purchase::forceCreate([
            'reference' => $reference,
            'farmer_id' => $this->farmer->id,
            'user_id' => $this->delegue->id,
            'year_id' => $this->year->id,
            'status' => 'IMPAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'amount_push' => 10000,
            'cash_amount' => 0,
            'total_weight' => 2,
        ]);

        return PaiementFailed::forceCreate([
            'reference' => $reference,
            'pos_id' => '1143',
            'sender' => '2250752970757',
            'receiver' => $this->farmer->phone,
            'amount' => 10000,
            'type' => 'ONLINE',
            'reason' => $enVerification ? PaiementFailed::MOTIF_VERIFICATION : 'Solde insuffisant',
            'user_id' => $this->delegue->id,
            'status' => 'IMPAYE',
            'pending_verification' => $enVerification,
            'created_at' => now()->subMinutes($minutesAgo),
            'updated_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    private function referencesRecues(): array
    {
        $reponse = $this->getJson('/api/v1/payment-failed')->assertOk()->assertJson(['success' => true]);

        return array_column($reponse->json('data'), 'reference');
    }

    public function test_une_ligne_en_verification_ne_descend_pas_au_mobile(): void
    {
        $this->ligne('P-LIST-REFUS', false);
        $this->ligne('P-LIST-VERIF', true);

        $refs = $this->referencesRecues();

        $this->assertContains('P-LIST-REFUS', $refs, 'Un refus de Push reste relancable.');
        $this->assertNotContains('P-LIST-VERIF', $refs, 'Un sort inconnu n est pas un echec : il ne doit pas etre relancable.');
    }

    public function test_les_lignes_en_verification_ne_consomment_pas_la_fenetre_des_derniers_visibles(): void
    {
        $this->assertSame(2, PushPaymentSwitch::PENDING_VISIBLE, 'Le test suppose une fenetre de 2.');

        // Les plus récentes sont en vérification ; les refus, plus anciens, doivent quand même remonter.
        $this->ligne('P-LIST-REFUS-1', false, 30);
        $this->ligne('P-LIST-REFUS-2', false, 20);
        $this->ligne('P-LIST-VERIF-1', true, 10);
        $this->ligne('P-LIST-VERIF-2', true, 5);

        $refs = $this->referencesRecues();

        $this->assertSame(['P-LIST-REFUS-1', 'P-LIST-REFUS-2'], $refs);
    }

    public function test_une_ligne_liberee_par_la_reconciliation_redevient_visible(): void
    {
        $ligne = $this->ligne('P-LIST-LIBEREE', true);
        $this->assertNotContains('P-LIST-LIBEREE', $this->referencesRecues());

        $ligne->leverVerification('Transaction refusee par Push');
        $ligne->save();

        $this->assertContains('P-LIST-LIBEREE', $this->referencesRecues());
    }
}
