<?php

namespace Wireprobe\Companion\Queries;

use Illuminate\Contracts\Foundation\Application;
use Livewire\Component;
use ReflectionClass;
use Throwable;
use Wireprobe\Companion\Payload\Caps;
use Wireprobe\Companion\Support\Capabilities;

/**
 * Where a query shape was first issued from: the nearest frame that is the
 * application's own code, relative to the project root — never absolute, never
 * outside the project, never a compiled-view path; absent, never guessed
 * (M6.2 unit 1, pin 3).
 *
 * A compiled Blade frame maps to the `.blade.php` its PATH marker names, with
 * no line (the compiled line is not the template's). A Livewire 4 single- or
 * multi-file component compiles into storage with no usable marker; its source
 * comes from Livewire's own finder for the executing component, and is kept
 * only when the frame is verified to belong to that component.
 */
class OriginResolver
{
    /** How far a backtrace reaches: application code sat at 9–19 frames from the listener. */
    public const DEPTH = 64;

    private string $root;

    private string $package;

    private string $vendor;

    /** @var array<string, string|null> file => relative path, per root (pure: safe process-wide) */
    private array $relatives = [];

    private ?string $compiled = null;

    private ?string $entry = null;

    /** @var array<string, string|null> compiled file => marker path (process-wide: compiled names are stable) */
    private static array $markers = [];

    public function __construct(
        private readonly Application $app,
        private readonly Capabilities $capabilities,
    ) {
        $this->root = rtrim($app->basePath(), '/').'/';
        $this->vendor = $this->root.'vendor/';
        $this->package = dirname(__DIR__, 2).'/src/';
        $compiled = $app->make('config')->get('view.compiled');
        if (is_string($compiled) && ($real = realpath($compiled)) !== false) {
            $this->compiled = rtrim($real, '/').'/';
        }
        $script = $_SERVER['SCRIPT_FILENAME'] ?? null;
        if (is_string($script) && ($real = realpath($script)) !== false) {
            $this->entry = $real;
        }
    }

    /** The project root origins are relative to; tests point it at the repository. */
    public function setRoot(string $root): void
    {
        $this->root = rtrim($root, '/').'/';
        $this->vendor = $this->root.'vendor/';
        $this->relatives = [];
    }

    /**
     * @param  list<array<string, mixed>>  $trace  debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) frames
     * @return array{file: string, line?: int}|null
     */
    public function resolve(array $trace, mixed $owner): ?array
    {
        foreach ($trace as $frame) {
            $file = $frame['file'] ?? null;
            if (! is_string($file) || $file === '') {
                continue;
            }

            if (str_starts_with($file, $this->package) || $file === $this->entry) {
                continue;
            }

            if ($this->compiled !== null && str_starts_with($file, $this->compiled)) {
                return $this->compiledOrigin($file, $owner);
            }

            // Most frames are the framework's: skip them before any path work.
            if (str_starts_with($file, $this->vendor)) {
                continue;
            }

            $relative = $this->relatives[$file] ??= $this->relative($file) ?? '';
            if ($relative === '' || str_starts_with($relative, 'vendor/')) {
                continue;
            }

            $origin = ['file' => $relative];
            if (is_int($frame['line'] ?? null) && $frame['line'] >= 1) {
                $origin['line'] = $frame['line'];
            }

            return $origin;
        }

        return null;
    }

    /** @return array{file: string}|null */
    private function compiledOrigin(string $file, mixed $owner): ?array
    {
        $generated = $this->compiled.'livewire/';
        if (str_starts_with($file, $generated.'classes/')) {
            return $this->componentSource($owner, fn (string $class) => $class === $file);
        }

        $marker = self::$markers[$file] ??= $this->marker($file);
        if ($marker === null) {
            return null;
        }

        if (str_starts_with($marker, $generated.'views/')) {
            $stem = basename($marker, '.blade.php');

            return $this->componentSource($owner, fn (string $class) => basename($class, '.php') === $stem);
        }

        $relative = $this->relative($marker);

        return $relative !== null && $this->isSource($relative, $marker) ? ['file' => $relative] : null;
    }

    /**
     * The executing component's source through Livewire's finder, kept only
     * when $belongs confirms the frame is that component's generated code.
     *
     * @param  callable(string): bool  $belongs  receives the component's generated class file
     * @return array{file: string}|null
     */
    private function componentSource(mixed $owner, callable $belongs): ?array
    {
        $resolve = $this->capabilities->livewireSourceResolver();
        if ($resolve === null || ! $owner instanceof Component) {
            return null;
        }

        try {
            $class = (new ReflectionClass($owner))->getFileName();
            if (! is_string($class) || ! $belongs($class)) {
                return null;
            }

            $name = $owner->getName();
            $source = $resolve($name);
            if ($source === null) {
                return null;
            }

            $relative = $this->relative($source);

            return $relative !== null && $this->isSource($relative, $source) ? ['file' => $relative] : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function marker(string $file): ?string
    {
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            return null;
        }

        $size = (int) @filesize($file);
        @fseek($handle, max(0, $size - 1024));
        $tail = (string) @fread($handle, 1024);
        @fclose($handle);

        return preg_match('#/\*\*PATH (.+?) ENDPATH\*\*/#', $tail, $m) ? $m[1] : null;
    }

    /** A path a developer can open: inside the project, not vendor/, not the compiled views. */
    private function isSource(string $relative, string $absolute): bool
    {
        return ! str_starts_with($relative, 'vendor/')
            && ($this->compiled === null || ! str_starts_with($absolute, $this->compiled));
    }

    /** Project-relative, or null — including a path too long to carry: dropped, never cut. */
    private function relative(string $file): ?string
    {
        if (! str_starts_with($file, $this->root)) {
            return null;
        }

        $relative = substr($file, strlen($this->root));

        return $relative === '' || str_contains('/'.$relative.'/', '/../') || mb_strlen($relative) > Caps::ORIGIN_CHARS ? null : $relative;
    }
}
