<?php

namespace App\Observers;

use App\Jobs\StoreFarmerHashInRedisJob;
use App\Models\Farmer;

class FarmerObserver
{
    /**
     * Handle the Farmer "created" event.
     *
     * @param Farmer $farmer
     * @return void
     */
    public function created(Farmer $farmer)
    {
        // StoreFarmerHashInRedisJob::dispatch($farmer->departement);
    }

    /**
     * Handle the Farmer "updated" event.
     *
     * @param Farmer $farmer
     * @return void
     */
    public function updated(Farmer $farmer)
    {
        // StoreFarmerHashInRedisJob::dispatch($farmer->departement);
    }

    /**
     * Handle the Farmer "deleted" event.
     *
     * @param Farmer $farmer
     * @return void
     */
    public function deleted(Farmer $farmer)
    {
        // StoreFarmerHashInRedisJob::dispatch($farmer->departement);
    }

    /**
     * Handle the Farmer "restored" event.
     *
     * @param Farmer $farmer
     * @return void
     */
    public function restored(Farmer $farmer)
    {
        //
    }

    /**
     * Handle the Farmer "force deleted" event.
     *
     * @param Farmer $farmer
     * @return void
     */
    public function forceDeleted(Farmer $farmer)
    {
        //
    }
}
