<?php
/**
 * Request Class
 *
 * @author James Pope
 */

namespace Zero\Core; 
use Zero\Lib\Net\TrustedProxy;

class Request
{
    /*
     * Given a URL :
     * http://sub.domain.tld/module/endpoint/arg[0]/arg[1]/...argi[X]?query=string&etc
     * Parse it into useful bits so we can use them later, as needed.
     */
    public static
        $uri,
        $protocol,
        $method,
        $sub, $subdomain, 
        $domain,
        $tld, 
        $module, $endpoint, $args,
        $moduleOrig, $endpointOrig,
        $Module,
        $uriArray, 
        $accepts, $acceptsJSON, 
        $madeWithAJAX;


//    private $safeCharacters = array('-',".","/"); 

    public function __construct(){

        self::$uri      = trim(
                                explode("?",
                                    $_SERVER['REQUEST_URI']
                                )[0], 
                                "/")
                            ?:"index/index";

        self::$accepts  = $_SERVER['HTTP_ACCEPT'] ?? null; 
        self::$acceptsJSON = false; 
        if(self::$accepts){
            foreach(explode(",", self::$accepts) as $accept){
                // Strip parameters before comparing. "application/json;q=0.9"
                // is still JSON, and the old exact match against the raw
                // segment read it as "json;q=0.9" and said no — so a client
                // sending a quality value got a 302 into the login page's HTML
                // instead of the 401 that #[RequireLogin] now returns.
                $mime  = strtolower(trim(explode(";", $accept)[0]));
                $slash = strpos($mime, "/");

                // An entry with no slash ("json", "*") has no subtype. Reading
                // [1] on it raised an undefined-key warning into the page.
                if($slash === false){
                    continue;
                }
                $subtype = substr($mime, $slash + 1);

                // "json" itself, plus the +json structured-syntax suffix that
                // carries application/vnd.api+json and application/problem+json.
                if($subtype === "json" || str_ends_with($subtype, "+json")){
                    self::$acceptsJSON = true;
                    break;
                }
            }
        }
        
        //self::$uri      = explode(".",self::$uri)[0];

        $this->convertJSONtoPOST();
        self::$uriArray = explode("/", self::$uri); 

        self::$uri      = "/".self::$uri; 

        if(count(self::$uriArray) === 1){
            self::$uri       .= "/index"; 
            self::$uriArray[] = "index"; 
        }

        self::$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";

        self::$sub      = self::$subdomain = implode(".", 
                array_reverse(
                    array_slice(
                        array_reverse(
                            explode(".", $_SERVER['HTTP_HOST'])), 
                        2)));

        self::$domain   = $_SERVER['HTTP_HOST'];  // FIXME - Should be a better way... 

        self::$tld      = array_slice(explode(".", self::$domain), -1)[0];

        self::$module   = strtolower(self::$uriArray[0]); // to normalize /BATSHIT/ReQuEsTs
        self::$endpoint = strtolower(self::$uriArray[1]); 

        self::$Module   = ucfirst(self::$module);

        self::$moduleOrig = self::$module;
        if(strpos(self::$module,"-")!==false){
            self::$module = $this->friendlyURLConverter(self::$module);
            self::$Module = ucfirst(self::$module);
        }

        self::$endpointOrig = self::$endpoint;
        if(strpos(self::$endpoint,"-")!==false){
            self::$endpoint = $this->friendlyURLConverter(self::$endpoint); 
        }

        self::$args     = array_slice(self::$uriArray, 2);
        //self::$args     = count(self::$args) !== 1 ? self::$args : self::$args[0]; 

        self::$method   = $_SERVER['REQUEST_METHOD'];

        self::$madeWithAJAX = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

	}

    /**
     * Is this URL safe to put in a Location header without leaving the site?
     *
     * A pure classifier — no state, no side effects. It lives on Request
     * because what it parses is a URL, and because both ends of the
     * return-to-where-you-were flow need the same answer: the writer
     * (#[RequireLogin], storing $_SESSION['return_url']) and the readers
     * (Auth::complete() and Auth::token(), emitting it as a redirect). One
     * predicate is what keeps those two ends from drifting apart.
     *
     * Site-relative means one leading slash and nothing that lets a browser
     * read a hostname out of the value:
     *
     *   /notes/list        yes
     *   //evil.example/x   no  — protocol-relative; the browser leaves the site
     *   /\evil.example/x   no  — a browser normalizes \ to / before parsing,
     *                            so this is the line above wearing a hat
     *   /<TAB>/evil.example  no — tab, CR and LF are STRIPPED from a URL by
     *                            the browser rather than encoded, so this
     *                            becomes //evil.example after parsing
     *   https://evil/x     no  — absolute
     *   ../x, x/y          no  — no leading slash; resolution depends on the
     *                            page it is served from
     *
     * Callers keep their own fallback rather than being handed one, so the
     * choice of where a rejected value lands stays with the caller.
     */
    public static function isSiteRelative(?string $url): bool {
        if($url === null || $url === ""){
            return false;
        }

        // Tab/CR/LF anywhere: header() already refuses CR and LF, but a tab
        // passes it and is then removed by the URL parser, so the check has to
        // be on the whole string rather than only on the first characters.
        if(strpbrk($url, "\t\r\n") !== false){
            return false;
        }

        if($url[0] !== "/"){
            return false;
        }

        return !isset($url[1]) || ($url[1] !== "/" && $url[1] !== "\\");
    }

    /**
     * Send a Location and stop, discarding whatever the page had buffered.
     *
     * Deliberately NOT guarded with isSiteRelative(): this is the general
     * redirect helper, and the OAuth flow legitimately sends visitors to a
     * provider's authorize endpoint. The guard belongs at the call sites that
     * redirect to a URL derived from the request — see #[RequireLogin].
     *
     * Called ob_clean_end(), which is not a function; the real name is
     * ob_end_clean(). Anything reaching this would have died with a fatal
     * error instead of redirecting. It has no callers, which is presumably the
     * only reason nobody noticed — 147 places in core and modules write the
     * header by hand. The level check is because ob_end_clean() warns when
     * there is no buffer to end, and there is not one on every path: it is
     * Application::__construct() that calls ob_start().
     */
    public static function redirect($url){
        header("Location: ".$url) ;
        if(ob_get_level() > 0){
            ob_end_clean();
        }
        exit();
    }

    /**
     * The client IP, as opposed to the peer address.
     *
     * Behind Cloudflare, REMOTE_ADDR is only the POP's egress address, so
     * anything that rate-limits or bans on REMOTE_ADDR is really acting on
     * every visitor through that POP at once. This is the ONE resolver —
     * Application::banNefariousRequest(), RestrictIP::clientIp(), Auth::throttle()
     * and AuthToken::issue() all delegate here, so the write and read sides of
     * the auth throttle cannot drift apart again.
     *
     * Forwarding headers are believed ONLY when the peer is a Cloudflare edge
     * (TrustedProxy::isCloudflare()). They are ordinary request headers, so a
     * client connecting straight to the origin — which accepts *:443 with no
     * edge restriction, and whose address is published in this domain's own SPF
     * record — could otherwise claim to be any address it liked and be
     * rate-limited, banned, or IP-authorised as that address instead of its own.
     *
     * When the peer is not trusted, the peer IS the client, so REMOTE_ADDR is
     * returned. That fallback is always factually true; it is never a forgery.
     *
     * See clientIpIsVerified() before using the result for authorisation.
     */
    public static function clientIp(): string
    {
        $peer = trim($_SERVER['REMOTE_ADDR'] ?? '');

        // A direct connection cannot delegate identity. REMOTE_ADDR is settled
        // by the TCP handshake and is the only thing here an attacker cannot choose.
        if (!TrustedProxy::isCloudflare($peer)) {
            return $peer;
        }

        // Deliberately not a ?? chain. explode(',', '')[0] returns '' rather
        // than null, so any `?? $_SERVER['REMOTE_ADDR']` after it is dead code
        // and a direct-to-origin request resolves to ''. Both older call sites
        // carried exactly that bug before they were folded into this method —
        // RestrictIP failed closed on it, banNefariousRequest() failed open by
        // calling CloudFlare::block('').
        $cf = trim($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($cf !== '') {
            return $cf;
        }

        $xff = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
        if ($xff !== '') {
            return $xff;
        }

        return $peer;
    }

    /**
     * Is clientIp()'s answer trustworthy enough to make an access decision on?
     *
     * True in two cases, both of which an attacker cannot forge:
     *   - the peer is not a trusted proxy, so REMOTE_ADDR is the client and is
     *     settled by the TCP handshake;
     *   - the peer is a Cloudflare edge AND set CF-Connecting-IP, which
     *     Cloudflare controls and overwrites.
     *
     * False when the peer is trusted but only X-Forwarded-For is present. That
     * is a client-supplied chain rather than something the proxy vouches for,
     * so it is fine for rate-limit attribution and NOT fine for authorisation.
     */
    public static function clientIpIsVerified(): bool
    {
        $peer = trim($_SERVER['REMOTE_ADDR'] ?? '');

        if ($peer === '') {
            return false;
        }

        if (!TrustedProxy::isCloudflare($peer)) {
            return true;
        }

        return trim($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '') !== '';
    }

    /** The prefix of an API token, the credential #[AllowWithToken] accepts. */
    public const API_TOKEN_PREFIX = 'zk_';

    /**
     * The Authorization header, or null when the request has none.
     *
     * Read from HTTP_AUTHORIZATION, then REDIRECT_HTTP_AUTHORIZATION: after a
     * rewrite, Apache gives the header to PHP only under the second name.
     */
    public static function authorizationHeader(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        return is_string($header) && $header !== '' ? $header : null;
    }

    /**
     * The credential of an "Authorization: Bearer <credential>" header, or
     * null when the header is absent or is not a Bearer header.
     */
    public static function bearerToken(): ?string
    {
        $header = self::authorizationHeader();
        if ($header === null || !preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return null;
        }
        return $m[1];
    }

    /**
     * The API token the request presents, or null. An API token is a Bearer
     * credential that starts with API_TOKEN_PREFIX.
     *
     * Static and reads only $_SERVER, so it answers before a Request is built:
     * Application::__construct() asks it before it starts a session, because a
     * request that presents an API token gets no session (see there).
     */
    public static function apiToken(): ?string
    {
        $token = self::bearerToken();
        return $token !== null && str_starts_with($token, self::API_TOKEN_PREFIX) ? $token : null;
    }

    private function convertJSONtoPOST(){

        // Only auto-decode bodies that declare themselves as JSON. Raw binary
        // uploads (image/jpeg, application/octet-stream, …) must pass through
        // untouched so endpoints can read php://input themselves — decoding
        // them as JSON throws JSON_ERROR_UTF8 on perfectly valid bytes.
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (stripos($contentType, "application/json") === false) {
            return;
        }

        if(!$_POST &&
           !empty($xdata = file_get_contents("php://input"))
        ){
            $_POST = json_decode($xdata, true);
            /* json_last_error_msg() will literally say "no error" as its error message >_> */
            if (json_last_error() !== 0)
            {
                // A malformed JSON body is a client error — respond 400, not the
                // implicit 200 that exit() alone would send.
                http_response_code(400);
                header("Content-Type: application/json");
                exit(json_encode(
                            array(
                                "status"=>"error",
                                "code"=>400,
                                "msg"=>"Malformed JSON body: ".json_last_error_msg()
                                )
                            )
                    );
            }
        }
    }


/**
 * @function friendlyURLConverter
 * Converts requests-with-dashes to 
 *          requestWithCamelCase
 */
    private function friendlyURLConverter($url,$class=null)
    {
        $friendly = str_replace("-", " ", $url); 
        $urlwords = ucwords($friendly); 
        $friendly = str_replace(" ", "", $urlwords); 
        if($class === null){
            $friendly = lcfirst($friendly); 
        }
        return $friendly; 
    }




}
