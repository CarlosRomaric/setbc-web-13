<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class DeveloperPasswordResetController extends Controller
{
    /**
     * Display the password reset page (only for developers)
     */
    public function index()
    {
        // Check if user is a developer
        if (!auth()->user()->isDeveloper()) {
            abort(403, 'Unauthorized access');
        }

        return view('admin.developer.password-reset');
    }

    /**
     * Execute the password reset command
     */
    public function reset(Request $request)
    {
        // Check if user is a developer
        if (!auth()->user()->isDeveloper()) {
            return response()->json(['error' => 'Unauthorized access'], 403);
        }

        $request->validate([
            'phone' => 'required|string'
        ]);

        $phone = $request->input('phone');

        // Check if user exists
        $user = User::where('username', $phone)->first();
        if (!$user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        try {
            // Execute the password reset command
            Artisan::call('password:reset', [
                '--user' => $phone,
                '--logged-user' => auth()->id()
            ]);

            Log::info('Developer password reset executed', [
                'developer' => auth()->user()->username,
                'target_user' => $phone
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Password reset completed successfully',
                'user' => [
                    'name' => $user->name,
                    'username' => $user->username
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Developer password reset failed', [
                'developer' => auth()->user()->username,
                'target_user' => $phone,
                'error' => $e->getMessage()
            ]);

            return response()->json(['error' => 'Failed to reset password'], 500);
        }
    }
}
