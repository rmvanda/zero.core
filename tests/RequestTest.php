<?php

namespace Zero\Tests\Core;

use Zero\Core\Request;
use PHPUnit\Framework\Attributes\DataProvider;

class RequestTest extends ZeroTestCase
{
    /**
     * Helper: construct a Request with the given URI and return the static state.
     */
    private function parseRequest(
        string $uri,
        string $method = 'GET',
        string $host = 'unisolu.com',
        bool $https = true,
        bool $ajax = false,
        ?string $accept = null,
    ): void {
        $this->simulateRequest($uri, $method, $host, $https, $ajax, $accept);
        new Request();
    }

    /* ── URI Parsing ── */

    public function testBasicModuleAndEndpoint(): void
    {
        $this->parseRequest('/auth/login');

        $this->assertSame('auth', Request::$module);
        $this->assertSame('login', Request::$endpoint);
        $this->assertSame('Auth', Request::$Module);
        $this->assertSame([], Request::$args);
    }

    public function testUriWithArguments(): void
    {
        $this->parseRequest('/blog/view/42/comments');

        $this->assertSame('blog', Request::$module);
        $this->assertSame('view', Request::$endpoint);
        $this->assertSame(['42', 'comments'], Request::$args);
    }

    public function testModuleOnlyDefaultsEndpointToIndex(): void
    {
        $this->parseRequest('/dashboard');

        $this->assertSame('dashboard', Request::$module);
        $this->assertSame('index', Request::$endpoint);
        $this->assertSame('Dashboard', Request::$Module);
    }

    public function testRootUrlDefaultsToIndexIndex(): void
    {
        $this->parseRequest('/');

        $this->assertSame('index', Request::$module);
        $this->assertSame('index', Request::$endpoint);
    }

    public function testQueryStringStripped(): void
    {
        $this->parseRequest('/search/results?q=hello&page=2');

        $this->assertSame('search', Request::$module);
        $this->assertSame('results', Request::$endpoint);
        $this->assertSame([], Request::$args);
    }

    /* ── Kebab-case to camelCase conversion ── */

    public function testKebabCaseModule(): void
    {
        $this->parseRequest('/user-profile/edit');

        $this->assertSame('userProfile', Request::$module);
        $this->assertSame('UserProfile', Request::$Module);
        $this->assertSame('user-profile', Request::$moduleOrig);
    }

    public function testKebabCaseEndpoint(): void
    {
        $this->parseRequest('/auth/forgot-password');

        $this->assertSame('auth', Request::$module);
        $this->assertSame('forgotPassword', Request::$endpoint);
        $this->assertSame('forgot-password', Request::$endpointOrig);
    }

    public function testKebabCaseModuleAndEndpoint(): void
    {
        $this->parseRequest('/user-profile/change-password');

        $this->assertSame('userProfile', Request::$module);
        $this->assertSame('changePassword', Request::$endpoint);
    }

    public function testMultipleHyphens(): void
    {
        $this->parseRequest('/my-cool-module/do-something-great');

        $this->assertSame('myCoolModule', Request::$module);
        $this->assertSame('doSomethingGreat', Request::$endpoint);
    }

    /* ── Case normalization ── */

    public function testUppercaseModuleNormalized(): void
    {
        $this->parseRequest('/AUTH/LOGIN');

        $this->assertSame('auth', Request::$module);
        $this->assertSame('login', Request::$endpoint);
        $this->assertSame('Auth', Request::$Module);
    }

    public function testMixedCaseNormalized(): void
    {
        $this->parseRequest('/DashBoard/MyEndpoint');

        $this->assertSame('dashboard', Request::$module);
        $this->assertSame('myendpoint', Request::$endpoint);
    }

    /* ── Protocol detection ── */

    public function testHttpsProtocol(): void
    {
        $this->parseRequest('/index/index', 'GET', 'unisolu.com', true);
        $this->assertSame('https', Request::$protocol);
    }

    public function testHttpProtocol(): void
    {
        $this->parseRequest('/index/index', 'GET', 'unisolu.com', false);
        $this->assertSame('http', Request::$protocol);
    }

    /* ── HTTP method ── */

    public function testGetMethod(): void
    {
        $this->parseRequest('/test/index', 'GET');
        $this->assertSame('GET', Request::$method);
    }

    public function testPostMethod(): void
    {
        $this->parseRequest('/test/index', 'POST');
        $this->assertSame('POST', Request::$method);
    }

    public function testDeleteMethod(): void
    {
        $this->parseRequest('/test/index', 'DELETE');
        $this->assertSame('DELETE', Request::$method);
    }

    /* ── Subdomain / domain ── */

    public function testSubdomainParsing(): void
    {
        $this->parseRequest('/index/index', 'GET', 'app.unisolu.com');
        $this->assertSame('app', Request::$sub);
        $this->assertSame('app', Request::$subdomain);
    }

    public function testNoSubdomain(): void
    {
        $this->parseRequest('/index/index', 'GET', 'unisolu.com');
        $this->assertSame('', Request::$sub);
    }

    public function testDomainStored(): void
    {
        $this->parseRequest('/index/index', 'GET', 'app.unisolu.com');
        $this->assertSame('app.unisolu.com', Request::$domain);
    }

    public function testTldExtracted(): void
    {
        $this->parseRequest('/index/index', 'GET', 'unisolu.com');
        $this->assertSame('com', Request::$tld);
    }

    /* ── AJAX detection ── */

    public function testAjaxDetected(): void
    {
        $this->parseRequest('/api/data', 'GET', 'unisolu.com', true, true);
        $this->assertTrue(Request::$madeWithAJAX);
    }

    public function testNonAjaxRequest(): void
    {
        $this->parseRequest('/page/view', 'GET', 'unisolu.com', true, false);
        $this->assertFalse(Request::$madeWithAJAX);
    }

    /* ── Accept header / JSON detection ── */

    public function testAcceptsJsonDetected(): void
    {
        $this->parseRequest('/api/data', 'GET', 'unisolu.com', true, false, 'application/json');
        $this->assertTrue(Request::$acceptsJSON);
    }

    public function testAcceptsJsonInMixedHeader(): void
    {
        $this->parseRequest('/api/data', 'GET', 'unisolu.com', true, false, 'text/html,application/json');
        $this->assertTrue(Request::$acceptsJSON);
    }

    public function testDoesNotAcceptJson(): void
    {
        $this->parseRequest('/page/view', 'GET', 'unisolu.com', true, false, 'text/html');
        $this->assertFalse(Request::$acceptsJSON);
    }

    /*
     * Parameters and the +json suffix.
     *
     * Detection used to compare the raw slash-segment exactly, so
     * "application/json;q=0.9" read as "json;q=0.9" and missed. That is not
     * cosmetic: #[RequireLogin] and #[RequirePermission] branch on this flag
     * to decide between a 401/403 and a 302, so a client sending a quality
     * value was handed the login page's HTML and a parse error instead of a
     * status it could act on. An entry with no slash at all raised an
     * undefined-key warning into the page.
     */

    public static function jsonAcceptHeaders(): array
    {
        return [
            'quality value'          => ['application/json;q=0.9'],
            'quality value, spaced'  => ['application/json; q=0.9'],
            'charset parameter'      => ['application/json; charset=utf-8'],
            'jquery default'         => ['application/json, text/javascript, */*; q=0.01'],
            'wildcard then json'     => ['*/*, application/json;q=0.8'],
            'api+json suffix'        => ['application/vnd.api+json'],
            'problem+json suffix'    => ['application/problem+json'],
            'uppercase'              => ['APPLICATION/JSON'],
        ];
    }

    #[DataProvider('jsonAcceptHeaders')]
    public function testAcceptsJsonWithParametersAndSuffixes(string $accept): void
    {
        $this->parseRequest('/api/data', 'GET', 'unisolu.com', true, false, $accept);
        $this->assertTrue(Request::$acceptsJSON, "should detect JSON in: {$accept}");
    }

    public static function nonJsonAcceptHeaders(): array
    {
        return [
            'html with quality'  => ['text/html;q=0.9'],
            'no slash at all'    => ['json'],
            'bare wildcard'      => ['*'],
            'empty entry'        => ['text/html,,text/plain'],
            'javascript'         => ['text/javascript'],
            'jsonp-ish subtype'  => ['application/jsonrequest'],
        ];
    }

    #[DataProvider('nonJsonAcceptHeaders')]
    public function testDoesNotFalselyDetectJson(string $accept): void
    {
        $this->parseRequest('/page/view', 'GET', 'unisolu.com', true, false, $accept);
        $this->assertFalse(Request::$acceptsJSON, "should NOT detect JSON in: {$accept}");
    }

    /* ── URI array structure ── */

    public function testUriArrayContainsAllSegments(): void
    {
        $this->parseRequest('/blog/view/42/comments');

        $this->assertSame(['blog', 'view', '42', 'comments'], Request::$uriArray);
    }

    public function testUriPrefixedWithSlash(): void
    {
        $this->parseRequest('/auth/login');
        $this->assertSame('/auth/login', Request::$uri);
    }

    /* ── Client IP resolution ── */

    public function testClientIpPrefersCloudflareHeader(): void
    {
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.5';
        $_SERVER['HTTP_X_FORWARDED_FOR']  = '203.0.113.1, 70.41.3.18';
        $_SERVER['REMOTE_ADDR']           = '172.68.195.148';
        $this->assertSame('198.51.100.5', Request::clientIp());
    }

    public function testClientIpFallsBackToFirstForwardedHop(): void
    {
        unset($_SERVER['HTTP_CF_CONNECTING_IP']);
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.1, 70.41.3.18';
        $_SERVER['REMOTE_ADDR']          = '172.68.195.148';
        $this->assertSame('203.0.113.1', Request::clientIp());
    }

    public function testForwardingHeadersAreIgnoredFromAnUntrustedPeer(): void
    {
        // THE point of the trust gate. The origin accepts *:443 with no edge
        // restriction and its address is published in this domain's SPF record,
        // so anyone can connect directly and claim to be someone else.
        $_SERVER['REMOTE_ADDR']           = '203.0.113.99';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1';
        $_SERVER['HTTP_X_FORWARDED_FOR']  = '198.51.100.2';

        $this->assertSame('203.0.113.99', \Zero\Core\Request::clientIp());
    }

    public function testForwardingHeadersAreBelievedFromACloudflarePeer(): void
    {
        $_SERVER['REMOTE_ADDR']           = '172.68.195.148';   // a real observed CF edge
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1';
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);

        $this->assertSame('198.51.100.1', \Zero\Core\Request::clientIp());
    }

    public function testAnIpv6CloudflarePeerIsAlsoTrusted(): void
    {
        $_SERVER['REMOTE_ADDR']           = '2606:4700::1';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1';
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);

        $this->assertSame('198.51.100.1', \Zero\Core\Request::clientIp());
    }

    public function testDirectConnectionIsConsideredVerified(): void
    {
        // REMOTE_ADDR is settled by the TCP handshake — the one value here an
        // attacker cannot choose.
        unset($_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR']);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.99';

        $this->assertTrue(\Zero\Core\Request::clientIpIsVerified());
    }

    public function testForwardedForAloneIsNotVerified(): void
    {
        // A trusted peer forwarding only a client-supplied chain: usable for
        // rate-limit attribution, not for an access decision. RestrictIP denies
        // on this.
        $_SERVER['REMOTE_ADDR']          = '172.68.195.148';
        unset($_SERVER['HTTP_CF_CONNECTING_IP']);
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';

        $this->assertSame('198.51.100.9', \Zero\Core\Request::clientIp());
        $this->assertFalse(\Zero\Core\Request::clientIpIsVerified());
    }

    public function testClientIpFallsBackToRemoteAddr(): void
    {
        // The regression that made the throttle inert: a ?? chain never reached
        // this branch, because explode(',', '')[0] is '' rather than null.
        unset($_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR']);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.99';
        $this->assertSame('203.0.113.99', Request::clientIp());
    }

    /* ── isSiteRelative(): the open-redirect predicate ────────────────────
     *
     * Both ends of the return-to-where-you-were flow gate on this — the
     * writer in #[RequireLogin] and the readers in Auth::complete() and
     * Auth::token() — so the cases live with the predicate rather than being
     * restated at each of the three call sites.
     */

    #[DataProvider('siteRelativeUrls')]
    public function testAcceptsSiteRelativeUrls(string $url): void
    {
        $this->assertTrue(Request::isSiteRelative($url), "should accept '{$url}'");
    }

    public static function siteRelativeUrls(): array
    {
        return [
            'bare root'            => ['/'],
            'plain path'           => ['/notes/list'],
            'path with query'      => ['/notes/list?tag=a&sort=desc'],
            'path with fragment'   => ['/notes/list#top'],
            'encoded slashes'      => ['/notes/%2F%2Fevil.example'],
            // A backslash that is not in the host-confusing position is just a
            // character in a path.
            'inner backslash'      => ['/notes/a\\b'],
            // A colon after the first segment cannot be read as a scheme.
            'inner colon'          => ['/notes/a:b'],
        ];
    }

    #[DataProvider('offSiteUrls')]
    public function testRejectsAnythingThatCanLeaveTheSite(?string $url): void
    {
        $this->assertFalse(Request::isSiteRelative($url), "should reject '{$url}'");
    }

    public static function offSiteUrls(): array
    {
        return [
            'null'                 => [null],
            'empty'                => [''],
            'absolute https'       => ['https://evil.example/harvest'],
            'absolute http'        => ['http://evil.example/harvest'],
            'scheme relative'      => ['//evil.example/harvest'],
            'scheme relative bare' => ['//evil.example'],
            // A browser normalizes a backslash to a forward slash before it
            // parses the URL, so this is "//evil.example" by the time it is
            // resolved. str_starts_with($u, '/') admitted it.
            'backslash host'       => ['/\\evil.example/harvest'],
            // Tab, CR and LF are REMOVED from a URL by the parser rather than
            // encoded, so each of these collapses to "//evil.example".
            'tab split'            => ["/\t/evil.example"],
            'newline split'        => ["/\n/evil.example"],
            'carriage return split'=> ["/\r/evil.example"],
            'no leading slash'     => ['evil.example/harvest'],
            'relative traversal'   => ['../evil'],
            'javascript scheme'    => ['javascript:alert(1)'],
            'data scheme'          => ['data:text/html,<script>0</script>'],
        ];
    }

    /* ── The Authorization header and API tokens ── */

    /**
     * Sets the two server keys the Authorization header can arrive under,
     * runs $check, and removes them again. Null leaves a key out.
     */
    private function withAuthorization(?string $header, ?string $redirected, callable $check): void
    {
        $saved = [$_SERVER['HTTP_AUTHORIZATION'] ?? null, $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null];
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        if ($header !== null) {
            $_SERVER['HTTP_AUTHORIZATION'] = $header;
        }
        if ($redirected !== null) {
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = $redirected;
        }
        try {
            $check();
        } finally {
            unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
            if ($saved[0] !== null) {
                $_SERVER['HTTP_AUTHORIZATION'] = $saved[0];
            }
            if ($saved[1] !== null) {
                $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = $saved[1];
            }
        }
    }

    public function testNoAuthorizationHeaderGivesNullEverywhere(): void
    {
        $this->withAuthorization(null, null, function () {
            $this->assertNull(Request::authorizationHeader());
            $this->assertNull(Request::bearerToken());
            $this->assertNull(Request::apiToken());
        });
    }

    public function testAnEmptyAuthorizationHeaderCountsAsAbsent(): void
    {
        $this->withAuthorization('', null, function () {
            $this->assertNull(Request::authorizationHeader());
        });
    }

    public function testAnApiTokenIsABearerCredentialWithThePrefix(): void
    {
        $this->withAuthorization('Bearer zk_abc123', null, function () {
            $this->assertSame('Bearer zk_abc123', Request::authorizationHeader());
            $this->assertSame('zk_abc123', Request::bearerToken());
            $this->assertSame('zk_abc123', Request::apiToken());
        });
    }

    public function testTheBearerSchemeIsCaseInsensitive(): void
    {
        $this->withAuthorization('bearer   zk_abc', null, function () {
            $this->assertSame('zk_abc', Request::apiToken());
        });
    }

    public function testTheRedirectedHeaderIsReadWhenThePlainOneIsMissing(): void
    {
        $this->withAuthorization(null, 'Bearer zk_after_rewrite', function () {
            $this->assertSame('zk_after_rewrite', Request::apiToken());
        });
    }

    public function testTheHeaderWithoutRedirectWinsWhenBothArePresent(): void
    {
        $this->withAuthorization('Bearer zk_plain', 'Bearer zk_redirected', function () {
            $this->assertSame('zk_plain', Request::apiToken());
        });
    }

    public function testABearerCredentialWithoutThePrefixIsNotAnApiToken(): void
    {
        $this->withAuthorization('Bearer abc123', null, function () {
            $this->assertSame('abc123', Request::bearerToken());
            $this->assertNull(Request::apiToken());
        });
    }

    public function testAnotherSchemeIsNeitherABearerTokenNorAnApiToken(): void
    {
        $this->withAuthorization('Basic emtfYWJjOng=', null, function () {
            $this->assertSame('Basic emtfYWJjOng=', Request::authorizationHeader());
            $this->assertNull(Request::bearerToken());
            $this->assertNull(Request::apiToken());
        });
    }
}
