<?php

namespace Setbc\ExportTransaction\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class ExportController
{
    public function export(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        // Run the artisan command in the background
        Artisan::queue('excel:transactions', [
            '--start' => $request->start_date,
            '--end' => $request->end_date,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'L\'export des transactions a été lancé. Le rapport sera envoyé aux adresses email configurées.'
        ]);
    }
}