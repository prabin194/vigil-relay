# Vigil Relay

A non-blocking Laravel exception relay for **self-hosted [Vigil](https://github.com/prabin194/vigil)** monitoring. It captures reported exceptions, sanitizes them, and delivers them to Vigil's ingestion endpoint without interrupting the request being reported.

## Reference

The structure is modeled on [`laravel/nightwatch`](https://github.com/laravel/nightwatch), the official Laravel monitoring package — specifically its bounded buffer, sampling/redaction configuration, and service-provider registration. Unlike Nightwatch, which streams to a local agent that forwards to Laravel's hosted service, this package posts single sanitized events over HTTP to your own Vigil instance so the data appears under **Applications → Errors**.

The wire contract matches Vigil's `ErrorIngestRequest`: a JSON object with a pre-generated `event_uuid`, application-scoped bearer token, and an HTTP 2xx treated as accepted.

## Installation

Add the repository to your application's `composer.json`, then install:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/prabin194/vigil-relay.git" }
    ]
}
```

```bash
composer require prabin194/vigil-relay
```

Publish the config:

```bash
php artisan vendor:publish --tag=vigil-relay-config
```

## Configuration

Only one environment value is required:

```dotenv
VIGIL_RELAY_TOKEN=your-application-ingest-token
```

Create the token in Vigil under **Applications → Ingestion Tokens**. Vigil resolves the application from that token, so no application ID is sent. The endpoint defaults to `https://monitoring.bosnepal.com/api/v1/ingest/errors`; environment, release, server, sampling, delivery and redaction all have sensible defaults. Publish the config (`php artisan vendor:publish --tag=vigil-relay-config`) to change any of them — no other `.env` entries are needed.

## Telemetry

Besides exceptions, the package reports the following Nightwatch-equivalent event classes: requests (inbound and outgoing HTTP), database queries, commands, scheduled tasks, mail, notifications and cache events. Every sensor is registered automatically, redacts payloads locally, deduplicates identical events, and dispatches a queued job. Relay traffic to the Vigil host is excluded so telemetry never observes itself.

Telemetry is posted to `/api/v1/ingest/telemetry`, derived from the same endpoint and token as error ingestion — no separate credential or environment value.

## Usage

Exceptions reported through Laravel's handler are relayed automatically once a token is configured. In Laravel 11/12 you may also register explicitly in `bootstrap/app.php`:

```php
use Illuminate\Foundation\Configuration\Exceptions;
use Vigil\Relay\VigilRelay;

->withExceptions(function (Exceptions $exceptions) {
    VigilRelay::register($exceptions);
})
```

To report an exception manually:

```php
app(\Vigil\Relay\VigilRelay::class)->capture($exception, 'error', $correlationId);
```

Delivery is queued by default (`VIGIL_RELAY_DELIVERY=queue`). Set it to `sync` to post inline; relay errors are always swallowed so they never break the request.

## Testing

```bash
composer test
```

## License

MIT.
