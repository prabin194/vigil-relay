<?php

namespace Vigil\Relay;

use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Support\Str;
use Throwable;
use Vigil\Relay\Jobs\SendErrorReportJob;
use Vigil\Relay\Services\PayloadSanitizer;
use Vigil\Relay\Services\RelayClient;

class VigilRelay
{
    private bool $dispatching = false;

    public function __construct(
        private readonly PayloadSanitizer $sanitizer,
        private readonly RelayClient $client,
        private readonly RecordsBuffer $buffer,
    ) {}

    /**
     * Helper for Laravel 11/12 bootstrap/app.php withExceptions().
     */
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->reportable(function (Throwable $e): void {
            if (app()->bound(self::class)) {
                app(self::class)->capture($e);
            }
        });
    }

    public function capture(Throwable $e, string $severity = 'error', ?string $correlationId = null): void
    {
        if (! config('vigil-relay.enabled', false) || $this->dispatching || $this->shouldIgnore($e)) {
            return;
        }

        if (! $this->sampled()) {
            return;
        }

        $fingerprint = $e::class.'|'.$e->getMessage().'|'.$e->getFile().'|'.$e->getLine();

        if (! $this->buffer->write($fingerprint)) {
            return;
        }

        $this->dispatching = true;

        try {
            $payload = $this->buildPayload($e, $severity, $correlationId);

            if (config('vigil-relay.delivery', 'queue') === 'sync') {
                $this->client->send($payload);

                return;
            }

            $job = new SendErrorReportJob($payload);

            if ($connection = config('vigil-relay.queue_connection')) {
                $job->onConnection($connection);
            }

            if ($queue = config('vigil-relay.queue')) {
                $job->onQueue($queue);
            }

            dispatch($job);
        } catch (Throwable) {
            // Relay failures must never interrupt the request being reported.
        } finally {
            $this->dispatching = false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(Throwable $e, string $severity = 'error', ?string $correlationId = null): array
    {
        return [
            'event_uuid' => (string) Str::uuid(),
            'environment' => (string) config('vigil-relay.environment', 'production'),
            'exception_type' => $e::class,
            'message' => $this->sanitizer->sanitizeMessage($e->getMessage()),
            'source_file' => $this->sanitizer->relativePath($e->getFile()),
            'line_number' => $e->getLine(),
            'stack_trace' => $this->sanitizer->sanitizeTrace($e->getTrace()),
            'timestamp' => gmdate('c'),
            'release_version' => config('vigil-relay.release'),
            'server_identifier' => config('vigil-relay.server'),
            'severity' => $severity,
            'correlation_id' => $correlationId,
        ];
    }

    private function sampled(): bool
    {
        $rate = (float) config('vigil-relay.sampling.exceptions', 1.0);

        return $rate >= 1.0 || ($rate > 0.0 && mt_rand() / mt_getrandmax() < $rate);
    }

    private function shouldIgnore(Throwable $e): bool
    {
        foreach ((array) config('vigil-relay.ignored_exceptions', []) as $ignoredClass) {
            if ($e instanceof $ignoredClass) {
                return true;
            }
        }

        return false;
    }
}
