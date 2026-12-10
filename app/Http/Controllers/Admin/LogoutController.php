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

        // Revue appsec du second facteur : sans invalidate(), la validation du
        // second facteur (rangée en session) survivait à la déconnexion et
        // resservait au compte suivant connecté dans le même navigateur.
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('backend.auth.showLoginForm')->with([
            'status' => 'success', 'message' => 'Vous avez été déconnecté avec succès.'
        ]);
    }

}
