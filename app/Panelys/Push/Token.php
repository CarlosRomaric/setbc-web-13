<?php


namespace Panelys\Push;


use Illuminate\Support\Facades\Http;

class Token
{
    public function get()
    {
        $response = Http::acceptJson()
            ->post('https://partnerapi.panelys.com/api/users/signin', [
                'username' => 'gelico@panelyscash.com',
                'password' => 'QgDiR3suDGS8+tTTQDFMM=',
            ])->json();

        return array_key_exists('access_token', $response) ? $response['access_token'] : null;
    }

}
