<?php

namespace Zero\Core\Attribute;

use \Attribute;
use \Zero\Core\Console;
use \Zero\Core\Exception\HTTPError;
use \Zero\Core\Database;
use \Zero\Core\Request;

/**
 * AllowWithToken Attribute
 *
 * Authenticates API requests via Bearer token.
 * If a valid Authorization: Bearer zk_... header is present,
 * populates $_SESSION with user data so downstream attributes
 * (RequireLogin, RequireAuthLevel, etc.) work transparently.
 *
 * The login lasts for this request only. A request with an API token has no
 * PHP session (Application::__construct() starts none), so nothing is saved
 * and no session cookie is sent: each request must present the token, and a
 * revoked or expired token is refused at once. A session cookie sent with
 * the token is not read.
 *
 * If no Authorization header is present, passes through silently
 * to allow normal session-based authentication.
 *
 * Usage — must be declared BEFORE RequireLogin:
 *   #[AllowWithToken]
 *   #[RequireLogin]
 *   public function myEndpoint() { ... }
 */
#[Attribute]
class AllowWithToken {

    public $approved;

    public function __construct() {}

    /**
     * Check for Bearer token and authenticate if present
     *
     * @return bool Returns true to continue, throws HTTPError to halt
     */
    public function handler() {
        // Get the Authorization header. Request reads it, so this attribute
        // and Application::__construct() agree on what a token request is.
        // No header present — pass through for normal session auth
        if (Request::authorizationHeader() === null) {
            return $this->approved = true;
        }

        // Must be Bearer format
        $token = Request::bearerToken();
        if ($token === null) {
            Console::warn("AllowWithToken: malformed Authorization header");
            throw new HTTPError(401, "Invalid authorization header");
        }

        // Must be a zk_ prefixed token
        if (Request::apiToken() === null) {
            Console::warn("AllowWithToken: token missing zk_ prefix");
            throw new HTTPError(401, "Invalid API token format");
        }

        // Look up the token hash
        $hash = hash('sha256', $token);

        try {
            $db = Database::getConnection();

            $stmt = $db->prepare(
                "SELECT id, user_id, expires_at FROM api_tokens WHERE token_hash = ?"
            );
            $stmt->execute([$hash]);
            $tokenRow = $stmt->fetch();

            if (!$tokenRow) {
                Console::warn("AllowWithToken: token not found");
                throw new HTTPError(401, "Invalid API token");
            }

            // Check expiration
            if ($tokenRow['expires_at'] !== null && strtotime($tokenRow['expires_at']) < time()) {
                Console::warn("AllowWithToken: token expired");
                throw new HTTPError(401, "API token expired");
            }

            // Update last_used_at
            $update = $db->prepare("UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?");
            $update->execute([$tokenRow['id']]);

            // Load the user and build the session through the shared helper, so
            // API-token auth produces a session identical to an interactive
            // login. This block used to duplicate Auth::complete() by hand and
            // had drifted: no created_at, no login_provider, no session rotation.
            // There is no PHP session here, so establish() fills $_SESSION for
            // this request and rotates no session id.
            $user = \Zero\Core\Access\User::find((int) $tokenRow['user_id']);

            if (!$user) {
                Console::warn("AllowWithToken: user not found for token");
                throw new HTTPError(401, "Token owner not found");
            }

            if ($user->isDisabled()) {
                Console::warn("AllowWithToken: token owner is disabled");
                throw new HTTPError(401, "Token owner is disabled");
            }

            \Zero\Core\Session::establish($user);

            // Flag so downstream code can distinguish token-based auth.
            // Per request, like the rest of this login.
            $_SESSION['_api_token_auth'] = true;

            Console::info("AllowWithToken: authenticated user {$user->id} via API token");

        } catch (HTTPError $e) {
            // Deliberate 401s (invalid token, expired token, missing owner) are
            // client errors and must reach the client as such. HTTPError extends
            // \Exception, so without this they were swallowed by the catch below
            // and re-thrown as 500 "Authentication error".
            throw $e;
        } catch (\Exception $e) {
            \Zero\Core\Console::error("AllowWithToken error: " . $e->getMessage());
            throw new HTTPError(500, "Authentication error");
        }

        return $this->approved = true;
    }
}
