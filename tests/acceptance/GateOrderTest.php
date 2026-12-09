<?php

namespace Zero\Tests\Core\Acceptance;

use PHPUnit\Framework\TestCase;

// The trait sits beside this file, in a folder the test autoloader does not map.
require_once __DIR__ . '/BareSite.php';

/**
 * Application::run() runs an endpoint's gates before it constructs the module.
 *
 * The test puts two modules of its own in the bare site. GateProbe's
 * constructor writes a line to a file each time it runs, and its view folder
 * has an error401.php; ThrowProbe's constructor throws an HTTPError. Admin's
 * gate is AdminResponse::__construct(): a visitor gets the 404 of an unknown
 * URL, and no login redirect.
 */
final class GateOrderTest extends TestCase
{
    use BareSite;

    private function built(): string
    {
        return self::$siteDir . '/storage/gate-probe-built';
    }

    /** Puts the probe modules in the site, once. */
    private function prepare(): void
    {
        $dir = self::$siteDir . '/modules/GateProbe';
        if (is_dir($dir)) {
            return;
        }
        mkdir($dir . '/view', 0700, true);
        file_put_contents($dir . '/view/error401.php', "<p>gate-probe error401 view</p>\n");
        file_put_contents($dir . '/GateProbe.php', <<<'PHP'
<?php

namespace Zero\Module;

use Zero\Core\Attribute\RequireAuthLevel;

class GateProbe extends \Zero\Core\Module
{
    public function __construct()
    {
        file_put_contents(ZERO_ROOT . 'storage/gate-probe-built', "built\n", FILE_APPEND);
        parent::__construct();
    }

    // RequireAuthLevel refuses an anonymous visitor with an HTTPError(401) for
    // a page as well, so the refusal is rendered rather than redirected.
    #[RequireAuthLevel(1)]
    public function gated()
    {
        $this->respond('gated page');
    }

    public function open()
    {
        $this->respond('open page');
    }
}
PHP);
        mkdir(self::$siteDir . '/modules/ThrowProbe', 0700, true);
        file_put_contents(self::$siteDir . '/modules/ThrowProbe/ThrowProbe.php', <<<'PHP'
<?php

namespace Zero\Module;

class ThrowProbe extends \Zero\Core\Module
{
    public function __construct()
    {
        parent::__construct();
        throw new \Zero\Core\Exception\HTTPError(503, 'throw-probe constructor');
    }

    public function index()
    {
        $this->respond('never');
    }
}
PHP);
    }

    private function constructions(): int
    {
        return is_file($this->built()) ? count(file($this->built())) : 0;
    }

    public function testARefusedRequestDoesNotConstructTheModule(): void
    {
        $this->prepare();
        $before = $this->constructions();

        $r = $this->request('/gate-probe/gated');

        $this->assertSame(401, $r['status']);
        $this->assertSame([], $r['errors']);
        $this->assertSame($before, $this->constructions(), 'the constructor did not run');
    }

    public function testARefusalRendersWithTheModulesOwnErrorView(): void
    {
        $this->prepare();

        $r = $this->request('/gate-probe/gated');

        $this->assertStringContainsString('gate-probe error401 view', $r['body']);
        $this->assertStringContainsString('</html>', $r['body'], 'in the frame');
    }

    public function testARequestLetInConstructsTheModuleOnce(): void
    {
        $this->prepare();
        $before = $this->constructions();

        $r = $this->request('/gate-probe/open');

        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('open page', $r['body']);
        $this->assertSame($before + 1, $this->constructions());
    }

    public function testAnHttpErrorFromAConstructorIsRendered(): void
    {
        $this->prepare();

        $r = $this->request('/throw-probe');

        $this->assertSame(503, $r['status']);
        $this->assertSame([], $r['errors'], 'no uncaught exception');
        $this->assertStringContainsString('throw-probe constructor', $r['body']);
    }

    public function testAnAnonymousVisitorToAdminGetsTheUnknownUrl404(): void
    {
        $admin   = $this->request('/admin/users');
        $unknown = $this->request('/no-such-module/users');

        $this->assertSame(404, $admin['status']);
        $this->assertSame([], $admin['errors']);
        $this->assertSame([], array_values(array_filter($admin['headers'], fn($h) => stripos($h, 'Location:') === 0)), 'no login redirect');
        $this->assertSame($unknown['status'], $admin['status']);
        $this->assertSame(
            str_replace('no-such-module', 'admin', $unknown['body']),
            $admin['body'],
            'the same page as an unknown URL'
        );
    }
}
