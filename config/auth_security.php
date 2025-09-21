<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Authentication Security Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure the security settings for the authentication
    | system including password policies, session management, 2FA settings,
    | and rate limiting configurations.
    |
    */

    'passwords' => [
        /*
        |--------------------------------------------------------------------------
        | Password Policy
        |--------------------------------------------------------------------------
        */
        'policy' => [
            'min_length' => env('AUTH_PASSWORD_MIN_LENGTH', 8),
            'max_length' => env('AUTH_PASSWORD_MAX_LENGTH', 128),
            'require_uppercase' => env('AUTH_PASSWORD_REQUIRE_UPPERCASE', true),
            'require_lowercase' => env('AUTH_PASSWORD_REQUIRE_LOWERCASE', true),
            'require_numbers' => env('AUTH_PASSWORD_REQUIRE_NUMBERS', true),
            'require_symbols' => env('AUTH_PASSWORD_REQUIRE_SYMBOLS', true),
            'min_unique_chars' => env('AUTH_PASSWORD_MIN_UNIQUE_CHARS', 4),
            'max_consecutive_chars' => env('AUTH_PASSWORD_MAX_CONSECUTIVE_CHARS', 3),
        ],

        /*
        |--------------------------------------------------------------------------
        | Password History
        |--------------------------------------------------------------------------
        */
        'history' => [
            'enabled' => env('AUTH_PASSWORD_HISTORY_ENABLED', true),
            'count' => env('AUTH_PASSWORD_HISTORY_COUNT', 5),
        ],

        /*
        |--------------------------------------------------------------------------
        | Password Expiration
        |--------------------------------------------------------------------------
        */
        'expiration' => [
            'enabled' => env('AUTH_PASSWORD_EXPIRATION_ENABLED', false),
            'days' => env('AUTH_PASSWORD_EXPIRATION_DAYS', 90),
            'warning_days' => env('AUTH_PASSWORD_EXPIRATION_WARNING_DAYS', 7),
        ],

        /*
        |--------------------------------------------------------------------------
        | Password Strength
        |--------------------------------------------------------------------------
        */
        'strength' => [
            'min_score' => env('AUTH_PASSWORD_MIN_STRENGTH_SCORE', 3), // 1-5 scale
            'dictionary_check' => env('AUTH_PASSWORD_DICTIONARY_CHECK', true),
            'common_passwords_check' => env('AUTH_PASSWORD_COMMON_CHECK', true),
        ],
    ],

    'two_factor' => [
        /*
        |--------------------------------------------------------------------------
        | 2FA Configuration
        |--------------------------------------------------------------------------
        */
        'enabled' => env('AUTH_2FA_ENABLED', true),
        'required_for_admins' => env('AUTH_2FA_REQUIRED_FOR_ADMINS', true),
        'required_for_managers' => env('AUTH_2FA_REQUIRED_FOR_MANAGERS', false),
        'grace_period_hours' => env('AUTH_2FA_GRACE_PERIOD_HOURS', 24),

        /*
        |--------------------------------------------------------------------------
        | TOTP Settings
        |--------------------------------------------------------------------------
        */
        'totp' => [
            'window' => env('AUTH_2FA_TOTP_WINDOW', 1), // 30 second windows
            'issuer' => env('AUTH_2FA_ISSUER', config('app.name')),
            'algorithm' => env('AUTH_2FA_ALGORITHM', 'sha1'),
            'digits' => env('AUTH_2FA_DIGITS', 6),
            'period' => env('AUTH_2FA_PERIOD', 30),
        ],

        /*
        |--------------------------------------------------------------------------
        | Backup Codes
        |--------------------------------------------------------------------------
        */
        'backup_codes' => [
            'count' => env('AUTH_2FA_BACKUP_CODES_COUNT', 8),
            'length' => env('AUTH_2FA_BACKUP_CODES_LENGTH', 8),
            'regenerate_threshold' => env('AUTH_2FA_BACKUP_CODES_THRESHOLD', 2),
        ],
    ],

    'sessions' => [
        /*
        |--------------------------------------------------------------------------
        | Session Management
        |--------------------------------------------------------------------------
        */
        'lifetime_minutes' => env('AUTH_SESSION_LIFETIME', 120),
        'extend_on_activity' => env('AUTH_SESSION_EXTEND_ON_ACTIVITY', true),
        'max_concurrent_sessions' => env('AUTH_SESSION_MAX_CONCURRENT', 3),
        'cleanup_interval_hours' => env('AUTH_SESSION_CLEANUP_INTERVAL', 24),

        /*
        |--------------------------------------------------------------------------
        | Session Security
        |--------------------------------------------------------------------------
        */
        'timeout_warning_minutes' => env('AUTH_SESSION_TIMEOUT_WARNING', 5),
        'force_logout_on_ip_change' => env('AUTH_SESSION_FORCE_LOGOUT_IP_CHANGE', false),
        'track_device_fingerprints' => env('AUTH_SESSION_TRACK_DEVICES', true),

        /*
        |--------------------------------------------------------------------------
        | Trusted Devices
        |--------------------------------------------------------------------------
        */
        'trusted_devices' => [
            'enabled' => env('AUTH_TRUSTED_DEVICES_ENABLED', true),
            'max_devices' => env('AUTH_TRUSTED_DEVICES_MAX', 10),
            'remember_duration_days' => env('AUTH_TRUSTED_DEVICES_DURATION', 30),
        ],
    ],

    'rate_limiting' => [
        /*
        |--------------------------------------------------------------------------
        | Authentication Rate Limiting
        |--------------------------------------------------------------------------
        */
        'login' => [
            'max_attempts' => env('AUTH_RATE_LIMIT_LOGIN_ATTEMPTS', 5),
            'decay_minutes' => env('AUTH_RATE_LIMIT_LOGIN_DECAY', 15),
            'lockout_duration' => env('AUTH_RATE_LIMIT_LOGIN_LOCKOUT', 15),
        ],

        '2fa' => [
            'max_attempts' => env('AUTH_RATE_LIMIT_2FA_ATTEMPTS', 3),
            'decay_minutes' => env('AUTH_RATE_LIMIT_2FA_DECAY', 10),
        ],

        'password_reset' => [
            'max_attempts' => env('AUTH_RATE_LIMIT_PASSWORD_ATTEMPTS', 3),
            'decay_minutes' => env('AUTH_RATE_LIMIT_PASSWORD_DECAY', 60),
        ],

        /*
        |--------------------------------------------------------------------------
        | IP-based Rate Limiting
        |--------------------------------------------------------------------------
        */
        'ip_based' => [
            'enabled' => env('AUTH_RATE_LIMIT_IP_ENABLED', true),
            'max_attempts_per_ip' => env('AUTH_RATE_LIMIT_IP_ATTEMPTS', 10),
            'decay_minutes' => env('AUTH_RATE_LIMIT_IP_DECAY', 15),
        ],
    ],

    'account_security' => [
        /*
        |--------------------------------------------------------------------------
        | Account Lockout
        |--------------------------------------------------------------------------
        */
        'lockout' => [
            'max_failed_attempts' => env('AUTH_LOCKOUT_MAX_ATTEMPTS', 5),
            'lockout_duration_minutes' => env('AUTH_LOCKOUT_DURATION', 30),
            'auto_unlock' => env('AUTH_LOCKOUT_AUTO_UNLOCK', true),
            'notify_admin' => env('AUTH_LOCKOUT_NOTIFY_ADMIN', true),
        ],

        /*
        |--------------------------------------------------------------------------
        | Suspicious Activity Detection
        |--------------------------------------------------------------------------
        */
        'suspicious_activity' => [
            'enabled' => env('AUTH_SUSPICIOUS_ACTIVITY_ENABLED', true),
            'new_ip_threshold_hours' => env('AUTH_SUSPICIOUS_IP_THRESHOLD', 24),
            'multiple_ip_threshold' => env('AUTH_SUSPICIOUS_IP_COUNT', 3),
            'failed_attempts_threshold' => env('AUTH_SUSPICIOUS_FAILED_THRESHOLD', 3),
            'notify_user' => env('AUTH_SUSPICIOUS_NOTIFY_USER', true),
            'notify_admin' => env('AUTH_SUSPICIOUS_NOTIFY_ADMIN', true),
        ],
    ],

    'notifications' => [
        /*
        |--------------------------------------------------------------------------
        | Security Notifications
        |--------------------------------------------------------------------------
        */
        'channels' => [
            'email' => env('AUTH_NOTIFICATIONS_EMAIL', true),
            'sms' => env('AUTH_NOTIFICATIONS_SMS', false),
            'slack' => env('AUTH_NOTIFICATIONS_SLACK', false),
        ],

        'events' => [
            'login_success' => env('AUTH_NOTIFY_LOGIN_SUCCESS', false),
            'login_failure' => env('AUTH_NOTIFY_LOGIN_FAILURE', true),
            'password_change' => env('AUTH_NOTIFY_PASSWORD_CHANGE', true),
            '2fa_enabled' => env('AUTH_NOTIFY_2FA_ENABLED', true),
            '2fa_disabled' => env('AUTH_NOTIFY_2FA_DISABLED', true),
            'account_locked' => env('AUTH_NOTIFY_ACCOUNT_LOCKED', true),
            'suspicious_activity' => env('AUTH_NOTIFY_SUSPICIOUS_ACTIVITY', true),
            'new_device_login' => env('AUTH_NOTIFY_NEW_DEVICE', true),
        ],
    ],

    'audit' => [
        /*
        |--------------------------------------------------------------------------
        | Security Audit Logging
        |--------------------------------------------------------------------------
        */
        'enabled' => env('AUTH_AUDIT_ENABLED', true),
        'retention_days' => env('AUTH_AUDIT_RETENTION_DAYS', 90),
        'log_successful_logins' => env('AUTH_AUDIT_LOG_SUCCESSFUL_LOGINS', true),
        'log_failed_logins' => env('AUTH_AUDIT_LOG_FAILED_LOGINS', true),
        'log_password_changes' => env('AUTH_AUDIT_LOG_PASSWORD_CHANGES', true),
        'log_2fa_events' => env('AUTH_AUDIT_LOG_2FA_EVENTS', true),
        'log_session_events' => env('AUTH_AUDIT_LOG_SESSION_EVENTS', true),

        /*
        |--------------------------------------------------------------------------
        | Data Retention
        |--------------------------------------------------------------------------
        */
        'cleanup' => [
            'login_attempts_days' => env('AUTH_CLEANUP_LOGIN_ATTEMPTS_DAYS', 30),
            'security_events_days' => env('AUTH_CLEANUP_SECURITY_EVENTS_DAYS', 90),
            'password_history_days' => env('AUTH_CLEANUP_PASSWORD_HISTORY_DAYS', 365),
            'session_history_days' => env('AUTH_CLEANUP_SESSION_HISTORY_DAYS', 30),
        ],
    ],

    'recovery' => [
        /*
        |--------------------------------------------------------------------------
        | Account Recovery
        |--------------------------------------------------------------------------
        */
        'password_reset' => [
            'token_lifetime_minutes' => env('AUTH_PASSWORD_RESET_TOKEN_LIFETIME', 60),
            'throttle_minutes' => env('AUTH_PASSWORD_RESET_THROTTLE', 5),
            'max_requests_per_hour' => env('AUTH_PASSWORD_RESET_MAX_REQUESTS', 3),
        ],

        'account_unlock' => [
            'token_lifetime_minutes' => env('AUTH_ACCOUNT_UNLOCK_TOKEN_LIFETIME', 60),
            'auto_unlock_after_hours' => env('AUTH_ACCOUNT_AUTO_UNLOCK_HOURS', 24),
        ],
    ],

    'compliance' => [
        /*
        |--------------------------------------------------------------------------
        | Compliance Settings
        |--------------------------------------------------------------------------
        */
        'gdpr' => [
            'enabled' => env('AUTH_GDPR_ENABLED', true),
            'data_export' => env('AUTH_GDPR_DATA_EXPORT', true),
            'data_deletion' => env('AUTH_GDPR_DATA_DELETION', true),
            'consent_tracking' => env('AUTH_GDPR_CONSENT_TRACKING', true),
        ],

        'password_requirements' => [
            'display_policy' => env('AUTH_DISPLAY_PASSWORD_POLICY', true),
            'enforce_on_reset' => env('AUTH_ENFORCE_POLICY_ON_RESET', true),
            'grace_period_days' => env('AUTH_POLICY_GRACE_PERIOD_DAYS', 7),
        ],
    ],
];