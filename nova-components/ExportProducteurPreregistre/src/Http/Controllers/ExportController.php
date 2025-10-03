<?php

namespace Setbc\ExportProducteurPreregistre\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;

class ExportController
{
    public function export(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'email' => 'nullable|email'
        ]);

        $user = Auth::user();
        $email = $request->email ?: $user->email;

        // Run the artisan command in the background
        Artisan::queue('excel:producteur-preregistre', [
            '--start' => $request->start_date,
            '--end' => $request->end_date,
            '--email' => $email
        ]);

        return response()->json([
            'success' => true,
            'message' => 'L\'export des producteurs pré-enregistrés a été lancé. Vous recevrez le rapport par email à l\'adresse: ' . $email,
        ]);
    }
}