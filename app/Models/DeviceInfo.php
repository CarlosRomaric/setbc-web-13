<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class DeviceInfo extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'user_id',
        'agribusiness_id',
        'delegation_id',
        'device_model',
        'device_serial_number',
        'device_system',
        'device_manufacturer',
        'device_location_lat',
        'device_location_long',
        'location_precision',
        'device_date_time',
        'device_time_zone',
        'device_battery_level',
        'device_connextion_type',
        'device_signal_power',
        'device_operators',
        'device_phone_numbers',
        'device_available_storage',
        'device_total_storage',
    ];

    protected $casts = [
        'device_phone_numbers' => 'array',
        'device_date_time' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }
}
