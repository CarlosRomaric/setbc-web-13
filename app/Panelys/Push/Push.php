<?php


namespace Panelys\Push;


use Illuminate\Support\Facades\Http;
use Exception;

class Push
{

    public $token;

    /**
     * Push constructor.
     */
    public function __construct()
    {
        $this->token = (new Token())->get();
    }

    public function balanceByUsername($username)
    {
        $response = Http::acceptJson()
            ->withToken($this->token)
            ->post("https://partnerapi.panelys.com/api/partner/getVirtualAccountSold", [
                'posId' => '',
                'username' => $username,
            ])->json();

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

    public function balanceByPosId($posId)
    {
        $token = new Token();
        $response = Http::acceptJson()
            ->withToken($token->get())
            ->post("https://partnerapi.panelys.com/api/partner/getVirtualAccountSold", [
                'posId' => $posId,
                'username' => '',
            ])->json();

        return $response;
    }

    public function transfer($amount, $posId, $senderNumber, $receiverNumber)
    {
    	try {
        
        	$response = Http::acceptJson()
            ->withToken($this->token)
            ->post("https://partnerapi.panelys.com/api/partner/deposit", [
                'amount' => $amount,
                'posId' => $posId,
                'senderNumber' => $senderNumber,
                'receiverNumber' => $receiverNumber,
            ])->json();
    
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

	public function transferByMatricule($amount, $posId, $senderNumber, $matricule)
    {
        try {

            $response = Http::acceptJson()
                ->withToken($this->token)
                ->post("https://partnerapi.panelys.com/api/partner/depositbyMatricule", [
                    'amount' => $amount,
                    'posId' => $posId,
                    'senderNumber' => $senderNumber,
                    'matricule' => $matricule,
                ])->json();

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
