<?php

namespace App\Http\Clients;

use App\Constants\PushApiConstant;
use App\Constants\RedisConstant;
use App\Mail\HttpCallFailedEmail;
use App\Traits\RedisTrait;
use App\Traits\TokenTreatment;
use Exception;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\UnauthorizedException;

class PushBaseClient
{
    use RedisTrait, TokenTreatment;
    private Http $http;
    public PendingRequest $client;
    public function __construct(Http $http = new Http(), PendingRequest $client = new PendingRequest())
    {
        $this->http = $http;
        $this->client = $client;
        $this->generateAccessToken();
    }

    /**
     * @throws Exception
     * @throws \Throwable
     */
    private function checkError(object $response): void
    {
        throw_if(empty($response), Exception::class, "response is null");

        if (property_exists($response, 'object') && is_array($response->object) && array_key_exists('error', $response->object) != null && $response->object['error'] != null) {
            throw new Exception($response?->object['error']);
        }
        
        // throw_if(property_exists($response, 'status') && !$response->status, Exception::class, $response->response);
    }

    private function initiateClient(): void
    {
        $this->client = $this
            ->http::baseUrl(config('panelys-push.host'))
            ->retry(PushApiConstant::HTTP_RETRY_NUMBER)
            ->timeout(PushApiConstant::HTTP_CONNECTION_TIMEOUT)
            ->acceptJson();
    }

    private function generateAccessToken(): void
    {
        try {
            $this->initiateClient();

            $accessToken = $this->getEncryptDataInRedis(RedisConstant::PUSH_ACCESS_TOKEN_KEY);

            if ($accessToken != null) {
                $this->client = $this->client->withHeaders([
                    'Authorization' => "Bearer ".$accessToken
                ]);
                return;
            }

            $username = config('panelys-push.username');
            $password = config('panelys-push.password');

            $response = $this->client->post('/api/users/signin', [
                "username" => "$username",
                "password" => "$password"
            ]);

            if ($response->object()?->error != null) {
                throw new UnauthorizedException($response->object()->error);
            }

            $response->throw();

            $accessToken = $this->treatBearerToken($response->body());
        } catch (ConnectException $connectException) {
            $message = "PushBaseClient::generateAccessToken : ".$connectException->getMessage();
            Log::error($message);
            $this->sendMail($message, true);
            $accessToken = "false";
        } catch (Exception $exception) {
            $message = "PushBaseClient::generateAccessToken : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, true);
            $accessToken = "false";
        }

        if ($accessToken) {
            $this->client = $this->client->withHeaders([
                'Authorization' => "Bearer ".$accessToken
            ]);
        }
    }

    public function sendMail(string $exception, bool $send): void
    {
        if ($send) {
            Mail::to(config('emails.alert-emails'))->queue(new HttpCallFailedEmail($exception));
        }
    }

    public function postClient(string $uri, array $data, bool $sendErrorMail=false): ?object
    {
        $object = null;

        try {
            // Log::info($uri);
            // Log::info($data);
            $response = $this->client->post($uri, $data);
            // Log::info($response);
            $object = $response->object();
            $this->checkError($object);
        }  catch (ConnectException $connectException) {
            $message = "PushClient::uri - $uri | payload ".json_encode($data)." : ".$connectException->getMessage();
            Log::error($message);
            $this->sendMail($message, true);
        } catch (Exception $exception) {
            $message = "PushClient::uri - $uri | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function getClient(string $uri, bool $sendErrorMail=false): ?object
    {
        $object = null;

        try {
            $response = $this->client->get($uri);
            $object = $response->object();
            $this->checkError($object);
        }  catch (ConnectException $connectException) {
            $message = "PushClient::uri - $uri : ".$connectException->getMessage();
            Log::error($message);
            $this->sendMail($message, true);
        } catch (Exception $exception) {
            $message = "PushClient::uri - $uri: ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }
}
