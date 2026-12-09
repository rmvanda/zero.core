<?php

namespace Zero\Tests\Core\Acceptance;

use PHPUnit\Framework\TestCase;

// The trait sits beside this file, in a folder the test autoloader does not map.
require_once __DIR__ . '/BareSite.php';

/**
 * The session is read only by default. An endpoint that writes declares
 * #[WritesSession]; a write without it is not saved, and
 * Session::checkUnsaved() reports it as a PHP warning.
 *
 * The test puts a module of its own in the bare site: SessionProbe has an
 * endpoint that writes with the attribute, one that writes without it, and one
 * that only reads.
 */
final class SessionWriteTest extends TestCase
{
    use BareSite;

    /** Puts the probe module in the site, once. */
    private function prepare(): void
    {
        $file = self::$siteDir . '/modules/SessionProbe/SessionProbe.php';
        if (is_file($file)) {
            return;
        }
        is_dir(dirname($file)) || mkdir(dirname($file), 0700, true);
        file_put_contents($file, <<<'PHP'
<?php

namespace Zero\Module;

use Zero\Core\Attribute\WritesSession;

class SessionProbe extends \Zero\Core\Module
{
    #[WritesSession]
    public function declared($value = null)
    {
        $_SESSION['probe'] = $value;
        $this->export(['open' => session_status() === PHP_SESSION_ACTIVE]);
    }

    public function undeclared($value = null)
    {
        $_SESSION['probe'] = $value;
        $this->export(['open' => session_status() === PHP_SESSION_ACTIVE]);
    }

    public function show()
    {
        $this->export([
            'probe' => $_SESSION['probe'] ?? null,
            'open'  => session_status() === PHP_SESSION_ACTIVE,
        ]);
    }
}
PHP);
    }

    private function call(string $endpoint, ?string $sid): array
    {
        $r = $this->request('/session-probe/' . $endpoint, 'GET', [], $sid, null, 'application/json');
        return $r + ['json' => json_decode($r['body'], true)];
    }

    private function sessionFiles(): int
    {
        return count(glob(self::$tmp . '/sessions/sess_*') ?: []);
    }

    public function testADeclaredWriteStartsTheSessionAndIsSaved(): string
    {
        $this->prepare();
        $before = $this->sessionFiles();

        $r = $this->call('declared/one', null);

        $this->assertSame([], $r['errors']);
        $this->assertTrue($r['json']['data']['open'], 'the session is open for writing');
        $this->assertNotSame('', $r['sid'], 'a session was started');
        $this->assertSame($before + 1, $this->sessionFiles());
        $this->assertSame('one', $this->call('show', $r['sid'])['json']['data']['probe']);
        return $r['sid'];
    }

    #[\PHPUnit\Framework\Attributes\Depends('testADeclaredWriteStartsTheSessionAndIsSaved')]
    public function testAReadLeavesTheSessionClosed(string $sid): void
    {
        $r = $this->call('show', $sid);

        $this->assertSame([], $r['errors']);
        $this->assertSame('one', $r['json']['data']['probe'], 'the values are there to read');
        $this->assertFalse($r['json']['data']['open'], 'read and closed: no lock is held');
    }

    #[\PHPUnit\Framework\Attributes\Depends('testADeclaredWriteStartsTheSessionAndIsSaved')]
    public function testAnUndeclaredWriteIsNotSavedAndIsReported(string $sid): void
    {
        $r = $this->call('undeclared/two', $sid);

        $this->assertCount(1, $r['errors'], 'one PHP warning');
        $this->assertStringContainsString('Session write without #[WritesSession] on /session-probe/undeclared: probe not saved', $r['errors'][0]);
        $this->assertStringNotContainsString('two', $r['errors'][0], 'the warning names keys, never values');
        $this->assertSame('one', $this->call('show', $sid)['json']['data']['probe'], 'the write was not saved');
    }

    public function testAnUndeclaredWriteWithoutASessionIsReported(): void
    {
        $this->prepare();
        $before = $this->sessionFiles();

        $r = $this->call('undeclared/three', null);

        $this->assertCount(1, $r['errors']);
        $this->assertStringContainsString('probe not saved', $r['errors'][0]);
        $this->assertSame($before, $this->sessionFiles(), 'no session was started');
    }
}
