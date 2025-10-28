<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;
use Carbon\Carbon;

abstract class Model extends Eloquent
{
    use HasFactory;

    /**
     * @var string
     */
    protected $keyType = 'string';

    /**
     * @var int
     */
    protected $perPage = 10;

    /**
     * @var bool
     */
    public $incrementing = false;

    /**
     * @var array
     */
    protected $guarded = [];

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime', // optional but common
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        if (config('database.default') == 'mysql') {
            return $date->format('Y-m-d H:i:s');
        } else {
            return $date->format('Ymd H:i');
        }
        //return $date->format('Y-m-d H:i:s');
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (is_null($model->id)) {
                $model->id = Str::uuid();
            }
        });
    }

    public function setDateAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            $this->attributes['date'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['date'] = Carbon::parse($date)->format('Ymd H:i');
        }
        //$this->attributes['date'] = Carbon::parse($date)->format('Y-m-d H:i:s');
    }
    public function getDateAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            return Carbon::parse($date)->format('Ymd H:i');
        }
        //return Carbon::parse($date)->format('Y-m-d H:i:s');
    }

    public function setBirthdayAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            $this->attributes['birthday'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['birthday'] = Carbon::parse($date)->format('Ymd H:i');
        }
        //  $this->attributes['birthday'] = Carbon::parse($date)->format('Y-m-d H:i:s');
    }
    public function getBirthdayAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            return Carbon::parse($date)->format('Ymd H:i');
        }
        //return Carbon::parse($date)->format('Y-m-d H:i:s');
    }

    public function setCreatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            $this->attributes['created_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['created_at'] = Carbon::parse($date)->format('Ymd H:i');
        }
        //$this->attributes['created_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
    }
    public function getCreatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            return Carbon::parse($date)->format('Ymd H:i');
        }
        //return Carbon::parse($date)->format('Y-m-d H:i:s');
    }

    public function setUpdatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Ymd H:i');
        }
        //$this->attributes['updated_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
    }

    public function getUpdatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            return Carbon::parse($date)->format('Ymd H:i');
        }
        //return Carbon::parse($date)->format('Y-m-d H:i:s');
    }

}
