<?php

namespace Wireprobe\Companion\Tests\Tools;

use RuntimeException;

/**
 * Scrubs captured payloads before they leave this machine (M6.3 brief, decision E).
 *
 * Values and identifiers are replaced by synthetic strings of the same length and
 * the same character classes (a letter stays a letter, a digit a digit, punctuation
 * stays as it is). One mapping covers the whole set, per category, so a table keeps
 * one name everywhere and two equal `sql` strings stay equal — the `across` block
 * matches rows by `sql`. Counts, timings, sizes, depths, nesting, phases and
 * `withheld` kinds are kept exactly.
 *
 * Kept as they are, because they describe the framework rather than the application:
 * SQL keywords and common functions, Laravel's conventional directory names in
 * `origin` paths, Laravel's built-in validation rule names, framework versions,
 * the environment name, and Livewire's random component ids.
 */
final class Scrub
{
    private const SQL_WORDS = [
        'select', 'from', 'where', 'and', 'or', 'not', 'null', 'is', 'in', 'exists', 'insert', 'into',
        'values', 'update', 'set', 'delete', 'join', 'left', 'right', 'inner', 'outer', 'cross', 'on',
        'as', 'order', 'by', 'group', 'having', 'limit', 'offset', 'asc', 'desc', 'distinct', 'count',
        'sum', 'avg', 'min', 'max', 'case', 'when', 'then', 'else', 'end', 'like', 'ilike', 'between',
        'union', 'all', 'any', 'coalesce', 'ifnull', 'lower', 'upper', 'true', 'false', 'default',
        'returning', 'with', 'recursive', 'cast', 'date', 'now', 'concat', 'replace', 'ignore',
        'duplicate', 'key', 'conflict', 'do', 'nothing', 'for', 'share', 'lock', 'mode', 'skip',
        'locked', 'nulls', 'first', 'last', 'json_extract', 'json_unquote', 'length', 'round', 'abs',
        'year', 'month', 'day', 'interval', 'current_timestamp', 'exists', 'over', 'partition',
        'row_number', 'begin', 'commit', 'rollback', 'savepoint', 'release', 'pragma', 'table',
        'create', 'drop', 'alter', 'index', 'if', 'primary', 'foreign', 'references', 'unique',
        'integer', 'varchar', 'text', 'boolean', 'timestamp', 'collate', 'binary', 'escape', 'using',
    ];

    private const PATH_WORDS = [
        'app', 'App', 'resources', 'views', 'livewire', 'Livewire', 'Http', 'Controllers', 'Middleware',
        'Models', 'components', 'Components', 'routes', 'database', 'vendor', 'storage', 'framework',
        'config', 'Providers', 'Jobs', 'Mail', 'Notifications', 'Actions', 'Concerns', 'Traits',
        'Policies', 'Observers', 'Console', 'Commands', 'Rules', 'Services', 'View', 'layouts',
        'pages', 'partials', 'Forms', 'Traits', 'Support', 'Events', 'Listeners', 'Enums', 'web.php',
    ];

    private const RULES = [
        'Accepted', 'AcceptedIf', 'ActiveUrl', 'After', 'AfterOrEqual', 'Alpha', 'AlphaDash', 'AlphaNum',
        'Array', 'Ascii', 'Before', 'BeforeOrEqual', 'Between', 'Boolean', 'Confirmed', 'CurrentPassword',
        'Date', 'DateEquals', 'DateFormat', 'Decimal', 'Declined', 'DeclinedIf', 'Different', 'Digits',
        'DigitsBetween', 'Dimensions', 'Distinct', 'DoesntStartWith', 'DoesntEndWith', 'Email', 'EndsWith',
        'Enum', 'Exists', 'Extensions', 'File', 'Filled', 'Gt', 'Gte', 'Image', 'In', 'InArray', 'Integer',
        'Ip', 'Json', 'Lt', 'Lte', 'Lowercase', 'MacAddress', 'Max', 'MaxDigits', 'Mimes', 'Mimetypes',
        'Min', 'MinDigits', 'Missing', 'MissingIf', 'MultipleOf', 'NotIn', 'NotRegex', 'Nullable',
        'Numeric', 'Password', 'Present', 'PresentIf', 'Prohibited', 'ProhibitedIf', 'Regex', 'Required',
        'RequiredIf', 'RequiredUnless', 'RequiredWith', 'RequiredWithAll', 'RequiredWithout',
        'RequiredWithoutAll', 'Same', 'Size', 'StartsWith', 'String', 'Timezone', 'Unique', 'Uppercase',
        'Url', 'Ulid', 'Uuid',
    ];

    /** @var array<string, array<string, string>> category => original => synthetic */
    private array $forward = [];

    /** @var array<string, array<string, true>> category => synthetic => taken */
    private array $taken = [];

    /** @var array<string, true> originals that must not appear in the output */
    private array $originals = [];

    private string $salt;

    /** @var array<string, true> */
    private array $sqlWords;

    /** @var array<string, true> */
    private array $pathWords;

    /** @var array<string, true> */
    private array $rules;

    public function __construct(?string $salt = null)
    {
        $this->salt = $salt ?? random_bytes(32);
        $this->sqlWords = array_fill_keys(self::SQL_WORDS, true);
        $this->pathWords = array_fill_keys(self::PATH_WORDS, true);
        $this->rules = array_fill_keys(self::RULES, true);
    }

    /**
     * One captured file, `{meta, payload}`.
     *
     * @param  array<string, mixed>  $capture
     * @return array<string, mixed>
     */
    public function capture(array $capture): array
    {
        if (isset($capture['meta']) && is_array($capture['meta'])) {
            if (is_string($capture['meta']['path'] ?? null)) {
                $capture['meta']['path'] = $this->path($capture['meta']['path']);
            }
            // A route name, dotted: `invoicing.invoices.index`.
            if (is_string($capture['meta']['route'] ?? null)) {
                $capture['meta']['route'] = $this->name($capture['meta']['route']);
            }
        }
        if (isset($capture['payload']) && is_array($capture['payload'])) {
            $capture['payload'] = $this->payload($capture['payload']);
        }

        return $capture;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function payload(array $payload): array
    {
        foreach (['queries'] as $key) {
            if (is_array($payload[$key] ?? null)) {
                $payload[$key] = array_map(fn ($row) => $this->row($row), $payload[$key]);
            }
        }
        if (is_array($payload['request']['queries']['across'] ?? null)) {
            $payload['request']['queries']['across'] = array_map(function ($entry) {
                if (is_string($entry['sql'] ?? null)) {
                    $entry['sql'] = $this->sql($entry['sql'], false);
                }
                if (is_string($entry['table'] ?? null)) {
                    $entry['table'] = $this->map('identifier', $entry['table']);
                }

                return $entry;
            }, $payload['request']['queries']['across']);
        }
        if (is_array($payload['components'] ?? null)) {
            $payload['components'] = array_map(fn ($c) => $this->component($c), $payload['components']);
        }
        if (is_array($payload['notes'] ?? null)) {
            $payload['notes'] = array_map(function ($note) {
                // The one reason that interpolates application input.
                if (($note['code'] ?? null) === 'withheld_table_invalid' && is_string($note['reason'] ?? null)) {
                    $note['reason'] = preg_replace_callback('/(: )(.*)$/s', fn ($m) => $m[1].$this->map('value', $m[2]), $note['reason']);
                }

                return $note;
            }, $payload['notes']);
        }

        return $payload;
    }

    /**
     * Every original string this instance replaced, for the leak check.
     *
     * @return list<string>
     */
    public function originals(): array
    {
        return array_map('strval', array_keys($this->originals));
    }

    /**
     * How many replaced originals still occur in the scrubbed fields of the output —
     * a count, never the values. Compared token by token (letters, digits and `_`),
     * tokens of four characters or more that hold a letter and are not kept words:
     * shorter or all-digit tokens cannot be told apart from coincidence.
     *
     * @param  list<array<string, mixed>>  $captures  scrubbed output
     */
    public function leaks(array $captures): int
    {
        $out = [];
        foreach ($captures as $capture) {
            foreach ($this->surface($capture) as $text) {
                foreach ($this->tokens($text) as $token) {
                    $out[$token] = true;
                }
            }
        }
        $leaked = [];
        foreach (array_keys($this->originals) as $original) {
            foreach ($this->tokens($original) as $token) {
                if (isset($out[$token])) {
                    $leaked[$original] = true;
                }
            }
        }

        return count($leaked);
    }

    /**
     * The leak check over strings gathered elsewhere (the frame scrub's scrubbed fields).
     *
     * @param  list<string>  $strings  scrubbed output
     */
    public function leaksIn(array $strings): int
    {
        $out = [];
        foreach ($strings as $text) {
            foreach ($this->tokens($text) as $token) {
                $out[$token] = true;
            }
        }
        $leaked = 0;
        foreach (array_keys($this->originals) as $original) {
            foreach ($this->tokens((string) $original) as $token) {
                if (isset($out[$token])) {
                    $leaked++;
                    break;
                }
            }
        }

        return $leaked;
    }

    /**
     * The scrubbed strings of a scrubbed payload, for a leak check run elsewhere.
     *
     * @param  array<string, mixed>  $payload  scrubbed
     * @return list<string>
     */
    public function payloadSurface(array $payload): array
    {
        return $this->surface($payload);
    }

    /** One value of a category, through the run's mapping (the frame scrub's entry point). */
    public function token(string $category, string $original): string
    {
        return $this->map($category, $original);
    }

    /** A number: digits mapped, sign, point and type kept; a single digit kept. */
    public function number(int|float $value): int|float
    {
        $text = (string) json_encode($value);
        if (strlen(ltrim($text, '-')) < 2 || ! is_finite((float) $value) || stripos($text, 'e') !== false) {
            return $value;
        }
        $mapped = json_decode($this->map('number', $text));

        return is_float($value) ? (float) $mapped : (int) $mapped;
    }

    /**
     * The strings of the fields the scrub replaces, as they stand in the output.
     *
     * @return list<string>
     */
    private function surface(mixed $node, ?string $key = null): array
    {
        $kept = ['v', 'id', 'parent', 'phase', 'companion', 'app', 'code', 'type', 'withheld',
            'captured_at', 'channel', 'method', 'label', 'what', 'source', 'state'];
        if ($key !== null && in_array($key, $kept, true)) {
            return [];
        }
        if (is_string($node)) {
            return [$node];
        }
        if (! is_array($node)) {
            return [];
        }
        // A note's reason is the companion's own text, except where it quotes the app.
        if (isset($node['code'], $node['reason']) && $node['code'] !== 'withheld_table_invalid') {
            unset($node['reason']);
        }
        $strings = [];
        foreach ($node as $k => $child) {
            array_push($strings, ...$this->surface($child, is_string($k) ? $k : null));
        }

        return $strings;
    }

    /** @return list<string> */
    private function tokens(string $text): array
    {
        $tokens = [];
        foreach (preg_split('/[^\p{L}\p{N}_]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if (mb_strlen($token) < 4 || ! preg_match('/\p{L}/u', $token)) {
                continue;
            }
            if (isset($this->sqlWords[strtolower($token)]) || isset($this->pathWords[$token]) || isset($this->rules[$token])) {
                continue;
            }
            $tokens[] = $token;
        }

        return $tokens;
    }

    /**
     * @param  array<string, mixed>  $component
     * @return array<string, mixed>
     */
    private function component(array $component): array
    {
        if (is_string($component['name'] ?? null)) {
            $component['name'] = $this->name($component['name']);
        }
        if (is_array($component['queries'] ?? null)) {
            $component['queries'] = array_map(fn ($row) => $this->row($row), $component['queries']);
        }
        if (is_array($component['validation'] ?? null)) {
            $component['validation'] = array_map(function ($entry) {
                if (is_string($entry['key'] ?? null)) {
                    $entry['key'] = $this->key($entry['key']);
                }
                if (is_array($entry['messages'] ?? null)) {
                    $entry['messages'] = array_map(fn ($m) => is_string($m) ? $this->map('message', $m) : $m, $entry['messages']);
                }
                if (is_array($entry['rules'] ?? null)) {
                    $entry['rules'] = array_map(fn ($r) => is_string($r) && ! isset($this->rules[$r]) ? $this->name($r) : $r, $entry['rules']);
                }

                return $entry;
            }, $component['validation']);
        }
        if (is_array($component['effects'] ?? null)) {
            $component['effects'] = array_map(function ($effect) {
                if (is_string($effect['name'] ?? null)) {
                    $effect['name'] = $this->name($effect['name']);
                }
                if (is_string($effect['queue'] ?? null)) {
                    $effect['queue'] = $this->map('identifier', $effect['queue']);
                }

                return $effect;
            }, $component['effects']);
        }

        return $component;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function row(array $row): array
    {
        if (is_string($row['sql'] ?? null)) {
            $row['sql'] = $this->sql($row['sql'], false);
        }
        foreach (['table', 'column', 'connection'] as $key) {
            if (is_string($row[$key] ?? null)) {
                $row[$key] = $this->map('identifier', $row[$key]);
            }
        }
        if (is_string($row['origin']['file'] ?? null)) {
            $row['origin']['file'] = $this->path($row['origin']['file']);
        }
        if (is_array($row['variants'] ?? null)) {
            $row['variants'] = array_map(function ($variant) {
                if (is_array($variant['bindings'] ?? null)) {
                    $variant['bindings'] = array_map(fn ($b) => $this->binding($b), $variant['bindings']);
                }
                if (is_string($variant['sample'] ?? null)) {
                    $variant['sample'] = $this->sql($variant['sample'], true);
                }

                return $variant;
            }, $row['variants']);
        }

        return $row;
    }

    private function binding(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->map('value', $value);
        }
        if (is_int($value) || is_float($value)) {
            $text = $this->map('number', (string) json_encode($value));

            return json_decode($text);
        }

        return $value;
    }

    /**
     * SQL: keywords, operators, placeholders and quoting kept; identifiers mapped as
     * identifiers; quoted string contents and numbers mapped as values. `sample` is
     * the one place values are inlined, so it is the same function.
     */
    public function sql(string $sql, bool $sample): string
    {
        // `limit 1` versus `limit 50` is what the statement does, not a value: kept.
        $pattern = '/\b(?i:limit|offset|top)\s+\d+(?:\s*,\s*\d+)?|\$\d+|\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|`(?:[^`]|``)*`|\[[^\]]*\]|\b\d+(?:\.\d+)?\b|\b[A-Za-z_][A-Za-z0-9_$]*\b/';

        return (string) preg_replace_callback($pattern, function (array $m): string {
            $token = $m[0];
            $first = $token[0];
            if ($first === '$' || preg_match('/^(?i:limit|offset|top)\s/', $token)) {
                return $token;
            }
            if ($first === "'") {
                $inner = substr($token, 1, -1);

                return "'".($inner === '' ? '' : $this->map('value', $inner))."'";
            }
            if ($first === '"' || $first === '`' || $first === '[') {
                $close = $first === '[' ? ']' : $first;

                return $first.$this->map('identifier', substr($token, 1, -1)).$close;
            }
            if (ctype_digit($first)) {
                return $this->map('number', $token);
            }
            if (isset($this->sqlWords[strtolower($token)])) {
                return $token;
            }

            return $this->map('identifier', $token);
        }, $sql);
    }

    /** A project-relative path: conventional directory names and file suffixes kept. */
    public function path(string $path): string
    {
        $parts = explode('/', $path);
        foreach ($parts as $i => $part) {
            if ($part === '' || isset($this->pathWords[$part]) || ctype_digit($part)) {
                continue;
            }
            $suffix = '';
            foreach (['.blade.php', '.php'] as $ext) {
                if (str_ends_with($part, $ext) && strlen($part) > strlen($ext)) {
                    $suffix = $ext;
                    break;
                }
            }
            $stem = substr($part, 0, strlen($part) - strlen($suffix));
            $parts[$i] = (str_starts_with($stem, '{') ? $stem : $this->map('segment', $stem)).$suffix;
        }

        return implode('/', $parts);
    }

    /** A component, class or rule name: segments split on `.`, `\` and `:`. */
    public function name(string $name): string
    {
        return (string) preg_replace_callback('/[^.\\\\:]+/', fn ($m) => isset($this->pathWords[$m[0]]) ? $m[0] : $this->map('segment', $m[0]), $name);
    }

    /** A validation key: dotted segments, numeric indices and `*` kept. */
    public function key(string $key): string
    {
        return (string) preg_replace_callback('/[^.]+/', fn ($m) => ctype_digit($m[0]) || $m[0] === '*' ? $m[0] : $this->map('segment', $m[0]), $key);
    }

    private function map(string $category, string $original): string
    {
        if (isset($this->forward[$category][$original])) {
            return $this->forward[$category][$original];
        }
        $free = false;
        for ($attempt = 0; $attempt < 4096; $attempt++) {
            $synthetic = $this->synthesize($category, $original, $attempt);
            if (! isset($this->taken[$category][$synthetic]) && ($synthetic !== $original || ! $this->replaceable($original))) {
                $free = true;
                break;
            }
        }
        if (! $free) {
            // A short number has few values of its length (two digits: 90). Past that,
            // two numbers may share one; an identifier or a string never may, because
            // a shared name would make two different statements equal.
            if ($category !== 'number') {
                throw new RuntimeException("no free synthetic value for a {$category} of length ".strlen($original));
            }
            $synthetic = $this->synthesize($category, $original, 0);
        }
        $this->forward[$category][$original] = $synthetic;
        $this->taken[$category][$synthetic] = true;
        if ($this->replaceable($original)) {
            $this->originals[$original] = true;
        }

        return $synthetic;
    }

    /** Whether a string has any character the scrub replaces. */
    private function replaceable(string $text): bool
    {
        return preg_match('/[\p{L}\p{N}]/u', $text) === 1;
    }

    /** Same length in characters, same character class, seeded by the run's salt. */
    private function synthesize(string $category, string $original, int $attempt): string
    {
        $chars = mb_str_split($original);
        $stream = '';
        $counter = 0;
        $out = '';
        foreach ($chars as $i => $char) {
            if (strlen($stream) < 2) {
                $stream .= hash_hmac('sha256', "{$category}\0{$attempt}\0{$counter}\0{$original}", $this->salt, true);
                $counter++;
            }
            $byte = ord($stream[0]) << 8 | ord($stream[1]);
            $stream = substr($stream, 2);
            if (preg_match('/\p{Lu}/u', $char)) {
                $out .= chr(65 + $byte % 26);
            } elseif (preg_match('/\p{L}/u', $char)) {
                $out .= chr(97 + $byte % 26);
            } elseif (preg_match('/\p{N}/u', $char)) {
                // A leading zero would change how a number reads; keep the first digit non-zero.
                $out .= (string) ($i === 0 && count($chars) > 1 ? 1 + $byte % 9 : $byte % 10);
            } else {
                $out .= $char;
            }
        }

        return $out;
    }
}
