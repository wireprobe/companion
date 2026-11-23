<p>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/wireprobe-lockup-dark.svg">
    <img src="docs/images/wireprobe-lockup.svg" alt="Wireprobe" height="44">
  </picture>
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
- [The name](#the-name)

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

The config file is optional. Publish it only if you want to list
[withheld tables](#withheld-tables):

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
`viewTelescope`, Horizon's `viewHorizon` and Pulse's `viewPulse`.

| Environment | The payload is sent when |
|---|---|
| `local` | the package is enabled. If a gate is defined, it is honored; if none is, every request |
| any other, `production` included | `WIREPROBE_ENABLED=true`, **and** a gate is defined, **and** it passes for this request |

Outside `local`, no gate means nothing is sent. There is no other switch for production: the
environment, `WIREPROBE_ENABLED` and the gate are the whole of it.

Define the gate in a service provider's `boot()` method. This is the recipe to start from:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('viewWireprobe', fn (?User $user = null) => app()->isLocal()
    || in_array($user?->email, ['you@example.com'], true));
```

Five things about it that are easy to get wrong:

1. **Keep the parameter nullable.** Laravel never calls a gate for a guest unless its first
   parameter allows `null`. With `fn (User $user)` every page without a signed-in user is denied
   before your closure runs, the login page first.
2. **A defined gate applies in `local` too.** This differs from Telescope, which skips its gate
   in `local`. The reason: if you write a gate believing it protects a development machine you
   expose through a tunnel, it should. That is what `app()->isLocal() ||` is for in the recipe:
   it admits every local request. Delete that clause to restrict local as well.
3. **The gate sees the default guard's user.** A developer signed in through another guard is
   `null` to the gate, unless your closure asks that guard itself.
4. **`Gate::before` hooks apply.** If your application lets super-admins pass every ability,
   they pass `viewWireprobe` as well, in production too.
5. **A gate that throws denies**, silently.

Other recipes. The gate can read the request, so it does not have to be about a user:

```php
// By address
Gate::define('viewWireprobe', fn (?User $user = null) => in_array(
    request()->ip(), ['203.0.113.7'], true
));

// A development machine that is not called "local"
Gate::define('viewWireprobe', fn (?User $user = null) => app()->environment('development'));
```

The gate is asked once per request.

## What is sent, and what is not

Read this section before enabling the package anywhere but your own machine. The order matters:
**the gate decides who receives the payload; a fixed list then withholds framework secrets;
everything else is sent to whoever the gate admits.** Nothing below is a filter that makes the
payload safe to show to a visitor. What keeps it from visitors is the gate.

### Where it goes

- In a **Livewire update**, as a `__wireprobe` key at the end of the JSON response.
- In a **full page load**, as a `<script type="application/json" data-wireprobe>` block before
  `</body>`.

Both are part of the response to the browser that made the request. The package opens no
connection, exposes no route, and writes nothing to disk, the database, the cache or the log.

It is never added to a response a shared cache may store (`Cache-Control: public` or `s-maxage`,
or a 304), because a CDN would hand one developer's payload to every later visitor. If a later
middleware makes the response cacheable, the payload is taken back out. The package never
changes your cache headers.

### What it carries

- The package's version and the payload contract's version.
- Livewire, Laravel and PHP versions, the environment's name, and whether `APP_DEBUG` is on
  (reported; nothing depends on it).
- The request's duration, query count and time, and peak memory.
- Per component: id, name and parent; timings; net memory change; query rows; validation
  errors; effects.
- A query row: the statement with its values replaced by placeholders, the connection's name,
  counts, times, the phase, the first place in your code that issued it (a project-relative
  path and line), and for each distinct set of values it ran with, **those values** (the
  bindings).
- Notes: anything the package cut, skipped or could not measure, and why.

### Six rules you can check by reading the source

1. **No collector reads the session, the request's input, its headers, its cookies or the
   signed-in user.** The package reads four things from the request, all in `src/Channels` and
   `src/Exposure`, and records none of them: whether this is a Livewire request and whether it
   asks for JSON (to decide whether to collect at all), when the request started, and the
   default guard's user, which is handed to your gate. What reaches the payload from a visitor's
   input is what your own code put into a query or a validation message.
2. **Measurements are never withheld.** Counts, times and memory are exact on every row,
   including rows whose values are withheld and payloads that were cut to fit.
3. **A source location is project-relative or absent.** Never an absolute path, never a path
   outside the project, never a compiled view's path.
4. **Effects carry a type and a class name**, plus the queue's name for a job. Never a job's
   payload, a mail's body or a recipient.
5. **Validation carries keys, Laravel's own messages, and rule names** where this request's
   validator recorded them. Rule parameters are not sent and the submitted input is never read.
   One thing to know: six rules write the *other*
   field's submitted value into their message (`accepted_if`, `declined_if`, `missing_if`,
   `present_if`, `required_if`, `prohibited_if`), as in "The reason field is required when
   status is cancelled". The message is Laravel's and is sent as it is.
6. **Framework credentials are withheld, always.** See the next heading.

### Withheld tables

Some query values are secrets the framework itself keeps away from page JavaScript: a session
id, a queued job's serialized payload, a password-reset token. A query that touches one of these
tables is still listed, with its count and its timing, and its values are not sent. The panel
shows the row as *withheld by the companion*.

The list is closed and comes from the framework, never from a column that looks sensitive:

- sessions, the cache and its locks, jobs, failed jobs, job batches, password-reset tokens,
  database notifications, Sanctum's and Passport's token and client tables;
- under whatever names your configuration gives them (`SESSION_TABLE`, `DB_CACHE_TABLE` and the
  rest), in addition to the default names;
- and any statement that names the **remember-token or password column** of your users table.
  The users table itself is not withheld, so a registration insert is listed with its timing and
  without its values.

No configuration can shorten that list. You can add to it:

```php
// config/wireprobe.php
'withheld_tables' => ['patients', 'payment_methods'],
```

The panel shows those rows as *withheld by application rule*.

What withholding does, precisely:

- It happens **on the server, before the response is built**. A withheld value is not in the
  payload, so it is not in the browser's Network tab either.
- It applies to **queries only**. A table's name in this list does not filter anything else.
- A statement is matched if it references the table anywhere: `from`, `join`, `into`, `update`
  or a subquery. A false match withholds a harmless row; it never sends a withheld one.
- If a statement on a withheld table contains a literal value in its text, the statement text is
  withheld as well, because the literal could be the value itself. Its count stays exact.

**Mask values is a different thing.** The panel's *Mask values* switch hides values on your
screen, for a screen share or a screenshot. It changes what is drawn, not what was sent: the
values are still in the Network tab and available to the page's console. It is not a security
boundary.

### What none of this covers

- **Values written into raw SQL.** Queries built with the query builder or Eloquent send their
  values as bindings. A raw statement with values written into its text sends that text. Quoted
  strings are replaced by placeholders when statements are grouped, but numbers are not, and the
  statement as it ran is shown beside the grouped form.
- **What a statement says by itself.** Even with every value removed, SQL names your tables and
  columns, timings describe your application's structure, and source locations name your files.
  That is the reason the answer for production is "only the developers the gate admits" and not
  "filter more".
- **Other software reading the developer's own page.** A session-replay script, an error tracker
  that captures response bodies, a HAR file attached to a bug report, a tunnel, a screenshot:
  each sees what the page received, the payload included. Apart from the framework credentials
  above, nothing here prevents that, in `local` either.

### What it cannot see

- **Requests that ask for JSON and are not Livewire updates**, such as a DataTables or API call.
  A payload has nowhere to ride on such a response, so nothing is collected for it.
  `wireprobe:status` says so each time it runs.
- **Work after the response is built.** On a page load the payload is written as the response
  leaves the last middleware; terminating middleware and work dispatched after the response are
  not in it. On a Livewire update it is written earlier, when Livewire builds its response, so
  the middleware that runs after that, the session save among it, never appears in an update's
  numbers.

## Limits

**Cost.** The companion's cost grows with the queries a request runs, and most with how many
distinct statements they include: each distinct statement is scanned once (to find framework
credential tables), and each query gets a backtrace for its origin. On ordinary pages and
Livewire updates it is small; on query-heavy pages it is noticeable. Measured on real
applications (desktop Ryzen 9 9900X, PHP 8.2–8.5): ordinary pages and updates +0.3 to +1.8 ms
(0–3 % of the request's server time); pages of 50–80 queries with 40+ distinct statements +2.8
to +3.9 ms (5–6 %). A slower machine or an older PHP raises the milliseconds; the share moves
less. To see the cost on your own application, compare the same page with
`WIREPROBE_ENABLED=false`.

**Size.** A payload over 96 KiB is fitted in steps, the least informative detail first: each
query row's run numbers, then its variants, then all but the slowest 10, 5, 3 and 1 query rows
per component. Only after that do the rows themselves go, then validation and effects, then the
component list. The payload says which step it took, and the request's own counts and timings
stay exact at every step.

**Caps.** Every list has a cap, and a cap that fires marks what it cut and adds a note. Counts
stay exact whatever was cut.

| | Cap |
|---|---|
| Components per request | 80 |
| Query rows per component, and for the request | 80 |
| Distinct value sets listed per query row | 20 |
| Values listed per set | 40 |
| Characters of one string value | 384 |
| Characters of a statement | 3,072 |
| Validation errors per component | 40 |
| Effects per component | 40 |

A list of bound values longer than 40, such as a large `whereIn`, is cut and marked.

**Long-running workers on PHP 8.1.** Under Octane on PHP 8.1 the request's peak memory is left
out, with a note: that PHP version cannot reset the peak between requests, so the figure would
be the worker's, not the request's.

## Troubleshooting

### Installed, but the Server tab stays empty

Run this first, on the machine that serves the application:

```bash
php artisan wireprobe:status
```

It prints the facts and one sentence that says whether the package sends anything here, and why:

```
  Wireprobe ..................................................................
  Version ............................................................. v1.0.0
  Contract ................................................................ v1
  Enabled ............ yes (environment default: WIREPROBE_ENABLED is not set)
  Environment .......................................................... local
  Gate ........................................................... not defined
  Verdict ............................................. emits on every request
  Configuration cached .................................................... no

  Wireprobe emits on every request.
```

| It says | What to do |
|---|---|
| `emits nothing, because WIREPROBE_ENABLED is false` | Remove the variable or set it to `true` |
| `emits nothing, because the environment is "…", not "local", and WIREPROBE_ENABLED is not set` | Set `WIREPROBE_ENABLED=true` there and define [the gate](#the-gate). In `testing` this is intended |
| `emits nothing, because … no viewWireprobe gate is defined` | Define the gate. Outside `local` one is required |
| `emits only for requests that pass the viewWireprobe gate` | The package is working; this request did not pass. See below |
| `emits on every request` | The package is working. See below |
| `There are no commands defined in the "wireprobe" namespace.` | The package is not installed on this machine, usually because of `--no-dev` |

The same facts are in `php artisan about`, under *Wireprobe*.

The command reports what the console sees. It says so, and it lists what it cannot see. When it
says the package is working and the tab is still empty, the cause is one of these:

- **The gate denies this request.** The command reports the gate as defined or not, never as
  passing: there is no user and no request in a console. Check that you are signed in, through
  the default guard, as someone the gate admits.
- **A gate denies in `local`.** A gate written for staging also runs on your laptop. Pages
  without a listed user signed in, the login page first, then show nothing. Start the gate with
  `app()->isLocal() ||`.
- **Cached configuration.** After changing `WIREPROBE_ENABLED`, run `php artisan config:clear`.
  The command warns when the configuration is cached.
- **The web server resolves a different environment** than your shell does. A container or a
  server block can hand PHP another `APP_ENV`.
- **The response may be stored by a shared cache.** A page sent with `Cache-Control: public` or
  `s-maxage` never carries the payload.
- **The response is not an HTML page or a Livewire update**, or the page has no `</body>`.
- **Something after the package changed the response**: a later middleware, a web server, proxy
  or CDN rule that rewrites or strips part of the body.

If the payload is in the response and the tab is still empty, the question is on the browser's
side: see the extension's
[troubleshooting page](https://github.com/wireprobe/wireprobe/blob/main/docs/troubleshooting.md).

### Something is missing from the Server tab

The package never fails a request. If a collector meets an error, it switches itself off for
the rest of that request and the payload carries a note saying so; if a Livewire release lacks
something a collector needs, that collector is off from boot and `wireprobe:status` lists it
under *Collectors disabled at boot*. Either way you see a missing block and a reason, never an
exception from this package.

## Reading the numbers

Two guides explain what the panel shows and what each figure does and does not mean:

- [Reading the Queries view](docs/guides/queries.md): statements and their value sets, repeated
  queries and N+1, the phase, where a query came from, withheld rows.
- [Reading the Performance view](docs/guides/performance.md): the phases, the view inside
  render, memory, and what lies outside the measurement.

## Releases and compatibility

Each release is tested against the versions in its row before it is tagged.

| Release | Contract | PHP | Laravel | Livewire |
|---|---|---|---|---|
| 1.0 | v1 | 8.1 – 8.5 | 10, 11, 12, 13 | 3.4.5, 3.8.11, 4.4.8 |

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

## The name

Wireprobe is this project's name. Another package may emit the payload this one emits, and is
welcome to say that it is *compatible with Wireprobe* or *works with Wireprobe*. Please do not
call it Wireprobe, or present it in a way that suggests it comes from this project. The MIT
licence covers the code; it does not grant use of the name.

Wireprobe is an independent project. It is not affiliated with Laravel or Livewire.
