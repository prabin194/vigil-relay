<?php

namespace Vigil\Relay\Sensors;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Vigil\Relay\Telemetry;

class RequestSensor
{
    public function __construct(private readonly Telemetry $telemetry) {}

    public function handled(RequestHandled $event): void
    {
        $this->telemetry->record('request', [
            'method' => $event->request->method(),
            'path' => $event->request->path(),
            'status' => $event->response?->getStatusCode(),
        ], $this->elapsed(), $event->request->header('X-Correlation-Id'));
    }

    public function outgoingSent(RequestSending $event): void
    {
        if ($this->isRelayUrl($event->request->url())) {
            return;
        }

        $this->telemetry->record('outgoing_request', [
            'direction' => 'sent',
            'method' => $event->request->method(),
            'url' => $event->request->url(),
        ]);
    }

    public function outgoingReceived(ResponseReceived $event): void
    {
        if ($this->isRelayUrl($event->request->url())) {
            return;
        }

        $this->telemetry->record('outgoing_request', [
            'direction' => 'received',
            'method' => $event->request->method(),
            'url' => $event->request->url(),
            'status' => $event->response->status(),
        ]);
    }

    public function outgoingFailed(ConnectionFailed $event): void
    {
        if ($this->isRelayUrl($event->request->url())) {
            return;
        }

        $this->telemetry->record('outgoing_request', [
            'direction' => 'failed',
            'url' => $event->request->url(),
        ]);
    }

    /** Ignore the relay's own HTTP traffic so telemetry cannot observe itself. */
    private function isRelayUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host)) {
            return false;
        }

        $endpoints = [(string) config('vigil-relay.url', '')];

        if (app()->bound('vigil-relay.telemetry-url')) {
            $endpoints[] = (string) app('vigil-relay.telemetry-url');
        }

        foreach ($endpoints as $endpoint) {
            $endpointHost = parse_url($endpoint, PHP_URL_HOST);

            if (is_string($endpointHost) && strcasecmp($host, $endpointHost) === 0) {
                return true;
            }
        }

        return false;
    }

    private function elapsed(): ?float
    {
        if (! defined('LARAVEL_START')) {
            return null;
        }

        return (microtime(true) - LARAVEL_START) * 1000;
    }
}
