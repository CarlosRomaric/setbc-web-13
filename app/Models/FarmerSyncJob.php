<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FarmerSyncJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'file_path',
        'total_rows',
        'processed_rows',
        'failed_rows',
        'status',
        'errors',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * Get the progress percentage
     *
     * @return float
     */
    public function getProgressPercentageAttribute()
    {
        if ($this->total_rows === 0) {
            return 0;
        }

        return round(($this->processed_rows + $this->failed_rows) / $this->total_rows * 100, 2);
    }

    /**
     * Check if the sync is complete
     *
     * @return bool
     */
    public function isComplete()
    {
        return $this->status === 'completed';
    }

    /**
     * Check if the sync is in progress
     *
     * @return bool
     */
    public function isProcessing()
    {
        return $this->status === 'processing';
    }

    /**
     * Check if the sync has failed
     *
     * @return bool
     */
    public function isFailed()
    {
        return $this->status === 'failed';
    }
}
