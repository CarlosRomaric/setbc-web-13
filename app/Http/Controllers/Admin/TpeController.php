<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeviceInfo;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

class TpeController extends Controller
{
    /**
     * Display a listing of TPE devices.
     *
     * @return View
     */
    public function index(): View
    {
        // Check authorization for developer profile
        $this->authorize('TPE LISTE');

        return view('backend.tpe.index');
    }

    /**
     * Display device history for a specific TPE.
     *
     * @param string $serialNumber
     * @return View
     */
    public function history(string $serialNumber): View
    {
        // Check authorization for developer profile
        $this->authorize('TPE LISTE');

        // Verify device exists
        $deviceExists = DeviceInfo::where('device_serial_number', $serialNumber)->exists();
        
        if (!$deviceExists) {
            abort(404, 'TPE introuvable');
        }

        return view('backend.tpe.history', compact('serialNumber'));
    }
}