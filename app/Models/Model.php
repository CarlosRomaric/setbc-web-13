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
        if(env('DB_CONNECTION') == 'mysql')
        {
            return $date->format('Y-m-d H:i:s');
        }else{
            return $date->format('Ymd H:i:s');
        }
        //return $date->format('Y-m-d H:i:s');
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
        if(env('DB_CONNECTION') == 'mysql')
        {
            $this->attributes['date'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            $this->attributes['date'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
               //$this->attributes['date'] = Carbon::parse($date)->format('Y-m-d H:i:s');
    }
    public function getDateAttribute($date) 
    {
        if(env('DB_CONNECTION') == 'mysql')
        {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            return  Carbon::parse($date)->format('Ymd H:i:s');
        }
        //return Carbon::parse($date)->format('Y-m-d H:i:s');
    }

    public function setBirthdayAttribute($date) 
    { 
        if(env('DB_CONNECTION') == 'mysql')
        {
            $this->attributes['birthday'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            $this->attributes['birthday'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
                //$this->attributes['birthday'] = Carbon::parse($date)->format('Y-m-d H:i:s');
    }
    public function getBirthdayAttribute($date) 
    {
        if(env('DB_CONNECTION') == 'mysql')
        {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
       
    }

    public function setCreatedAtAttribute($date) 
    { 
        if(env('DB_CONNECTION') == 'mysql')
        {
            $this->attributes['created_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            $this->attributes['created_at'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
                //$this->attributes['created_at'] = Carbon::parse($date)->format('Ymd H:i:s');
    }
    public function getCreatedAtAttribute($date) 
    {
        return Carbon::parse($date)->format('Y-m-d H:i:s');
    }

    public function setUpdatedAtAttribute($date) 
    {
        if(env('DB_CONNECTION') == 'mysql')
        {
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
                //$this->attributes['updated_at'] = Carbon::parse($date)->format('Ymd H:i:s');
    }

    public function getUpdatedAtAttribute($date) 
    {
        if(env('DB_CONNECTION') == 'mysql')
        {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
        //return Carbon::parse($date)->format('Y-m-d H:i:s');
    }

}
