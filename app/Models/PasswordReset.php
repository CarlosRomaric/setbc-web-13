<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class PasswordReset extends Model
{
    /**
     * @var string
     */
    protected $primaryKey = 'token';

    /**
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var bool
     */
    public $incrementing = false;

    /**
     * @var array
     */
    protected $fillable = [
        'email',
        'token',
        'created_at'
    ];

    /**
     * Le lien a-t-il dépassé les 24 h annoncées dans le mail ?
     *
     * addHours plutôt que diffInHours : ce dernier tronque, si bien que 24 h 59
     * valait « 24 » et que le lien restait accepté presque une heure de trop.
     */
    public function isExpired(): bool
    {
        return Carbon::parse($this->created_at)->addHours(24)->isPast();
    }
}