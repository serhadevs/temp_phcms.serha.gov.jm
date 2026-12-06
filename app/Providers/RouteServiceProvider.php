<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Named per-route limits. Each name gets its own counter, so a busy
        // route can no longer use up the allowance of an unrelated one
        // (unnamed "throttle:x,1" limits share one counter per domain + IP).
        $perMinute = [
            // Public permit / e-card verification (web)
            'permit-verify-retrieve'      => 3,
            'permit-verify-download'      => 3,
            'onsite-search'               => 5,
            'onsite-certificate-download' => 10,
            'permits-download-request'    => 5,
            'permits-download-status'     => 60,
            'permits-download-file'       => 10,
            'online-payment'              => 5,

            // Mobile app API
            'api-login'                   => 10,
            'api-permit-verify'           => 10,
            'api-permit-download'         => 10,
        ];

        foreach ($perMinute as $name => $max) {
            RateLimiter::for($name, function (Request $request) use ($max) {
                return Limit::perMinute($max)->by($request->user()?->id ?: $request->ip());
            });
        }

        // Activation-code and password-reset endpoints: limited per IP and
        // per email address, so a 6-digit code can't be guessed by spreading
        // attempts across many IPs, and one account can't be flooded.
        $perAccount = [
            'api-activation-verify' => 5,
            'api-set-password'      => 5,
            'api-otp-send'          => 5,
            'api-otp-verify'        => 5,
            'api-password-reset'    => 5,
        ];

        foreach ($perAccount as $name => $max) {
            RateLimiter::for($name, function (Request $request) use ($max) {
                $email = mb_strtolower(trim((string) $request->input('email')));

                return [
                    Limit::perMinute($max)->by('ip:' . $request->ip()),
                    Limit::perHour(10)->by('email:' . $email),
                ];
            });
        }
    }
}
