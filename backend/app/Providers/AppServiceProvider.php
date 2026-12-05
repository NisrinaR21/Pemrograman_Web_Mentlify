<?php

namespace App\Providers;

use App\Services\PlatformConfigService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{

    public function register(): void
    {

    }

    public function boot(): void
    {
        app(PlatformConfigService::class)->applyOverrides();
    }
}
