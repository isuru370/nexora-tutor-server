<?php

namespace App\Providers;

use App\Services\Sms\SmsService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant per request (reset by ResolveTenant at the end)
        $this->app->scoped(TenantContext::class);

        $this->app->singleton(SmsService::class, fn () => new SmsService);
    }

    public function boot(): void
    {
        // Catch N+1 queries early in development
        Model::preventLazyLoading(! $this->app->isProduction());
    }
}
