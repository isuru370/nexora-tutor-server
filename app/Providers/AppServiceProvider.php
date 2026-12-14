<?php

namespace App\Providers;

use App\Services\Sms\SmsService;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        // Each limit has its own counter. ("throttle:10,1" on a route inside
        // "throttle:120,1" shares one counter per user, so normal app use
        // used up the small limit.)
        $who = fn (Request $r) => $r->user()?->id ? 'u'.$r->user()->id : 'ip'.$r->ip();

        RateLimiter::for('login-code', fn (Request $r) => Limit::perMinute(10)->by('ip'.$r->ip()));
        RateLimiter::for('send-code', fn (Request $r) => Limit::perMinute(6)->by($who($r)));
        RateLimiter::for('check-code', fn (Request $r) => Limit::perMinute(10)->by($who($r)));
        RateLimiter::for('receipt', fn (Request $r) => Limit::perMinute(10)->by($who($r)));
    }
}
