<?php

namespace App\Providers;

use App\Services\Logging\JobLogRecorder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->singleton(JobLogRecorder::class);
        $recorder = $this->app->make(JobLogRecorder::class);
        $events = $this->app->make('events');
        $events->listen(JobQueued::class, [$recorder, 'onQueued']);
        $events->listen(JobProcessing::class, [$recorder, 'onProcessing']);
        $events->listen(JobProcessed::class, [$recorder, 'onProcessed']);
        $events->listen(JobFailed::class, [$recorder, 'onFailed']);
        $events->listen(ResponseReceived::class, [$recorder, 'onHttpResponse']);

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->string('email')->lower()->toString();

            return [
                Limit::perMinute(5)->by('login:email:'.$email.'|'.$request->ip()),
                Limit::perMinute(20)->by('login:ip:'.$request->ip()),
            ];
        });
    }
}
