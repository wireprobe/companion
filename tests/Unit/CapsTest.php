<?php

use Wireprobe\Companion\Payload\Caps;

/*
 * Every package cap sits BELOW the extension's (M6.2 §6): the extension's are
 * the backstop. They are read from the vendored schema, so a contract change
 * that lowers one fails here until the package follows.
 */

function extensionCap(string ...$path): int
{
    static $schema = null;
    $schema ??= json_decode((string) file_get_contents(__DIR__.'/../../contract/src/protocol/companion.schema.json'), true);

    $node = $schema;
    foreach ($path as $key) {
        $node = $node[$key];
    }

    return (int) ($node['maxItems'] ?? $node['maxLength']);
}

it('keeps every cap below the extension\'s', function (int $ours, int $theirs) {
    expect($ours)->toBeLessThan($theirs);
})->with([
    'components' => [Caps::COMPONENTS, extensionCap('properties', 'components')],
    'notes' => [Caps::NOTES, extensionCap('properties', 'notes')],
    'rows per component' => [Caps::ROWS, extensionCap('definitions', 'CompanionComponent', 'properties', 'queries')],
    'request-level rows' => [Caps::ROWS, extensionCap('properties', 'queries')],
    'variants' => [Caps::VARIANTS, extensionCap('definitions', 'CompanionOpenQueryRow', 'properties', 'variants')],
    'across' => [Caps::ACROSS, extensionCap('definitions', 'CompanionRequestQueries', 'properties', 'across')],
    'bindings' => [Caps::BINDINGS, extensionCap('definitions', 'CompanionQueryVariant', 'properties', 'bindings')],
    'run numbers' => [Caps::RUNS, extensionCap('definitions', 'CompanionOpenQueryRow', 'properties', 'runs')],
    'withheld run numbers' => [Caps::RUNS, extensionCap('definitions', 'CompanionWithheldQueryRow', 'properties', 'runs')],
    'binding chars' => [Caps::BINDING_CHARS, extensionCap('definitions', 'CompanionBindingString')],
    'sql chars' => [Caps::SQL_CHARS, extensionCap('definitions', 'CompanionOpenQueryRow', 'properties', 'sql')],
    'sample chars' => [Caps::SQL_CHARS, extensionCap('definitions', 'CompanionQueryVariant', 'properties', 'sample')],
    'validation entries' => [Caps::VALIDATION, extensionCap('definitions', 'CompanionComponent', 'properties', 'validation')],
    'messages per key' => [Caps::MESSAGES, extensionCap('definitions', 'CompanionValidationEntry', 'properties', 'messages')],
    'rules per key' => [Caps::MESSAGES, extensionCap('definitions', 'CompanionValidationEntry', 'properties', 'rules')],
    'message chars' => [Caps::MESSAGE_CHARS, extensionCap('definitions', 'CompanionMessage')],
    'note text' => [Caps::MESSAGE_CHARS, extensionCap('definitions', 'CompanionNote', 'properties', 'reason')],
    'effects' => [Caps::EFFECTS, extensionCap('definitions', 'CompanionComponent', 'properties', 'effects')],
    'names' => [Caps::NAME_CHARS, extensionCap('definitions', 'CompanionName')],
    'origin path' => [Caps::ORIGIN_CHARS, extensionCap('definitions', 'CompanionOrigin', 'properties', 'file')],
    // Not in the schema (its documented gap): COMPANION_PAYLOAD_MAX_BYTES = 128 * 1024.
    'payload bytes' => [Caps::PAYLOAD_BYTES, 128 * 1024],
]);
