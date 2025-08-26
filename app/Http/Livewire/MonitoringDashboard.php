<?php

namespace App\Http\Livewire;

use Livewire\Component;
use App\Models\MonitoringActivity;
use App\Services\MonitoringService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

class MonitoringDashboard extends Component
{
    use WithPagination;

    public $dateFrom;
    public $dateTo;
    public $selectedDepartement = '';
    public $selectedActivityType = '';
    public $selectedStatus = '';
    public $selectedUser = '';

    protected $paginationTheme = 'bootstrap';

    public function mount()
    {
        $this->dateFrom = Carbon::today()->format('Y-m-d');
        $this->dateTo = Carbon::today()->format('Y-m-d');
    }

    public function updatedDateFrom()
    {
        $this->resetPage();
    }

    public function updatedDateTo()
    {
        $this->resetPage();
    }

    public function updatedSelectedDepartement()
    {
        $this->resetPage();
    }

    public function updatedSelectedActivityType()
    {
        $this->resetPage();
    }

    public function updatedSelectedStatus()
    {
        $this->resetPage();
    }

    public function updatedSelectedUser()
    {
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->dateFrom = Carbon::today()->format('Y-m-d');
        $this->dateTo = Carbon::today()->format('Y-m-d');
        $this->selectedDepartement = '';
        $this->selectedActivityType = '';
        $this->selectedStatus = '';
        $this->selectedUser = '';
        $this->resetPage();
    }

    public function getDashboardStats()
    {
        $query = MonitoringActivity::query()
            ->when($this->dateFrom, fn($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn($q) => $q->whereDate('created_at', '<=', $this->dateTo))
            ->when($this->selectedDepartement, fn($q) => $q->where('departement', $this->selectedDepartement))
            ->when($this->selectedActivityType, fn($q) => $q->where('activity_type', $this->selectedActivityType))
            ->when($this->selectedStatus, fn($q) => $q->where('status', $this->selectedStatus))
            ->when($this->selectedUser, fn($q) => $q->where('user_id', $this->selectedUser));

        $totalActivities = $query->count();
        $successfulActivities = $query->clone()->where('status', 'success')->count();
        $failedActivities = $query->clone()->where('status', 'failed')->count();
        $pendingActivities = $query->clone()->where('status', 'pending')->count();

        return [
            'total_activities' => $totalActivities,
            'successful_activities' => $successfulActivities,
            'failed_activities' => $failedActivities,
            'pending_activities' => $pendingActivities,
            'success_rate' => $totalActivities > 0 ? round(($successfulActivities / $totalActivities) * 100, 2) : 0,
        ];
    }

    public function getActivityByType()
    {
        return MonitoringActivity::query()
            ->select('activity_type', DB::raw('count(*) as count'))
            ->when($this->dateFrom, fn($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn($q) => $q->whereDate('created_at', '<=', $this->dateTo))
            ->when($this->selectedDepartement, fn($q) => $q->where('departement', $this->selectedDepartement))
            ->when($this->selectedStatus, fn($q) => $q->where('status', $this->selectedStatus))
            ->when($this->selectedUser, fn($q) => $q->where('user_id', $this->selectedUser))
            ->groupBy('activity_type')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->get();
    }

    public function getTopUsers()
    {
        return MonitoringActivity::query()
            ->select('user_id', DB::raw('count(*) as activity_count'))
            ->with(['user:id,firstname,lastname,username'])
            ->when($this->dateFrom, fn($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn($q) => $q->whereDate('created_at', '<=', $this->dateTo))
            ->when($this->selectedDepartement, fn($q) => $q->where('departement', $this->selectedDepartement))
            ->when($this->selectedActivityType, fn($q) => $q->where('activity_type', $this->selectedActivityType))
            ->when($this->selectedStatus, fn($q) => $q->where('status', $this->selectedStatus))
            ->groupBy('user_id')
            ->orderBy('activity_count', 'desc')
            ->limit(10)
            ->get();
    }

    public function getHourlyActivity()
    {
        return MonitoringActivity::query()
            ->select(DB::raw('HOUR(created_at) as hour'), DB::raw('count(*) as count'))
            ->when($this->dateFrom, fn($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn($q) => $q->whereDate('created_at', '<=', $this->dateTo))
            ->when($this->selectedDepartement, fn($q) => $q->where('departement', $this->selectedDepartement))
            ->when($this->selectedActivityType, fn($q) => $q->where('activity_type', $this->selectedActivityType))
            ->when($this->selectedStatus, fn($q) => $q->where('status', $this->selectedStatus))
            ->when($this->selectedUser, fn($q) => $q->where('user_id', $this->selectedUser))
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();
    }

    public function getRecentActivities()
    {
        return MonitoringActivity::query()
            ->with(['user:id,firstname,lastname,username', 'agribusiness:id,name'])
            ->when($this->selectedDepartement, fn($q) => $q->where('departement', $this->selectedDepartement))
            ->when($this->selectedActivityType, fn($q) => $q->where('activity_type', $this->selectedActivityType))
            ->when($this->selectedStatus, fn($q) => $q->where('status', $this->selectedStatus))
            ->when($this->selectedUser, fn($q) => $q->where('user_id', $this->selectedUser))
            ->orderBy('created_at', 'desc')
            ->paginate(20);
    }

    public function getActivityTypeLabels()
    {
        return [
            'DELEGUE_LOGIN' => 'Connexion Délégué',
            'BO_LOGIN' => 'Connexion BO',
            'SYSTEM_PING' => 'Ping Système',
            'SYNC_FARMERS' => 'Sync Producteurs',
            'SYNC_PAYMENTS' => 'Sync Paiements',
            'SYNC_SEALEDS' => 'Sync Scellés',
            'PURCHASE_ONLINE' => 'Achat Online',
            'PURCHASE_OFFLINE' => 'Achat Offline',
            'PURCHASE_SMS' => 'Achat SMS',
            'PENDING_PAYMENTS_VIEW' => 'Vue Paiements En Attente',
            'PENDING_PAYMENTS_PAID' => 'Paiements Payés',
            'RECHARGE_DELEGUE' => 'Rechargement Délégué',
            'WITHDRAWAL_DELEGUE' => 'Retrait Délégué',
            'RECHARGE_COOPERATIVE' => 'Rechargement Coopérative',
            'RECHARGE_BANK' => 'Rechargement Banque',
            'RECHARGE_POS' => 'Rechargement POS',
            'CREATE_LOADING' => 'Création Chargement',
            'LOAD_BAGS' => 'Chargement Sacs',
            'FINISH_LOADING' => 'Fin Chargement',
            'SEND_COMPLAINT' => 'Envoi Réclamation',
            'PAYMENT_DEPOT_SALE' => 'Paiement Dépôt Vente',
        ];
    }

    public function render()
    {
        $stats = $this->getDashboardStats();
        $activityByType = $this->getActivityByType();
        $topUsers = $this->getTopUsers();
        $hourlyActivity = $this->getHourlyActivity();
        $recentActivities = $this->getRecentActivities();
        $activityLabels = $this->getActivityTypeLabels();

        return view('livewire.monitoring-dashboard', compact(
            'stats',
            'activityByType',
            'topUsers',
            'hourlyActivity',
            'recentActivities',
            'activityLabels'
        ));
    }
}
