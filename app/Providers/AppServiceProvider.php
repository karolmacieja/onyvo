<?php

namespace App\Providers;

use App\Services\Documents\FakturowniaProvider;
use App\Services\Documents\InvoicingProvider;
use App\Services\Documents\MockInvoicingProvider;
use App\Services\Notifications\MockSmsSender;
use App\Services\Notifications\SmsApiSender;
use App\Services\Notifications\SmsSender;
use App\Services\Pos\MockPosProvider;
use App\Services\Pos\PosProvider;
use App\Services\Reviews\GooglePlacesProvider;
use App\Services\Reviews\MockPlacesProvider;
use App\Services\Reviews\PlacesProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // External integrations sit behind interfaces with mock implementations (no real keys needed locally).
        $this->app->singleton(SmsSender::class, fn () => match (config('ovyly.providers.sms')) {
            'smsapi' => new SmsApiSender,
            default => $this->mock(new MockSmsSender, 'OVYLY_SMS_PROVIDER'),
        });
        $this->app->singleton(PlacesProvider::class, fn () => match (config('ovyly.providers.places')) {
            'google' => new GooglePlacesProvider,
            default => new MockPlacesProvider,
        });
        $this->app->singleton(InvoicingProvider::class, fn () => match (config('ovyly.providers.invoicing')) {
            'fakturownia' => new FakturowniaProvider,
            default => $this->mock(new MockInvoicingProvider, 'OVYLY_INVOICING_PROVIDER'),
        });
        $this->app->singleton(PosProvider::class, fn () => new MockPosProvider);
    }

    public function boot(): void
    {
        // Internal app: every input is validated in controllers/services before it reaches a model.
        Model::unguard();
        Model::preventLazyLoading(false);
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Code requests: 3/min per identifier (phone or e-mail) and 20/h per IP. Verification has its own budget;
        // each code additionally allows only a few attempts (OtpService).
        RateLimiter::for('otp', fn (Request $r) => [
            Limit::perMinute(3)->by('otp:'.strtolower(preg_replace('/\s+/', '', (string) $r->input('identifier')))),
            Limit::perHour(20)->by('otp-ip:'.$r->ip()),
        ]);
        RateLimiter::for('otp-verify', fn (Request $r) => Limit::perMinute(10)->by('otp-verify:'.$r->ip()));
        RateLimiter::for('panel-login', fn (Request $r) => Limit::perMinute(10)->by('panel:'.$r->ip()));
        RateLimiter::for('pairing', fn (Request $r) => Limit::perMinute(10)->by('pair:'.$r->ip()));
        RateLimiter::for('public-forms', fn (Request $r) => Limit::perMinute(5)->by('form:'.$r->ip()));
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(240)->by($r->bearerToken() ? sha1($r->bearerToken()) : $r->ip()));
    }

    private function mock(object $impl, string $env): object
    {
        if ($this->app->isProduction() && ! config('app.debug') && env('OVYLY_ALLOW_MOCKS') !== 'true') {
            throw new RuntimeException("{$env}=mock is not allowed in production.");
        }

        return $impl;
    }
}
