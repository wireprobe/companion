<?php

namespace Wireprobe\Companion\Channels;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Support\BootDiagnostics;
use Wireprobe\Companion\Support\Current;

/**
 * Channel B: a `<script type="application/json" data-wireprobe>` block before the
 * last `</body>` of an HTML document. Prepended to the global middleware from
 * `booted()`, so its post-`$next` code runs after every boot-time middleware
 * and after the session is saved (ADR-0011 §3). It is also channel A's first
 * shared-cache checkpoint.
 */
final class DocumentChannel
{
    public function __construct(
        private readonly Exposure $exposure,
        private readonly PayloadBuilder $builder,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $this->beginRequest($request);

        // Never guarded: an exception from the application is the application's.
        $response = $next($request);

        try {
            if ($response instanceof Response) {
                $this->inject($request, $response);
                Emission::takeBackIfShareable($request, $response);
            }
        } catch (Throwable) {
            // The response goes out as the application produced it.
        }

        return $response;
    }

    /**
     * The request boundary: the outermost middleware is the first code of the
     * pipeline, so the request's state starts empty here (and at Octane's
     * RequestReceived) — nothing of a previous request survives into this one.
     */
    private function beginRequest(Request $request): void
    {
        try {
            Current::resetState();
            $started = $request->server('REQUEST_TIME_FLOAT');
            $now = microtime(true);
            $state = Current::state();
            $state->startedAt = is_numeric($started) && (float) $started <= $now && (float) $started > $now - 3600
                ? (float) $started
                : $now;
            $state->collecting = self::collects($request);
        } catch (Throwable) {
        }
    }

    /**
     * Whether a request can carry a payload, decided before anything runs: a Livewire
     * update and a `wire:navigate` fetch always can; any other request that asks for JSON
     * (a DataTables or API call) cannot — the payload rides only in an HTML document or a
     * Livewire update — so nothing is collected for it.
     */
    public static function collects(Request $request): bool
    {
        return $request->headers->has('X-Livewire')
            || $request->headers->has('X-Livewire-Navigate')
            || ! $request->expectsJson();
    }

    private function inject(Request $request, Response $response): void
    {
        if (! self::isDocument($response) || Emission::shareable($response)) {
            return;
        }

        $content = $response->getContent();
        $at = is_string($content) ? strripos($content, '</body>') : false;
        if (! is_string($content) || $at === false) {
            return;
        }

        if (! Current::container()->make(BootDiagnostics::class)->armed() || ! $this->exposure->allows($request)) {
            return;
        }

        $block = '<script type="application/json" data-wireprobe>'
            .Emission::scriptSafe($this->builder->build('boot', $request))
            ."</script>\n";

        $response->setContent(substr($content, 0, $at).$block.substr($content, $at));
        self::syncLength($response);
        $request->attributes->set(Emission::DOCUMENT_FRAGMENT, $block);
    }

    /** An HTML document — not JSON, streamed, downloaded or redirected. */
    public static function isDocument(Response $response): bool
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        if ($response->isRedirection() || $response->getStatusCode() === 304) {
            return false;
        }

        if (str_contains(strtolower((string) $response->headers->get('Content-Disposition')), 'attachment')) {
            return false;
        }

        return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }

    /** Removes exactly the block this request inserted; false when it is no longer there. */
    public static function remove(Response $response, string $block): bool
    {
        $content = $response->getContent();
        $at = is_string($content) ? strrpos($content, $block) : false;
        if (! is_string($content) || $at === false) {
            return false;
        }

        $response->setContent(substr($content, 0, $at).substr($content, $at + strlen($block)));
        self::syncLength($response);

        return true;
    }

    private static function syncLength(Response $response): void
    {
        if ($response->headers->has('Content-Length')) {
            $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
        }
    }
}
