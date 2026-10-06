<?php

namespace Tests\Feature\Rechargement;

use App\Http\Livewire\Rechargement\RechargementTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Rechargement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE BOUTON DISPARAÎT-IL UNE FOIS LA DEMANDE PARTIE ?
 * ============================================================================
 *
 * Le service a beau marquer la demande comme transmise, c'est la LIGNE DU
 * TABLEAU qui décide de ce que l'utilisateur voit. Entre les deux il y a un
 * nouveau rendu, une nouvelle requête, et autant d'occasions pour le bouton de
 * rester affiché alors qu'il n'a plus lieu d'être.
 *
 * ⚠️ UN BOUTON QUI SURVIT À SON USAGE EST PIRE QU'UN BOUTON ABSENT.
 * Il invite à cliquer une seconde fois sur une demande déjà partie. Le service
 * refuserait, mais l'utilisateur, lui, ne saurait plus où il en est : a-t-elle
 * été envoyée ? deux fois ? Le doute sur un approvisionnement est un incident à
 * lui seul.
 *
 * Ce fichier vérifie donc le PARCOURS COMPLET, du clic jusqu'au rendu suivant —
 * ce qu'aucun test du service ne peut faire.
 */
class BoutonRelanceTest extends TestCase
{
    use DatabaseTransactions;

    private User $responsable;

    protected function setUp(): void
    {
        parent::setUp();

        $delegation = Delegation::factory()->create();
        $cooperative = Agribusiness::factory()->forDelegation($delegation)->create(['pos_id' => '3942']);

        $this->responsable = User::factory()->coop($cooperative)->create([
            'username_panelys' => '2250554582616',
        ]);

        $this->actingAs($this->responsable);
    }

    /** Une demande qu'on sait non partie porte le bouton. */
    public function test_le_bouton_est_propose_sur_une_demande_non_partie(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $this->demandeNonTransmise();

        Livewire::test(RechargementTable::class)->assertSee('Relancer');
    }

    /**
     * LE CAS QUI COMPTE : après une relance réussie, le bouton n'est plus là.
     *
     * On ne vérifie pas seulement la colonne en base — ça, le test du service le
     * fait déjà. On vérifie ce que la page REND après le clic.
     */
    public function test_le_bouton_disparait_une_fois_la_demande_partie(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $demande = $this->demandeNonTransmise();

        Livewire::test(RechargementTable::class)
            ->assertSee('Relancer')
            ->call('relancer', $demande->id)
            ->assertDontSee('Relancer');

        $this->assertTrue($demande->fresh()->push_transmitted);
    }

    /**
     * À l'inverse, une relance qui N'A PAS abouti doit laisser le bouton.
     *
     * ⚠️ C'EST LE REVERS EXACT DU TEST PRÉCÉDENT, et il est tout aussi
     * nécessaire : un bouton qui disparaîtrait dès le premier clic, quel qu'en
     * soit le résultat, priverait l'utilisateur du seul moyen de réessayer
     * quand la passerelle était simplement indisponible.
     */
    public function test_le_bouton_reste_quand_la_relance_na_pas_abouti(): void
    {
        $this->simulerLaPasserelle(['feesCode' => 'null', 'fees' => null]);
        $demande = $this->demandeNonTransmise();

        Livewire::test(RechargementTable::class)
            ->call('relancer', $demande->id)
            ->assertSee('Relancer');

        $this->assertFalse($demande->fresh()->push_transmitted);
    }

    /** Une demande partie dès l'origine n'a jamais porté le bouton. */
    public function test_aucun_bouton_sur_une_demande_transmise(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $this->demandeNonTransmise(['push_transmitted' => true]);

        Livewire::test(RechargementTable::class)->assertDontSee('Relancer');
    }

    /**
     * ⚠️ TOUT L'HISTORIQUE RESTE SANS BOUTON.
     *
     * Les demandes antérieures à cette fonctionnalité portent « push_transmitted »
     * à 0 par simple effet du défaut de colonne, alors que beaucoup sont
     * parfaitement parties. Sans cette garde, l'écran proposerait de les
     * réapprovisionner.
     */
    public function test_aucun_bouton_sur_une_demande_anterieure_a_la_fonctionnalite(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $this->demandeNonTransmise(['push_last_attempt_at' => null]);

        Livewire::test(RechargementTable::class)->assertDontSee('Relancer');
    }

    /**
     * ⚠️ UNE MÉTHODE LIVEWIRE PUBLIQUE EST APPELABLE DEPUIS LE NAVIGATEUR.
     *
     * Rien n'empêche d'ouvrir la console et d'invoquer « relancer » avec
     * l'identifiant d'une demande d'une AUTRE coopérative. Le filtre sur
     * l'agribusiness n'est donc pas un confort d'affichage : c'est la barrière
     * qui empêche d'approvisionner le compte de quelqu'un d'autre.
     */
    public function test_une_demande_dune_autre_cooperative_ne_peut_pas_etre_relancee(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);

        $autreDelegation = Delegation::factory()->create();
        $autreCooperative = Agribusiness::factory()->forDelegation($autreDelegation)->create(['pos_id' => '7777']);
        $autreResponsable = User::factory()->coop($autreCooperative)->create();

        $demandeVoisine = $this->demandeNonTransmise(['user_id' => $autreResponsable->id]);

        Livewire::test(RechargementTable::class)->call('relancer', $demandeVoisine->id);

        $this->assertFalse($demandeVoisine->fresh()->push_transmitted);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'doCoopProvision'));
    }

    private function demandeNonTransmise(array $attributs = []): Rechargement
    {
        return Rechargement::create(array_merge([
            'reference' => '1759512345',
            'user_id' => $this->responsable->id,
            'autor' => 'Moussa Coulibaly',
            'date' => now()->format('Y-m-d'),
            'title' => 'Approvisionnement bancaire',
            'amount' => 4000000,
            'supply_amount' => 4000000,
            'bank' => 'ECOBANK',
            'pj' => 'pj/justificatif.jpg',
            'status' => 'PENDING',
            'type' => 'BANQUE',
            'visible' => 1,
            'push_transmitted' => false,
            'push_attempts' => 1,
            'push_last_attempt_at' => now(),
        ], $attributs));
    }

    private function simulerLaPasserelle(?array $bareme): void
    {
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test', 'expires_in' => 3600]),
            '*calculateFeesByAccount*' => Http::response(['status' => false, 'object' => $bareme]),
            '*getVirtualAccountSold*' => Http::response(['object' => [['number' => '645620328850']]]),
            '*picture-type/big*' => Http::response(['object' => [['name' => 'ECOBANK', 'rib' => 'CI0012345678']]]),
            '*doCoopProvision*' => Http::response(['status' => true, 'object' => ['reference' => 'PRV.123']]),
            '*' => Http::response(['object' => []]),
        ]);
    }
}
