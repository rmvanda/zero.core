<?php
namespace Zero\Core\Module\Auth\Model;

use Zero\Core\Database;

/**
 * Username/password credentials (`user_credential`), for the optional password
 * sign-in at POST /auth/password.
 *
 * Off unless the site defines AUTH_PASSWORD_LOGIN=1. Meant for demo and test
 * accounts: rows are written from the command line
 * (core/modules/Auth/bin/set-password.php), and there is no self-service
 * registration or reset. Schema: core/sql/migrations/auth_user_credential.sql.
 */
final class Credential
{
    /** A real hash of a throwaway string, checked on a miss to even out timing. */
    private const DUMMY_HASH = '$2y$12$PCNlp9DJil1KrkqSDk3/0Ow8riRvWKLJm8ogtPmeCHIFuq8IHJvIK';

    /** Is password sign-in switched on for this site? */
    public static function enabled(): bool
    {
        return defined('AUTH_PASSWORD_LOGIN') && (int) AUTH_PASSWORD_LOGIN === 1;
    }

    /**
     * The users.id whose credentials match, or null.
     *
     * $login is a username or the account's email address. The hash is checked
     * even when no row matches, against a throwaway hash, so a miss takes about
     * as long as a wrong password.
     */
    public static function verify(string $login, string $password): ?int
    {
        $login = trim($login);
        if ($login === '' || $password === '') {
            return null;
        }

        $stmt = Database::getConnection()->prepare(
            "SELECT c.user_id, c.password_hash
               FROM user_credential c
               JOIN users u ON u.id = c.user_id
              WHERE c.username = ? OR u.email = ?
              LIMIT 1"
        );
        $stmt->execute([$login, \Zero\Core\Access\User::normalizeEmail($login)]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            password_verify($password, self::DUMMY_HASH);
            return null;
        }
        if (!password_verify($password, $row['password_hash'])) {
            return null;
        }

        $userId = (int) $row['user_id'];

        // Rehash when PHP's default algorithm or cost has moved on.
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            self::write($userId, null, $password);
        }
        Database::getConnection()
            ->prepare("UPDATE user_credential SET last_login_at = NOW() WHERE user_id = ?")
            ->execute([$userId]);

        return $userId;
    }

    /**
     * Create or replace a user's credentials. A null $username keeps the stored one.
     */
    public static function write(int $userId, ?string $username, string $password): void
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $db   = Database::getConnection();

        if ($username === null) {
            $db->prepare("UPDATE user_credential SET password_hash = ? WHERE user_id = ?")
               ->execute([$hash, $userId]);
            return;
        }

        $db->prepare(
            "INSERT INTO user_credential (user_id, username, password_hash) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE username = VALUES(username), password_hash = VALUES(password_hash)"
        )->execute([$userId, trim($username), $hash]);
    }

    /** Remove a user's credentials, so they can only sign in by email link. */
    public static function forget(int $userId): void
    {
        Database::getConnection()
            ->prepare("DELETE FROM user_credential WHERE user_id = ?")
            ->execute([$userId]);
    }
}
