<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(config_path('platform_control.php'), 'platform_control');
    }

    public function boot(): void
    {
        RateLimiter::for('platform-public', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('platform-pull', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));
        RateLimiter::for('platform-admin', fn (Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));
    }
}
