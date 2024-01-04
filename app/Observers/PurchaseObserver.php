<?php

namespace App\Observers;

use App\Jobs\StoreSealedHashInRedisJob;
use App\Models\Purchase;

class PurchaseObserver
{
    /**
     * Handle the Purchase "created" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function created(Purchase $purchase)
    {
        // StoreSealedHashInRedisJob::dispatch($purchase->farmer->departement);
    }

    /**
     * Handle the Purchase "updated" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function updated(Purchase $purchase)
    {
        // StoreSealedHashInRedisJob::dispatch($purchase->farmer->departement);
    }

    /**
     * Handle the Purchase "deleted" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function deleted(Purchase $purchase)
    {
        // StoreSealedHashInRedisJob::dispatch($purchase->farmer->departement);
    }

    /**
     * Handle the Purchase "restored" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function restored(Purchase $purchase)
    {
        //
    }

    /**
     * Handle the Purchase "force deleted" event.
     *
     * @param Purchase $purchase
     * @return void
     */
    public function forceDeleted(Purchase $purchase)
    {
        //
    }
}
