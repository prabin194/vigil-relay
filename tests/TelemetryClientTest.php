<?php

namespace Vigil\Relay\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Vigil\Relay\Services\TelemetryClient;

class TelemetryClientTest extends TestCase
{
    public function test_it_posts_the_batch_with_schema_version_and_token(): void
    {
        Http::fake(['vigil.test/*' => Http::response([], 200)]);

        $client = new TelemetryClient('https://vigil.test/api/v1/ingest/telemetry', 'secret-token');

        $this->assertTrue($client->send([
            ['event_uuid' => 'evt-1', 'kind' => 'request', 'payload' => []],
        ]));

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://vigil.test/api/v1/ingest/telemetry'
                && $request->hasHeader('Authorization', 'Bearer secret-token')
                && $request['schema_version'] === 1
                && count($request['events']) === 1;
        });
    }

    public function test_it_accepts_2xx_and_rejects_non_2xx(): void
    {
        Http::fakeSequence()
            ->push([], 202)
            ->push([], 422);

        $client = new TelemetryClient('https://vigil.test/api/v1/ingest/telemetry', 'token');

        $this->assertTrue($client->send([['event_uuid' => 'evt-1']]));
        $this->assertFalse($client->send([['event_uuid' => 'evt-2']]));
    }

    public function test_it_skips_empty_batches_and_missing_credentials(): void
    {
        Http::fake();

        $this->assertFalse((new TelemetryClient('https://vigil.test/ingest', 'token'))->send([]));
        $this->assertFalse((new TelemetryClient('', 'token'))->send([['event_uuid' => 'evt-1']]));
        $this->assertFalse((new TelemetryClient('https://vigil.test/ingest', ''))->send([['event_uuid' => 'evt-2']]));

        Http::assertNothingSent();
    }
}
