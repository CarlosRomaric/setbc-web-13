<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Support\Str;
use Carbon\Carbon;

abstract class Model extends Eloquent
{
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

    /**
     * @var array
     */
    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s',
    ];

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function($model)
        {
            if (is_null($model->id)) {
                $model->id = Str::uuid();
            }
        });
    }

    public function setDateAttribute($date) 
    { 
                $this->attributes['date'] = Carbon::parse($date)->format('Y-m-d H:i:s');
    }
        public function getDateAttribute($date) 
    {
        return Carbon::parse($date)->format('Y-m-d H:i:s');
        }

        public function setBirthdayAttribute($date) 
    { 
                $this->attributes['birthday'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }
        public function getBirthdayAttribute($date) 
    {
        return Carbon::parse($date)->format('Y-m-d H:i:s');
        }

        public function setCreatedAtAttribute($date) 
    { 
                $this->attributes['created_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }
        public function getCreatedAtAttribute($date) 
    {
        return Carbon::parse($date)->format('Y-m-d H:i:s');
        }

        public function setUpdatedAtAttribute($date) 
    { 
                $this->attributes['updated_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }
        public function getUpdatedAtAttribute($date) 
    {
        return Carbon::parse($date)->format('Y-m-d H:i:s');
        }

}
