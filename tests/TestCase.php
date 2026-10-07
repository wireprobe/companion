<?php

namespace Wireprobe\Companion\Tests;

use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Wireprobe\Companion\Tests\Fixtures\FixtureServiceProvider;
use Wireprobe\Companion\WireprobeServiceProvider;

abstract class TestCase extends Orchestra
{
    /** @var array<string, mixed> config applied before the providers boot */
    private static array $bootConfig = [];

    private static ?string $bootEnvironment = null;

    /** @var list<class-string> providers registered after the companion's, like an application's own */
    private static array $appProviders = [];

    /**
     * Re-creates the application with this configuration, so that what the
     * companion decides at boot (registering its channels) sees it.
     *
     * @param  array<string, mixed>  $config
     * @param  list<class-string>  $appProviders
     */
    public function bootWith(array $config = [], ?string $environment = null, array $appProviders = []): void
    {
        self::$bootConfig = $config;
        self::$bootEnvironment = $environment;
        self::$appProviders = $appProviders;
        $this->flushLivewire();
        $this->refreshApplication();
    }

    protected function tearDown(): void
    {
        $this->flushLivewire();
        parent::tearDown();
        self::$bootConfig = [];
        self::$bootEnvironment = null;
        self::$appProviders = [];
    }

    /** Livewire keeps per-request statics (asset injection, the component stack) that a test process shares. */
    private function flushLivewire(): void
    {
        if (isset($this->app) && $this->app->bound('livewire')) {
            $this->app->make('livewire')->flushState();
        }
    }

    protected function getPackageProviders($app): array
    {
        // Discovered packages boot before the application's providers.
        return [
            LivewireServiceProvider::class,
            WireprobeServiceProvider::class,
            FixtureServiceProvider::class,
            ...self::$appProviders,
        ];
    }

    protected function defineEnvironment($app): void
    {
        // The web group encrypts cookies; Testbench's skeleton ships no key.
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('w', 32)));

        if (self::$bootEnvironment !== null) {
            $app['env'] = self::$bootEnvironment;
        }

        foreach (self::$bootConfig as $key => $value) {
            $app['config']->set($key, $value);
        }
    }
}
