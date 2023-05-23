<?php

namespace App\Models;

class PurchaseSms extends Model
{
    protected $table = 'purchase_sms';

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
