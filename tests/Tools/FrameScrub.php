<?php

namespace Wireprobe\Companion\Tests\Tools;

use Closure;
use stdClass;

/**
 * Scrubs a recording of the frames the extension's panel received (M6.4 brief, decision D
 * as amended): `{meta, frames}`, where `frames` are protocol frames — `agent:announce`,
 * `sync:full`, `evt` — exactly as a panel Port delivered them.
 *
 * Every event is rebuilt from an explicit list of its fields: a field is kept (protocol
 * structure: types, ids, sequence numbers, timestamps, durations, sizes, statuses, flags),
 * or scrubbed by what it holds (a name, a property path, a value tree, a message, a URL, an
 * HTML excerpt). A field, event type or frame kind the list does not know is **dropped**
 * and counted, never passed through — the extension adding a field cannot leak through
 * this scrub. Companion payloads inside `pro:data` go through {@see Scrub::payload()}, and
 * everything shares the one mapping of the run.
 *
 * The strings written to scrubbed fields are gathered as they are produced, so the leak
 * check reads the output exactly as written, and only where application data can be.
 */
final class FrameScrub
{
    /** Labels the extension gives Livewire's own synthesizers; a class basename is the app's. */
    private const TYPE_LABELS = ['Carbon', 'CarbonImmutable', 'Collection', 'Model', 'Enum', 'File', 'Form',
        'Stringable', 'Wireable', 'DateTime', 'DateTimeImmutable', 'TemporaryUploadedFile', 'EloquentCollection'];

    /** Effect keys are Livewire's vocabulary; their values are the application's. */
    private const HOST_WORDS = ['localhost', 'ddev', 'site', 'test', 'local', 'www', 'livewire', 'update'];

    /** Request headers whose values are Livewire's or the browser's, never the application's. */
    private const KEPT_HEADERS = ['content-type', 'x-livewire', 'accept', 'x-requested-with'];

    /** @var list<string> scrubbed strings as written, for the leak check */
    private array $surface = [];

    /** @var array<string, int> "where.field" => times dropped */
    private array $dropped = [];

    public function __construct(private readonly Scrub $scrub) {}

    /**
     * JSON as the scrub reads it: objects as arrays, except an empty object, which stays an
     * object so it is written back as `{}` (decoding to arrays would make it `[]`, a list).
     */
    public static function decode(string $json): mixed
    {
        $convert = function (mixed $node) use (&$convert): mixed {
            if ($node instanceof stdClass) {
                $vars = get_object_vars($node);

                return $vars === [] ? $node : array_map($convert, $vars);
            }

            return is_array($node) ? array_map($convert, $node) : $node;
        };

        return $convert(json_decode($json, false, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $recording
     * @return array<string, mixed>
     */
    public function recording(array $recording): array
    {
        $meta = is_array($recording['meta'] ?? null) ? $recording['meta'] : [];
        $out = ['meta' => $this->pick('meta', $meta, [
            'app' => 'keep', 'livewire' => 'keep', 'browser' => 'keep', 'recorded_at' => 'keep',
            'walk' => 'keep', 'step' => 'keep', 'frames' => 'keep', 'url' => 'url', 'label' => 'message',
        ])];
        $frames = [];
        foreach (is_array($recording['frames'] ?? null) ? $recording['frames'] : [] as $frame) {
            $scrubbed = is_array($frame) ? $this->frame($frame) : null;
            if ($scrubbed !== null) {
                $frames[] = $scrubbed;
            }
        }
        $out['frames'] = $frames;

        return $out;
    }

    /** @return list<string> */
    public function surface(): array
    {
        return $this->surface;
    }

    /** @return array<string, int> */
    public function dropped(): array
    {
        ksort($this->dropped);

        return $this->dropped;
    }

    /**
     * @param  array<string, mixed>  $frame
     * @return array<string, mixed>|null
     */
    private function frame(array $frame): ?array
    {
        $kind = $frame['kind'] ?? null;
        $data = is_array($frame['data'] ?? null) ? $frame['data'] : [];
        switch ($kind) {
            case 'agent:announce':
                $data = $this->pick('agent:announce', $data, [
                    'sessionId' => 'keep', 'livewireVersion' => 'keep', 'alpineVersion' => 'keep',
                    'bundleBytes' => 'keep', 'bundleAssetId' => 'keep',
                ]);
                break;
            case 'sync:full':
                $data = $this->pick('sync:full', $data, [
                    'sessionId' => 'keep', 'throughSeq' => 'keep', 'scan' => 'keep', 'coverage' => 'keep',
                    'events' => fn ($v) => $this->events($v),
                    'components' => fn ($v) => is_array($v) ? array_map(fn ($c) => $this->snapshot($c), $v) : [],
                    'companion' => fn ($v) => $this->companionState($v),
                ]);
                break;
            case 'evt':
                $data = $this->pick('evt', $data, [
                    'sessionId' => 'keep', 'seq' => 'keep', 'events' => fn ($v) => $this->events($v),
                ]);
                break;
            default:
                $this->drop('frame', is_string($kind) ? $kind : '?');

                return null;
        }

        return ['pv' => $frame['pv'] ?? null, 'kind' => $kind, 'data' => $data];
    }

    /** @return list<array<string, mixed>> */
    private function events(mixed $events): array
    {
        $out = [];
        foreach (is_array($events) ? $events : [] as $event) {
            $scrubbed = is_array($event) ? $this->event($event) : null;
            if ($scrubbed !== null) {
                $out[] = $scrubbed;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null
     */
    private function event(array $event): ?array
    {
        $type = $event['type'] ?? null;
        $fields = match ($type) {
            'livewire:detected' => ['version' => 'keep'],
            'page:navigated' => [],
            'component:init', 'component:state' => ['component' => fn ($v) => $this->snapshot($v)],
            'registry:scan' => ['scan' => 'keep'],
            'component:destroy' => ['componentId' => 'keep'],
            'commit:start' => ['commitId' => 'keep', 'componentId' => 'keep', 'componentName' => 'name'],
            'commit:success' => ['commitId' => 'keep', 'componentId' => 'keep', 'durationMs' => 'keep',
                'component' => fn ($v) => $this->snapshot($v)],
            'commit:error' => ['commitId' => 'keep', 'componentId' => 'keep', 'durationMs' => 'keep', 'error' => 'message'],
            'commit:skipped' => ['commitId' => 'keep', 'componentId' => 'keep', 'reason' => 'keep'],
            'action:start' => ['actionId' => 'keep', 'commitId' => 'keep', 'componentId' => 'keep',
                'method' => 'method', 'params' => 'value'],
            'action:success' => ['actionId' => 'keep', 'commitId' => 'keep', 'componentId' => 'keep',
                'method' => 'method', 'durationMs' => 'keep'],
            'action:error' => ['actionId' => 'keep', 'commitId' => 'keep', 'componentId' => 'keep',
                'method' => 'method', 'durationMs' => 'keep', 'error' => 'message'],
            'action:cancelled' => ['actionId' => 'keep', 'commitId' => 'keep', 'componentId' => 'keep',
                'method' => 'method', 'durationMs' => 'keep', 'reason' => 'keep'],
            'morph:done' => ['componentId' => 'keep', 'durationMs' => 'keep'],
            'event:dispatched' => ['commitId' => 'keep', 'componentId' => 'keep', 'name' => 'name', 'params' => 'value',
                'self' => 'keep', 'targetName' => 'name', 'targetRef' => 'segment', 'targetEl' => 'message'],
            'runtime:coverage' => ['unavailable' => 'keep'],
            'lifecycle:event' => ['name' => 'keep'],
            'alpine:scopes' => ['componentId' => 'keep', 'scopes' => fn ($v) => $this->forest($v)],
            'dom:event' => ['componentId' => 'keep', 'name' => 'name', 'target' => 'message', 'detail' => 'value',
                'dropped' => 'keep'],
            'pro:data' => ['phase' => 'keep', 'payloadId' => 'keep', 'requestId' => 'keep', 'bytes' => 'keep',
                'data' => fn ($v) => $this->payload($v)],
            'companion:state' => ['state' => fn ($v) => $this->companionState($v)],
            'request:start' => ['requestId' => 'keep', 'uri' => 'url', 'method' => 'keep', 'payloadBytes' => 'keep',
                'degraded' => 'keep', 'headers' => fn ($v) => $this->headers($v),
                'entries' => fn ($v) => $this->entries('request:start.entry', $v)],
            'request:success' => ['requestId' => 'keep', 'status' => 'keep', 'durationMs' => 'keep',
                'responseBytes' => 'keep', 'responseBytesApproximate' => 'keep', 'degraded' => 'keep',
                'entries' => fn ($v) => $this->entries('request:success.entry', $v)],
            'request:error' => ['requestId' => 'keep', 'status' => 'keep', 'durationMs' => 'keep',
                'responseBytes' => 'keep', 'error' => 'message'],
            default => null,
        };
        if ($fields === null) {
            $this->drop('event', is_string($type) ? $type : '?');

            return null;
        }

        return ['type' => $type, 'ts' => $event['ts'] ?? null] + $this->pick((string) $type, $event, $fields + ['type' => 'skip', 'ts' => 'skip']);
    }

    /**
     * The listed fields of a record, each through its handler; anything else dropped.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, string|Closure>  $fields
     * @return array<string, mixed>
     */
    private function pick(string $where, array $record, array $fields): array
    {
        $out = [];
        foreach ($record as $key => $value) {
            $handler = $fields[$key] ?? null;
            if ($handler === null) {
                $this->drop($where, (string) $key);

                continue;
            }
            if ($handler === 'skip') {
                continue;
            }
            $out[$key] = $handler instanceof Closure ? $handler($value) : $this->apply($handler, $value);
        }

        return $out;
    }

    private function apply(string $handler, mixed $value): mixed
    {
        if ($handler === 'keep' || $value === null) {
            return $value;
        }
        if ($handler === 'value') {
            return $this->value($value);
        }
        if (! is_string($value)) {
            return $this->value($value);
        }

        if ($handler === 'html') {
            return $this->html($value);
        }
        if ($handler === 'url') {
            return $this->url($value);
        }

        return $this->emit(match ($handler) {
            'name' => $this->scrub->name($value),
            'segment' => $this->scrub->key($value),
            // Livewire's own methods (`__dispatch`, `$refresh`, `$set`) are kept.
            'method' => str_starts_with($value, '__') || str_starts_with($value, '$') ? $value : $this->scrub->key($value),
            'message' => $value === '' ? '' : $this->scrub->token('message', $value),
            default => $this->scrub->token('message', $value),
        });
    }

    /** A value tree: keys as property segments, strings and numbers mapped, structure kept. */
    private function value(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->emit($this->string($value));
        }
        if (is_int($value) || is_float($value)) {
            return $this->scrub->number($value);
        }
        if ($value instanceof stdClass) {
            return $value; // an empty object: nothing to scrub
        }
        if (! is_array($value)) {
            return $value;
        }
        // The extension's stub for a value it did not serialize.
        if (($value['__lw_stub'] ?? null) === true) {
            return $this->pick('stub', $value, ['__lw_stub' => 'keep', 'type' => 'keep', 'size' => 'keep',
                'reason' => 'keep', 'path' => 'segment', 'preview' => 'message']);
        }
        // An Alpine scope's pointer to its Livewire component.
        if (($value['__wireprobe_alpine'] ?? null) === 'wire') {
            return $this->pick('alpine-marker', $value, ['__wireprobe_alpine' => 'keep', 'componentId' => 'keep']);
        }
        // Livewire's dehydrated tuple: [value, {s: synthesizer, class?, key?, ...}].
        if (array_is_list($value) && count($value) === 2 && is_array($value[1]) && is_string($value[1]['s'] ?? null)) {
            $meta = [];
            foreach ($value[1] as $k => $v) {
                $meta[$k] = match ($k) {
                    's' => $v,
                    'class' => is_string($v) ? $this->emit($this->scrub->name($v)) : $v,
                    default => $this->value($v),
                };
            }

            return [$this->value($value[0]), $meta];
        }
        if (array_is_list($value)) {
            return array_map(fn ($v) => $this->value($v), $value);
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[$this->emit($this->scrub->key((string) $k))] = $this->value($v);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|mixed
     */
    private function snapshot(mixed $component): mixed
    {
        if (! is_array($component)) {
            return $component;
        }

        return $this->pick('snapshot', $component, [
            'id' => 'keep', 'parentId' => 'keep', 'order' => 'keep', 'name' => 'name',
            'state' => fn ($v) => $this->record($this->value($v)),
            'descriptor' => 'message', 'alpine' => fn ($v) => $this->forest($v),
            'badges' => function ($badges) {
                $out = [];
                foreach (is_array($badges) ? $badges : [] as $path => $label) {
                    $key = $this->emit($this->scrub->key((string) $path));
                    $out[$key] = is_string($label) && ! in_array($label, self::TYPE_LABELS, true)
                        ? $this->emit($this->scrub->name($label)) : $label;
                }

                return $this->record($out);
            },
        ]);
    }

    private function forest(mixed $forest): mixed
    {
        if (! is_array($forest)) {
            return $forest;
        }

        return $this->pick('alpine', $forest, [
            'count' => 'keep', 'degraded' => 'keep', 'valueCapBytes' => 'keep',
            'scopes' => fn ($scopes) => array_map(fn ($scope) => is_array($scope) ? $this->pick('alpine.scope', $scope, [
                'componentId' => 'keep', 'index' => 'keep', 'parentScope' => 'keep', 'size' => 'keep',
                'unreadKeys' => 'keep', 'inheritedKeys' => 'keep', 'key' => 'message', 'label' => 'message',
                'name' => 'name', 'data' => fn ($v) => $this->record($this->value($v)),
            ]) : $scope, is_array($scopes) ? $scopes : []),
        ]);
    }

    /** @return array<int|string, mixed> */
    private function headers(mixed $headers): array
    {
        return array_map(fn ($h) => is_array($h) ? $this->pick('header', $h, [
            'name' => 'keep',
            'value' => in_array(strtolower((string) ($h['name'] ?? '')), self::KEPT_HEADERS, true) ? 'keep' : 'message',
        ]) : $h,
            is_array($headers) ? $headers : []);
    }

    /** @return array<int|string, mixed> */
    private function entries(string $where, mixed $entries): array
    {
        return array_map(fn ($e) => is_array($e) ? $this->pick($where, $e, [
            'componentId' => 'keep', 'commitIds' => 'keep', 'bytes' => 'keep', 'name' => 'name',
            'data' => fn ($v) => $this->record($this->value($v)), 'updates' => fn ($u) => $this->record($this->updates($u)),
            'calls' => fn ($calls) => array_map(fn ($c) => is_array($c)
                ? $this->pick('call', $c, ['method' => 'method', 'params' => 'value']) : $c, is_array($calls) ? $calls : []),
            'effects' => fn ($v) => $this->record($this->effects($v)), 'htmlExcerpt' => 'html', 'redirect' => 'url',
            'redirectUsingNavigate' => 'keep',
            'download' => fn ($d) => is_array($d) ? $this->pick('download', $d, ['name' => 'message', 'contentType' => 'keep']) : $d,
        ]) : $e, is_array($entries) ? $entries : []);
    }

    /** `{property.path: value}` — Livewire's updates. */
    private function updates(mixed $updates): mixed
    {
        if (! is_array($updates) || array_is_list($updates)) {
            return $this->value($updates);
        }
        $out = [];
        foreach ($updates as $path => $value) {
            $out[$this->emit($this->scrub->key((string) $path))] = $this->value($value);
        }

        return $out;
    }

    /** Livewire's effects: its keys kept, what they carry scrubbed by kind. */
    private function effects(mixed $effects): mixed
    {
        if (! is_array($effects) || array_is_list($effects)) {
            return $this->value($effects);
        }
        $out = [];
        foreach ($effects as $key => $value) {
            $out[$key] = match ($key) {
                'dirty' => is_array($value) ? array_map(fn ($p) => is_string($p) ? $this->emit($this->scrub->key($p)) : $this->value($p), $value) : $this->value($value),
                'listeners' => is_array($value) ? array_map(fn ($n) => is_string($n) ? $this->emit($this->scrub->name($n)) : $this->value($n), $value) : $this->value($value),
                'dispatches' => is_array($value) ? array_map(fn ($d) => is_array($d) ? $this->pick('effects.dispatch', $d, [
                    'name' => 'name', 'params' => 'value', 'self' => 'keep', 'to' => 'name', 'component' => 'name',
                    'el' => 'message', 'ref' => 'segment',
                ]) : $this->value($d), $value) : $this->value($value),
                'redirect', 'url' => is_string($value) ? $this->url($value) : $this->value($value),
                'html' => is_string($value) ? $this->html($value) : $this->value($value),
                // The extension's own: the size of the html it moved to htmlExcerpt.
                'redirectUsingNavigate', 'htmlBytes' => $value,
                default => $this->value($value),
            };
        }

        return $out;
    }

    private function payload(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }
        $scrubbed = $this->scrub->payload($payload);
        array_push($this->surface, ...$this->scrub->payloadSurface($scrubbed));

        return $scrubbed;
    }

    private function companionState(mixed $state): mixed
    {
        if (! is_array($state)) {
            return $state;
        }

        return $this->pick('companion', $state, [
            'observed' => 'keep', 'lastSeenTs' => 'keep', 'v' => 'keep', 'companion' => 'keep', 'app' => 'keep',
            'phases' => 'keep', 'lastBytes' => 'keep', 'truncated' => 'keep', 'dropped' => 'keep',
            'unsupported' => 'keep',
            'notes' => fn ($notes) => is_array($notes) ? ($this->payload(['notes' => $notes])['notes'] ?? []) : $notes,
        ]);
    }

    /** A URL or a path: host labels and path segments mapped, scheme and structure kept. */
    public function url(string $url): string
    {
        if (! preg_match('#^(?:(?<scheme>[a-z][a-z0-9+.-]*:)?//(?<host>[^/?\#:]*)(?<port>:\d+)?)?(?<path>[^?\#]*)(?:\?(?<query>[^\#]*))?(?:\#(?<frag>.*))?$#i', $url, $m)) {
            return $this->emit($this->scrub->token('message', $url));
        }
        $out = '';
        if ($m['host'] !== '' || str_starts_with($url, '//') || $m['scheme'] !== '') {
            $labels = array_map(fn ($l) => in_array($l, self::HOST_WORDS, true) || $l === '' ? $l : $this->emit($this->scrub->token('segment', $l)),
                explode('.', $m['host']));
            $out .= $m['scheme'].'//'.implode('.', $labels).$m['port'];
        }
        $segments = explode('/', $m['path']);
        foreach ($segments as $i => $segment) {
            if ($segment === '' || ctype_digit($segment) || in_array($segment, self::HOST_WORDS, true) || preg_match('/^livewire-[0-9a-f]+$/', $segment)) {
                continue;
            }
            $segments[$i] = $this->emit($this->scrub->key($segment));
        }
        $out .= implode('/', $segments);
        if (isset($m['query']) && $m['query'] !== '') {
            $out .= '?'.preg_replace_callback('/([^&=]+)(=?)([^&]*)/', fn ($q) => $this->emit($this->scrub->key(urldecode($q[1]))).$q[2].($q[3] === '' ? '' : $this->emit($this->scrub->token('value', urldecode($q[3])))), $m['query']);
        }
        if (isset($m['frag']) && $m['frag'] !== '') {
            $out .= '#'.$this->emit($this->scrub->key($m['frag']));
        }

        return $out;
    }

    /**
     * HTML: tag names and the attribute names HTML, Livewire and Alpine define are kept;
     * a `data-*` attribute's own name, attribute values, text and comments are mapped. Only
     * the mapped parts go to the leak check — the kept structure is the same words on every
     * page (`div`, `wire:name`, `label`) and would read as a leak of any value that shares one.
     */
    public function html(string $html): string
    {
        return (string) preg_replace_callback('/<!--.*?-->|<[^>]*>|[^<]+/s', function (array $m): string {
            $chunk = $m[0];
            if (str_starts_with($chunk, '<!--')) {
                return '<!--'.$this->emit($this->text(substr($chunk, 4, -3))).'-->';
            }
            if ($chunk[0] !== '<') {
                return $this->emit($this->text($chunk));
            }
            if (! preg_match('#^(</?)([^\s>/]*)(.*)$#s', $chunk, $tag)) {
                return $this->emit($this->text($chunk));
            }

            $attributes = (string) preg_replace_callback('/([^\s=>\/"\']+)(\s*=\s*)?("[^"]*"|\'[^\']*\'|[^\s>"\']+)?/', function (array $a): string {
                $name = $a[1];
                if (str_starts_with(strtolower($name), 'data-') && strlen($name) > 5) {
                    $name = substr($name, 0, 5).$this->emit($this->scrub->token('segment', substr($name, 5)));
                }
                $value = $a[3] ?? '';
                if ($value !== '') {
                    $quote = $value[0] === '"' || $value[0] === "'" ? $value[0] : '';
                    $inner = $quote === '' ? $value : substr($value, 1, -1);
                    $value = $quote.$this->emit($this->text($inner)).$quote;
                }

                return $name.($a[2] ?? '').$value;
            }, $tag[3]);

            return $tag[1].$tag[2].$attributes;
        }, $html);
    }

    /**
     * A string value: dotted segments mapped like property names (so a value naming a property
     * maps as the property does), digit-only segments too — in a value they are data, not the
     * indices {@see Scrub::key()} keeps.
     */
    private function string(string $value): string
    {
        return (string) preg_replace_callback('/[^.]+/', fn ($m) => $this->scrub->token('segment', $m[0]), $value);
    }

    /** Free text, whitespace and punctuation kept, each word through the mapping. */
    private function text(string $text): string
    {
        return (string) preg_replace_callback('/[\p{L}\p{N}_]+/u', fn ($w) => $this->scrub->token('word', $w[0]), $text);
    }

    /**
     * A field the protocol types as an object: PHP decodes `{}` to `[]`, which would re-encode
     * as a list the panel rejects, so an empty one goes back out as `{}`.
     */
    private function record(mixed $value): mixed
    {
        return $value === [] ? new stdClass : $value;
    }

    private function emit(string $text): string
    {
        $this->surface[] = $text;

        return $text;
    }

    private function drop(string $where, string $field): void
    {
        $key = "{$where}.{$field}";
        $this->dropped[$key] = ($this->dropped[$key] ?? 0) + 1;
    }
}
