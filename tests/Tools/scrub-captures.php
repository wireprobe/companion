<?php

// Scrubs a directory of captures into another, with one mapping for the whole set, then
// checks the output for any replaced original. Two kinds of file: a companion payload
// capture ({meta, payload}) and a recording of the frames the panel received ({meta,
// frames}). Prints counts and protocol field names only — never a value.
// Usage (in the image): php tests/Tools/scrub-captures.php <in> <out>
require __DIR__.'/../../vendor/autoload.php';

use Wireprobe\Companion\Tests\Tools\FrameScrub;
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
$frames = new FrameScrub($scrub);
$written = [];
$payloads = [];
foreach ($files as $relative) {
    // Empty objects stay objects, so a recording keeps its `{}` (a payload's `{}` likewise).
    $capture = FrameScrub::decode((string) file_get_contents("{$in}/{$relative}"));
    if (is_array($capture) && array_key_exists('frames', $capture)) {
        $written[$relative] = $frames->recording($capture);
    } elseif (is_array($capture) && array_key_exists('payload', $capture)) {
        $written[$relative] = $payloads[] = $scrub->capture($capture);
    } else {
        // Neither a payload capture nor a frame recording: nothing knows its fields.
        fwrite(STDERR, "refused: {$relative} is neither {meta, payload} nor {meta, frames}; nothing written\n");
        exit(1);
    }
}

$leaks = $scrub->leaks($payloads) + $scrub->leaksIn($frames->surface());
if ($leaks > 0) {
    fwrite(STDERR, "refused: {$leaks} replaced value(s) still occur in the output; nothing written\n");
    exit(1);
}

foreach ($written as $relative => $capture) {
    @mkdir(dirname("{$out}/{$relative}"), 0777, true);
    file_put_contents("{$out}/{$relative}", json_encode($capture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n");
}
foreach ($frames->dropped() as $field => $count) {
    printf("dropped (not in the frame scrub's field list): %s x%d\n", $field, $count);
}
printf("scrubbed %d file(s), %d distinct value(s) and identifier(s) replaced, 0 leaks\n", count($written), count($scrub->originals()));
