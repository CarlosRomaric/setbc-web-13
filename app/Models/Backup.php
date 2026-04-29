<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Backup extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType   = 'string';

    protected $fillable = [
        'id',
        'user_id',
        'agribusiness_id',
        'delegation_id',
        'label',
        'filename',
        'device_serial',
        'file_path',
        'file_size',
        'file_hash',
        'backed_up_at',
    ];

    protected $casts = [
        'backed_up_at' => 'datetime',
        'file_size'    => 'integer',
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

    public function getHumanSizeAttribute(): ?string
    {
        if ($this->file_size === null) {
            return null;
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $size  = (float) $this->file_size;
        $i     = 0;

        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }

        return number_format($size, $i === 0 ? 0 : 2, ',', ' ') . ' ' . $units[$i];
    }

    public function getJsonContent(): ?string
    {
        if (!$this->file_path || !Storage::disk('backups')->exists($this->file_path)) {
            return null;
        }

        return Storage::disk('backups')->get($this->file_path);
    }
}
