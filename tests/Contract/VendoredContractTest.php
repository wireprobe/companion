<?php

/*
 * The payload contract is vendored from the extension repository, never
 * edited here (ADR-0012 decision 1). contract/CHECKSUMS is the extension's
 * own manifest, copied unchanged by scripts/vendor-contract; the extension's
 * build verifies the same manifest on its side.
 */

const CONTRACT_DIR = __DIR__.'/../../contract';

/** @return array<string, string> path => sha256, as the manifest lists them */
function contractManifest(): array
{
    $entries = [];
    foreach (file(CONTRACT_DIR.'/CHECKSUMS', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        expect($line)->toMatch('/^[0-9a-f]{64}  \S+$/');
        [$hash, $path] = explode('  ', $line, 2);
        $entries[$path] = $hash;
    }

    return $entries;
}

/** @return list<string> every vendored file, relative to contract/ */
function vendoredFiles(): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONTRACT_DIR, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $path = substr($file->getPathname(), strlen(CONTRACT_DIR) + 1);
        if (! in_array($path, ['CHECKSUMS', 'SOURCE'], true)) {
            $files[] = str_replace(DIRECTORY_SEPARATOR, '/', $path);
        }
    }
    sort($files);

    return $files;
}

it('lists the schema and both fixture sets', function () {
    $paths = array_keys(contractManifest());

    expect($paths)->toContain('src/protocol/companion.schema.json')
        ->and(preg_grep('#^tests/fixtures/companion/valid/.+\.json$#', $paths))->not->toBeEmpty()
        ->and(preg_grep('#^tests/fixtures/companion/invalid/.+\.json$#', $paths))->not->toBeEmpty();
});

it('vendors exactly the files the manifest lists', function () {
    $listed = array_keys(contractManifest());
    sort($listed);

    expect(vendoredFiles())->toBe($listed);
});

it('matches the manifest byte for byte', function () {
    foreach (contractManifest() as $path => $hash) {
        expect(hash_file('sha256', CONTRACT_DIR.'/'.$path))->toBe($hash, "{$path} differs from contract/CHECKSUMS");
    }
});

it('records the commit it was vendored from', function () {
    expect(file_get_contents(CONTRACT_DIR.'/SOURCE'))->toMatch('/^commit [0-9a-f]{40}$/m');
});
