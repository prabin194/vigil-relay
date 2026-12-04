<?php

namespace Vigil\Relay\Tests;

use Illuminate\Support\Facades\Queue;
use Vigil\Relay\Jobs\SendTelemetryJob;
use Vigil\Relay\Telemetry;

class TelemetryTest extends TestCase
{
    public function test_it_queues_a_sanitized_event(): void
    {
        Queue::fake();

        app(Telemetry::class)->record(
            'query',
            ['sql' => 'select * from users where password=secret', 'bindings' => ['api_key' => 'abc123']],
            12.4,
            'corr-1'
        );

        Queue::assertPushed(SendTelemetryJob::class, function (SendTelemetryJob $job): bool {
            $event = $job->events[0];
            $encoded = json_encode($event['payload']);

            return $event['kind'] === 'query'
                && $event['duration_ms'] === 12
                && $event['correlation_id'] === 'corr-1'
                && $event['payload']['bindings']['api_key'] === '[REDACTED]'
                && ! str_contains($encoded, 'secret')
                && ! str_contains($encoded, 'abc123')
                && str_contains($event['event_uuid'], '-');
        });
    }

    public function test_it_deduplicates_identical_records(): void
    {
        Queue::fake();

        $telemetry = app(Telemetry::class);
        $telemetry->record('cache_event', ['key' => 'users:1', 'result' => 'hit']);
        $telemetry->record('cache_event', ['key' => 'users:1', 'result' => 'hit']);

        Queue::assertPushed(SendTelemetryJob::class, 1);
    }

    public function test_it_respects_sampling_and_ignored_kinds(): void
    {
        Queue::fake();

        config()->set('vigil-relay.telemetry.sample_rates.request', 0.0);
        app(Telemetry::class)->record('request', ['method' => 'GET']);

        config()->set('vigil-relay.telemetry.ignored_kinds', ['query']);
        app(Telemetry::class)->record('query', ['sql' => 'select 1']);

        Queue::assertNothingPushed();
    }
}
