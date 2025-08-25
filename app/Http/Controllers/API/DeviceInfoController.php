<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\DeviceInfo;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class DeviceInfoController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validatedData = $request->validate([
            'device_model' => 'nullable|string|max:255',
            'device_serial_number' => 'nullable|string|max:255',
            'device_system' => 'nullable|string|max:255',
            'device_manufacturer' => 'nullable|string|max:255',
            'device_location_lat' => 'nullable|numeric|between:-90,90',
            'device_location_long' => 'nullable|numeric|between:-180,180',
            'location_precision' => 'nullable|numeric|min:0',
            'device_date_time' => 'nullable|date',
            'device_time_zone' => 'nullable|string|max:255',
            'device_battery_level' => 'nullable|integer|between:0,100',
            'device_connextion_type' => 'nullable|string|max:255',
            'device_signal_power' => 'nullable|integer',
            'device_operators' => 'nullable|string|max:255',
            'device_phone_numbers' => 'nullable|array',
            'device_phone_numbers.*' => 'string',
            'device_available_storage' => 'nullable|integer|min:0',
            'device_total_storage' => 'nullable|integer|min:0',
        ]);

        try {
            $deviceInfo = DeviceInfo::create($validatedData);

            return response()->json([
                'success' => true,
                'message' => 'Device information collected successfully',
                'data' => $deviceInfo
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to store device information',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = DeviceInfo::query();

            if ($request->has('device_model')) {
                $query->where('device_model', 'like', '%' . $request->device_model . '%');
            }

            if ($request->has('device_manufacturer')) {
                $query->where('device_manufacturer', 'like', '%' . $request->device_manufacturer . '%');
            }

            $deviceInfos = $query->orderBy('created_at', 'desc')->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $deviceInfos
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve device information',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $deviceInfo = DeviceInfo::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $deviceInfo
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Device information not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }
}