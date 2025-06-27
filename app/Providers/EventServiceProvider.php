<?php

namespace App\Providers;

use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sealed;
use App\Models\Chargement;
use App\Observers\FarmerObserver;
use App\Observers\PurchaseObserver;
use App\Observers\PurchaseItemObserver;
use App\Observers\SealedObserver;
use App\Observers\ChargementObserver;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        Farmer::observe(FarmerObserver::class);
        Sealed::observe(SealedObserver::class);
        Purchase::observe(PurchaseObserver::class);
        PurchaseItem::observe(PurchaseItemObserver::class);
        Chargement::observe(ChargementObserver::class);

    }
}
