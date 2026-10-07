<?php

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A signed-in user for the gate tests.
 *
 * @property-read string|null $email
 */
final class DevUser extends GenericUser {}

function useEnvironment(string $env): void
{
    app()['env'] = $env;
}

function setEnabled(mixed $value): void
{
    config(['wireprobe.enabled' => $value]);
}

function developer(string $email = 'dev@example.test'): DevUser
{
    return new DevUser(['id' => 1, 'email' => $email, 'remember_token' => null]);
}

/** A request whose user resolves through the default guard, as Laravel's AuthServiceProvider wires it. */
function webRequest(): Request
{
    $request = Request::create('/');
    $request->setUserResolver(fn ($guard = null) => auth()->guard($guard)->user());

    return $request;
}

function signIn(DevUser $user, ?string $guard = null): void
{
    auth()->guard($guard)->setUser($user);
}

/**
 * The docs' email-list gate, non-nullable on purpose unless asked.
 *
 * @param  list<string>  $emails
 */
function defineEmailGate(array $emails = ['dev@example.test'], bool $nullable = false): void
{
    $nullable
        ? Gate::define('viewWireprobe', fn (?DevUser $user = null) => in_array($user?->email, $emails, true))
        : Gate::define('viewWireprobe', fn (DevUser $user) => in_array($user->email, $emails, true));
}
