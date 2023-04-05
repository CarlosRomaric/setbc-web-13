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

	public function getUsername(Request $request)
    {
        return $request->get('login');
    }
}
