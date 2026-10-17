<?php

namespace Wireprobe\Companion\Channels;

use Closure;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Support\BootDiagnostics;
use Wireprobe\Companion\Support\Current;

/**
 * Channel A: the payload rides the Livewire update response under `__wireprobe`,
 * appended **last** — the extension measures its size from there (M6.1 handoff
 * 3). Livewire's `response` finisher replaces the payload it returns (finding 1).
 */
final class UpdateChannel
{
    // Registered once at boot; resolves what it uses per call from the request's
    // own container (Support\Current), so nothing request-time is captured.

    /** The `response` listener: variadic, and it only hands back a guarded finisher. */
    public function listener(): Closure
    {
        return fn (mixed ...$args) => fn (mixed $payload = null, mixed ...$rest) => $this->finish($payload);
    }

    /** Returns the payload with ours appended, or exactly what it was given. */
    public function finish(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        try {
            $container = Current::container();
            $request = $container->make('request');
            if (! $container->make(BootDiagnostics::class)->armed() || ! $container->make(Exposure::class)->allows($request)) {
                return $payload;
            }

            $ours = $container->make(PayloadBuilder::class)->build('update', $request);
            // Livewire encodes the whole response later; an unencodable payload
            // would fail the update itself, so it is proven encodable here.
            json_encode($ours, JSON_THROW_ON_ERROR);

            $result = $payload;
            unset($result[Emission::KEY]);
            $result[Emission::KEY] = $ours;
            $request->attributes->set(Emission::UPDATE_PAYLOAD, $ours);

            return $result;
        } catch (Throwable) {
            return $payload;
        }
    }

    /**
     * Takes our key back out of an encoded update response by removing exactly
     * the bytes it became — `,"__wireprobe":…` before the closing brace — never by
     * re-parsing the body. Returns false when those bytes are not there.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function remove(Response $response, array $payload): bool
    {
        if (! $response instanceof JsonResponse) {
            return false;
        }

        $content = $response->getContent();
        $encoded = json_encode($payload, $response->getEncodingOptions());
        if (! is_string($content) || ! is_string($encoded)) {
            return false;
        }

        $tail = ',"'.Emission::KEY.'":'.$encoded.'}';
        if (! str_ends_with($content, $tail)) {
            return false;
        }

        $response->setContent(substr($content, 0, -strlen($tail)).'}');
        if ($response->headers->has('Content-Length')) {
            $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
        }

        return true;
    }
}
