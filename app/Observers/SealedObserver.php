<?php

namespace App\Observers;

use App\Jobs\StoreSealedHashInRedisJob;
use App\Models\Sealed;

class SealedObserver
{
    /**
     * Handle the Sealed "created" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function created(Sealed $sealed)
    {
        StoreSealedHashInRedisJob::dispatch();
    }

    /**
     * Handle the Sealed "updated" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function updated(Sealed $sealed)
    {
        StoreSealedHashInRedisJob::dispatch();
    }

    /**
     * Handle the Sealed "deleted" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function deleted(Sealed $sealed)
    {
        StoreSealedHashInRedisJob::dispatch();
    }

    /**
     * Handle the Sealed "restored" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function restored(Sealed $sealed)
    {
        //
    }

    /**
     * Handle the Sealed "force deleted" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function forceDeleted(Sealed $sealed)
    {
        //
    }
}
