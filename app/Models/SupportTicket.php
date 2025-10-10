<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    use SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'ticket_number',
        'call_type',
        'phone_number',
        'support_user_id',
        'call_time',
        'call_duration',
        'synced_at',
        'fonction_appelant',
        'cooperative',
        'matricule',
        'delegation_regionale',
        'localite',
        'domaine_resolution',
        'canal_contact',
        'motif_appel',
        'notes',
        'status',
    ];

    protected $casts = [
        'call_time' => 'datetime',
        'synced_at' => 'datetime',
        'call_duration' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($ticket) {
            if (empty($ticket->id)) {
                $ticket->id = (string) Str::uuid();
            }

            if (empty($ticket->ticket_number)) {
                $ticket->ticket_number = self::generateTicketNumber();
            }
        });
    }

    /**
     * Generate unique ticket number
     */
    protected static function generateTicketNumber()
    {
        $prefix = 'TKT';
        $date = date('Ymd');
        $random = strtoupper(substr(md5(microtime()), 0, 6));

        return $prefix . '-' . $date . '-' . $random;
    }

    /**
     * Relationship with User (support agent)
     */
    public function supportUser()
    {
        return $this->belongsTo(User::class, 'support_user_id');
    }

    /**
     * Relationship with attachments
     */
    public function attachments()
    {
        return $this->hasMany(TicketAttachment::class, 'ticket_id');
    }

    /**
     * Scope for pending tickets
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for done tickets
     */
    public function scopeDone($query)
    {
        return $query->where('status', 'done');
    }

    /**
     * Scope for specific call type
     */
    public function scopeCallType($query, $type)
    {
        return $query->where('call_type', $type);
    }

    /**
     * Scope for specific support user
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('support_user_id', $userId);
    }

    /**
     * Mark ticket as done
     */
    public function markAsDone()
    {
        $this->status = 'done';
        $this->save();
    }

    /**
     * Mark ticket as pending
     */
    public function markAsPending()
    {
        $this->status = 'pending';
        $this->save();
    }
}
