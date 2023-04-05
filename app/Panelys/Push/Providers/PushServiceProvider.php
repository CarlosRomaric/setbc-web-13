<?php


namespace Panelys\Push\Providers;


use Panelys\Push\Push;
use Illuminate\Support\ServiceProvider;

class PushServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton('push', function(){
            return $this->app->make(Push::class);
        });
    }
}
