<?php

namespace App\Observers;

use App\Jobs\StoreSealedHashInRedisJob;
use App\Models\Sealed;
use Log;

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
        // $department = $sealed->lot->departement->name;
        // StoreSealedHashInRedisJob::dispatch($department);
//        $department = $sealed->lot->departement->name;
  //      StoreSealedHashInRedisJob::dispatch($department);
    }

    /**
     * Handle the Sealed "updated" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function updated(Sealed $sealed)
    {
        // Log::info("Inside Observer");
        // $department = $sealed->lot->departement->name;
        // StoreSealedHashInRedisJob::dispatch($department);
    //    Log::info("Inside Observer");
      //  $department = $sealed->lot->departement->name;
        //StoreSealedHashInRedisJob::dispatch($department);
    }

    /**
     * Handle the Sealed "deleted" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function deleted(Sealed $sealed)
    {

    }

    /**
     * Handle the Sealed "deleting" event.
     *
     * @param Sealed $sealed
     * @return void
     */
    public function deleting(Sealed $sealed)
    {
        // $department = $sealed->lot->departement->name;
        // StoreSealedHashInRedisJob::dispatch($department);
        //$department = $sealed->lot->departement->name;
       // StoreSealedHashInRedisJob::dispatch($department);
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
