# Troubleshooting

Part of the [Wireprobe companion](../README.md) documentation.

## Installed, but the Server tab stays empty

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
| `emits nothing, because the environment is "…", not "local", and WIREPROBE_ENABLED is not set` | Set `WIREPROBE_ENABLED=true` there and define [the gate](gate.md). In `testing` this is intended |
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

## Something is missing from the Server tab

The package never fails a request. If a collector meets an error, it switches itself off for
the rest of that request and the payload carries a note saying so; if a Livewire release lacks
something a collector needs, that collector is off from boot and `wireprobe:status` lists it
under *Collectors disabled at boot*. Either way you see a missing block and a reason, never an
exception from this package.
