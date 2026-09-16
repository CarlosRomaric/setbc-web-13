<?php

namespace Tests\Feature\Sealed;

use App\Models\Delegation;
use App\Models\PurchaseContentious;
use App\Models\Sealed;
use App\Models\User;
use App\Services\Sealed\SealedUsage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Règles de App\Services\Sealed\SealedUsage :
 *  - un scellé absent est créé USED si le code suit la structure officielle
 *    (DR existante + campagne configurée + séquence de 8 chiffres) ;
 *  - sinon rien n'est créé et un litige « SCELLE INCONNU » est ouvert ;
 *  - l'appel ne lève jamais d'exception.
 *
 * Préfixe « 132728 » et séquences 9999xxxx : hors de toute donnée réelle.
 */
class SealedUsageTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sealeds.campaign_codes' => ['2324', '2425', '2526', '2627', '2728']]);
        Delegation::factory()->create(['identifier' => '13']);
        $this->user = User::factory()->create();
    }

    private function usage(): SealedUsage
    {
        return app(SealedUsage::class);
    }

    public function test_un_scelle_existant_non_utilise_passe_a_used(): void
    {
        $sealed = Sealed::factory()->unused()->create(['code' => '13272899990001']);

        $this->usage()->markUsed($this->user, '13272899990001');

        $this->assertSame('USED', $sealed->fresh()->statut);
        $this->assertNull($sealed->fresh()->auto_created_at);
    }

    public function test_un_scelle_deja_utilise_ouvre_un_litige_doublon(): void
    {
        Sealed::factory()->used()->create(['code' => '13272899990002']);

        $this->usage()->markUsed($this->user, '13272899990002');

        $this->assertTrue(PurchaseContentious::where('code', '13272899990002')
            ->where('comment', SealedUsage::DOUBLON)->exists());
        $this->assertSame(1, Sealed::where('code', '13272899990002')->count());
    }

    public function test_un_scelle_absent_au_code_valide_est_cree_used(): void
    {
        $this->usage()->markUsed($this->user, '13272899990003');

        $sealed = Sealed::where('code', '13272899990003')->first();
        $this->assertNotNull($sealed);
        $this->assertSame('USED', $sealed->statut);
        $this->assertNotNull($sealed->auto_created_at);
        $this->assertNull($sealed->lot_id);
        $this->assertFalse(PurchaseContentious::where('code', '13272899990003')->exists());
    }

    public function test_un_scelle_cree_a_l_usage_puis_rescanne_est_un_doublon(): void
    {
        $this->usage()->markUsed($this->user, '13272899990004');
        $this->usage()->markUsed($this->user, '13272899990004');

        $this->assertSame(1, Sealed::where('code', '13272899990004')->count());
        $this->assertTrue(PurchaseContentious::where('code', '13272899990004')
            ->where('comment', SealedUsage::DOUBLON)->exists());
    }

    /**
     * @dataProvider codesNonConformes
     */
    public function test_un_code_non_conforme_n_est_pas_cree_et_ouvre_un_litige(string $code): void
    {
        $this->usage()->markUsed($this->user, $code);

        $this->assertFalse(Sealed::where('code', $code)->exists());
        $this->assertTrue(PurchaseContentious::where('code', $code)
            ->where('comment', SealedUsage::INCONNU)->exists());
    }

    public function codesNonConformes(): array
    {
        return [
            'DR inexistante' => ['99272899990005'],
            'campagne inconnue' => ['13012499990006'],
            'trop court' => ['1327289999000'],
            'trop long' => ['132728999900077'],
            'caractères non numériques' => ['13272899A90008'],
        ];
    }

    public function test_la_dr_du_code_n_a_pas_a_etre_celle_de_l_agent(): void
    {
        // L'utilisateur de la fabrique n'est rattaché à aucune délégation 13 :
        // le scellé est accepté quand même.
        $this->usage()->markUsed($this->user, '13272899990009');

        $this->assertTrue(Sealed::where('code', '13272899990009')->exists());
    }

    public function test_la_liste_des_campagnes_vient_de_la_config(): void
    {
        config(['sealeds.campaign_codes' => ['2425']]);

        $this->assertTrue($this->usage()->isValidCode('13242599990010'));
        $this->assertFalse($this->usage()->isValidCode('13272899990010'));
    }

    public function test_aucune_exception_ne_remonte_meme_sans_utilisateur(): void
    {
        $this->usage()->markUsed(null, '13272899990011');

        $this->assertTrue(Sealed::where('code', '13272899990011')->exists());
    }

    public function test_absents_non_conformes_ne_retient_que_les_codes_qu_on_ne_recreerait_pas(): void
    {
        Sealed::factory()->unused()->create(['code' => '99272899990012']);

        $this->assertSame(['99272899990013', '1327289999001'], $this->usage()->absentsNonConformes([
            '13272899990012', // conforme, absent : recréable
            '99272899990012', // non conforme, mais déjà en base
            '99272899990013', // DR inexistante, absent
            '1327289999001',  // 13 chiffres, absent
        ]));
    }

    public function test_au_chargement_un_code_non_conforme_n_est_pas_recree(): void
    {
        $this->assertNull($this->usage()->findOrCreateForPurchasedCode('99272899990014'));
        $this->assertFalse(Sealed::where('code', '99272899990014')->exists());
    }
}
