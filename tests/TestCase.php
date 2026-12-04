<?php

namespace Vigil\Relay\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Vigil\Relay\VigilRelayServiceProvider;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [VigilRelayServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        config()->set('vigil-relay.token', 'test-token');
        config()->set('vigil-relay.url', 'https://vigil.test/api/v1/ingest/errors');
    }
}
