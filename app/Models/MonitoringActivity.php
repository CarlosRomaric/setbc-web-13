<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Redis;
use App\Models\Purchase;

class MonitoringActivity extends Model
{
    use HasFactory;

    protected $table = 'monitoring_activities';

    protected $fillable = [
        'user_id',
        'activity_type',
        'activity_input',
        'activity_output',
        'status',
        'departement',
        'agribusiness_id',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'activity_input' => 'array',
        'activity_output' => 'array',
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function agribusiness(): BelongsTo
    {
        return $this->belongsTo(Agribusiness::class, 'agribusiness_id', 'id');
    }

    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    public function scopeByActivityType($query, string $activityType)
    {
        return $query->where('activity_type', $activityType);
    }

    public function scopeByUser($query, string $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeByDepartement($query, string $departement)
    {
        return $query->where('departement', $departement);
    }

    public function scopeSuccess($query)
    {
        return $query->where('status', 'success');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function getActivityInputAttribute($value)
    {
        return $value ? json_decode($value, true) : [];
    }

    public function getActivityOutputAttribute($value)
    {
        return $value ? json_decode($value, true) : [];
    }

    public static function logActivity(
        string $userId,
        string $activityType,
        array $input = [],
        array $output = [],
        string $status = 'success',
        ?string $departement = null,
        ?string $agribusinessId = null
    ): self {
        return self::create([
            'user_id' => $userId,
            'activity_type' => $activityType,
            'activity_input' => $input,
            'activity_output' => $output,
            'status' => $status,
            'departement' => $departement,
            'agribusiness_id' => $agribusinessId,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    /**
     * Fetch the related purchase on-demand.
     * Use this method explicitly when needed to avoid performance issues.
     *
     * Only works for GENERIC_API_REQUEST with purchase-related paths
     */
    public function findPurchase()
    {
        if ($this->activity_type !== 'GENERIC_API_REQUEST') {
            return null;
        }

        $path = $this->activity_input['path'] ?? null;

        // Check if this is a purchase-related API call
        if (!$path || (!str_contains($path, 'api/v1/purchase/sms/store') && !str_contains($path, 'api/v1/purchase/store'))) {
            return null;
        }

        $referenceSynchro = $this->activity_input['parameters']['id'] ?? null;

        if (!$referenceSynchro) {
            return null;
        }

        return Purchase::where('reference_synchro', $referenceSynchro)->first();
    }

    /**
     * Index this monitoring activity in Redis if it's a purchase-related activity
     * This allows fast lookup from purchases without expensive JSON queries
     */
    public function indexInRedis()
    {
        if ($this->activity_type !== 'GENERIC_API_REQUEST') {
            return false;
        }

        $path = $this->activity_input['path'] ?? null;

        // Check if this is a purchase-related API call
        if (!$path || (!str_contains($path, 'api/v1/purchase/sms/store') && !str_contains($path, 'api/v1/purchase/store'))) {
            return false;
        }

        $referenceSynchro = $this->activity_input['parameters']['id'] ?? null;

        if (!$referenceSynchro) {
            return false;
        }

        // Store in Redis: activity_purchase:{reference_synchro} => monitoring_activity_id
        Redis::set("activity_purchase:{$referenceSynchro}", $this->id);

        return true;
    }
}
