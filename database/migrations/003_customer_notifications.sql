-- Customer notification channels, language and login two-factor authentication.
-- Apply once to existing installations after 002.

ALTER TABLE users
    ADD COLUMN two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER email_verified_at;

CREATE TABLE user_notification_preferences (
    user_id INT UNSIGNED NOT NULL PRIMARY KEY,
    preferred_language ENUM('en', 'mr') NOT NULL DEFAULT 'en',
    email_updates TINYINT(1) NOT NULL DEFAULT 1,
    sms_updates TINYINT(1) NOT NULL DEFAULT 1,
    email_marketing TINYINT(1) NOT NULL DEFAULT 0,
    sms_marketing TINYINT(1) NOT NULL DEFAULT 0,
    sms_security TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_notification_preferences_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
