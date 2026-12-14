<?php

namespace Tests\Unit\Push;

use App\Services\PanelysPushClient;
use App\Services\Push\DepositOutcome;
use App\Services\Push\DepositOutcomeResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Le sort d'un dépôt se tranche sur la parole de Push, jamais par déduction.
 * Toute réponse ambiguë (délai, 5xx, référence déjà utilisée, « en cours »)
 * déclenche la relecture GET /api/setbc-transactions/check-status/{référence}.
 */
class DepositOutcomeResolverTest extends TestCase
{
    private const REF = 'SETBC-REF-001';

    private function resolver(): DepositOutcomeResolver
    {
        return new DepositOutcomeResolver(new PanelysPushClient());
    }

    private function signin()
    {
        return Http::response(['access_token' => 'jwt-test', 'expires_in' => 3600], 200);
    }

    /** ReturnDTO nu de la gateway (ResultDTO / NokDTO), HTTP 202 ou 400. */
    private function depot(array $body, int $status = 202): array
    {
        Http::fake([
            '*/api/users/signin' => $this->signin(),
            '*/api/partner/depositbyMatricule' => Http::response($body, $status),
            '*/api/setbc-transactions/check-status/*' => Http::response(['status' => false, 'code' => '99999'], 200),
        ]);

        return app(PanelysPushClient::class)->depositByMatricule(['partnerReference' => self::REF]);
    }

    private function fakeAvecRelecture(array $depot, int $depotStatus, array $relecture, int $relectureStatus = 200): void
    {
        Http::fake([
            '*/api/users/signin' => $this->signin(),
            '*/api/partner/depositbyMatricule' => Http::response($depot, $depotStatus),
            '*/api/setbc-transactions/check-status/*' => Http::response($relecture, $relectureStatus),
        ]);
    }

    private function relectureAvecLibelle(string $libelle, string $transactionId = 'TR.PUSH-1'): array
    {
        return [
            'status' => true,
            'code' => '00',
            'response' => 'SUCCESS',
            'object' => ['transactionId' => $transactionId, 'reference' => self::REF, 'status' => $libelle, 'amount' => 10000],
        ];
    }

    private function aReluLeStatut(): bool
    {
        $relu = false;
        Http::assertSent(function (Request $request) use (&$relu) {
            if (str_contains($request->url(), '/api/setbc-transactions/check-status/')) {
                $relu = true;
            }

            return true;
        });

        return $relu;
    }

    public function test_un_code_00_vaut_paye_sans_relecture(): void
    {
        $reponse = $this->depot(['code' => '00', 'msg' => 'SUCCESS', 'status' => 'RECEIVED', 'transactionId' => 'PDV.12345', 'requestNumber' => 'PDV.12345']);

        $outcome = $this->resolver()->resoudre($reponse, self::REF);

        $this->assertTrue($outcome->isPaid());
        $this->assertSame('PDV.12345', $outcome->transactionId);
        $this->assertFalse($outcome->verifie);
        $this->assertFalse($this->aReluLeStatut(), 'Un 00 ne doit pas provoquer de relecture.');
    }

    public function test_le_status_received_du_return_dto_n_est_pas_un_succes(): void
    {
        // « status » vaut la chaîne RECEIVED même quand le code dit l'échec.
        $reponse = $this->depot(['code' => '90067', 'msg' => 'Transaction error', 'status' => 'RECEIVED', 'transactionId' => 'PDV.1']);

        $this->assertFalse($reponse['success']);
        $this->assertSame('90067', $reponse['code']);
        $this->assertSame('PDV.1', $reponse['transaction_id']);
        $this->assertSame('Transaction error', $reponse['message']);
    }

    public function test_un_refus_explicite_vaut_echec_sans_relecture(): void
    {
        $reponse = $this->depot(['code' => '91144', 'msg' => 'Matricule introuvable', 'transactionId' => self::REF], 400);

        $outcome = $this->resolver()->resoudre($reponse, self::REF);

        $this->assertTrue($outcome->isFailed());
        $this->assertSame('91144', $outcome->code);
        $this->assertSame('Matricule introuvable', $outcome->message);
        $this->assertFalse($this->aReluLeStatut(), 'Un refus motivé ne se relit pas.');
    }

    public function test_une_reference_deja_utilisee_est_relue_et_vaut_paye_si_push_dit_success(): void
    {
        $this->fakeAvecRelecture(
            ['code' => '10001', 'msg' => 'the transaction reference (SETBC-REF-001) have already been used', 'transactionId' => 'TR.PUSH-1'],
            400,
            $this->relectureAvecLibelle('TRANSACTION SUCCESS', 'TR.PUSH-1')
        );
        $reponse = app(PanelysPushClient::class)->depositByMatricule(['partnerReference' => self::REF]);

        $outcome = $this->resolver()->resoudre($reponse, self::REF);

        $this->assertTrue($outcome->isPaid());
        $this->assertTrue($outcome->verifie);
        $this->assertSame('TR.PUSH-1', $outcome->transactionId);
        $this->assertTrue($this->aReluLeStatut());
    }

    public function test_une_panne_reseau_est_relue_et_vaut_echec_si_push_dit_failed(): void
    {
        Http::fake([
            '*/api/users/signin' => $this->signin(),
            '*/api/partner/depositbyMatricule' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
            },
            '*/api/setbc-transactions/check-status/*' => Http::response($this->relectureAvecLibelle('TRANSACTION FAILED'), 200),
        ]);
        $reponse = app(PanelysPushClient::class)->depositByMatricule(['partnerReference' => self::REF]);
        $this->assertTrue($reponse['network_error']);

        $outcome = $this->resolver()->resoudre($reponse, self::REF);

        $this->assertTrue($outcome->isFailed());
        $this->assertTrue($outcome->verifie);
    }

    public function test_une_panne_reseau_reste_inconnue_si_push_dit_en_cours(): void
    {
        Http::fake([
            '*/api/users/signin' => $this->signin(),
            '*/api/partner/depositbyMatricule' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
            },
            '*/api/setbc-transactions/check-status/*' => Http::response($this->relectureAvecLibelle('TRANSACTION INIT'), 200),
        ]);
        $reponse = app(PanelysPushClient::class)->depositByMatricule(['partnerReference' => self::REF]);

        $outcome = $this->resolver()->resoudre($reponse, self::REF);

        $this->assertTrue($outcome->isUnknown());
        $this->assertSame(DepositOutcome::UNKNOWN, $outcome->etat);
        $this->assertNotEmpty($outcome->message);
    }

    public function test_un_5xx_sans_corps_est_relu(): void
    {
        $this->fakeAvecRelecture([], 500, $this->relectureAvecLibelle('TRANSACTION SUCCESS'));
        $reponse = app(PanelysPushClient::class)->depositByMatricule(['partnerReference' => self::REF]);
        $this->assertNull($reponse['code']);

        $outcome = $this->resolver()->resoudre($reponse, self::REF);

        $this->assertTrue($outcome->isPaid());
        $this->assertTrue($this->aReluLeStatut());
    }

    public function test_un_depot_en_cours_90074_est_relu(): void
    {
        $this->fakeAvecRelecture(
            ['code' => '90074', 'msg' => 'Transaction in progress', 'transactionId' => 'PDV.2'],
            202,
            $this->relectureAvecLibelle('TRANSACTION PENDING')
        );
        $reponse = app(PanelysPushClient::class)->depositByMatricule(['partnerReference' => self::REF]);

        $outcome = $this->resolver()->resoudre($reponse, self::REF);

        $this->assertTrue($outcome->isUnknown());
        $this->assertTrue($this->aReluLeStatut());
    }

    public function test_verifier_distingue_introuvable_et_core_injoignable(): void
    {
        Http::fake([
            '*/api/users/signin' => $this->signin(),
            '*/api/setbc-transactions/check-status/*' => Http::sequence()
                ->push(['status' => false, 'code' => '91150', 'response' => 'Transaction (SETBC-REF-001) not found'], 200)
                ->push(['status' => false, 'code' => '91150', 'response' => 'Transaction (SETBC-REF-001) not found on main core services'], 200),
        ]);

        $introuvable = $this->resolver()->verifier(self::REF);
        $coreMuet = $this->resolver()->verifier(self::REF);

        $this->assertTrue($introuvable->isNotFound());
        $this->assertTrue($introuvable->estIndetermine());
        $this->assertTrue($coreMuet->isUnknown(), 'Ligne connue de la gateway mais core muet : on ne sait rien.');
    }

    public function test_verifier_sans_reponse_reseau_vaut_inconnu(): void
    {
        Http::fake([
            '*/api/users/signin' => $this->signin(),
            '*/api/setbc-transactions/check-status/*' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 7');
            },
        ]);

        $outcome = $this->resolver()->verifier(self::REF);

        $this->assertTrue($outcome->isUnknown());
        $this->assertTrue($outcome->verifie);
    }

    public function test_est_inconnu_lit_la_cle_outcome_et_tolere_les_tableaux_sans_cle(): void
    {
        $this->assertTrue(DepositOutcomeResolver::estInconnu(['success' => false, 'outcome' => 'UNKNOWN']));
        $this->assertFalse(DepositOutcomeResolver::estInconnu(['success' => false, 'outcome' => 'FAILED']));
        $this->assertFalse(DepositOutcomeResolver::estInconnu(['success' => false, 'data' => ['msg' => 'x']]));
        $this->assertFalse(DepositOutcomeResolver::estInconnu(null));
    }
}
