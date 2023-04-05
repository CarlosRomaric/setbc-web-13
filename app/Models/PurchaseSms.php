<?php

namespace App\Models;

use DateTimeInterface;

class PurchaseSms extends Model
{
    protected $table = 'purchase_sms';

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

	public function year()
    {
        return $this->belongsTo(Year::class);
    }

	public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class);
    }
}
