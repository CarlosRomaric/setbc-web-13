<?php


namespace Panelys\Push;


use App\Http\Clients\PushClient;
use App\Models\PaiementFailed;
use App\Services\PanelysPushClient;
use App\Services\Push\DepositOutcome;
use App\Services\Push\DepositOutcomeResolver;
use Exception;

class Push
{
    public function balanceByUsername($username): array
    {
        $pushClient = new PushClient();
        $data = [
            'posId' => '',
            'username' => $username
        ];
        $response = $pushClient->getSoldOfVirtualAccount($data);
        $response = !is_null($response) ? (array) $response : null;

        if (is_array($response) && array_key_exists('code', $response) && $response['code'] === '00') {
            $data = $response['object'][0];

            return [
                'success' => true,
                'message' => 'Balance information has successfully returned.',
                'data' => $data
            ];
        }

        return [
            'success' => false,
            'message' => 'Balance information retrieving failed.'
        ];
    }

    public function balanceByPosId($posId): ?array
    {
        $pushClient = new PushClient();
        $data = [
            'posId' => $posId,
            'username' => ''
        ];
        $response = $pushClient->getSoldOfVirtualAccount($data);
        return !is_null($response) ? (array) $response : null;
    }

    public function transfer($amount, $posId, $senderNumber, $receiverNumber): array
    {
    	try {
            $pushClient = new PushClient();
            $data = [
                'amount' => $amount,
                'posId' => $posId,
                'senderNumber' => $senderNumber,
                'receiverNumber' => $receiverNumber,
            ];
        	$response = $pushClient->transfer($data, true);
            $response  = !is_null($response) ? (array) $response : null;
       		if (is_array($response) && array_key_exists('code', $response) && $response['code'] === '00') {
            	return [
                	'success' => true,
                	'message' => 'UV transfer to the farmer has been successfully completed.',
                	'data' => $response
            	];
        	}

        	return [
            	'success' => false,
            	'message' => 'UV transfer to the farmer failed.',
            	'data' => $response
        	];

        } catch (Exception $e) {
        	return [
            	'success' => false,
            	'message' => 'UV transfer to the farmer failed.',
            	'data' => $e->getMessage()
        	];
        }
    }

	/**
	 * Dépôt par matricule (parcours « 100 % Push » / part Push d'un achat mixte).
	 *
	 * Rend la forme historique ['success', 'message', 'data' => ['transactionId', 'code', 'msg']]
	 * que lisent PurchaseController, PaiementController, PurchaseSmsController et
	 * PaiementDepotVente — plus deux clés :
	 *
	 *   'outcome'  PAID | FAILED | UNKNOWN   (voir DepositOutcome)
	 *   'verified' true si le sort vient d'une relecture chez Push
	 *
	 * ⚠️ 'success' => false ne veut plus dire « échec » : avec 'outcome' => UNKNOWN,
	 * Push n'a pas répondu et la relecture n'a pas tranché. L'appelant NE DOIT PAS
	 * relancer ; il marque la ligne en vérification (PaiementFailed::marquerEnVerification).
	 */
	public function transferByMatricule($amount, $posId, $senderNumber, $matricule, $reference,$metadata=null): array
    {
        $payload = [
            'amount' => $amount,
            'posId' => $posId,
            'senderNumber' => $senderNumber,
            'matricule' => $matricule,
            'partnerReference' => $reference,
            'metadata' => $metadata,
        ];

        try {
            $reponse = app(PanelysPushClient::class)->depositByMatricule($payload);
            $outcome = app(DepositOutcomeResolver::class)->resoudre($reponse, (string) $reference);
        } catch (Exception $e) {
            // Même une exception imprévue ne vaut pas « échec » : la requête a pu partir.
            $outcome = DepositOutcome::unknown(null, $e->getMessage());
        }

        return self::resultat($outcome);
    }

    /**
     * La forme de résultat lue par tous les appelants, à partir d'un sort tranché.
     */
    public static function resultat(DepositOutcome $outcome): array
    {
        $data = [
            'code' => $outcome->code,
            'msg' => $outcome->message,
            'transactionId' => $outcome->transactionId,
        ];

        if ($outcome->isPaid()) {
            return [
                'success' => true,
                'message' => 'UV transfer to the farmer has been successfully completed.',
                'data' => $data,
                'outcome' => DepositOutcome::PAID,
                'verified' => $outcome->verifie,
            ];
        }

        if ($outcome->isFailed()) {
            return [
                'success' => false,
                'message' => 'UV transfer to the farmer failed.',
                'data' => $data,
                'outcome' => DepositOutcome::FAILED,
                'verified' => $outcome->verifie,
            ];
        }

        $data['msg'] = PaiementFailed::MOTIF_VERIFICATION;

        return [
            'success' => false,
            'message' => 'UV transfer outcome unknown, verification pending.',
            'data' => $data,
            'outcome' => DepositOutcome::UNKNOWN,
            'verified' => $outcome->verifie,
        ];
    }
}
