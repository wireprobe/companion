<?php

namespace Wireprobe\Companion\Channels;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Throwable;

/**
 * The second shared-cache checkpoint: `RequestHandled` runs after the whole
 * pipeline, where a listener can still change the response (ADR-0011 §3).
 * Registered from `booted()`, after every provider's boot-time listeners.
 */
final class ResponseCheckpoint
{
    public function handle(RequestHandled $event): void
    {
        try {
            Emission::takeBackIfShareable($event->request, $event->response);
        } catch (Throwable) {
            // Never the reason a response fails.
        }
    }
}
