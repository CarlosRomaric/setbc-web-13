<?php


namespace Panelys\Push;


use Illuminate\Support\Facades\Http;

class Token
{
    public function get()
    {
        $response = Http::acceptJson()
            ->post(config('panelys-push.host')."/api/users/signin", [
                'username' => config('panelys-push.username'),
                'password' => config('panelys-push.password'),
            ])->json();

        return array_key_exists('access_token', $response) ? $response['access_token'] : null;
    }

}
