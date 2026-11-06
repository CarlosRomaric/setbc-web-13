<?php

namespace App\Http\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\MonitoringActivity;
use App\Models\User;

class CooperativeActivitiesTable extends Component
{
    use WithPagination;

    public $agribusinessId;
    public $agribusinessReference;

    // Filters
    public $activityType = '';
    public $status = '';
    public $departement = '';
    public $dateFrom = '';
    public $dateTo = '';
    public $path = '';
    public $sealedNumber = '';
    public $method = '';
    public $origin = '';
    public $farmerId = '';
    public $userId = '';
    public $deviceSerial = '';
    public $amountPush = '';
    public $amountPushValue = '';
    public $responseMessage = '';

    // Generic JSON search filters
    public $jsonInputKey = '';     // e.g., "parameters.user_id" or "method"
    public $jsonInputValue = '';   // The value to search for
    public $jsonOutputKey = '';    // e.g., "message" or "error.code"
    public $jsonOutputValue = '';  // The value to search for

    public $perPage = 25;

    protected $queryString = [
        'activityType' => ['except' => ''],
        'status' => ['except' => ''],
        'departement' => ['except' => ''],
        'dateFrom' => ['except' => ''],
        'dateTo' => ['except' => ''],
        'path' => ['except' => ''],
        'userId' => ['except' => ''],
    ];

    public function mount($agribusinessId, $agribusinessReference)
    {
        $this->agribusinessId = $agribusinessId;
        $this->agribusinessReference = $agribusinessReference;
    }

    public function updatingActivityType()
    {
        $this->resetPage();
    }

    public function updatingStatus()
    {
        $this->resetPage();
    }

    public function updatingDepartement()
    {
        $this->resetPage();
    }

    public function updatingUserId()
    {
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->activityType = '';
        $this->status = '';
        $this->departement = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->path = '';
        $this->sealedNumber = '';
        $this->method = '';
        $this->origin = '';
        $this->farmerId = '';
        $this->userId = '';
        $this->deviceSerial = '';
        $this->amountPush = '';
        $this->amountPushValue = '';
        $this->responseMessage = '';
        $this->jsonInputKey = '';
        $this->jsonInputValue = '';
        $this->jsonOutputKey = '';
        $this->jsonOutputValue = '';
        $this->resetPage();
    }

    public function render()
    {
        // Filtre direct sur la colonne (indexée), pas de whereHas('user') :
        // voir Agribusiness::monitoringActivities().
        $query = MonitoringActivity::where('agribusiness_id', $this->agribusinessId)
            ->with(['user:id,firstname,lastname,email']);

        // Apply filters
        if ($this->activityType) {
            $query->where('activity_type', $this->activityType);
        }

        if ($this->status) {
            $query->where('status', $this->status);
        }

        if ($this->departement) {
            $query->where('departement', $this->departement);
        }

        if ($this->dateFrom) {
            $query->whereDate('created_at', '>=', $this->dateFrom);
        }

        if ($this->dateTo) {
            $query->whereDate('created_at', '<=', $this->dateTo);
        }

        if ($this->userId) {
            $query->where('user_id', $this->userId);
        }

        // JSON field filters
        if ($this->path) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.path') LIKE ?", ['%' . $this->path . '%']);
        }

        if ($this->method) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.method') = ?", [$this->method]);
        }

        if ($this->sealedNumber) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.sealed_number') = ?", [$this->sealedNumber]);
        }

        if ($this->farmerId) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.farmer_id') = ?", [$this->farmerId]);
        }

        if ($this->deviceSerial) {
            $query->whereRaw("JSON_VALUE(activity_input, '$.parameters.device_serial') = ?", [$this->deviceSerial]);
        }

        if ($this->responseMessage) {
            $query->whereRaw("JSON_VALUE(activity_output, '$.message') LIKE ?", ['%' . $this->responseMessage . '%']);
        }

        // Generic JSON filters for activity_input (SQL Server compatible)
        if ($this->jsonInputKey && $this->jsonInputValue) {
            $jsonPath = '$.' . trim($this->jsonInputKey, '.');
            // SQL Server: Use ISNULL to handle paths that don't exist
            $query->whereRaw("ISNULL(JSON_VALUE(activity_input, '{$jsonPath}'), '') LIKE ?", ['%' . $this->jsonInputValue . '%']);
        }

        // Generic JSON filters for activity_output (SQL Server compatible)
        if ($this->jsonOutputKey && $this->jsonOutputValue) {
            $jsonPath = '$.' . trim($this->jsonOutputKey, '.');
            // SQL Server: Use ISNULL to handle paths that don't exist
            $query->whereRaw("ISNULL(JSON_VALUE(activity_output, '{$jsonPath}'), '') LIKE ?", ['%' . $this->jsonOutputValue . '%']);
        }

        $activities = $query->orderBy('created_at', 'desc')->paginate($this->perPage);

        // Get users for filter dropdown
        $users = User::where('agribusiness_id', $this->agribusinessId)
            ->select('id', 'firstname', 'lastname')
            ->orderBy('firstname')
            ->orderBy('lastname')
            ->get();

        return view('livewire.cooperative-activities-table', [
            'activities' => $activities,
            'users' => $users,
        ]);
    }
}
