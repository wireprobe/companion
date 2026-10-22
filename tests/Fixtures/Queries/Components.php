<?php

namespace Wireprobe\Companion\Tests\Fixtures\Queries;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Component;
use Wireprobe\Companion\Tests\Fixtures\ProbeJob;
use Wireprobe\Companion\Tests\Fixtures\ProbeMail;
use Wireprobe\Companion\Tests\Fixtures\ProbeNotification;
use Wireprobe\Companion\Tests\Fixtures\ProbeTwoChannelNotification;

/** A parent: a repeated identical lookup in mount, a query built in render(), a lazy load in its template, five children. */
class Fleet extends Component
{
    public function mount(): void
    {
        foreach (range(1, 3) as $i) {
            DB::table('settings')->where('key', 'locale')->value('value');
        }
    }

    public function render(): View
    {
        return view('fixtures::fleet', ['ships' => Ship::query()->orderBy('id')->get()]); // @phpstan-ignore argument.type
    }
}

/** A child: loads its own ship (an N+1 across components) and repeats one identical lookup. */
class ShipCard extends Component
{
    public string $name = '';

    public function mount(int $shipId): void
    {
        $this->name = (string) Ship::query()->find($shipId)?->name;
        DB::table('settings')->where('key', 'theme')->value('value');
    }

    public function render(): string
    {
        return '<span>{{ $name }}</span>';
    }
}

/** Updates and actions, each with its own query pattern. */
class Dock extends Component
{
    public Ship $ship;

    public string $filter = '';

    public function mount(int $shipId = 1): void
    {
        $this->ship = Ship::query()->findOrFail($shipId);
    }

    public function updatedFilter(): void
    {
        Crew::query()->where('name', 'like', "%{$this->filter}%")->count();
    }

    /** An N+1, a raw statement with an inlined string, fifty values of one shape. */
    public function audit(): void
    {
        foreach (Ship::query()->orderBy('id')->get() as $ship) {
            $ship->crews()->count();
        }
        foreach (['Aurora', 'Borealis', 'Aurora'] as $name) {
            DB::select("select * from ships where name = '".$name."'");
        }
        foreach (range(1, 50) as $id) {
            DB::table('crews')->where('id', $id)->exists();
        }
    }

    /** Framework credential tables: the cache and the queue, on the database drivers. */
    public function provision(): void
    {
        Cache::put('fixture-key', 'value', 60);
        ProbeJob::dispatch();
    }

    /** An application's own table, named in withheld_tables. */
    public function keys(): void
    {
        DB::table('api_keys')->where('owner', 'ops')->value('secret');
        DB::table('ships')->join('api_keys', 'api_keys.owner', '=', 'ships.name')->count();
        DB::table('ships')->whereIn('name', DB::table('api_keys')->select('owner'))->count();
        DB::select("select * from api_keys where secret = 'sk-test'");
        DB::table('posts')->where('id', 1)->value('token');
    }

    /** Credential columns: a remember-me login and a logout write the remember token. */
    public function login(): void
    {
        Auth::login(User::query()->firstOrFail(), true);
        Auth::logout();
    }

    /** A registration writes the password hash. */
    public function register(): void
    {
        User::query()->create(['name' => 'New', 'email' => 'new@example.test', 'password' => 'hashed']);
        User::query()->where('email', 'new@example.test')->first();
    }

    public function render(): string
    {
        return '<div>{{ $ship->name }} {{ $filter }}</div>';
    }
}

/** A component whose template is an inline string: Livewire compiles it from storage. */
class InlineCrew extends Component
{
    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @foreach (\Wireprobe\Companion\Tests\Fixtures\Queries\Ship::query()->limit(2)->get() as $ship)
                    <span>{{ $ship->crews->count() }}</span>
                @endforeach
            </div>
            BLADE;
    }
}

/** Validation: a failed validate(), an error added by hand, and errors restored on the next commit. */
class ContactForm extends Component
{
    public string $email = '';

    public string $name = '';

    public function submit(): void
    {
        $this->validate(['email' => 'required|email', 'name' => 'required']);
    }

    public function flag(): void
    {
        $this->addError('email', 'Flagged by hand.');
    }

    public function render(): string
    {
        return '<div>{{ $email }}</div>';
    }
}

/** Effects: a queued job, a mail and a notification. */
class Outbox extends Component
{
    public function send(): void
    {
        ProbeJob::dispatch()->onQueue('mail');
        Mail::to('crew@example.test')->send(new ProbeMail);
        Notification::route('mail', 'crew@example.test')->notify(new ProbeNotification);
    }

    /** One notification over two channels, one of them mail. */
    public function sendTwoChannels(): void
    {
        Notification::route('mail', 'crew@example.test')->notify(new ProbeTwoChannelNotification);
    }

    /** One notification to two recipients: two sends. */
    public function sendTwoRecipients(): void
    {
        Notification::send([
            Notification::route('mail', 'crew@example.test'),
            Notification::route('mail', 'bosun@example.test'),
        ], new ProbeNotification);
    }

    /** A job sent to its connection's default queue: the event names no queue. */
    public function sendDefault(): void
    {
        ProbeJob::dispatch();
    }

    public function render(): string
    {
        return '<div>outbox</div>';
    }
}

/** Each cap, made to fire. */
class Overflow extends Component
{
    /** A hundred distinct shapes: a raw statement per inlined number (decision 14's gap). */
    public function shapes(): void
    {
        foreach (range(1, 100) as $i) {
            DB::select("select {$i} as n");
        }
    }

    /** Two thousand distinct shapes: the shapes and backtrace caps bound the cost. */
    public function manyShapes(): void
    {
        foreach (range(1, 2000) as $i) {
            DB::select("select {$i} as n");
        }
    }

    /** Sixty shapes of twenty long values each: far past the payload's size cap. */
    public function bulk(): void
    {
        foreach (range(1, 60) as $i) {
            foreach (range(1, 20) as $j) {
                DB::select("select ? as v{$i}", [str_repeat(chr(64 + $j), 380).$i]);
            }
        }
    }

    /** One binding past its character cap. */
    /** Two values that share their first 400 characters: two variants, never one. */
    public function sharedPrefix(): void
    {
        DB::select('select ? as v', [str_repeat('a', 400).'1']);
        DB::select('select ? as v', [str_repeat('a', 400).'2']);
    }

    /** Two hundred distinct 16 KiB statements of one shape: the scan cache must stay bounded. */
    public function longDistinct(): void
    {
        $filler = str_repeat('x', 16 * 1024);
        foreach (range(1, 200) as $i) {
            DB::select("select '{$filler}{$i}' as v");
        }
    }

    /** Twenty values once each, then one value thirty times: the repeated one must be listed first. */
    public function lateRepeat(): void
    {
        foreach (range(1, 20) as $i) {
            DB::select('select ? as v', ["once {$i}"]);
        }
        foreach (range(1, 30) as $_) {
            DB::select('select ? as v', ['often']);
        }
    }

    public function longValue(): void
    {
        DB::select('select ? as v', [str_repeat('x', 1000)]);
    }

    public function mails(): void
    {
        foreach (range(1, 45) as $i) {
            Mail::to('crew@example.test')->send(new ProbeMail);
        }
    }

    public function errors(): void
    {
        foreach (range(1, 45) as $i) {
            $this->addError("field{$i}", "Error {$i}.");
        }
        $this->addError('long', str_repeat('m', 2000));
    }

    public function render(): string
    {
        return '<div>overflow</div>';
    }
}

/** Ninety children: past the components cap. */
class Crowd extends Component
{
    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @foreach (range(1, 90) as $i)
                    <livewire:fixture-dot :key="'dot-'.$i" />
                @endforeach
            </div>
            BLADE;
    }
}

class Dot extends Component
{
    public function render(): string
    {
        return '<i>.</i>';
    }
}
