<?php

namespace Vigil\Relay\Tests;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Vigil\Relay\Jobs\SendErrorReportJob;
use Vigil\Relay\VigilRelay;

class VigilRelayTest extends TestCase
{
    public function test_it_queues_a_sanitized_error_event(): void
    {
        Queue::fake();

        app(VigilRelay::class)->capture(new RuntimeException('payment failed'), 'critical', 'corr-1');

        Queue::assertPushed(SendErrorReportJob::class, function (SendErrorReportJob $job): bool {
            $payload = $job->payload;

            return $payload['exception_type'] === RuntimeException::class
                && $payload['message'] === 'payment failed'
                && $payload['severity'] === 'critical'
                && $payload['correlation_id'] === 'corr-1'
                && str_contains($payload['event_uuid'], '-')
                && ! array_key_exists('application_id', $payload);
        });
    }

    public function test_it_deduplicates_identical_exceptions(): void
    {
        Queue::fake();

        $relay = app(VigilRelay::class);
        $exception = new RuntimeException('same failure');
        $relay->capture($exception);
        $relay->capture($exception);

        Queue::assertPushed(SendErrorReportJob::class, 1);
    }

    public function test_it_respects_sampling_and_ignored_exceptions(): void
    {
        Queue::fake();

        config()->set('vigil-relay.sampling.exceptions', 0.0);
        app(VigilRelay::class)->capture(new RuntimeException('sampled out'));

        config()->set('vigil-relay.sampling.exceptions', 1.0);
        config()->set('vigil-relay.ignored_exceptions', [RuntimeException::class]);
        app(VigilRelay::class)->capture(new RuntimeException('ignored'));

        Queue::assertNothingPushed();
    }

    public function test_sync_delivery_posts_directly(): void
    {
        Http::fake(['vigil.test/*' => Http::response([], 200)]);
        config()->set('vigil-relay.delivery', 'sync');

        app(VigilRelay::class)->capture(new RuntimeException('inline'));

        Http::assertSentCount(1);
    }
}
