<?php

namespace Tests\Feature;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\FarmerPayout;
use App\Support\InteroperabiliteAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FarmerPayoutApiTest extends TestCase
{
    // On tourne sur la MÊME base que tout le reste de la suite : MySQL setbc_testing,
    // isolé par transaction (annulée après chaque test). C'est un choix DÉLIBÉRÉ : la
    // production tourne sur SQL Server, et MySQL en reproduit les comportements
    // sensibles (fonctions fenêtre, limite de 2100 paramètres, formats de date) que
    // SQLite masquerait. La table farmer_payouts doit donc exister dans setbc_testing
    // (migration 2026_07_14_000001 à appliquer une fois sur la base de test).
    use DatabaseTransactions;

    /** @var User */
    protected $delegue;

    /** @var Farmer */
    protected $farmer;

    protected function setUp(): void
    {
        parent::setUp();

        /**
         * ⚠️ HÔTE PANELYS FIXÉ ICI, PAS LU DANS LE .env DU POSTE.
         *
         * Avec « PANELYS_PUSH_HOST= » (vide) dans le .env local, env() renvoie une
         * chaîne vide et non null : la valeur par défaut de config/panelys-push.php
         * n'est pas prise. Le client construit alors une URL sans hôte, Guzzle lève
         * une exception AVANT que Http::fake() n'intercepte l'appel, et le contrôleur
         * répond 202 « Panelys injoignable ». Sept tests échouaient ainsi selon le
         * poste. Même parade que EnvoiDemandePushTest. Le jeton est vidé pour que
         * chaque test passe par le signin simulé.
         */
        config(['panelys-push.host' => 'https://push.test']);
        \Illuminate\Support\Facades\Cache::forget(\App\Services\PanelysPushClient::TOKEN_CACHE_KEY);

        $this->delegue = User::factory()->create(['phone' => '0505050505']);
        $this->farmer = Farmer::factory()->create(['identifier' => 'MAT-001', 'phone' => '0701020304']);

        Passport::actingAs($this->delegue);

        // La relance Mobile Money est coupée par défaut tant que Push n'a pas livré
        // son endpoint : ces tests décrivent le comportement une fois ouverte.
        config(['producer-payout.retry_enabled' => true]);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'matricule' => 'MAT-001',
            'pos_id' => 12,
            'deposit_amount' => 10000,
            'payout_amount' => 5000,
            'receiver_reference' => '0701020304',
        ], $overrides);
    }

    /**
     * ⚠️ ON NE REVERSE JAMAIS PLUS QUE CE QU'ON A DÉPOSÉ.
     *
     * Le dépôt et le versement sont les deux mouvements du MÊME argent : il
     * entre sur le compte du producteur, puis il en ressort. Un versement
     * supérieur au dépôt CRÉE de l'argent.
     *
     * Ce n'est pas une précaution théorique : c'est arrivé par l'autre porte
     * d'entrée, /purchase/store, sur un achat mixte de 28 000 réglé 8 000 en
     * espèces. Panelys a accepté un versement de 28 000 sur un dépôt de 20 000,
     * et le producteur a touché 36 000. Ce test ferme la même porte ici.
     */
    public function test_un_versement_superieur_au_depot_est_refuse(): void
    {
        $reponse = $this->postJson('/api/v1/farmer-payouts', $this->validPayload([
            'deposit_amount' => 20000,
            'payout_amount' => 28000,
        ]));

        $reponse->assertStatus(422)->assertJsonValidationErrors('payout_amount');

        $this->assertSame(
            0,
            FarmerPayout::count(),
            "Aucune operation ne doit etre creee : rien ne doit partir chez Panelys."
        );
    }

    /** Un versement égal au dépôt reste accepté : c'est le cas courant. */
    public function test_un_versement_egal_au_depot_est_accepte(): void
    {
        // La passerelle est simulee : la regle « lte » ne doit pas rejeter le
        // cas d'egalite, qui est desormais celui de TOUS les achats Mobile Money
        // — /purchase/store verse exactement ce qu'il depose.
        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/depositWithMomoPayout' => Http::response(
                $this->panelysEnvelope(true, '00', $this->successfulDeposit(), $this->initiatedPayout()),
                200
            ),
        ]);

        $this->postJson('/api/v1/farmer-payouts', $this->validPayload([
            'deposit_amount' => 20000,
            'payout_amount' => 20000,
        ]))->assertStatus(200);
    }

    private function signinResponse()
    {
        return Http::response(['access_token' => 'jwt-test', 'expires_in' => 3600], 200);
    }

    private function panelysEnvelope(bool $status, string $code, ?array $deposit, ?array $payout, string $message = 'OK'): array
    {
        return [
            'status' => $status,
            'code' => $code,
            'response' => $message,
            'object' => [
                'partnerReference' => 'REF-PANELYS',
                'deposit' => $deposit,
                'payout' => $payout,
            ],
        ];
    }

    private function successfulDeposit(): array
    {
        return ['status' => 'SUCCESS', 'code' => '00', 'message' => 'ok', 'transactionReference' => 'P.DEP1', 'amount' => 10000];
    }

    private function initiatedPayout(): array
    {
        return ['status' => 'INITIATED', 'code' => '00', 'message' => 'ok', 'transactionReference' => 'P.PAY1', 'amount' => 5000, 'retryable' => false];
    }

    public function test_succes_complet_depot_et_transfert_initie()
    {
        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/depositWithMomoPayout' => Http::response(
                $this->panelysEnvelope(true, '00', $this->successfulDeposit(), $this->initiatedPayout()),
                200
            ),
        ]);

        $response = $this->postJson('/api/v1/farmer-payouts', $this->validPayload());

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.state', FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT);

        // INITIATED = transfert lancé, pas réglé : jamais affiché comme « payé »
        $this->assertStringNotContainsString('Payé', $response->json('data.state_label'));

        $payout = FarmerPayout::first();
        $this->assertEquals('P.DEP1', $payout->deposit_reference);
        $this->assertEquals('P.PAY1', $payout->payout_reference);
        $this->assertEquals($this->farmer->id, $payout->farmer_id);
        $this->assertEquals($this->delegue->id, $payout->delegue_id);
        $this->assertEquals(1, $payout->attempts);

        Http::assertSent(function ($request) use ($payout) {
            return str_contains($request->url(), 'depositWithMomoPayout')
                && $request['partnerReference'] === $payout->partner_reference
                && $request['matricule'] === 'MAT-001'
                && $request['depositAmount'] === 10000
                && $request['payoutAmount'] === 5000
                && $request['receiverPrefix'] === '225'
                && $request['receiverReference'] === '0701020304'
                && $request['senderNumber'] === '2250505050505';
        });
    }

    public function test_succes_partiel_91151_depot_ok_transfert_a_relancer()
    {
        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/depositWithMomoPayout' => Http::response(
                $this->panelysEnvelope(false, '91151', $this->successfulDeposit(), [
                    'status' => 'FAILED',
                    'code' => '91',
                    'message' => 'transfert non initié',
                    'transactionReference' => null,
                    'amount' => 5000,
                    'retryable' => true,
                ], 'Succès partiel'),
                200
            ),
        ]);

        $response = $this->postJson('/api/v1/farmer-payouts', $this->validPayload());

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.state', FarmerPayout::STATE_PARTIAL)
            ->assertJsonPath('data.payout_retryable', true);

        $payout = FarmerPayout::first();
        $this->assertEquals('91151', $payout->panelys_code);
        $this->assertEquals('P.DEP1', $payout->deposit_reference);
        $this->assertNull($payout->payout_reference);
    }

    public function test_doublon_10001_ne_modifie_pas_l_etat_local()
    {
        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/depositWithMomoPayout' => Http::response([
                'status' => false,
                'code' => '10001',
                'response' => 'partnerReference déjà utilisée',
                'object' => null,
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/farmer-payouts', $this->validPayload());

        $response->assertStatus(409)->assertJsonPath('success', false);

        $payout = FarmerPayout::first();
        $this->assertEquals(FarmerPayout::STATE_SENT, $payout->state);
        $this->assertEquals('10001', $payout->panelys_code);
    }

    public function test_matricule_introuvable_91144_echec_du_depot()
    {
        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/depositWithMomoPayout' => Http::response(
                $this->panelysEnvelope(false, '91144', [
                    'status' => 'FAILED',
                    'code' => '91144',
                    'message' => 'matricule introuvable',
                    'transactionReference' => null,
                    'amount' => 10000,
                ], null, 'Matricule introuvable'),
                200
            ),
        ]);

        $response = $this->postJson('/api/v1/farmer-payouts', $this->validPayload());

        $response->assertStatus(400)->assertJsonPath('success', false);

        $payout = FarmerPayout::first();
        $this->assertEquals(FarmerPayout::STATE_DEPOSIT_FAILED, $payout->state);
        $this->assertEquals('91144', $payout->panelys_code);
    }

    public function test_panne_reseau_la_reference_n_est_jamais_regeneree()
    {
        $depositCalls = 0;

        Http::fake(function ($request) use (&$depositCalls) {
            if (str_contains($request->url(), '/api/users/signin')) {
                return Http::response(['access_token' => 'jwt-test', 'expires_in' => 3600], 200);
            }

            if (str_contains($request->url(), 'depositWithMomoPayout')) {
                $depositCalls++;

                if ($depositCalls === 1) {
                    throw new ConnectionException('Connection timed out');
                }

                return Http::response(
                    $this->panelysEnvelope(true, '00', $this->successfulDeposit(), $this->initiatedPayout()),
                    200
                );
            }

            return Http::response([], 404);
        });

        $first = $this->postJson('/api/v1/farmer-payouts', $this->validPayload());

        $first->assertStatus(202)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.state', FarmerPayout::STATE_SENT);

        $this->assertEquals(1, FarmerPayout::count());
        $reference = FarmerPayout::first()->partner_reference;
        $this->assertNotEmpty($reference);

        // Re-POST identique après la panne : même opération, même référence
        $second = $this->postJson('/api/v1/farmer-payouts', $this->validPayload());

        $second->assertStatus(200)
            ->assertJsonPath('data.state', FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT);

        $this->assertEquals(1, FarmerPayout::count());

        $payout = FarmerPayout::first();
        $this->assertEquals($reference, $payout->partner_reference);
        $this->assertEquals(2, $payout->attempts);

        Http::assertSent(function ($request) use ($reference) {
            return str_contains($request->url(), 'depositWithMomoPayout')
                && $request['partnerReference'] === $reference;
        });
    }

    public function test_retry_relance_le_transfert_avec_la_meme_reference()
    {
        $payout = FarmerPayout::factory()->create([
            'delegue_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_PARTIAL,
            'deposit_reference' => 'P.DEP1',
            'payout_retryable' => true,
            'attempts' => 1,
            'sent_at' => now(),
        ]);

        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/momo-payout/retry' => Http::response(
                $this->panelysEnvelope(true, '00', $this->successfulDeposit(), $this->initiatedPayout()),
                200
            ),
        ]);

        $response = $this->postJson("/api/v1/farmer-payouts/{$payout->id}/retry");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.state', FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT);

        $fresh = $payout->fresh();
        $this->assertEquals('P.PAY1', $fresh->payout_reference);
        $this->assertEquals(2, $fresh->attempts);

        Http::assertSent(function ($request) use ($payout) {
            return str_contains($request->url(), 'momo-payout/retry')
                && $request['partnerReference'] === $payout->partner_reference;
        });
    }

    public function test_retry_refuse_si_etat_non_eligible()
    {
        Http::fake();

        $payout = FarmerPayout::factory()->create([
            'delegue_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            'payout_reference' => 'P.PAY1',
        ]);

        $response = $this->postJson("/api/v1/farmer-payouts/{$payout->id}/retry");

        $response->assertStatus(400)->assertJsonPath('success', false);

        Http::assertNothingSent();
        $this->assertEquals(FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT, $payout->fresh()->state);
    }

    public function test_validation_montants_numero_et_matricule()
    {
        Http::fake();

        $this->postJson('/api/v1/farmer-payouts', $this->validPayload(['payout_amount' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payout_amount']);

        $this->postJson('/api/v1/farmer-payouts', $this->validPayload(['deposit_amount' => 'dix mille']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['deposit_amount']);

        $this->postJson('/api/v1/farmer-payouts', $this->validPayload(['receiver_reference' => '12345']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['receiver_reference']);

        $this->postJson('/api/v1/farmer-payouts', $this->validPayload(['matricule' => 'MAT-INCONNU']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['matricule']);

        Http::assertNothingSent();
        $this->assertEquals(0, FarmerPayout::count());
    }

    public function test_show_rafraichit_le_statut_du_transfert_en_cours()
    {
        $payout = FarmerPayout::factory()->create([
            'delegue_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            'deposit_reference' => 'P.DEP1',
            'payout_reference' => 'P.PAY1',
            'sent_at' => now()->subMinutes(5),
            'last_checked_at' => null,
        ]);

        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/momo-payout/check-status/*' => Http::response([
                'status' => true,
                'code' => '00',
                'response' => 'Transfert réglé',
                'object' => ['status' => 'SUCCESS', 'message' => 'Transfert réglé', 'retryable' => false],
            ], 200),
        ]);

        $response = $this->getJson("/api/v1/farmer-payouts/{$payout->id}");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.state', FarmerPayout::STATE_PAID);

        $fresh = $payout->fresh();
        $this->assertNotNull($fresh->settled_at);
        $this->assertNotNull($fresh->last_checked_at);
    }

    public function test_show_ne_reverifie_pas_avant_30_secondes()
    {
        Http::fake();

        $payout = FarmerPayout::factory()->create([
            'delegue_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            'payout_reference' => 'P.PAY1',
            'last_checked_at' => now()->subSeconds(5),
        ]);

        $this->getJson("/api/v1/farmer-payouts/{$payout->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.state', FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT);

        Http::assertNothingSent();
    }

    public function test_index_ne_liste_que_les_operations_du_delegue()
    {
        $autreDelegue = User::factory()->create();

        FarmerPayout::factory()->count(2)->create([
            'delegue_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_PAID,
        ]);

        FarmerPayout::factory()->create([
            'delegue_id' => $autreDelegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_PAID,
        ]);

        $response = $this->getJson('/api/v1/farmer-payouts?delegue_id='.$autreDelegue->id);

        // Un délégué ne voit que ses propres opérations, même avec un filtre delegue_id
        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');
    }

    public function test_acces_refuse_aux_operations_d_un_autre_delegue()
    {
        $autreDelegue = User::factory()->create();

        $payout = FarmerPayout::factory()->create([
            'delegue_id' => $autreDelegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_PAID,
        ]);

        $this->getJson("/api/v1/farmer-payouts/{$payout->id}")->assertStatus(403);
        $this->postJson("/api/v1/farmer-payouts/{$payout->id}/retry")->assertStatus(403);
    }

    // ------------------------------------------------------------------------
    // COOPÉRATIVE ABSENTE DE config/interoperabilite.php
    // ------------------------------------------------------------------------

    /** Rattache le délégué à une coopérative, présente ou non dans la liste de config. */
    private function rattacherACooperative(bool $ouverte): void
    {
        $coop = Agribusiness::factory()->create();
        config(['interoperabilite.cooperatives_ouvertes' => $ouverte ? ['SC999999', $coop->reference] : ['SC999999']]);
        $this->delegue->update(['agribusiness_id' => $coop->id]);
        Passport::actingAs($this->delegue->fresh());
    }

    public function test_cooperative_fermee_aucun_versement_n_est_cree(): void
    {
        Http::fake();
        $this->rattacherACooperative(false);

        $this->postJson('/api/v1/farmer-payouts', $this->validPayload())
            ->assertStatus(400)
            ->assertJsonPath('error_code', InteroperabiliteAccess::ERROR_CODE);

        $this->assertSame(0, FarmerPayout::count());
        Http::assertNothingSent();
    }

    public function test_cooperative_ouverte_le_versement_part(): void
    {
        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/depositWithMomoPayout' => Http::response(
                $this->panelysEnvelope(true, '00', $this->successfulDeposit(), $this->initiatedPayout()),
                200
            ),
        ]);
        $this->rattacherACooperative(true);

        $this->postJson('/api/v1/farmer-payouts', $this->validPayload())
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    /**
     * ⚠️ UNE RELANCE N'EST JAMAIS BLOQUÉE : le dépôt a déjà eu lieu, la bloquer
     * laisserait le producteur sans son argent.
     */
    public function test_cooperative_fermee_la_relance_reste_possible(): void
    {
        $this->rattacherACooperative(false);

        $payout = FarmerPayout::factory()->create([
            'delegue_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'matricule' => 'MAT-001',
            'state' => FarmerPayout::STATE_PARTIAL,
            'deposit_reference' => 'P.DEP1',
            'payout_retryable' => true,
            'attempts' => 1,
            'sent_at' => now(),
        ]);

        Http::fake([
            '*/api/users/signin' => $this->signinResponse(),
            '*/api/partner/momo-payout/retry' => Http::response(
                $this->panelysEnvelope(true, '00', $this->successfulDeposit(), $this->initiatedPayout()),
                200
            ),
        ]);

        $this->postJson("/api/v1/farmer-payouts/{$payout->id}/retry")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertSame(2, $payout->fresh()->attempts, "La relance doit être partie chez Panelys.");
    }

    public function test_la_relance_est_refusee_tant_que_push_n_a_pas_livre_son_endpoint()
    {
        // Reglage par defaut en production : coupe. Push n'a pas encore livre
        // /api/partner/momo-payout/retry ; une relance repondrait 404 chez lui.
        config(['producer-payout.retry_enabled' => false]);
        Http::fake();

        $payout = FarmerPayout::factory()->create([
            'delegue_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'state' => FarmerPayout::STATE_PAYOUT_FAILED,
            'payout_retryable' => true,
            'deposit_reference' => 'P.DEP1',
        ]);

        $this->postJson("/api/v1/farmer-payouts/{$payout->id}/retry")
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', FarmerPayout::MESSAGE_RELANCE_INDISPONIBLE);

        Http::assertNothingSent();
        $this->assertEquals(FarmerPayout::STATE_PAYOUT_FAILED, $payout->fresh()->state);
    }
}
