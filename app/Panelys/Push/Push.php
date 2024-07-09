<?php


namespace Panelys\Push;


use App\Http\Clients\PushClient;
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

	public function transferByMatricule($amount, $posId, $senderNumber, $matricule, $reference,$metadata=null): array
    {
        try {

            $pushClient = new PushClient();
            $data = [
                'amount' => $amount,
                'posId' => $posId,
                'senderNumber' => $senderNumber,
                'matricule' => $matricule,
                'partnerReference'=>$reference,
                'metadata'=>$metadata
            ];
            $response = $pushClient->transferByMatricule($data, true);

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

}
