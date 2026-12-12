<p>
  <img src="docs/images/wireprobe-lockup-any.svg" alt="Wireprobe" height="66">
</p>

# Wireprobe companion

The server-side half of [Wireprobe](https://github.com/wireprobe/wireprobe), the browser DevTools
extension for Laravel Livewire. The extension works on its own: it reads what a Livewire app
already has in the browser. This package is optional. Installed in a Laravel application, it
measures each Livewire request on the server and hands the result to the extension, which shows
it in the panel's **Server** tab and beside each request.

Free and open source, under the [MIT licence](LICENSE).

- [What it adds](#what-it-adds)
- [Requirements](#requirements)
- [Install](#install)
- [Enabling it](#enabling-it)
- [The gate](#the-gate)
- [What is sent, and what is not](#what-is-sent-and-what-is-not)
- [Limits](#limits)
- [Troubleshooting](#troubleshooting)
- [Reading the numbers](#reading-the-numbers)
- [Releases and compatibility](#releases-and-compatibility)
- [Working on the package](#working-on-the-package)
- [Disclaimer](#disclaimer)

## What it adds

For every page load and every Livewire update, per component:

- **Timings** for each lifecycle phase (mount, hydrate, update, call, render, dehydrate), the
  view's share of render, and the component's total.
- **Queries**, grouped by statement: how many times each ran, how many of those runs were
  identical, total and slowest time, the phase it ran in, and the file and line of your code
  that first issued it. Repeated statements across components are rolled up for the request.
- **Validation** errors: the keys, the messages, and the names of the rules that failed, where
  the request recorded them.
- **Effects**: jobs queued, mail and notifications sent, by class name.
- **Memory**: the component's net change, and the request's peak.

It also reports the exact Livewire, Laravel and PHP versions, which a browser cannot see.

Nothing is stored and nothing is sent anywhere else. The data rides inside the response your
application was already sending to the browser that asked for it.

## Requirements

| | |
|---|---|
| PHP | 8.1 or newer |
| Laravel | 10, 11, 12 or 13 |
| Livewire | 3.4.5 or newer, or 4 |
| Browser | the [Wireprobe extension](https://github.com/wireprobe/wireprobe) |

What each release was tested against is under
[Releases and compatibility](#releases-and-compatibility).

## Install

```bash
composer require --dev wireprobe/companion
```

That is the whole installation on a development machine: the service provider is discovered,
and in the `local` environment the package is on. Load your Livewire app with DevTools open and
the Wireprobe panel's Server tab fills in.

**Why `--dev`.** It is a development tool. A production install made with
`composer install --no-dev` then contains none of it, which is the surest way to keep it out.
The consequence: on such an install `php artisan wireprobe:status` answers
`There are no commands defined in the "wireprobe" namespace.` That message means the package is
not installed there. To use it on a server that installs without dev packages, require it
without `--dev`.

The config file is optional. To publish it:

```bash
php artisan vendor:publish --tag=wireprobe-config
```

## Enabling it

One switch, and it has a default:

| `WIREPROBE_ENABLED` | Result |
|---|---|
| not set | on in the `local` environment, off everywhere else |
| `true` | on in this environment |
| `false` | off in this environment |

`local` means exactly `APP_ENV=local`. A machine called `development`, `dev` or `docker` is not
local: it is off until you enable it, and then it needs [a gate](#the-gate).

`APP_DEBUG` is not consulted. A local machine with debug off still gets the package, and a
production machine with debug left on by accident does not.

The `testing` environment stays off, so your own tests never find a `__wireprobe` key in a
response they assert on.

**`WIREPROBE_ENABLED=false` removes the package from the request.** No listener, no middleware
and no gate check is registered. If you ever suspect the package of damaging a response, this is
the switch.

**Outside `local`, enabled means every request collects.** The package has to listen before it
can know who is asking, because the signed-in user is only known once the session has started.
So on a shared environment every visitor's request pays for the collection, and the gate then
decides who receives the result. Enable it for a debugging session; do not leave it on.

## The gate

Outside `local` the payload is sent only for requests that pass a Laravel authorization gate
named `viewWireprobe`, which your application defines. It is the same pattern as Telescope's
`viewTelescope`, Horizon's `viewHorizon` and Pulse's `viewPulse`:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('viewWireprobe', fn (?User $user = null) => app()->isLocal()
    || in_array($user?->email, ['you@example.com'], true));
```

Outside `local`, no gate means nothing is sent. [The gate](https://wireprobe.dev/docs/companion/gate/) has the rest: when the
payload is sent in each environment, five things that are easy to get wrong, and other recipes.

## What is sent, and what is not

Read [What is sent, and what is not](https://wireprobe.dev/docs/companion/what-is-sent/) before enabling the package anywhere
but your own machine. In short:

- The payload is part of the response to the browser that made the request. The package opens
  no connection, exposes no route and stores nothing.
- **The gate decides who receives the payload, and nearly everything the request did is sent to
  whoever it admits**: statements, the values they ran with, file paths and class names.
- Nothing in the package is a filter that makes the payload safe to show to a visitor. What
  keeps it from visitors is the gate.

## Limits

Measured on real applications, the package adds 0 to 3 % to the server time of an ordinary page
or update, and 5 to 6 % to that of a query-heavy page. A payload over 96 KiB is cut to fit, and
every list has a cap. The figures are in [Limits](https://wireprobe.dev/docs/companion/limits/).

## Troubleshooting

If the Server tab stays empty, run `php artisan wireprobe:status` on the machine that serves the
application. It says whether the package sends anything there, and why.
[Troubleshooting](https://wireprobe.dev/docs/companion/troubleshooting/) lists each answer and what to do about it.

## Reading the numbers

Two guides explain what the panel shows and what each figure does and does not mean:

- [Reading the Queries view](https://wireprobe.dev/guides/livewire-n-plus-one-queries/): statements and their value sets, repeated
  queries and N+1, the phase, where a query came from, withheld rows.
- [Reading the Performance view](https://wireprobe.dev/guides/slow-livewire-components/): the phases, the view inside
  render, memory, and what lies outside the measurement.

## Releases and compatibility

Each release is tested against the versions in its row before it is tagged.

| Release | Contract | PHP | Laravel | Livewire |
|---|---|---|---|---|
| 1.0 | v1 | 8.1 – 8.5 | 10, 11, 12, 13 | 3.4.5, 3.8.13, 4.4.11 |

How to read a row:

- **Tested** means: each Laravel major on its lowest and highest supported PHP, against both
  Livewire majors; freshly generated Laravel applications serving a real page and a real update;
  and Octane workers on FrankenPHP and Swoole.
- **Livewire releases between and after the tested ones** are accepted by Composer and expected
  to work. Everything the package calls in Livewire is checked for at boot. If a release lacks
  one, the collector that needs it is switched off and says so; the rest keeps working.
- **Laravel 10 and 11 and PHP 8.1 are past their upstream end of life.** The rows say the
  package works there. They say nothing about whether those versions are still maintained.
- **Composer and Laravel 10 or 11.** Composer refuses to resolve a new installation or a full
  update of any Laravel 10 or 11 release, because of security advisories that have no fixed
  release on those lines. They are listed in `scripts/grid`, which ignores exactly those for its
  own test rows. This is true of such an application with or without this package. Adding the
  package to an application whose lock file already holds its framework version is not
  affected.

The payload carries a contract version. The extension reads every contract version it has ever
shipped, so an older companion keeps working under a newer extension.

Fixes go to the latest release. Release notes are on the repository's
[Releases](https://github.com/wireprobe/companion/releases) page.

## Working on the package

The host needs no PHP: everything runs in Docker through `scripts/`.

```bash
scripts/check            # install, Pint, PHPStan, Pest on PHP 8.3 — what every commit must pass
scripts/check 8.1        # the same on another PHP version
```

`AGENTS.md` holds the constraints the code is written under and the rest of the commands (the
version grid, the generated-application lanes, the Octane lanes). The payload contract is owned
by the extension's repository and vendored here under `contract/`; it is not edited in this
repository.

Bug reports and pull requests are welcome: [CONTRIBUTING.md](CONTRIBUTING.md) says how to send
one. A security problem is reported as [SECURITY.md](SECURITY.md) describes.

## Disclaimer

Wireprobe is an independent project and an original work. It is not affiliated with Laravel or
Livewire.
