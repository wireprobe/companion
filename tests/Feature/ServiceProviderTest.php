<?php

use Illuminate\Support\ServiceProvider;
use Wireprobe\Companion\WireprobeServiceProvider;

it('merges the package config', function () {
    expect(config()->has('wireprobe.enabled'))->toBeTrue();
});

it('publishes the config file under its tag', function () {
    $paths = ServiceProvider::pathsToPublish(WireprobeServiceProvider::class, 'wireprobe-config');

    expect($paths)->toHaveCount(1)
        ->and(array_values($paths)[0])->toBe(config_path('wireprobe.php'));
});

it('is discovered from composer.json', function () {
    $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true);

    expect($composer['extra']['laravel']['providers'])->toBe([WireprobeServiceProvider::class]);
});
