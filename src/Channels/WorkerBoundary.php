<?php

namespace Wireprobe\Companion\Channels;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Throwable;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Support\Capabilities;

/**
 * Octane's RequestReceived: a request boundary on a long-running worker. The
 * request's state starts empty, and on PHP ≥ 8.2 the process-wide memory peak
 * is reset so the payload's peak is this request's (decision E, the Nightwatch
 * practice). On 8.1 there is no reset, and the payload says so instead.
 */
final class WorkerBoundary
{
    public function __construct(
        private readonly Application $app,
        private readonly Capabilities $capabilities,
    ) {}

    public function handle(object $event): void
    {
        try {
            $this->app->forgetInstance(RequestState::class);

            $reset = $this->capabilities->peakReset();
            if ($reset) {
                memory_reset_peak_usage();
            }

            $request = $event->request ?? null;
            if ($request instanceof Request) {
                $request->attributes->set(PayloadBuilder::WORKER, $reset ? 'reset' : 'no-reset');
            }
        } catch (Throwable) {
        }
    }
}
