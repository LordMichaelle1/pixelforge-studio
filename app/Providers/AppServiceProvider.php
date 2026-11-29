<?php

namespace App\Providers;

use App\Models\User;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\Signature;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // A plain binding, not a singleton, so Http::fake() in tests always reaches the client.
        $this->app->bind(PixelforgeClient::class, fn (Application $app): PixelforgeClient => new PixelforgeClient(
            $app->make(HttpFactory::class),
            (string) config('pixelforge.base_url'),
            (string) config('pixelforge.api_key'),
        ));

        $this->app->bind(Signature::class, fn (): Signature => new Signature(
            (string) config('pixelforge.webhook_secret'),
            (int) config('pixelforge.webhook_tolerance'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->trustLoadBalancer();

        Gate::define('view-admin-report', fn (User $user): bool => $user->isAdmin());

        // Locally there is no public URL for webhooks, so the every-minute sweeper is what finishes
        // generations. Run the scheduler alongside the server, Horizon and Vite in `composer dev`.
        DevCommands::artisan('schedule:work', 'scheduler');

        // Pixelforge allows 60 requests a minute per account; stay under it with room for polling and pricing.
        RateLimiter::for('pixelforge', fn (): Limit => Limit::perMinute((int) config('pixelforge.requests_per_minute')));
    }

    /**
     * Read from config (not env) so it still applies once the config is cached in production.
     */
    protected function trustLoadBalancer(): void
    {
        $proxies = trim((string) config('pixelforge.trusted_proxies'));

        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
