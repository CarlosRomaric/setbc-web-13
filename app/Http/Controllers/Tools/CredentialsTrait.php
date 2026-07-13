<?php


namespace App\Http\Controllers\Tools;


use Illuminate\Http\Request;

trait CredentialsTrait
{
    /**
     * @param Request $request
     * @return array
     */
    protected function credentials(Request $request)
    {
        if (is_numeric($request->get('login'))) {
            return [
                'phone' => $request->get('login'),
                'password' => $request->get('password')
            ];
        }
        elseif (filter_var($request->get('login'), FILTER_VALIDATE_EMAIL)) {
            return [
                'email' => $request->get('login'),
                'password' => $request->get('password')
            ];
        }
        return [
            'username' => $request->get('login'),
            'password' => $request->get('password')
        ];
    }

    /**
     * NOM du champ portant l'identifiant (et non sa valeur), à l'image de
     * username() chez Laravel. ThrottlesLogins::throttleKey() s'en sert pour
     * lire la valeur : lui renvoyer la valeur produisait une clé de throttle
     * vide, donc un compteur de tentatives commun à toute une adresse IP.
     */
	public function getUsername(Request $request)
    {
        return 'login';
    }
}
