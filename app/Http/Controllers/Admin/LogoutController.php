<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;

class LogoutController extends Controller
{

    public function __invoke()
    {
        return $this->logout();
    }

    private function logout()
    {
        auth()->logout();

        return redirect()->route('backend.auth.showLoginForm')->with([
            'status' => 'success', 'message' => 'Vous avez été déconnecté avec succès.'
        ]);
    }

}
