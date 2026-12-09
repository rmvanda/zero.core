<?php

namespace Zero\Core\Attribute;
use \Attribute;
use \Zero\Core\Console;
use \Zero\Core\Exception\HTTPError;

#[Attribute]
class RequireAuthLevel{

    public $approved; // never actually get used, but is there if needed. 

    public function __construct(public $level = 9){}

    public function handler(){
        // The user id checked FIRST, before touching Session::user(): with no
        // login there is nothing to look up, and current()->authLevel() is
        // a database-backed call (memoized, but still a query) — no sense
        // paying for it just to be denied a line later. Not session_status():
        // a request with an API token has no session but has a login (see
        // Application::__construct()).
        if (\Zero\Core\Session::userId() === null) {
            Console::warn("RequireAuthLevel attribute blocked request: required level {$this->level}, user level: none");
            throw new HTTPError(401, "Authentication required");
        }

        // Reads through Session::user()->authLevel() (database, memoized per
        // instance) rather than a session cache, so a revoked/raised auth
        // level takes effect on the very next request.
        $userLevel = \Zero\Core\Session::user()?->authLevel() ?? 0;

        if( !$userLevel
            ||  $userLevel < $this->level
        ){
            Console::warn("RequireAuthLevel attribute blocked request: required level {$this->level}, user level: " . ($userLevel ?: 'none'));
            throw new HTTPError(401, "Authentication required");
        }
        return $this->approved = true;
    }

}
