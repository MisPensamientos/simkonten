<?php

namespace App\Providers;

use App\Contracts\PushTransport;
use App\Services\MinishlinkPushTransport;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PushTransport::class, MinishlinkPushTransport::class);
    }

    public function boot(): void
    {
        //
    }
}
