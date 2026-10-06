<?php

namespace Tests\Feature\Rechargement;

use App\Http\Livewire\Rechargement\CreateRechargement;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE CODE DE BARÈME SUIT-IL LE DERNIER CALCUL ?
 * ============================================================================
 *
 * Le composant retient désormais le « feesCode » rendu par la passerelle, parce
 * que c'est LUI qui dit si la demande atteindra Panelys. Ce test vérifie qu'il
 * est retenu quand il existe, et surtout qu'il DISPARAÎT quand le calcul
 * suivant échoue.
 *
 * ⚠️ POURQUOI LE CAS « IL DISPARAÎT » EST LE PLUS IMPORTANT.
 * Le montant se recalcule à chaque frappe de l'utilisateur. Si un code obtenu à
 * 100 000 F survivait à un calcul raté à 4 000 000 F, la demande serait
 * enregistrée comme « transmise » alors qu'elle ne serait jamais partie — et le
 * bouton de relance ne s'afficherait pas. Le code doit suivre le DERNIER
 * calcul, pas le meilleur.
 *
 * Les réponses simulées ici reprennent les trois formes relevées en production.
 * La passerelle est simulée : aucun appel réseau ne part de ce fichier.
 */
class CreateRechargementFeesCodeTest extends TestCase
{
    use DatabaseTransactions;

    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();

        $delegation = Delegation::factory()->create();
        $cooperative = Agribusiness::factory()->forDelegation($delegation)->create(['pos_id' => '3942']);

        $this->utilisateur = User::factory()->coop($cooperative)->create();
        $this->actingAs($this->utilisateur);
    }

    /** Un barème exploitable : le code est retenu. */
    public function test_un_code_de_bareme_reel_est_retenu(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('rechargement.amount', '4 000 000');

        $this->assertSame('4729161586', $composant->get('feesCode'));
    }

    /**
     * La forme qui n'aboutit pas : « feesCode » vaut la CHAÎNE "null".
     *
     * À l'écran, ce cas est indiscernable du précédent — les deux affichent des
     * frais à 0. Seule cette propriété garde la différence.
     */
    public function test_la_chaine_null_ne_laisse_aucun_code(): void
    {
        $this->simulerLaPasserelle(['feesCode' => 'null', 'fees' => null]);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('rechargement.amount', '4 000 000');

        $this->assertNull($composant->get('feesCode'));
    }

    /** La forme où « object » est carrément nul. */
    public function test_un_object_nul_ne_laisse_aucun_code(): void
    {
        $this->simulerLaPasserelle(null);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('rechargement.amount', '4 000 000');

        $this->assertNull($composant->get('feesCode'));
    }

    /**
     * LE CAS QUI COMPTE : un calcul réussi suivi d'un calcul raté.
     *
     * Le code du premier ne doit pas survivre au second, sans quoi la demande
     * serait enregistrée comme transmise alors qu'elle ne partira pas.
     */
    public function test_un_code_ne_survit_pas_a_un_calcul_suivant_qui_echoue(): void
    {
        // Premier calcul exploitable, puis la passerelle se dégrade entre deux
        // frappes de l'utilisateur.
        $this->simulerLaPasserelle(
            ['feesCode' => '4729161586', 'fees' => 0],
            ['feesCode' => 'null', 'fees' => null],
        );

        $composant = Livewire::test(CreateRechargement::class)
            ->set('rechargement.amount', '100 000');

        $this->assertSame('4729161586', $composant->get('feesCode'));

        $composant->set('rechargement.amount', '4 000 000');

        $this->assertNull($composant->get('feesCode'));
    }

    /** Le montant reste juste même quand aucun code n'est rendu : rien ne se bloque. */
    public function test_un_bareme_inexploitable_ne_bloque_pas_le_montant(): void
    {
        $this->simulerLaPasserelle(['feesCode' => 'null', 'fees' => null]);

        $composant = Livewire::test(CreateRechargement::class)
            ->set('rechargement.amount', '4 000 000');

        $montant = str_replace(' ', '', (string) $composant->get('rechargement')->amount);

        $this->assertSame('4000000', $montant);
    }

    /**
     * La passerelle, dans la forme RÉELLE de ses réponses.
     *
     * ⚠️ « status » EST À false DANS TOUS LES CAS, y compris celui qui aboutit.
     * Il est donc posé en dur : personne ne doit croire qu'il varie.
     *
     * ⚠️ LES BARÈMES SONT RENDUS EN SÉQUENCE, ET IL LE FAUT.
     * Http::fake() n'écrase pas les simulations déjà posées, il les complète :
     * un second appel à fake() ne remplacerait donc PAS la réponse du premier,
     * qui continuerait de l'emporter. Pour faire varier la passerelle au fil des
     * frappes — ce que le test de la dégradation exige — il faut une seule
     * simulation qui débite une liste. Le dernier barème vaut ensuite pour tous
     * les appels suivants.
     *
     * @param  array|null  ...$baremes  Les contenus successifs de « object ».
     */
    private function simulerLaPasserelle(...$baremes): void
    {
        $restants = $baremes;

        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test', 'expires_in' => 3600]),
            '*calculateFeesByAccount*' => function () use (&$restants) {
                $bareme = count($restants) > 1 ? array_shift($restants) : $restants[0];

                return Http::response([
                    'status' => false,
                    'code' => null,
                    'response' => null,
                    'object' => $bareme,
                ]);
            },
            '*getSoldOfVirtualAccount*' => Http::response(['object' => [['number' => '645620328850', 'balance' => 1000000]]]),
            '*' => Http::response(['object' => []]),
        ]);
    }
}
