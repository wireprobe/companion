# The gate

Part of the [Wireprobe companion](../README.md) documentation.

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
