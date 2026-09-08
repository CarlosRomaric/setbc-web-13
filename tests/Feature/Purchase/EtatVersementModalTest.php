<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Purchase\EtatVersementModal;
use App\Models\Agribusiness;
use App\Models\FarmerPayout;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA FENÊTRE « ÉTAT DU PAIEMENT »
 * ============================================================================
 *
 * Ouverte depuis le détail d'une transaction, sous le bouton « Réclamation ».
 * Elle remplace la colonne « État » de l'historique des achats : ouverte pour un
 * seul achat, elle peut se permettre la relation farmerPayout(), qui requête à
 * chaque appel et n'avait donc pas sa place dans une liste.
 *
 * Ce que ces tests gardent :
 *
 *  1. LE VERDICT ARRIVE JUSQU'À L'ÉCRAN. La règle est testée ailleurs
 *     (PurchaseEtatVersementTest) ; ici on vérifie qu'elle traverse bien le
 *     composant, y compris le cas qui justifie toute la fonctionnalité — un
 *     achat marqué PAYE dont le producteur n'a rien reçu.
 *
 *  2. UN ACHAT INTROUVABLE N'EXPLOSE PAS. La fenêtre s'ouvre sur un clic ; un
 *     achat supprimé entre-temps doit afficher un message, pas une erreur 500.
 */
class EtatVersementModalTest extends TestCase
{
    use DatabaseTransactions;

    private function achatMobileMoneyAvecVersement(string $etat): Purchase
    {
        $cacao = Speculation::factory()->cacao()->create();
        $annee = Year::factory()->current()->forSpeculation($cacao)->create();
        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'DELEGUE']);

        $achat = Purchase::factory()->byUser($delegue)->forYear($annee)->create([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'status' => 'PAYE',
        ]);

        FarmerPayout::create([
            'partner_reference' => (string) Str::uuid(),
            'farmer_id' => $achat->farmer_id,
            'matricule' => 'M-TEST',
            'sender_number' => '0700000000',
            'pos_id' => 1,
            'deposit_amount' => 10000,
            'payout_amount' => 10000,
            'receiver_prefix' => '225',
            'receiver_reference' => '0700000001',
            'gateway' => FarmerPayout::GATEWAY_MOBILE_MONEY,
            'transaction_reason' => Purchase::PAYOUT_REASON_PREFIX . $achat->reference,
            'state' => $etat,
        ]);

        return $achat;
    }

    /**
     * Le cast en chaîne n'est pas cosmétique : Livewire refuse un objet en
     * propriété publique, et une factory garde l'identifiant sous forme d'objet
     * UUID. En production la valeur vient du Blade — « { purchaseId: '{{ ... }}' } »
     * — donc toujours d'une chaîne. On reproduit la forme réelle.
     *
     * ⚠️ LE CAS QUI JUSTIFIE LA FONCTIONNALITÉ.
     *
     * L'achat est PAYE — le dépôt a abouti — et pourtant le producteur n'a rien
     * reçu. La fenêtre doit le dire, et ne surtout pas rassurer.
     */
    public function test_la_fenetre_annonce_un_achat_paye_dont_le_versement_a_echoue(): void
    {
        $achat = $this->achatMobileMoneyAvecVersement(FarmerPayout::STATE_PAYOUT_FAILED);

        Livewire::test(EtatVersementModal::class, ['purchaseId' => (string) $achat->id])
            ->assertSee('Sorti, non recu')
            ->assertSee('Mobile Money')
            ->assertSet('etat.ton', 'alerte');
    }

    public function test_la_fenetre_confirme_un_versement_regle(): void
    {
        $achat = $this->achatMobileMoneyAvecVersement(FarmerPayout::STATE_PAID);

        Livewire::test(EtatVersementModal::class, ['purchaseId' => (string) $achat->id])
            ->assertSee('Recu sur le telephone')
            ->assertSet('etat.ton', 'ok');
    }

    /** Un achat supprimé entre l'affichage de la page et le clic ne doit rien casser. */
    public function test_un_achat_introuvable_affiche_un_message_et_pas_une_erreur(): void
    {
        Livewire::test(EtatVersementModal::class, ['purchaseId' => (string) Str::uuid()])
            ->assertSet('purchase', null)
            ->assertSet('etat', null)
            ->assertSee('introuvable');
    }
}
