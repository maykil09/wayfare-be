<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Maps\Services\OsrmRoutingService;
use App\Modules\Maps\Services\PhotonGeocodingService;
use App\Shared\Contracts\GeocodingProvider;
use App\Shared\Contracts\RoutingProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Swap the place search and routing providers here; nothing else depends on Photon or OSRM.
        $this->app->bind(GeocodingProvider::class, PhotonGeocodingService::class);
        $this->app->bind(RoutingProvider::class, OsrmRoutingService::class);
    }

    public function boot(): void
    {
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => config('app.frontend_url')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));

        // Separate from the general limit, so typing in the search box cannot block other requests.
        RateLimiter::for('places', fn (Request $request) => Limit::perMinute(60)->by('places:'.$request->user()?->id));
        RateLimiter::for('routes', fn (Request $request) => Limit::perMinute(60)->by('routes:'.$request->user()?->id));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(120)->by('uploads:'.$request->user()?->id));
        RateLimiter::for('media-files', fn (Request $request) => Limit::perMinute(1200)->by('media-files:'.$request->ip()));

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
