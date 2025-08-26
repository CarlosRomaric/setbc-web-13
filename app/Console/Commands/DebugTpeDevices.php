<?php

namespace App\Console\Commands;

use App\Models\DeviceInfo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DebugTpeDevices extends Command
{
    protected $signature = 'tpe:debug';
    protected $description = 'Debug TPE devices data';

    public function handle()
    {
        $this->info("=== TPE Debug Information ===\n");
        
        // Total device info records
        $total = DeviceInfo::count();
        $this->info("Total device_infos records: {$total}");
        
        // Devices with serial numbers
        $withSerial = DeviceInfo::whereNotNull('device_serial_number')->count();
        $this->info("Records with serial numbers: {$withSerial}");
        
        // Unique serial numbers
        $uniqueSerials = DeviceInfo::whereNotNull('device_serial_number')
            ->distinct()
            ->count('device_serial_number');
        $this->info("Unique serial numbers: {$uniqueSerials}");
        
        $this->line("");
        $this->info("=== Device Serial Numbers ===");
        
        $serialNumbers = DeviceInfo::whereNotNull('device_serial_number')
            ->select('device_serial_number', DB::raw('COUNT(*) as count'))
            ->groupBy('device_serial_number')
            ->get();
            
        foreach ($serialNumbers as $device) {
            $this->line("Serial: {$device->device_serial_number} (Reports: {$device->count})");
        }
        
        $this->line("");
        $this->info("=== All Device Info Records ===");
        
        $allDevices = DeviceInfo::select([
            'device_serial_number', 
            'device_model', 
            'device_manufacturer',
            'created_at'
        ])
        ->orderBy('created_at', 'desc')
        ->limit(10)
        ->get();
        
        foreach ($allDevices as $device) {
            $this->line("Serial: " . ($device->device_serial_number ?: 'NULL') . 
                       " | Model: " . ($device->device_model ?: 'NULL') . 
                       " | Manufacturer: " . ($device->device_manufacturer ?: 'NULL') . 
                       " | Created: " . $device->created_at);
        }
        
        $this->line("");
        $this->info("=== TPE Query Result ===");
        
        // Test the actual query used in the Livewire component
        $query = DB::table('device_infos')
            ->select([
                'device_serial_number',
                DB::raw('MAX(device_model) as device_model'),
                DB::raw('MAX(device_manufacturer) as device_manufacturer'),
                DB::raw('MAX(device_system) as device_system'),
                DB::raw('MAX(created_at) as last_seen'),
                DB::raw('COUNT(*) as total_reports'),
            ])
            ->whereNotNull('device_serial_number')
            ->groupBy('device_serial_number')
            ->get();
            
        $this->info("Query result count: " . $query->count());
        
        foreach ($query as $device) {
            $this->line("Serial: {$device->device_serial_number} | " . 
                       "Model: {$device->device_model} | " . 
                       "Reports: {$device->total_reports} | " . 
                       "Last Seen: {$device->last_seen}");
        }
        
        return 0;
    }
}