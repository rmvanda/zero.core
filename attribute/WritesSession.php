<?php

namespace Zero\Core\Attribute;

use \Attribute;
use \Zero\Core\Session;

/**
 * WritesSession Attribute
 *
 * The endpoint writes to $_SESSION. The session is read only by default
 * (Session::read()): it is read without a lock and nothing written to it is
 * saved. This attribute opens it for writing (Session::start()) before the
 * endpoint runs: the lock is taken and the session read again, so a value the
 * endpoint reads and writes back (a balance, a single-use nonce) cannot be
 * changed by another request in between. Without a session, it starts one.
 *
 * Usage — last, after the gates and the request-shape checks, so a request
 * that is refused takes no lock and starts no session:
 *   #[AllowedMethods('POST')]
 *   #[WritesSession]
 *   public function spin() { ... }
 *
 * An endpoint that writes without it loses the write, and
 * Session::checkUnsaved() reports it in the PHP error log.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
class WritesSession {

    public $approved;

    public function handler() {
        Session::start();
        return $this->approved = true;
    }
}
