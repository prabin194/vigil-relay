<?php

namespace Vigil\Relay\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class TelemetryClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $token,
        private readonly float $connectTimeout = 1.5,
        private readonly float $timeout = 3.0,
        private readonly int $maxBytes = 262144
    ) {}

    /**
     * Send one or more sanitized telemetry events. Any HTTP 2xx is accepted.
     *
     * @param  array<int, array<string, mixed>>  $events
     */
    public function send(array $events): bool
    {
        if ($this->url === '' || $this->token === '' || $events === []) {
            return false;
        }

        $payload = ['schema_version' => 1, 'events' => array_values($events)];
        $encoded = json_encode($payload);

        if ($encoded === false || strlen($encoded) > $this->maxBytes) {
            return false;
        }

        try {
            return Http::connectTimeout($this->connectTimeout)
                ->timeout($this->timeout)
                ->acceptJson()
                ->withToken($this->token)
                ->post($this->url, $payload)
                ->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
