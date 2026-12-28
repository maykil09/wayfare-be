<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Maps\Services\PhotonGeocodingService;
use App\Shared\Contracts\GeocodingProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Swap the place search provider here; nothing else depends on Photon.
        $this->app->bind(GeocodingProvider::class, PhotonGeocodingService::class);
    }

    public function boot(): void
    {
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => config('app.frontend_url')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));

        // Separate from the general limit, so typing in the search box cannot block other requests.
        RateLimiter::for('places', fn (Request $request) => Limit::perMinute(60)->by('places:'.$request->user()?->id));

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
