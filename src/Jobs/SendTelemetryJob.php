<?php

namespace Vigil\Relay\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Vigil\Relay\Services\TelemetryClient;

class SendTelemetryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [5, 15, 45];

    /**
     * @param  array<int, array<string, mixed>>  $events
     */
    public function __construct(public readonly array $events) {}

    public function handle(TelemetryClient $client): void
    {
        $client->send($this->events);
    }
}
