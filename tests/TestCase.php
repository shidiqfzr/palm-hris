<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Guard against running RefreshDatabase against the live MySQL database when config:cache exists.
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException(
                'Tests must run on sqlite :memory:. Run `php artisan config:clear` before running tests.'
            );
        }
    }
}
