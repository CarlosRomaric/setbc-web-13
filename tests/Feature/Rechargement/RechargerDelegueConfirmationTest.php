<?php

namespace Tests\Feature\Rechargement;

use App\Http\Livewire\Delegue\RechargerDelegue;
use App\Models\Agribusiness;
use App\Models\OperationsDelegate;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  « VALIDER » SUR LE RECHARGEMENT D'UN DÉLÉGUÉ DEMANDE UNE CONFIRMATION
 * ============================================================================
 *
 * Le modal « Recharger un délégué » (App\Http\Livewire\Delegue\RechargerDelegue)
 * fonctionne en DEUX temps :
 *
 *   1. « Valider » appelle save(). save() ne recharge RIEN : il vérifie le solde
 *      de la coopérative chez Panelys puis demande au navigateur d'afficher une
 *      popup SweetAlert « Vous êtes sur le point de recharger X de N FCFA ? ».
 *   2. Le bouton « Confirmer » de cette popup renvoie l'événement « denied » au
 *      composant, et c'est denied() qui fait le vrai virement Panelys.
 *
 * ----------------------------------------------------------------------------
 *  🐞 POURQUOI CE TEST
 * ----------------------------------------------------------------------------
 *
 * Le 29/10/2026 en QA : « on lance le rechargement, rien ne se passe ». SweetAlert
 * ne se chargeait plus (CDN bloqué par le réseau de l'entreprise — voir
 * Tests\Feature\Layout\AssetsLocauxGabaritAdministrationTest). Ce test-ci couvre
 * l'AUTRE moitié de la chaîne : que le serveur envoie bien la bonne demande de
 * popup, branchée sur denied(). Si l'un des deux maillons casse, le bouton
 * redevient muet.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE QUE CE TEST NE FAIT PAS, ET POURQUOI
 * ----------------------------------------------------------------------------
 *
 * - Il n'appelle JAMAIS denied() : denied() envoie un SMS par App\Utilities\OSms,
 *   qui parle à l'API Orange en curl brut. Http::fake() ne l'intercepte pas, le
 *   test enverrait donc un vrai SMS.
 * - Panelys est simulé avec Http::fake() : en local, les POS de la base sont ceux
 *   de la PROD et n'existent pas sur Panelys QA (« Unable to find … Pos with id »).
 *   Sans simulation, on ne pourrait jamais atteindre la popup de confirmation.
 */
class RechargerDelegueConfirmationTest extends TestCase
{
    use DatabaseTransactions;

    private const POS_ID = '990001';
    private const USERNAME_MANAGER = '2250700000001';
    private const USERNAME_DELEGUE = '2250700000002';

    private User $cooperative;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        $agribusiness = Agribusiness::factory()->create(['pos_id' => self::POS_ID]);

        $this->cooperative = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $agribusiness->id,
        ]);

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'lastname' => 'KOUASSI',
            'firstname' => 'Jean',
            'username_panelys' => self::USERNAME_DELEGUE,
        ]);
    }

    /**
     * Simule la réponse Panelys « solde des comptes virtuels » : le compte
     * MANAGER (celui de la coopérative, qui paie) et le compte du délégué.
     * C'est la forme réelle renvoyée par /api/partner/getVirtualAccountSold.
     */
    private function panelysAvecSoldeCooperative(int $solde): void
    {
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test']),
            '*/api/partner/getVirtualAccountSold' => Http::response([
                'status' => true,
                'object' => [
                    ['isManager' => true, 'username' => self::USERNAME_MANAGER, 'posId' => self::POS_ID, 'balance' => $solde],
                    ['isManager' => false, 'username' => self::USERNAME_DELEGUE, 'posId' => self::POS_ID, 'balance' => 0],
                ],
            ]),
            // Filet de sécurité : tout autre appel (dont le VIREMENT) répond une
            // erreur. On vérifie plus bas qu'aucun virement n'est même tenté.
            '*' => Http::response(['status' => false], 500),
        ]);
    }

    /** Aucun appel au virement Panelys ne doit partir pendant save(). */
    private function assertAucunVirementTente(): void
    {
        Http::assertNotSent(fn (Request $requete) => str_contains($requete->url(), 'virtualAccountTransferSupervisorToAgent'));
        $this->assertSame(0, OperationsDelegate::where('delegue_id', $this->delegue->id)->count());
    }

    public function test_valider_avec_un_solde_suffisant_demande_la_popup_de_confirmation(): void
    {
        $this->panelysAvecSoldeCooperative(1000000);

        Livewire::actingAs($this->cooperative)
            ->test(RechargerDelegue::class, ['user' => $this->delegue])
            // « 10 000 » : la forme que produit le masque IMask du champ.
            ->set('amount', '10 000')
            ->call('save')
            ->assertDispatchedBrowserEvent('alert', function ($nom, $donnees) {
                // Le texte que l'utilisateur doit lire avant de confirmer.
                $this->assertSame(
                    'Vous êtes sur le point de recharger KOUASSI Jean de 10 000 FCFA ?',
                    $donnees['message']
                );

                // ⚠️ LE POINT CRUCIAL : le bouton « Confirmer » est le bouton
                // « deny » de SweetAlert, et il est branché sur denied() du
                // composant LUI-MÊME. Si ce branchement saute, la popup s'affiche
                // mais « Confirmer » ne fait plus rien.
                $this->assertTrue($donnees['options']['showDenyButton']);
                $this->assertSame('Confirmer', $donnees['options']['denyButtonText']);
                $this->assertSame('self', $donnees['events']['onDenied']['component']);
                $this->assertSame('denied', $donnees['events']['onDenied']['listener']);

                return true;
            });

        // save() n'a fait que DEMANDER la confirmation : rien n'est débité.
        $this->assertAucunVirementTente();
    }

    public function test_valider_au_dela_du_solde_affiche_solde_insuffisant_sans_virement(): void
    {
        $this->panelysAvecSoldeCooperative(5000);

        Livewire::actingAs($this->cooperative)
            ->test(RechargerDelegue::class, ['user' => $this->delegue])
            ->set('amount', '10 000')
            ->call('save')
            ->assertDispatchedBrowserEvent('alert', function ($nom, $donnees) {
                $this->assertStringStartsWith('Solde insuffisant', $donnees['message']);
                // Simple message : pas de bouton « Confirmer », donc rien à valider.
                $this->assertArrayNotHasKey('showDenyButton', $donnees['options']);

                return true;
            });

        $this->assertAucunVirementTente();
    }

    public function test_un_montant_egal_au_solde_est_accepte(): void
    {
        // Borne exacte : la règle est « montant <= solde ». Un « < » glissé par
        // erreur refuserait de vider le compte de la coopérative.
        $this->panelysAvecSoldeCooperative(10000);

        Livewire::actingAs($this->cooperative)
            ->test(RechargerDelegue::class, ['user' => $this->delegue])
            ->set('amount', '10 000')
            ->call('save')
            ->assertDispatchedBrowserEvent('alert', function ($nom, $donnees) {
                return ($donnees['options']['denyButtonText'] ?? null) === 'Confirmer';
            });

        $this->assertAucunVirementTente();
    }

    public function test_un_montant_vide_est_refuse_par_la_validation(): void
    {
        $this->panelysAvecSoldeCooperative(1000000);

        Livewire::actingAs($this->cooperative)
            ->test(RechargerDelegue::class, ['user' => $this->delegue])
            ->set('amount', '')
            ->call('save')
            ->assertHasErrors(['amount' => 'required'])
            ->assertNotDispatchedBrowserEvent('alert');

        $this->assertAucunVirementTente();
    }
}
