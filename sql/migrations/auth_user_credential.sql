-- Username/password credentials for the optional password sign-in
-- (POST /auth/password). Only read when the site defines AUTH_PASSWORD_LOGIN=1
-- (e.g. in app/config/auth.ini); a site that leaves it off never touches this table.
--
-- Intended for demo/test accounts, not as a primary sign-in method: there is no
-- self-service registration or reset for these rows. They are written by
-- core/modules/Auth/bin/set-password.php.
--
-- One row per account. The username is separate from users.email so a demo
-- account can sign in as "admin" rather than an address. password_hash holds
-- PHP password_hash() output (PASSWORD_DEFAULT), never the password itself.
CREATE TABLE IF NOT EXISTS user_credential (
    user_id       INT UNSIGNED NOT NULL PRIMARY KEY,
    -- Case-insensitive collation on purpose: "Admin" and "admin" are one login.
    username      VARCHAR(64)  NOT NULL,
    password_hash VARCHAR(255) COLLATE utf8mb4_bin NOT NULL,
    last_login_at DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
