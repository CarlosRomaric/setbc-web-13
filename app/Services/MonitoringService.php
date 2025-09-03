<?php

namespace App\Services;

use App\Models\MonitoringActivity;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class MonitoringService
{
    const CONNECTION_DELEGUE = 'DELEGUE_LOGIN';
    const CONNECTION_BO = 'BO_LOGIN';
    const SYSTEM_PING = 'SYSTEM_PING';
    const SYNC_FARMERS = 'SYNC_FARMERS';
    const SYNC_PAYMENTS = 'SYNC_PAYMENTS';
    const SYNC_SEALEDS = 'SYNC_SEALEDS';
    const PURCHASE_ONLINE = 'PURCHASE_ONLINE';
    const PURCHASE_OFFLINE = 'PURCHASE_OFFLINE';
    const PURCHASE_SMS = 'PURCHASE_SMS';
    const VIEW_PURCHASE_ITEMS = 'VIEW_PURCHASE_ITEMS';
    const PENDING_PAYMENTS_VIEW = 'PENDING_PAYMENTS_VIEW';
    const PENDING_PAYMENTS_PAID = 'PENDING_PAYMENTS_PAID';
    const RECHARGE_DELEGUE = 'RECHARGE_DELEGUE';
    const WITHDRAWAL_DELEGUE = 'WITHDRAWAL_DELEGUE';
    const RECHARGE_COOPERATIVE = 'RECHARGE_COOPERATIVE';
    const RECHARGE_BANK = 'RECHARGE_BANK';
    const RECHARGE_POS = 'RECHARGE_POS';
    const CREATE_LOADING = 'CREATE_LOADING';
    const LOAD_BAGS = 'LOAD_BAGS';
    const FINISH_LOADING = 'FINISH_LOADING';
    const SEND_COMPLAINT = 'SEND_COMPLAINT';
    const PAYMENT_DEPOT_SALE = 'PAYMENT_DEPOT_SALE';
    const GENERIC_API_REQUEST = 'GENERIC_API_REQUEST';
    const GENERIC_WEB_REQUEST = 'GENERIC_WEB_REQUEST';
    
    // Archive endpoints
    const VIEW_SEALEDS_ARCHIVE = 'VIEW_SEALEDS_ARCHIVE';
    const VIEW_FARMERS_ARCHIVE = 'VIEW_FARMERS_ARCHIVE';
    const VIEW_SEALEDS_SERIES_INFO = 'VIEW_SEALEDS_SERIES_INFO';
    const VIEW_SEALEDS_SERIES = 'VIEW_SEALEDS_SERIES';
    
    // User and system endpoints
    const VIEW_USER_PROFILE = 'VIEW_USER_PROFILE';
    const VIEW_BALANCE = 'VIEW_BALANCE';
    const VIEW_YEARS = 'VIEW_YEARS';
    const VIEW_CERTIFICATIONS = 'VIEW_CERTIFICATIONS';
    
    // Device and depot endpoints
    const SIMBOX_OPERATION = 'SIMBOX_OPERATION';
    const VIEW_DEPOT_LIMITE = 'VIEW_DEPOT_LIMITE';
    const DEVICE_INFO_UPDATE = 'DEVICE_INFO_UPDATE';

    protected $request;

    public function __construct(Request $request = null)
    {
        $this->request = $request ?: request();
    }

    public function log(
        string $activityType,
        array $input = [],
        array $output = [],
        string $status = 'success',
        ?User $user = null,
        ?string $departement = null,
        ?string $agribusinessId = null
    ): ?MonitoringActivity {
    ): ?MonitoringActivity {
        $user = $user ?: Auth::user();

        // Log to file for debugging
        logger()->info('MonitoringService::log called', [
            'activity_type' => $activityType,
            'has_user' => $user ? true : false,
            'user_id' => $user ? $user->id : null,
            'status' => $status,
            'ip_address' => $this->request->ip(),
            'path' => $this->request->path(),
            'method' => $this->request->method(),
        ]);

        // Allow logging without user for certain activity types
        $allowWithoutUser = [
            self::SYSTEM_PING,
            self::CONNECTION_DELEGUE,
            self::CONNECTION_BO,
            self::SYNC_FARMERS,
            self::SYNC_PAYMENTS,
            self::SYNC_SEALEDS,
            self::PURCHASE_ONLINE,
            self::PURCHASE_OFFLINE,
            self::PURCHASE_SMS,
            self::VIEW_PURCHASE_ITEMS,
            self::PENDING_PAYMENTS_VIEW,
            self::PENDING_PAYMENTS_PAID,
            self::VIEW_SEALEDS_ARCHIVE,
            self::VIEW_FARMERS_ARCHIVE,
            self::VIEW_SEALEDS_SERIES_INFO,
            self::VIEW_SEALEDS_SERIES,
            self::VIEW_USER_PROFILE,
            self::VIEW_BALANCE,
            self::VIEW_YEARS,
            self::VIEW_CERTIFICATIONS,
            self::SIMBOX_OPERATION,
            self::VIEW_DEPOT_LIMITE,
            self::DEVICE_INFO_UPDATE,
            self::GENERIC_API_REQUEST,
            self::GENERIC_WEB_REQUEST,
        ];

        if (!$user && !in_array($activityType, $allowWithoutUser)) {
            logger()->warning('Activity logging skipped - no user and activity type requires user', [
                'activity_type' => $activityType,
                'ip_address' => $this->request->ip(),
                'path' => $this->request->path(),
            ]);
            return null;
        }

        $departement = $departement ?: ($user ? ($user->departement ?? null) : null);
        $agribusinessId = $agribusinessId ?: ($user ? ($user->agribusiness_id ?? null) : null);
        $departement = $departement ?: ($user ? ($user->departement ?? null) : null);
        $agribusinessId = $agribusinessId ?: ($user ? ($user->agribusiness_id ?? null) : null);

        try {
            $activity = MonitoringActivity::create([
                'user_id' => $user ? $user->id : null,
                'activity_type' => $activityType,
                'activity_input' => $input,
                'activity_output' => $output,
                'status' => $status,
                'departement' => $departement,
                'agribusiness_id' => $agribusinessId,
                'ip_address' => $this->request->ip(),
                'user_agent' => $this->request->userAgent(),
            ]);

            logger()->info('Activity logged successfully', [
                'activity_id' => $activity->id,
                'activity_type' => $activityType,
                'user_id' => $user ? $user->id : null,
            ]);

            return $activity;
        } catch (\Exception $e) {
            logger()->error('Failed to log activity', [
                'activity_type' => $activityType,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return null;
        }
    }

    public function logLogin(User $user, string $loginMethod = 'web', array $additionalData = []): MonitoringActivity
    {
        $activityType = $user->type === 'DELEGUE' ? self::CONNECTION_DELEGUE : self::CONNECTION_BO;

        $input = array_merge([
            'login_method' => $loginMethod,
            'user_type' => $user->type,
            'browser' => $this->getBrowser(),
            'device_type' => $this->getDeviceType(),
        ], $additionalData);

        $output = [
            'login_successful' => true,
            'session_id' => session()->getId(),
            'user_permissions' => $user->roles->pluck('name')->toArray(),
            'last_login' => $user->updated_at?->format('Y-m-d H:i:s'),
        ];

        return $this->log($activityType, $input, $output, 'success', $user);
    }

    public function logPurchase(
        User $user,
        string $purchaseType,
        array $purchaseData,
        bool $success = true,
        ?string $errorMessage = null
    ): MonitoringActivity {
        $activityType = match ($purchaseType) {
            'online' => self::PURCHASE_ONLINE,
            'offline' => self::PURCHASE_OFFLINE,
            'sms' => self::PURCHASE_SMS,
            default => self::PURCHASE_ONLINE,
        };

        $input = [
            'farmer_id' => $purchaseData['farmer_id'] ?? null,
            'product_type' => $purchaseData['product_type'] ?? null,
            'weight_kg' => $purchaseData['weight_kg'] ?? null,
            'unit_price' => $purchaseData['unit_price'] ?? null,
        ];

        if ($purchaseType === 'offline') {
            $input['offline_duration_hours'] = $purchaseData['offline_duration_hours'] ?? null;
        }

        if ($purchaseType === 'sms') {
            $input['sms_content'] = $purchaseData['sms_content'] ?? null;
            $input['farmer_phone'] = $purchaseData['farmer_phone'] ?? null;
        }

        $output = $success ? [
            'total_amount' => $purchaseData['total_amount'] ?? null,
            'purchase_id' => $purchaseData['purchase_id'] ?? null,
            'receipt_number' => $purchaseData['receipt_number'] ?? null,
            'processing_time_ms' => $purchaseData['processing_time_ms'] ?? null,
        ] : [
            'error_message' => $errorMessage,
        ];

        return $this->log(
            $activityType,
            $input,
            $output,
            $success ? 'success' : 'failed',
            $user
        );
    }

    public function logPayment(
        User $user,
        string $paymentType,
        array $paymentData,
        bool $success = true
    ): MonitoringActivity {
        $activityType = match ($paymentType) {
            'pending_view' => self::PENDING_PAYMENTS_VIEW,
            'pending_paid' => self::PENDING_PAYMENTS_PAID,
            'recharge_delegue' => self::RECHARGE_DELEGUE,
            'withdrawal_delegue' => self::WITHDRAWAL_DELEGUE,
            'recharge_cooperative' => self::RECHARGE_COOPERATIVE,
            'recharge_bank' => self::RECHARGE_BANK,
            'recharge_pos' => self::RECHARGE_POS,
            'depot_sale' => self::PAYMENT_DEPOT_SALE,
            default => self::PENDING_PAYMENTS_PAID,
        };

        $input = [
            'amount' => $paymentData['amount'] ?? null,
            'payment_method' => $paymentData['payment_method'] ?? null,
            'target_user_id' => $paymentData['target_user_id'] ?? null,
        ];

        $output = [
            'reference_number' => $paymentData['reference_number'] ?? null,
            'balance_before' => $paymentData['balance_before'] ?? null,
            'balance_after' => $paymentData['balance_after'] ?? null,
        ];

        return $this->log($activityType, $input, $output, $success ? 'success' : 'failed', $user);
    }

    public function logSync(
        User $user,
        string $syncType,
        array $syncData,
        bool $success = true
    ): MonitoringActivity {
        $activityType = match ($syncType) {
            'farmers' => self::SYNC_FARMERS,
            'payments' => self::SYNC_PAYMENTS,
            'sealeds' => self::SYNC_SEALEDS,
            default => self::SYNC_FARMERS,
        };

        $input = [
            'sync_direction' => $syncData['sync_direction'] ?? 'bidirectional',
            'offline_duration_hours' => $syncData['offline_duration_hours'] ?? null,
        ];

        $output = [
            'records_downloaded' => $syncData['records_downloaded'] ?? 0,
            'records_uploaded' => $syncData['records_uploaded'] ?? 0,
            'conflicts_resolved' => $syncData['conflicts_resolved'] ?? 0,
            'errors_count' => $syncData['errors_count'] ?? 0,
        ];

        return $this->log($activityType, $input, $output, $success ? 'success' : 'failed', $user);
    }

    public function logLoading(
        User $user,
        string $loadingType,
        array $loadingData,
        bool $success = true
    ): MonitoringActivity {
        $activityType = match ($loadingType) {
            'create' => self::CREATE_LOADING,
            'load_bags' => self::LOAD_BAGS,
            'finish' => self::FINISH_LOADING,
            default => self::LOAD_BAGS,
        };

        $input = [
            'loading_id' => $loadingData['loading_id'] ?? null,
            'vehicle_plate' => $loadingData['vehicle_plate'] ?? null,
            'bags_count' => $loadingData['bags_count'] ?? null,
        ];

        $output = [
            'bags_loaded' => $loadingData['bags_loaded'] ?? null,
            'total_weight_kg' => $loadingData['total_weight_kg'] ?? null,
            'qr_codes_scanned' => $loadingData['qr_codes_scanned'] ?? [],
            'loading_duration_hours' => $loadingData['loading_duration_hours'] ?? null,
        ];

        return $this->log($activityType, $input, $output, $success ? 'success' : 'failed', $user);
    }

    protected function getBrowser(): string
    {
        $userAgent = $this->request->userAgent();

        if (strpos($userAgent, 'Chrome') !== false) return 'Chrome';
        if (strpos($userAgent, 'Firefox') !== false) return 'Firefox';
        if (strpos($userAgent, 'Safari') !== false) return 'Safari';
        if (strpos($userAgent, 'Edge') !== false) return 'Edge';

        return 'Unknown';
    }

    protected function getDeviceType(): string
    {
        $userAgent = $this->request->userAgent();

        if (preg_match('/Mobile|Android|iPhone|iPad/', $userAgent)) {
            return 'mobile';
        }

        if (preg_match('/Tablet|iPad/', $userAgent)) {
            return 'tablet';
        }

        return 'desktop';
    }

    public function getDailyStats(User $user, ?\DateTime $date = null): array
    {
        $date = $date ?: new \DateTime();

        $activities = MonitoringActivity::where('user_id', $user->id)
            ->whereDate('created_at', $date->format('Y-m-d'))
            ->get();

        return [
            'total_activities' => $activities->count(),
            'successful_activities' => $activities->where('status', 'success')->count(),
            'failed_activities' => $activities->where('status', 'failed')->count(),
            'activity_breakdown' => $activities->groupBy('activity_type')->map->count(),
            'peak_hour' => $this->getPeakHour($activities),
        ];
    }

    protected function getPeakHour($activities): ?int
    {
        if ($activities->isEmpty()) {
            return null;
        }

        $hourCounts = $activities->groupBy(function ($activity) {
            return $activity->created_at->format('H');
        })->map->count();

        return (int) $hourCounts->sortDesc()->keys()->first();
    }
}
