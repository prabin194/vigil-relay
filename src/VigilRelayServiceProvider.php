<?php

namespace Vigil\Relay;

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;
use Vigil\Relay\Sensors\ConsoleSensor;
use Vigil\Relay\Sensors\DatabaseSensor;
use Vigil\Relay\Sensors\MessagingSensor;
use Vigil\Relay\Sensors\RequestSensor;
use Vigil\Relay\Services\PayloadSanitizer;
use Vigil\Relay\Services\RelayClient;
use Vigil\Relay\Services\TelemetryClient;

class VigilRelayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/vigil-relay.php', 'vigil-relay');

        $this->app->singleton(PayloadSanitizer::class, fn ($app) => new PayloadSanitizer(
            sensitiveKeys: (array) config('vigil-relay.redact_payload_fields', []),
            maxTraceFrames: (int) config('vigil-relay.ingest.max_trace_frames', 30),
            basePath: $app->basePath(),
        ));

        $endpoint = (string) config('vigil-relay.url', '');
        $telemetryEndpoint = (string) config('vigil-relay.telemetry.url', '');

        if ($telemetryEndpoint === '' && $endpoint !== '') {
            $telemetryEndpoint = str_replace('/ingest/errors', '/ingest/telemetry', $endpoint);
        }

        $this->app->instance('vigil-relay.telemetry-url', $telemetryEndpoint);

        $this->app->singleton(RelayClient::class, fn () => new RelayClient(
            url: (string) config('vigil-relay.url', ''),
            token: (string) config('vigil-relay.token', ''),
            connectTimeout: (float) config('vigil-relay.ingest.connect_timeout', 1.5),
            timeout: (float) config('vigil-relay.ingest.timeout', 3.0),
            maxEventBytes: (int) config('vigil-relay.ingest.max_bytes', 65536),
        ));

        $this->app->singleton(RecordsBuffer::class, fn () => new RecordsBuffer(
            (int) config('vigil-relay.ingest.buffer', 500),
        ));

        $this->app->singleton('vigil-relay.telemetry-buffer', fn () => new RecordsBuffer(
            (int) config('vigil-relay.telemetry.batch', 500),
        ));

        $this->app->singleton(TelemetryClient::class, fn ($app) => new TelemetryClient(
            url: (string) $app->make('vigil-relay.telemetry-url'),
            token: (string) config('vigil-relay.token', ''),
        ));

        $this->app->singleton(Telemetry::class, fn ($app) => new Telemetry(
            $app->make(PayloadSanitizer::class),
            $app->make('vigil-relay.telemetry-buffer'),
        ));

        $this->app->singleton(VigilRelay::class, fn ($app) => new VigilRelay(
            $app->make(PayloadSanitizer::class),
            $app->make(RelayClient::class),
            $app->make(RecordsBuffer::class),
        ));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/vigil-relay.php' => config_path('vigil-relay.php'),
        ], 'vigil-relay-config');

        if (! config('vigil-relay.enabled', false) || config('vigil-relay.token', '') === '') {
            return;
        }

        if (! $this->app->bound(ExceptionHandler::class)) {
            return;
        }

        $handler = $this->app->make(ExceptionHandler::class);

        if (method_exists($handler, 'reportable')) {
            $handler->reportable(function (Throwable $e): void {
                $this->app->make(VigilRelay::class)->capture($e);
            });
        }

        $telemetry = $this->app->make(Telemetry::class);

        $requests = new RequestSensor($telemetry);
        Event::listen(RequestHandled::class, [$requests, 'handled']);
        Event::listen(RequestSending::class, [$requests, 'outgoingSent']);
        Event::listen(ResponseReceived::class, [$requests, 'outgoingReceived']);
        Event::listen(ConnectionFailed::class, [$requests, 'outgoingFailed']);

        $database = new DatabaseSensor($telemetry);
        DB::listen(fn ($query) => $database->query($query));
        Event::listen(CacheHit::class, [$database, 'cacheHit']);
        Event::listen(CacheMissed::class, [$database, 'cacheMissed']);
        Event::listen(KeyWritten::class, [$database, 'keyWritten']);
        Event::listen(KeyForgotten::class, [$database, 'keyForgotten']);

        $console = new ConsoleSensor($telemetry);
        Event::listen(CommandStarting::class, [$console, 'starting']);
        Event::listen(CommandFinished::class, [$console, 'finished']);
        Event::listen(ScheduledTaskStarting::class, [$console, 'taskStarting']);
        Event::listen(ScheduledTaskFinished::class, [$console, 'taskFinished']);

        $messaging = new MessagingSensor($telemetry);
        Event::listen(MessageSent::class, [$messaging, 'mailSent']);
        Event::listen(NotificationSent::class, [$messaging, 'notificationSent']);
    }
}
