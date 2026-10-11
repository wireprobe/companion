<?php

// Reads, from generated skeletons, the differences a package has to absorb
// (M6.2 §8): middleware registration, provider discovery, config publishing,
// the tables each major ships, and QueryExecuted's shape.
// Usage: php tests/Skeleton/differences.php build/skeletons/*/
foreach (array_slice($argv, 1) as $dir) {
    $dir = rtrim($dir, '/');
    if (! is_dir("{$dir}/vendor")) {
        continue;
    }
    $framework = "{$dir}/vendor/laravel/framework/src/Illuminate";
    $migrations = implode("\n", array_map('file_get_contents', glob("{$dir}/database/migrations/*.php") ?: []));
    $shipped = fn (string $table) => str_contains(implode("\n", array_map('file_get_contents', array_filter(
        glob("{$dir}/database/migrations/*.php") ?: [],
        fn ($f) => ! preg_match('/_(create_sessions|create_cache|create_jobs|create_job_batches|create_failed_jobs)_table|lane_items/', $f) || str_starts_with(basename($f), '0001_01_01'),
    ))), "create('{$table}'");
    preg_match('/const VERSION = \'([^\']+)\'/', (string) file_get_contents("{$framework}/Foundation/Application.php"), $v);
    preg_match_all('/public \$(\w+)/', (string) file_get_contents("{$framework}/Database/Events/QueryExecuted.php"), $props);
    $ctor = (string) file_get_contents("{$framework}/Database/Events/QueryExecuted.php");
    preg_match_all('/public (?:readonly )?\$?(?:\w+ )?\$(\w+)/', $ctor, $promoted);

    printf("%-26s laravel %-8s middleware: %-22s providers: %-26s discovered: %-3s tables shipped: %-28s QueryExecuted: %s\n",
        basename($dir), $v[1] ?? '?',
        is_file("{$dir}/app/Http/Kernel.php") ? 'app/Http/Kernel.php' : 'bootstrap/app.php',
        is_file("{$dir}/bootstrap/providers.php") ? 'bootstrap/providers.php' : 'config/app.php',
        str_contains((string) @file_get_contents("{$dir}/bootstrap/cache/packages.php"), 'WireprobeServiceProvider') ? 'yes' : 'NO',
        implode(',', array_filter(['sessions', 'cache', 'jobs', 'job_batches', 'failed_jobs'], $shipped)) ?: 'none',
        implode(',', array_unique(array_merge($props[1], $promoted[1]))));
}
