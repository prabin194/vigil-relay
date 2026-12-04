<?php

namespace Vigil\Relay\Tests;

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use stdClass;
use Vigil\Relay\Jobs\SendTelemetryJob;

class SensorsTest extends TestCase
{
    public function test_every_supported_event_is_listened_to(): void
    {
        foreach ([
            RequestHandled::class,
            RequestSending::class,
            ResponseReceived::class,
            ConnectionFailed::class,
            CacheHit::class,
            CacheMissed::class,
            CommandStarting::class,
            CommandFinished::class,
            ScheduledTaskStarting::class,
            ScheduledTaskFinished::class,
            MessageSent::class,
            NotificationSent::class,
        ] as $event) {
            $this->assertTrue(Event::hasListeners($event), $event);
        }
    }

    public function test_request_and_cache_events_are_recorded(): void
    {
        Queue::fake();

        Event::dispatch(new RequestHandled(Request::create('/billing', 'GET'), new Response('ok', 201)));

        Queue::assertPushed(SendTelemetryJob::class, function (SendTelemetryJob $job): bool {
            $event = $job->events[0];

            return $event['kind'] === 'request'
                && $event['payload']['method'] === 'GET'
                && $event['payload']['status'] === 201;
        });

        Event::dispatch(new CacheHit('redis', 'users:1', 'value'));

        Queue::assertPushed(SendTelemetryJob::class, function (SendTelemetryJob $job): bool {
            $event = $job->events[0];

            return $event['kind'] === 'cache_event'
                && $event['payload']['key'] === 'users:1'
                && $event['payload']['result'] === 'hit';
        });
    }

    public function test_notification_events_are_recorded(): void
    {
        Queue::fake();

        Event::dispatch(new NotificationSent(new stdClass(), new stdClass(), 'mail'));

        Queue::assertPushed(SendTelemetryJob::class, function (SendTelemetryJob $job): bool {
            $event = $job->events[0];

            return $event['kind'] === 'notification' && $event['payload']['channel'] === 'mail';
        });
    }
}
