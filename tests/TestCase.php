<?php

namespace Wireprobe\Companion\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Wireprobe\Companion\WireprobeServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [WireprobeServiceProvider::class];
    }
}
