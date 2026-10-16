<?php

namespace App\Models;

use App\Services\Sealed\SealedFormatPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AgribusinessSealed extends Model
{
    use HasFactory;
    protected $table = 'agribusiness_sealeds';
    
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'agribusiness_id',
        'sealed_id',
        'assigned_by',
        'assigned_at',
    ];

    protected $dates = [
        'assigned_at',
        'created_at',
        'updated_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($assignment) {
            $sealed = $assignment->sealed;
            if ($sealed) {
                app(SealedFormatPolicy::class)->assertCodes(
                    [(string) $sealed->code], $assignment->agribusiness
                );
            }
        });

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });
    }

    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function sealed()
    {
        return $this->belongsTo(Sealed::class);
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
