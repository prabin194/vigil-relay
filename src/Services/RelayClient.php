<?php

namespace Vigil\Relay\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class RelayClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $token,
        private readonly float $connectTimeout = 1.5,
        private readonly float $timeout = 3.0,
        private readonly int $maxEventBytes = 65536
    ) {}

    /**
     * Send one sanitized error event. Any HTTP 2xx counts as accepted.
     *
     * @param  array<string, mixed>  $payload
     */
    public function send(array $payload): bool
    {
        if ($this->url === '' || $this->token === '') {
            return false;
        }

        $encoded = json_encode($payload);

        if ($encoded === false || strlen($encoded) > $this->maxEventBytes) {
            $payload['stack_trace'] = array_slice($payload['stack_trace'] ?? [], 0, 5);
            $encoded = json_encode($payload);

            if ($encoded === false || strlen($encoded) > $this->maxEventBytes) {
                return false;
            }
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
