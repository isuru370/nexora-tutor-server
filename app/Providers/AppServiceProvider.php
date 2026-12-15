<?php

namespace App\Providers;

use App\Services\Sms\SmsService;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        if ($proxies = config('services.nexora.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }

        if ($this->app->isProduction()) {
            // No migrate:fresh / db:wipe on the live database
            DB::prohibitDestructiveCommands();
            // Links and redirects use https when the site is https
            if (str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
        }

        // One look for every list's page numbers
        Paginator::defaultView('vendor.pagination.nexora');
        Paginator::defaultSimpleView('vendor.pagination.nexora');

        // Catch N+1 queries early in development
        Model::preventLazyLoading(! $this->app->isProduction());

        // whereOnDay('date', '>=', '2026-12-01'): like whereDate, but written as a
        // plain range so the index on the column is used (whereDate wraps the
        // column in DATE() / strftime() and reads every row). Works for DATE
        // columns in MySQL and 'Y-m-d 00:00:00' text in SQLite.
        QueryBuilder::macro('whereOnDay', function (string $column, string $op, mixed $value = null) {
            /** @var QueryBuilder $this */
            if (func_num_args() === 2) {
                [$value, $op] = [$op, '='];
            }
            $day = Carbon::parse($value)->toDateString();
            $next = Carbon::parse($day)->addDay()->toDateString();

            return match ($op) {
                '=' => $this->where($column, '>=', $day)->where($column, '<', $next),
                '>=' => $this->where($column, '>=', $day),
                '>' => $this->where($column, '>=', $next),
                '<' => $this->where($column, '<', $day),
                '<=' => $this->where($column, '<', $next),
                default => throw new \InvalidArgumentException("whereOnDay: $op"),
            };
        });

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
