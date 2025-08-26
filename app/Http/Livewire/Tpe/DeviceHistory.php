<?php

namespace App\Http\Livewire\Tpe;

use App\Models\DeviceInfo;
use Livewire\Component;
use Livewire\WithPagination;

class DeviceHistory extends Component
{
    use WithPagination;

    public $deviceSerialNumber;
    public $device;
    public $sortField = 'created_at';
    public $sortDirection = 'desc';
    
    protected $paginationTheme = 'bootstrap';

    public function mount($serialNumber)
    {
        $this->deviceSerialNumber = $serialNumber;
        
        // Get the latest device info for device details
        $this->device = DeviceInfo::where('device_serial_number', $serialNumber)
                                 ->orderBy('created_at', 'desc')
                                 ->with(['user', 'agribusiness', 'delegation'])
                                 ->first();
        
        if (!$this->device) {
            abort(404, 'Device not found');
        }
    }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
        $this->resetPage();
    }

    public function getDeviceHistoryProperty()
    {
        return DeviceInfo::where('device_serial_number', $this->deviceSerialNumber)
                        ->with(['user', 'agribusiness', 'delegation'])
                        ->orderBy($this->sortField, $this->sortDirection)
                        ->paginate(15);
    }

    public function getDeviceStatsProperty()
    {
        $stats = DeviceInfo::where('device_serial_number', $this->deviceSerialNumber)
                          ->selectRaw('
                              COUNT(*) as total_reports,
                              MIN(created_at) as first_seen,
                              MAX(created_at) as last_seen,
                              AVG(device_battery_level) as avg_battery,
                              MIN(device_battery_level) as min_battery,
                              MAX(device_battery_level) as max_battery,
                              COUNT(DISTINCT user_id) as unique_users,
                              COUNT(DISTINCT agribusiness_id) as unique_coops
                          ')
                          ->first();
        
        return $stats;
    }

    public function render()
    {
        return view('livewire.tpe.device-history', [
            'history' => $this->deviceHistory,
            'stats' => $this->deviceStats,
        ])->layout('backend.layouts.app');
    }
}