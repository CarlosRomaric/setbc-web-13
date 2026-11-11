<?php

namespace Tests\Feature\Purchase;

use App\Jobs\ProcessPurchaseVerification;
use App\Models\VerifiedPurchase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Chargement\DecorDepuisAchats;
use Tests\TestCase;

/**
 * Numéro de reçu d'une vérification d'achat (« REP-… »).
 *
 * Le 09/11/2026 l'ancien format REP-ddd-ddd était plein à 94,7 % et le job de
 * vérification dépassait son délai à force de retirer. Ces tests fixent :
 * le nouveau format, un SEUL numéro par achat vérifié (et non un par sac),
 * et un numéro qui ne change plus quand on revérifie.
 */
class ReferenceRecuVerificationTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLeDecor();
    }

    private function verifier(array $codes): void
    {
        (new ProcessPurchaseVerification([
            'user_id' => (string) $this->gestionnaire->id,
            'items' => array_map(fn ($code) => [
                'code' => $code,
                'storage_id' => (string) $this->magasin->id,
            ], $codes),
        ]))->handle();
    }

    public function test_le_numero_a_le_nouveau_format(): void
    {
        $this->assertMatchesRegularExpression('/^REP-\d{4}-\d{4}$/', VerifiedPurchase::nouvelleReference());
    }

    public function test_un_seul_numero_par_achat_et_il_ne_change_plus(): void
    {
        $achat = $this->acheter($this->delegueA, ['0724000000101' => 60, '0724000000102' => 60]);

        $this->verifier(['0724000000101', '0724000000102']);

        $verifications = VerifiedPurchase::where('purchase_id', $achat->id)->get();
        $this->assertCount(1, $verifications);
        $this->assertCount(2, $verifications->first()->items);
        $numero = $verifications->first()->reference;
        $this->assertMatchesRegularExpression('/^REP-\d{4}-\d{4}$/', $numero);

        $this->verifier(['0724000000101']);

        $this->assertSame($numero, VerifiedPurchase::where('purchase_id', $achat->id)->value('reference'));
    }

    public function test_un_ancien_recu_garde_son_numero(): void
    {
        $achat = $this->acheter($this->delegueA, ['0724000000201' => 60]);
        $ancien = VerifiedPurchase::create([
            'purchase_id' => $achat->id,
            'reference' => 'REP-123-456',
            'storage_id' => $this->magasin->id,
            'user_id' => $this->gestionnaire->id,
            'latitude' => 0,
            'longitude' => 0,
        ]);

        $this->verifier(['0724000000201']);

        $this->assertSame('REP-123-456', $ancien->fresh()->reference);
    }
}
