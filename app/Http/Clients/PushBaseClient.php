<?php

namespace App\Http\Clients;

use App\Constants\RedisConstant;
use App\Mail\HttpCallFailedEmail;
use App\Traits\RedisTrait;
use App\Traits\TokenTreatment;
use Exception;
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

    private function initiateClient(): void
    {
        $this->client = $this->http::baseUrl(config('panelys-push.host'))->retry(1)->acceptJson();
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
        }catch (Exception $exception) {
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
}
