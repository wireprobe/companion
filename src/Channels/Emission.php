<?php

namespace Wireprobe\Companion\Channels;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the channels share: the shared-cache rule, the script-safe encoding, and
 * the exact fragment each channel added to this response — kept on the request,
 * never in a singleton, so it can be taken back at a later checkpoint by
 * removing exactly those bytes (ADR-0011 §3).
 */
final class Emission
{
    public const KEY = '__wireprobe';

    /** Request attribute: the `<script data-wireprobe>` block channel B inserted. */
    public const DOCUMENT_FRAGMENT = 'wireprobe.document';

    /** Request attribute: the payload array channel A appended. */
    public const UPDATE_PAYLOAD = 'wireprobe.update';

    /** A response a shared cache may store: never carries the payload. */
    public static function shareable(Response $response): bool
    {
        return $response->getStatusCode() === 304
            || $response->headers->hasCacheControlDirective('public')
            || $response->headers->hasCacheControlDirective('s-maxage');
    }

    /**
     * JSON that cannot close the `<script>` element it sits in: `<`, `>` and `&`
     * escaped, U+2028/U+2029 escaped by default. Throws on anything unencodable.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function scriptSafe(array $payload): string
    {
        return json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Removes what this request's channels added, if the response now must not carry it. */
    public static function takeBackIfShareable(Request $request, Response $response): void
    {
        if (! self::shareable($response)) {
            return;
        }

        $fragment = $request->attributes->get(self::DOCUMENT_FRAGMENT);
        if (is_string($fragment)) {
            DocumentChannel::remove($response, $fragment);
            $request->attributes->remove(self::DOCUMENT_FRAGMENT);
        }

        $payload = $request->attributes->get(self::UPDATE_PAYLOAD);
        if (is_array($payload)) {
            UpdateChannel::remove($response, $payload);
            $request->attributes->remove(self::UPDATE_PAYLOAD);
        }
    }
}
