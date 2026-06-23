<?php

namespace App\Http\Livewire\Tpe;

use App\Models\DeviceInfo;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;

class Index extends Component
{
    use WithPagination;

    public $search = '';
    public $sortField = 'last_seen';
    public $sortDirection = 'desc';
    public $filterManufacturer = '';
    public $filterModel = '';
    
    protected $listeners = ['refreshTpeList' => '$refresh'];

    public function updatingSearch()
    {
        $this->resetPage();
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

    public function getUniqueDevicesProperty()
    {
        // Debug: Check if we have any data at all
        $totalRecords = DeviceInfo::count();
        $recordsWithSerial = DeviceInfo::whereNotNull('device_serial_number')->count();
        
        // Log debug info (you can remove this later)
        \Log::info("TPE Debug - Total DeviceInfo records: {$totalRecords}");
        \Log::info("TPE Debug - Records with serial: {$recordsWithSerial}");
        
        $query = DB::table('device_infos')
            ->select([
                'device_serial_number',
                DB::raw('MAX(device_model) as device_model'),
                DB::raw('MAX(device_manufacturer) as device_manufacturer'),
                DB::raw('MAX(device_system) as device_system'),
                DB::raw('MAX(created_at) as last_seen'),
                DB::raw('COUNT(*) as total_reports'),
                DB::raw('(SELECT TOP 1 device_battery_level FROM device_infos di WHERE di.device_serial_number = device_infos.device_serial_number ORDER BY created_at DESC) as latest_battery_level'),
                DB::raw('(SELECT TOP 1 device_location_lat FROM device_infos di WHERE di.device_serial_number = device_infos.device_serial_number ORDER BY created_at DESC) as latest_location_lat'),
                DB::raw('(SELECT TOP 1 device_location_long FROM device_infos di WHERE di.device_serial_number = device_infos.device_serial_number ORDER BY created_at DESC) as latest_location_long'),
                DB::raw('(SELECT TOP 1 user_id FROM device_infos di WHERE di.device_serial_number = device_infos.device_serial_number ORDER BY created_at DESC) as user_id'),
                DB::raw('(SELECT TOP 1 agribusiness_id FROM device_infos di WHERE di.device_serial_number = device_infos.device_serial_number ORDER BY created_at DESC) as agribusiness_id'),
                DB::raw('(SELECT TOP 1 delegation_id FROM device_infos di WHERE di.device_serial_number = device_infos.device_serial_number ORDER BY created_at DESC) as delegation_id'),
            ])
            ->whereNotNull('device_serial_number')
            ->groupBy('device_serial_number');

        if (!empty($this->search)) {
            $query->where(function($q) {
                $q->where('device_serial_number', 'like', '%' . $this->search . '%')
                  ->orWhere('device_model', 'like', '%' . $this->search . '%')
                  ->orWhere('device_manufacturer', 'like', '%' . $this->search . '%');
            });
        }

        if (!empty($this->filterManufacturer)) {
            $query->where('device_manufacturer', $this->filterManufacturer);
        }

        if (!empty($this->filterModel)) {
            $query->where('device_model', 'like', '%' . $this->filterModel . '%');
        }

        // Convert to paginator manually
        $perPage = 20;
        $currentPage = $this->page ?: 1;
        // Use getCountForPagination() so the GROUP BY is wrapped in a subquery
        // and we count distinct devices, not the rows of the first group.
        $total = (clone $query)->getCountForPagination();
        $offset = ($currentPage - 1) * $perPage;
        
        $results = $query->orderBy($this->sortField, $this->sortDirection)
                         ->offset($offset)
                         ->limit($perPage)
                         ->get();

        // Load relationships for the results
        $userIds = $results->whereNotNull('user_id')->pluck('user_id')->unique();
        $agribusinessIds = $results->whereNotNull('agribusiness_id')->pluck('agribusiness_id')->unique();
        
        $users = \App\Models\User::whereIn('id', $userIds)->get()->keyBy('id');
        $agribusinesses = \App\Models\Agribusiness::whereIn('id', $agribusinessIds)->get()->keyBy('id');
        
        // Attach relationships to results
        foreach ($results as $device) {
            $device->user = $users->get($device->user_id);
            $device->agribusiness = $agribusinesses->get($device->agribusiness_id);
        }

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $results,
            $total,
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'pageName' => 'page']
        );
    }

    public function getManufacturersProperty()
    {
        return DeviceInfo::select('device_manufacturer')
                        ->distinct()
                        ->whereNotNull('device_manufacturer')
                        ->pluck('device_manufacturer');
    }

    public function render()
    {
        return view('livewire.tpe.index', [
            'devices' => $this->uniqueDevices,
            'manufacturers' => $this->manufacturers,
        ])->layout('backend.layouts.app');
    }
}