# Contributing to the Wireprobe companion

Thank you for looking. Bug reports, documentation fixes and code are all welcome. This page says
how to build and test the package, and what a change has to respect.

The browser extension has its own repository,
[wireprobe/wireprobe](https://github.com/wireprobe/wireprobe). Changes to the panel, and to the
payload contract, go there.

## Reporting a bug

Open an issue with the bug form. It asks for your Laravel, PHP and Livewire versions and for the
output of `php artisan wireprobe:status`, which names the package's version and says whether it
sends anything on that machine, and why. The README's
[Troubleshooting](README.md#troubleshooting) section covers the common causes of an empty Server
tab.

Please do not paste a payload from a real application: it holds SQL, bound values and file paths.

A security problem is not reported in an issue: see [SECURITY.md](SECURITY.md).

## Setting up

You need Docker and nothing else. Every PHP command runs in a container, one image per PHP
version (8.1 to 8.5), built on first use.

```bash
scripts/check            # install, Pint, PHPStan, Pest on PHP 8.3
scripts/check 8.1        # the same on another PHP version
scripts/php vendor/bin/pest --filter=…   # one test
```

`composer.lock` is not committed: the package is a library, and each test row resolves its own
versions. [AGENTS.md](AGENTS.md) lists every command.

## Testing

`scripts/check` is what every commit must pass. Continuous integration runs it unchanged on PHP
8.2 and 8.3 for every pull request.

A wider matrix runs weekly and on every release tag. You can run any part of it yourself:

```bash
scripts/grid --list                          # the rows: Laravel 10–13 × PHP × Livewire, on Testbench
scripts/grid <row>                           # one row from that list
scripts/skeleton <laravel> <livewire> <php>  # a generated Laravel application, real HTTP
scripts/octane frankenphp <livewire>         # a real Octane worker
scripts/overhead                             # per-request cost; fails over budget
```

A change to a collector is worth running against the row it concerns before the pull request.

## What a change has to respect

[AGENTS.md](AGENTS.md) holds the package's hard constraints, for people and for coding agents
alike. Read it before a larger change. The ones that most often decide whether a change can be
merged:

- **Never the reason a request fails.** Every collector is guarded. One that throws switches
  itself off for the rest of the request and says so in a note. A missing block is the worst
  outcome.
- **Exposure is three things and no more:** the environment, `WIREPROBE_ENABLED` and the
  application's `viewWireprobe` gate. No extra switch, allowlist or header. Nothing presents a
  redaction step as what makes the payload safe to send.
- **The payload contract is not defined here.** The extension's repository owns it; `contract/`
  is a vendored copy and is never edited. A field the package needs is a change there first.
- **No per-request state in a singleton or a static.** Under Octane the application outlives the
  request.
- **Livewire 3 and 4, on what Livewire supports.** Everything the package calls in Livewire is
  checked for at boot, and a missing surface disables one collector with a note.

## Commits and pull requests

- Keep a commit to one logical step, with a short message that says what changed.
- `scripts/check` passes on every commit.
- A change to what the payload carries, or to what `wireprobe:status` prints, comes with a test
  and with the matching change in the README.
- For anything larger than a fix, open an issue before the pull request, so the approach can be
  agreed before the work is done.

## Licence

Contributions are accepted under the project's [MIT licence](LICENSE).
