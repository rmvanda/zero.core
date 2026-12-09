# WritesSession

**Class:** `Zero\Core\Attribute\WritesSession` (`core/attribute/WritesSession.php`)

Declares that an endpoint writes to `$_SESSION`.

## Usage

```php
use Zero\Core\Attribute\WritesSession;

#[AllowedMethods('POST')]
#[WritesSession]
public function spin() {}
```

## Parameters

None.

## Behaviour

The session is read only by default. `new Application()` reads it without a lock and lets the
file go at once (`Session::read()`), so the parallel requests of one page do not wait for each
other. Nothing written to `$_SESSION` is then saved.

`#[WritesSession]` calls `Session::start()` before the endpoint runs. That takes the session's
lock and reads the session again; the lock is held to the end of the request, and PHP then saves
`$_SESSION`. Without a session, it starts one. A request with an API token never gets a session,
so for it the attribute does nothing.

Because the lock is taken before the endpoint reads anything, a value that the endpoint reads and
writes back (a balance, a single-use nonce) cannot be changed by another request in between.

## A write without it

The write is lost. At the end of the request `Session::checkUnsaved()` compares `$_SESSION` with
what was read and raises a PHP warning in the pool's error log:

```
Session write without #[WritesSession] on /module/endpoint: key, key not saved
```

It names the changed top-level keys, never their values. The acceptance tests fail on any PHP
warning, so a missing attribute fails the test that calls the endpoint.

## Framework code

Code that is not an endpoint calls `Session::start()` itself before it writes:
`Session::establish()`, `Session::end()`, `#[RequireLogin]` (the return URL), and the time-based
session id rotation.

## Order

Last, after the request-shape checks. A request that a check refuses takes no lock and starts no
session. See [../ATTRIBUTES.md](../ATTRIBUTES.md#order).
