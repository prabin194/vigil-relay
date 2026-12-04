<?php

namespace Vigil\Relay\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Vigil\Relay\Services\RelayClient;

class RelayClientTest extends TestCase
{
    public function test_it_posts_the_event_with_a_bearer_token(): void
    {
        Http::fake(['vigil.test/*' => Http::response(['status' => 'ok'], 200)]);

        $client = new RelayClient('https://vigil.test/api/v1/ingest/errors', 'secret-token');

        $this->assertTrue($client->send(['event_uuid' => 'evt-1', 'message' => 'boom']));

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://vigil.test/api/v1/ingest/errors'
                && $request->hasHeader('Authorization', 'Bearer secret-token')
                && $request['event_uuid'] === 'evt-1';
        });
    }

    public function test_it_accepts_any_2xx_and_reports_non_2xx(): void
    {
        Http::fakeSequence()
            ->push([], 204)
            ->push([], 422);

        $client = new RelayClient('https://vigil.test/api/v1/ingest/errors', 'token');

        $this->assertTrue($client->send(['event_uuid' => 'evt-1']));
        $this->assertFalse($client->send(['event_uuid' => 'evt-2']));
    }

    public function test_it_skips_delivery_without_an_endpoint_or_token(): void
    {
        Http::fake();

        $this->assertFalse((new RelayClient('', 'token'))->send(['event_uuid' => 'evt-1']));
        $this->assertFalse((new RelayClient('https://vigil.test/ingest', ''))->send(['event_uuid' => 'evt-2']));
        Http::assertNothingSent();
    }
}
