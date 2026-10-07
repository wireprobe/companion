<?php

/*
 * The companion validates its emission with Opis against the vendored schema.
 * The extension's build already holds the schema and its TypeScript validator
 * to the fixtures; this holds the PHP validator to the same fixtures, so a
 * conformance test here means what the gate means there.
 */

$fixtures = fn (string $set) => glob(__DIR__.'/../../contract/tests/fixtures/companion/'.$set.'/*.json') ?: [];

it('accepts every valid fixture', function (string $file) {
    expect(contractErrors(json_decode((string) file_get_contents($file))))->toBeNull();
})->with(fn () => array_combine(array_map('basename', $fixtures('valid')), $fixtures('valid')));

it('rejects every invalid fixture', function (string $file) {
    expect(contractErrors(json_decode((string) file_get_contents($file))))->not->toBeNull();
})->with(fn () => array_combine(array_map('basename', $fixtures('invalid')), $fixtures('invalid')));
