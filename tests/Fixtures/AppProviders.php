<?php

namespace Wireprobe\Companion\Tests\Fixtures;

use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Wireprobe\Companion\Collectors\QueryCollector;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Queries\CredentialTables;
use Wireprobe\Companion\Support\Capabilities;

/** An application middleware that makes a response shared-cacheable on request. */
class MakePublic
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        if ($request->hasHeader('X-Make-Public')) {
            $response->headers->set('Cache-Control', 'public, s-maxage=30');
        }

        return $response;
    }
}

/** An application provider that prepends from its own boot() — after the companion's boot(). */
class AppPrependsMiddleware extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(Kernel::class)->prependMiddleware(MakePublic::class);
    }
}

/** An application provider that changes the response after the pipeline. */
class AppChangesResponseLate extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(RequestHandled::class, function (RequestHandled $event) {
            if ($event->request->hasHeader('X-Make-Public-Late')) {
                $event->response->headers->set('Cache-Control', 'public, max-age=120');
            }
        });
    }
}

/** A builder that fails, for the guard tests. */
class FailingBuilder extends PayloadBuilder
{
    public function build(string $phase, ?Request $request = null): array
    {
        throw new \RuntimeException('the builder failed');
    }
}

/** A builder whose payload cannot be encoded. */
class UnencodableBuilder extends PayloadBuilder
{
    public function build(string $phase, ?Request $request = null): array
    {
        return ['v' => 1, 'id' => 'x', 'phase' => $phase, 'app' => ['env' => "\xB1\x31"]];
    }
}

/** An install whose Livewire has no `before()` helper. */
class NarrowCapabilities extends Capabilities
{
    public function livewireBefore(): bool
    {
        return false;
    }
}

class NoBeforeCapabilities extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Capabilities::class, NarrowCapabilities::class);
    }
}

/** A queued job, to put the queue's table in the request. */
class ProbeJob implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(): void {}
}

/** Lowers the per-request backtrace cap to two. */
class TwoBacktraces extends ServiceProvider
{
    public function register(): void
    {
        $this->app->when(QueryCollector::class)->needs('$backtraceCap')->give(fn () => 2);
    }
}

class ProbeMail extends Mailable
{
    public function build(): static
    {
        return $this->subject('Probe')->html('<p>probe</p>');
    }
}

class ProbeNotification extends Notification
{
    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)->line('probe');
    }
}

/** A channel that delivers nothing: a second channel for one notification. */
class ProbeChannel
{
    public function send(mixed $notifiable, Notification $notification): void {}
}

/** One notification over two channels: Laravel fires NotificationSending once per channel. */
class ProbeTwoChannelNotification extends Notification
{
    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail', ProbeChannel::class];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)->line('probe');
    }
}

/** Credential tables that fail on first use, once: a collector fault in exactly one request. */
class FlakyCredentialTables extends CredentialTables
{
    public static int $failures = 0;

    public function framework(): array
    {
        if (self::$failures > 0) {
            self::$failures--;

            throw new \RuntimeException('injected fault');
        }

        return parent::framework();
    }
}

class FlakyCollectorProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CredentialTables::class, FlakyCredentialTables::class);
    }
}

/** Lowers the per-request shapes cap to three. */
class ThreeShapes extends ServiceProvider
{
    public function register(): void
    {
        $this->app->when(QueryCollector::class)->needs('$shapeCap')->give(fn () => 3);
    }
}

/** An install whose registration fails at boot. */
class BrokenCapabilities extends Capabilities
{
    public function livewireListen(): bool
    {
        throw new \RuntimeException('injected boot fault');
    }
}

/** A capability check that throws after the update listener's place in the old order: mid-registration. */
class LateBrokenCapabilities extends Capabilities
{
    public function livewireBefore(): bool
    {
        throw new \RuntimeException('injected late boot fault');
    }
}

class LateBrokenBootProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Capabilities::class, LateBrokenCapabilities::class);
    }
}

class BrokenBootProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Capabilities::class, BrokenCapabilities::class);
    }
}
