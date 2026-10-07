<?php

namespace Wireprobe\Companion\Payload;

use Composer\InstalledVersions;
use Illuminate\Contracts\Foundation\Application;
use Throwable;
use Wireprobe\Companion\Contract;

/**
 * Builds the payload for one request. The versions are process-wide facts and
 * read once; everything request-specific is passed in or generated per call.
 * Not final: the guard tests substitute a builder that fails.
 */
class PayloadBuilder
{
    /** RUNTIME_VERSION_MAX_CHARS in the extension's protocol. */
    private const VERSION_MAX_CHARS = 32;

    /** @var array<string, string>|null */
    private ?array $versions = null;

    public function __construct(private readonly Application $app) {}

    /**
     * @param  'boot'|'update'  $phase
     * @return array<string, mixed>
     */
    public function build(string $phase): array
    {
        $payload = [
            'v' => Contract::VERSION,
            'id' => bin2hex(random_bytes(8)),
            'phase' => $phase,
        ];

        $versions = $this->versions();
        if (isset($versions['companion'])) {
            $payload['companion'] = $versions['companion'];
        }

        $app = array_intersect_key($versions, array_flip(['livewire', 'laravel', 'php']));
        $app['env'] = mb_substr((string) $this->app->environment(), 0, 256);
        // Reported, never consulted: nothing in the payload depends on it.
        $app['debug'] = (bool) $this->app->make('config')->get('app.debug');
        $payload['app'] = $app;

        return $payload;
    }

    /** @return array<string, string> */
    private function versions(): array
    {
        return $this->versions ??= array_filter([
            'companion' => $this->package('wireprobe/companion'),
            'livewire' => $this->package('livewire/livewire'),
            'laravel' => $this->clip($this->app->version()),
            'php' => $this->clip(PHP_VERSION),
        ], fn (?string $version) => $version !== null && $version !== '');
    }

    private function package(string $name): ?string
    {
        try {
            $version = InstalledVersions::getPrettyVersion($name);
        } catch (Throwable) {
            return null;
        }

        return $version === null ? null : $this->clip(ltrim($version, 'v'));
    }

    private function clip(string $version): string
    {
        return mb_substr($version, 0, self::VERSION_MAX_CHARS);
    }
}
