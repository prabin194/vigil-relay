<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return [

    /*
    |--------------------------------------------------------------------------
    | Relay
    |--------------------------------------------------------------------------
    |
    | VIGIL_RELAY_TOKEN is the only environment value you need to set. Vigil
    | resolves the target application from that token, so no application ID
    | is sent. Every other value below is a sensible default you may edit
    | after publishing the config.
    |
    */
    'enabled' => true,
    'token' => env('VIGIL_RELAY_TOKEN', ''),
    'url' => 'https://monitoring.bosnepal.com/api/v1/ingest/errors',
    'telemetry' => [
        // Derived from `url` when empty; override only when the two endpoints
        // do not share a host. Sending the token elsewhere is a credential leak.
        'url' => null,
        'batch' => 500,
        'ignored_kinds' => [],
        'sample_rates' => [
            'request' => 1.0,
            'query' => 1.0,
            'command' => 1.0,
            'scheduled_task' => 1.0,
            'mail' => 1.0,
            'notification' => 1.0,
            'outgoing_request' => 1.0,
            'cache_event' => 1.0,
        ],
    ],
    'environment' => env('APP_ENV', 'production'),
    'release' => null,
    'server' => gethostname() ?: null,

    /*
    |--------------------------------------------------------------------------
    | Sampling & Delivery
    |--------------------------------------------------------------------------
    */
    'sampling' => [
        'exceptions' => 1.0,
    ],

    'delivery' => 'queue',
    'queue_connection' => null,
    'queue' => 'monitoring',

    /*
    |--------------------------------------------------------------------------
    | Bounded Ingest Settings
    |--------------------------------------------------------------------------
    */
    'ingest' => [
        'connect_timeout' => 1.5,
        'timeout' => 3.0,
        'max_bytes' => 65536,
        'max_trace_frames' => 30,
        'buffer' => 500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redaction
    |--------------------------------------------------------------------------
    */
    'redact_payload_fields' => [
        '_token',
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'access_token',
        'refresh_token',
        'api_key',
        'secret',
        'authorization',
        'cookie',
        'session',
    ],

    /*
    |--------------------------------------------------------------------------
    | Ignored Exceptions
    |--------------------------------------------------------------------------
    */
    'ignored_exceptions' => [
        AuthenticationException::class,
        AuthorizationException::class,
        ModelNotFoundException::class,
        ValidationException::class,
        HttpException::class,
    ],

];
