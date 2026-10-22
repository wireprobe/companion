<?php

// Scrubs a directory of captures ({meta, payload} JSON files) into another, with one
// mapping for the whole set, then checks the output for any replaced original. Prints
// counts only — never a value. Usage (in the image): php tests/Tools/scrub-captures.php <in> <out>
require __DIR__.'/../../vendor/autoload.php';

use Wireprobe\Companion\Tests\Tools\Scrub;

$in = (string) ($argv[1] ?? '');
$out = (string) ($argv[2] ?? '');
if (! is_dir($in) || $out === '') {
    fwrite(STDERR, "usage: scrub-captures.php <in-dir> <out-dir>\n");
    exit(64);
}

$files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($in, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->isFile() && str_ends_with($file->getFilename(), '.json')) {
        $files[] = substr($file->getPathname(), strlen(rtrim($in, '/')) + 1);
    }
}
sort($files);

$scrub = new Scrub;
$written = [];
foreach ($files as $relative) {
    $capture = json_decode((string) file_get_contents("{$in}/{$relative}"), true, 512, JSON_THROW_ON_ERROR);
    $written[$relative] = $scrub->capture($capture);
}

$leaks = $scrub->leaks(array_values($written));
if ($leaks > 0) {
    fwrite(STDERR, "refused: {$leaks} replaced value(s) still occur in the output; nothing written\n");
    exit(1);
}

foreach ($written as $relative => $capture) {
    @mkdir(dirname("{$out}/{$relative}"), 0777, true);
    file_put_contents("{$out}/{$relative}", json_encode($capture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n");
}
printf("scrubbed %d file(s), %d distinct value(s) and identifier(s) replaced, 0 leaks\n", count($written), count($scrub->originals()));
