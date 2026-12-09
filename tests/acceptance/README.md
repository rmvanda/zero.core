# Acceptance: a bare site

`BareSiteTest` proves the claim core makes: a folder built by `core/skeleton/zero-init.sh`, an
empty database loaded with `core/sql/core.sql`, and a `database.ini` that names it give a home
page and an email-link sign-in with no other code.

Each request is the temp site's `index.php` run in its own PHP process (`request-driver.php`). A
test continues a session by sending its id as the session cookie, as a browser does.
The tests: the home page, the login page, no session for a page that only reads, register / verify-link / sign-in-link sign-in and the
profile page, `/admin` with and without `allow.admin`, a module switched off in `modules.ini`
answering 404, and a probe that every request ran on the throwaway database.

`AdminEndpointsTest` drives every endpoint of Admin's own screens on the same kind of site: users
(capabilities, settings, disabling, the paged list), groups and their members, a capability for
many holders at once, modules, the audit log's filters, and the firewall's refusal. For each it
checks what a call that works changes, what a form and a script are answered, each refusal with
its status and reason, and that a caller without `allow.admin` gets a 404 and changes nothing.

`TokenRequestTest` puts a module with `#[AllowWithToken]` in the same kind of site and proves that
a request with an API token has no session: the owner is signed in for that request, no session
file is written, a session cookie sent with the token is not read, and a request without the
token, or with a revoked one, is refused.

`SessionWriteTest` proves that the session is read only by default: a write with
`#[WritesSession]` is saved, a read leaves the session closed, and a write without the attribute
is not saved and raises the warning that names it.

`GateOrderTest` proves that an endpoint's gates run before its module is constructed: a refused
request never runs the constructor, the refusal still renders with the module's own error view
in its frame, an `HTTPError` from a constructor renders as an error page, and an anonymous
visitor to `/admin` gets the same 404 as an unknown URL, with no login redirect.

All five classes get their site from the `BareSite` trait (`BareSite.php`): the build, the lock, one
request per PHP process, the captured mail. A new acceptance class uses the trait and
`require_once`s it, since the test autoloader does not map this folder.

```bash
./vendor/bin/phpunit --testsuite Acceptance    # from the site root
```

## Needs

- A mysql client whose option files (`~/.my.cnf`) may create and drop `zerotest_bare_site`.
- The site's own database account (the one in `app/config/database.ini`) must have rights on
  `zerotest_bare_site`: the temp site connects with that account and the throwaway database name.
  `GRANT ALL ON zerotest_bare_site.* TO '<user>'@'<host>'` once, by an administrator.

Without either, every test skips with a message. The database and the temp folder are removed
after the run, pass or fail. No mail is sent: the temp site sets `MAIL_CAPTURE_DIR`, and the test
reads the link from the captured message.

## One run at a time

Each class holds a lock on `<tmp>/zerotest_bare_site.lock` for the whole class. A run that cannot
take it skips with "another run is using zerotest_bare_site" and drops and removes nothing; a run
removes only the database and folder it created. Folders of killed runs (`zerotest-baresite-*`
older than an hour) are removed at the start of the next run. `BareSiteLockTest` proves the guard.

## Known gaps on a bare site

