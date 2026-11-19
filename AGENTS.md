# Wireprobe companion

`wireprobe/companion` (`Wireprobe\Companion`) is the server-side half of Wireprobe: a Laravel
package that measures Livewire requests (per-component timings and memory, queries, validation,
effects) and hands the result to the Wireprobe browser extension as a `__wireprobe` payload — in
the Livewire update response and in a `data-wireprobe` block on full page loads.

## Hard constraints

1. **This repository is public-bound, and not public yet.** The package is open source under the
   MIT licence. Every tracked file must be publishable — no secrets, customer data or business
   detail, not even transiently — and the repository becomes public only through its publication
   procedure, never by adding a public remote or changing its visibility ad hoc. It never shares
   git history with the extension repository, and no package code goes into the extension
   repository.
2. **The payload contract is not defined here.** The extension repository owns it
   (`src/protocol/companion.ts` there). `contract/` holds the generated JSON Schema and the
   golden fixtures, vendored by `scripts/vendor-contract <extension-worktree>` together with the
   extension's checksum manifest. Never edit anything under `contract/`; a field the collectors
   need that the contract lacks is a change in the extension repository first, then re-vendored.
3. **Never the reason a request fails.** Every collector body is guarded; a collector that throws
   disables itself for the rest of the request and says so in a `note`. A Livewire surface that is
   missing at boot disables its collector with a `note`. A missing block is the worst outcome.
4. **Exposure control is exactly three things:** the environment, `WIREPROBE_ENABLED`, and the
   application's `viewWireprobe` gate. No production-only switch, no package allowlist, no secret
   header. Gate first; the credential denylist then withholds framework secrets; everything else
   is disclosed to whoever the gate admits. Nothing — comment, README, command output — presents
   a redaction step as what makes the payload safe to send.
5. **`app.debug` is consulted by nothing in the payload.** Livewire's own `profile` trigger is a
   test oracle only.
6. **Per-request state is never a plain singleton or a static.** The verdict, counters, open
   lifecycles, "disabled" flags and the payload under construction are bound with `scoped()`,
   kept on the request, or reset at Octane's `RequestReceived`: under a long-running worker
   the application outlives the request. Boot-time facts (capability checks, boot-time
   disablements, registered listeners) are the only process-wide state. **And anything
   per-request resolves through `Support\Current`** (the container handling this request):
   Octane runs each request on a sandbox clone, so an `Application` captured at boot is the
   wrong container for request state — Testbench cannot show this; the Octane lanes do.
7. Naming: "Wireprobe" in prose, `wireprobe` in identifiers, `Wireprobe\` namespace,
   `__wireprobe` payload key. Never "WireProbe". "Livewire" only descriptively.

## Support matrix

Livewire 3 and 4 on what Livewire itself supports: `illuminate/support` ^10–^13, PHP ^8.1. The
Livewire 3.x floor is derived from the tagged sources, not guessed. A companion nobody updates is
the normal case: every callable surface the package uses is presence-checked at boot, an event
that stops firing is noted only where another event in the same request witnesses it, and every
loss degrades to a missing block, never a failed request (ADR-0011).

## Commands

The host has **no PHP**. Everything PHP runs in Docker, one image per PHP version (8.1–8.5),
built on first use.

```bash
scripts/check [8.x]          # composer update, Pint, PHPStan, Pest — what every commit must pass; CI runs it unchanged
scripts/composer [8.x] …     # composer in the image
scripts/php [8.x] …          # php in the image, e.g. scripts/php vendor/bin/pest --filter=…
scripts/run [8.x] <cmd> …    # any command in the image
scripts/vendor-contract <extension-worktree>   # re-vendor the payload contract
scripts/run 8.3 env APP_ENV=local vendor/bin/testbench wireprobe:status   # a command against Testbench's app
scripts/demo-overlay <extension-worktree> v3|v4 install|remove|status     # this package in the extension's demos
scripts/demo-compare <extension-worktree> v3|v4 [out.jsonl]   # the demos' real emission vs the vendored golden fixtures, field for field
scripts/overhead [8.2-8.5]   # per-request cost, off vs local vs gate-refused; exits 1 over budget
scripts/grid [row …|--list]  # the Testbench grid: Laravel 10–13 × PHP floor/ceiling × Livewire 3.8.11/4.4.8 (+ the 3.4.5 floor)
scripts/skeleton <laravel> <livewire> <php> | --all   # a generated laravel/laravel skeleton, real HTTP, payloads verified
scripts/octane frankenphp|swoole <livewire> | --all   # a real Octane worker: peak reset, leak test, one registration per worker
scripts/state-captures <livewire> <out-dir>  # real payloads for the states no capture shows (caps, withheld, staging, faults), on a skeleton
scripts/scrub-captures <in-dir> <out-dir>   # field captures (payloads and panel frame recordings) → synthetic values and identifiers, one mapping, refuses on a leak
```

The overlay never changes a tracked file of the extension repository (its rule 12): the
`composer.dev.json`/`.lock` pair is ignored through the extension's git `info/exclude`, the package
reaches the demo container through `docker/demo-overlay.compose.yaml` as an export of
`composer.json`, `config/` and `src/` only, and is copied, so the demo also runs under the
extension's plain compose file. Re-run `install` after a change; run `remove` before the
extension's e2e suite, which must pass with no companion installed.

The version defaults to `$WIREPROBE_PHP`, else 8.3. `vendor/` belongs to the version that
installed it; switch versions with `scripts/composer <version> update`. `composer.lock` is never
committed: the lock is resolved per PHP/Laravel row.

## Working style

- Tests: Pest on Orchestra Testbench. Static analysis: PHPStan (Larastan), level 8. Style: Pint.
- Commit per reviewable unit, each green on `scripts/check`.
- Guides in `docs/guides/` (Queries, Performance) describe the panel as it ships. Every label in
  them is read from the rendered panel and every number from a payload of the extension's demo;
  a change to the collectors or to the panel's Server tab is checked against them.
