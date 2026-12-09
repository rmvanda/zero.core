<?php

namespace Zero\Tests\Core\Acceptance;

use PHPUnit\Framework\TestCase;

// The trait sits beside this file, in a folder the test autoloader does not map.
require_once __DIR__ . '/BareSite.php';

/**
 * A request that presents an API token has no PHP session.
 *
 * #[AllowWithToken] signs the token's owner in for that request only:
 * Application::__construct() starts no session for it, so nothing is saved and
 * no session id is sent. Each request must present the token, and a revoked
 * token is refused on the next request. A session cookie sent with the token is
 * not read.
 *
 * Core has no endpoint with #[AllowWithToken], so the test puts a module of its
 * own in the bare site: TokenProbe::whoami() answers with the id of the user
 * the request is signed in as.
 */
final class TokenRequestTest extends TestCase
{
    use BareSite;

    private const TOKEN = 'zk_acceptance_token_0123456789abcdef';
    private const OWNER = 'token-owner@bare.test';

    /** Puts the probe module in the site and the token's owner and token in the database, once. */
    private function prepare(): string
    {
        $file = self::$siteDir . '/modules/TokenProbe/TokenProbe.php';
        if (!is_file($file)) {
            is_dir(dirname($file)) || mkdir(dirname($file), 0700, true);
            file_put_contents($file, <<<'PHP'
<?php

namespace Zero\Module;

use Zero\Core\Attribute\AllowWithToken;
use Zero\Core\Attribute\RequireLogin;
use Zero\Core\Session;

class TokenProbe extends \Zero\Core\Module
{
    #[AllowWithToken]
    #[RequireLogin]
    public function whoami()
    {
        $this->export([
            'user_id'    => Session::userId(),
            'token_auth' => !empty($_SESSION['_api_token_auth']),
            'session'    => session_status() === PHP_SESSION_ACTIVE,
        ]);
    }
}
PHP);
            $owner = self::OWNER;
            $hash  = hash('sha256', self::TOKEN);
            $this->dbValue("INSERT INTO users (name, email, verified) VALUES ('Token Owner', '$owner', 1)");
            $this->dbValue("INSERT INTO api_tokens (user_id, token_hash, label) SELECT id, '$hash', 'acceptance' FROM users WHERE email = '$owner'");
        }
        return $this->dbValue("SELECT id FROM users WHERE email = '" . self::OWNER . "'");
    }

    /** A JSON GET of the probe, with the Authorization header given. */
    private function whoami(?string $authorization, ?string $sid = null): array
    {
        $r = $this->request('/token-probe/whoami', 'GET', [], $sid, null, 'application/json', $authorization);
        $this->assertSame([], $r['errors'], 'the request raised PHP messages');
        return $r + ['json' => json_decode($r['body'], true)];
    }

    /** How many session files the site's session folder holds. */
    private function sessionFiles(): int
    {
        return count(glob(self::$tmp . '/sessions/sess_*') ?: []);
    }

    public function testATokenSignsItsOwnerInWithoutASession(): void
    {
        $owner = $this->prepare();
        $before = $this->sessionFiles();

        $r = $this->whoami('Bearer ' . self::TOKEN);

        $this->assertSame(200, $r['status'], $r['body']);
        $this->assertSame((int) $owner, $r['json']['data']['user_id']);
        $this->assertTrue($r['json']['data']['token_auth']);
        $this->assertFalse($r['json']['data']['session'], 'no PHP session was started');
        $this->assertSame('', $r['sid'], 'no session id: nothing for a cookie to carry');
        $this->assertSame($before, $this->sessionFiles(), 'no session file was written');
        $this->assertNotSame('', $this->dbValue("SELECT IFNULL(last_used_at, '') FROM api_tokens WHERE label = 'acceptance'"), 'the token records its use');
    }

    public function testWithoutTheTokenTheNextRequestIsRefused(): void
    {
        $this->prepare();
        $first = $this->whoami('Bearer ' . self::TOKEN);
        $this->assertSame(200, $first['status']);

        // The only thing a client could keep from the first request is its session id, and there is none.
        $next = $this->whoami(null, $first['sid'] !== '' ? $first['sid'] : null);
        $this->assertSame(401, $next['status']);
    }

    public function testAnUnknownTokenIsRefusedWithoutASession(): void
    {
        $this->prepare();
        $before = $this->sessionFiles();

        $r = $this->whoami('Bearer zk_not_a_token_anyone_holds');

        $this->assertSame(401, $r['status']);
        $this->assertSame('Invalid API token', $r['json']['detail'] ?? null);
        $this->assertSame('', $r['sid']);
        $this->assertSame($before, $this->sessionFiles());
    }

    public function testASessionCookieSentWithTheTokenIsNotRead(): void
    {
        $owner = $this->prepare();
        $other = $this->signUp('someone-else@bare.test', 'Someone Else');
        $this->assertNotSame('', $other, 'the other account is signed in');

        $file = self::$tmp . '/sessions/sess_' . $other;
        $this->assertFileExists($file);
        $saved = file_get_contents($file);

        $r = $this->whoami('Bearer ' . self::TOKEN, $other);

        $this->assertSame(200, $r['status'], $r['body']);
        $this->assertSame((int) $owner, $r['json']['data']['user_id'], 'the token decides who is signed in, not the cookie');
        $this->assertFalse($r['json']['data']['session'], 'the session the cookie names was not started');
        // ($r['sid'] is not checked here: the driver sets the id the cookie
        // carries before the request runs, so session_id() reports it whether
        // or not a session was started.)
        $this->assertSame($saved, file_get_contents($file), 'the other account\'s session is unchanged');
    }

    public function testARevokedTokenIsRefusedOnTheNextRequest(): void
    {
        $this->prepare();
        $this->assertSame(200, $this->whoami('Bearer ' . self::TOKEN)['status']);

        $this->dbValue("DELETE FROM api_tokens WHERE label = 'acceptance'");

        $this->assertSame(401, $this->whoami('Bearer ' . self::TOKEN)['status']);
    }
}
