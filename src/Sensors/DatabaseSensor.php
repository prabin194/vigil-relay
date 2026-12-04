<?php

namespace Vigil\Relay\Sensors;

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Events\QueryExecuted;
use Vigil\Relay\Telemetry;

class DatabaseSensor
{
    public function __construct(private readonly Telemetry $telemetry) {}

    public function query(QueryExecuted $query): void
    {
        $this->telemetry->record('query', [
            'sql' => $query->sql,
            'bindings' => $query->bindings,
            'connection' => $query->connectionName,
        ], $query->time);
    }

    public function cacheHit(CacheHit $event): void
    {
        $this->recordCache($event->storeName, $event->key, 'hit');
    }

    public function cacheMissed(CacheMissed $event): void
    {
        $this->recordCache($event->storeName, $event->key, 'miss');
    }

    public function keyWritten(KeyWritten $event): void
    {
        $this->recordCache($event->storeName, $event->key, 'written');
    }

    public function keyForgotten(KeyForgotten $event): void
    {
        $this->recordCache($event->storeName, $event->key, 'forgotten');
    }

    private function recordCache(string $store, mixed $key, string $result): void
    {
        $this->telemetry->record('cache_event', [
            'store' => $store,
            'key' => is_scalar($key) ? (string) $key : null,
            'result' => $result,
        ]);
    }
}
