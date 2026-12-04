<?php

namespace Vigil\Relay;

use Illuminate\Support\Str;
use Throwable;
use Vigil\Relay\Jobs\SendTelemetryJob;
use Vigil\Relay\Services\PayloadSanitizer;

/**
 * Shared entry point for all non-exception sensors. Each record is deduped,
 * sanitized, and dispatched as a queued job so the host app is never blocked.
 */
class Telemetry
{
    private bool $dispatching = false;

    public function __construct(
        private readonly PayloadSanitizer $sanitizer,
        private readonly RecordsBuffer $buffer,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(
        string $kind,
        array $payload,
        ?float $durationMs = null,
        ?string $correlationId = null
    ): void {
        if (! config('vigil-relay.enabled', false) || config('vigil-relay.token', '') === '' || $this->dispatching) {
            return;
        }

        if (in_array($kind, (array) config('vigil-relay.telemetry.ignored_kinds', []), true)) {
            return;
        }

        if (! $this->sampled($kind)) {
            return;
        }

        $fingerprint = $kind.'|'.($payload['fingerprint'] ?? json_encode($payload));

        if (! $this->buffer->write($fingerprint)) {
            return;
        }

        $event = [
            'event_uuid' => (string) Str::uuid(),
            'kind' => $kind,
            'timestamp' => gmdate('c'),
            'duration_ms' => $durationMs === null ? null : (int) round($durationMs),
            'environment' => config('vigil-relay.environment'),
            'server_identifier' => config('vigil-relay.server'),
            'release_version' => config('vigil-relay.release'),
            'correlation_id' => $correlationId,
            'payload' => $this->sanitize($payload),
        ];

        $this->dispatching = true;

        try {
            $job = new SendTelemetryJob([$event]);

            if ($connection = config('vigil-relay.queue_connection')) {
                $job->onConnection($connection);
            }

            if ($queue = config('vigil-relay.queue')) {
                $job->onQueue($queue);
            }

            dispatch($job);
        } catch (Throwable) {
            // Telemetry must never interrupt the application being observed.
        } finally {
            $this->dispatching = false;
        }
    }

    private function sampled(string $kind): bool
    {
        $rate = (float) config("vigil-relay.telemetry.sample_rates.{$kind}", 1.0);

        return $rate >= 1.0 || ($rate > 0.0 && mt_rand() / mt_getrandmax() < $rate);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitize(array $payload, int $depth = 0): array
    {
        if ($depth > 8) {
            return ['truncated' => true];
        }

        $sensitive = array_map('strtolower', (array) config('vigil-relay.redact_payload_fields', []));
        $clean = [];

        foreach (array_slice($payload, 0, 100, true) as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $sensitive, true)) {
                $clean[$key] = '[REDACTED]';

                continue;
            }

            $clean[$key] = is_array($value)
                ? $this->sanitize($value, $depth + 1)
                : (is_string($value) ? $this->sanitizer->sanitizeMessage($value) : $value);
        }

        return $clean;
    }
}
