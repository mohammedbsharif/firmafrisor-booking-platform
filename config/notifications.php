<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Notification System Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the comprehensive notification and reminder system.
    | This handles all automated communications throughout the booking lifecycle.
    |
    */

    'enabled' => env('NOTIFICATIONS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for notification queue processing and worker management.
    |
    */

    'queue' => [
        'connection' => env('NOTIFICATION_QUEUE_CONNECTION', 'database'),
        'high_priority_queue' => env('NOTIFICATION_HIGH_PRIORITY_QUEUE', 'notifications-high'),
        'standard_queue' => env('NOTIFICATION_STANDARD_QUEUE', 'notifications'),
        'low_priority_queue' => env('NOTIFICATION_LOW_PRIORITY_QUEUE', 'notifications-low'),
        'dead_letter_queue' => env('NOTIFICATION_DEAD_LETTER_QUEUE', 'notifications-failed'),

        // Processing limits
        'batch_size' => env('NOTIFICATION_BATCH_SIZE', 100),
        'high_priority_batch_size' => env('NOTIFICATION_HIGH_PRIORITY_BATCH', 50),
        'processing_timeout' => env('NOTIFICATION_PROCESSING_TIMEOUT', 300), // 5 minutes
        'memory_limit' => env('NOTIFICATION_MEMORY_LIMIT', '512M'),

        // Worker configuration
        'max_workers' => env('NOTIFICATION_MAX_WORKERS', 3),
        'worker_sleep' => env('NOTIFICATION_WORKER_SLEEP', 3), // seconds
        'worker_max_jobs' => env('NOTIFICATION_WORKER_MAX_JOBS', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduler Configuration
    |--------------------------------------------------------------------------
    |
    | Cron job scheduling and timing configuration for cPanel compatibility.
    |
    */

    'scheduler' => [
        'enabled' => env('NOTIFICATION_SCHEDULER_ENABLED', true),

        // Cron job frequencies (in minutes)
        'high_priority_frequency' => env('NOTIFICATION_HIGH_PRIORITY_CRON', 1), // Every minute
        'standard_frequency' => env('NOTIFICATION_STANDARD_CRON', 5), // Every 5 minutes
        'retry_frequency' => env('NOTIFICATION_RETRY_CRON', 15), // Every 15 minutes
        'cleanup_frequency' => env('NOTIFICATION_CLEANUP_CRON', 60), // Every hour
        'analytics_frequency' => env('NOTIFICATION_ANALYTICS_CRON', 1440), // Daily

        // Processing windows
        'daily_start_time' => env('NOTIFICATION_DAILY_START', '07:00'),
        'daily_end_time' => env('NOTIFICATION_DAILY_END', '23:00'),
        'weekend_processing' => env('NOTIFICATION_WEEKEND_PROCESSING', true),
        'holiday_processing' => env('NOTIFICATION_HOLIDAY_PROCESSING', false),

        // Smart scheduling
        'respect_quiet_hours' => env('NOTIFICATION_RESPECT_QUIET_HOURS', true),
        'avoid_lunch_hours' => env('NOTIFICATION_AVOID_LUNCH', false),
        'lunch_start' => env('NOTIFICATION_LUNCH_START', '12:00'),
        'lunch_end' => env('NOTIFICATION_LUNCH_END', '13:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Timing Configuration
    |--------------------------------------------------------------------------
    |
    | Default timing settings for different notification types.
    | These can be overridden at the tenant level.
    |
    */

    'timing' => [
        'booking_confirmation' => [
            'delay_minutes' => env('NOTIFICATION_CONFIRMATION_DELAY', 0), // Immediate
            'expires_hours' => env('NOTIFICATION_CONFIRMATION_EXPIRES', 24),
        ],
        'appointment_reminder_24h' => [
            'hours_before' => env('NOTIFICATION_REMINDER_24H_HOURS', 24),
            'window_hours' => env('NOTIFICATION_REMINDER_24H_WINDOW', 2), // ±2 hours flexibility
            'expires_hours' => env('NOTIFICATION_REMINDER_24H_EXPIRES', 6),
        ],
        'appointment_reminder_2h' => [
            'hours_before' => env('NOTIFICATION_REMINDER_2H_HOURS', 2),
            'window_minutes' => env('NOTIFICATION_REMINDER_2H_WINDOW', 30), // ±30 min flexibility
            'expires_hours' => env('NOTIFICATION_REMINDER_2H_EXPIRES', 1),
        ],
        'follow_up_survey' => [
            'hours_after' => env('NOTIFICATION_FOLLOWUP_HOURS', 24),
            'max_hours_after' => env('NOTIFICATION_FOLLOWUP_MAX_HOURS', 168), // 1 week
            'expires_days' => env('NOTIFICATION_FOLLOWUP_EXPIRES', 30),
        ],
        'rebooking_suggestion' => [
            'days_after' => env('NOTIFICATION_REBOOKING_DAYS', 30),
            'expires_days' => env('NOTIFICATION_REBOOKING_EXPIRES', 60),
        ],
        'staff_daily_schedule' => [
            'send_time' => env('NOTIFICATION_STAFF_SCHEDULE_TIME', '07:00'),
            'advance_hours' => env('NOTIFICATION_STAFF_SCHEDULE_ADVANCE', 1),
        ],
        'staff_no_show_alert' => [
            'delay_minutes' => env('NOTIFICATION_NO_SHOW_DELAY', 15),
            'expires_hours' => env('NOTIFICATION_NO_SHOW_EXPIRES', 2),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Channel Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for different notification delivery channels.
    |
    */

    'channels' => [
        'email' => [
            'enabled' => env('NOTIFICATION_EMAIL_ENABLED', true),
            'default_mailer' => env('NOTIFICATION_EMAIL_MAILER', 'smtp'),
            'rate_limit_per_minute' => env('NOTIFICATION_EMAIL_RATE_LIMIT', 60),
            'daily_limit' => env('NOTIFICATION_EMAIL_DAILY_LIMIT', 10000),
            'track_opens' => env('NOTIFICATION_EMAIL_TRACK_OPENS', true),
            'track_clicks' => env('NOTIFICATION_EMAIL_TRACK_CLICKS', true),
            'include_ics' => env('NOTIFICATION_EMAIL_INCLUDE_ICS', true),
            'bounce_handling' => env('NOTIFICATION_EMAIL_BOUNCE_HANDLING', true),
        ],

        'sms' => [
            'enabled' => env('NOTIFICATION_SMS_ENABLED', false),
            'provider' => env('NOTIFICATION_SMS_PROVIDER', 'twilio'),
            'rate_limit_per_minute' => env('NOTIFICATION_SMS_RATE_LIMIT', 30),
            'daily_limit' => env('NOTIFICATION_SMS_DAILY_LIMIT', 1000),
            'cost_per_sms_cents' => env('NOTIFICATION_SMS_COST_CENTS', 7), // 0.07 DKK
            'max_length' => env('NOTIFICATION_SMS_MAX_LENGTH', 160),
            'international_enabled' => env('NOTIFICATION_SMS_INTERNATIONAL', false),
        ],

        'push' => [
            'enabled' => env('NOTIFICATION_PUSH_ENABLED', false),
            'provider' => env('NOTIFICATION_PUSH_PROVIDER', 'fcm'),
            'rate_limit_per_minute' => env('NOTIFICATION_PUSH_RATE_LIMIT', 100),
            'daily_limit' => env('NOTIFICATION_PUSH_DAILY_LIMIT', 50000),
            'time_to_live' => env('NOTIFICATION_PUSH_TTL', 86400), // 24 hours
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for handling failed notifications and retry logic.
    |
    */

    'retry' => [
        'max_attempts' => env('NOTIFICATION_MAX_RETRIES', 3),
        'backoff_strategy' => env('NOTIFICATION_RETRY_STRATEGY', 'exponential'), // linear, exponential
        'base_delay_minutes' => env('NOTIFICATION_RETRY_BASE_DELAY', 15),
        'max_delay_hours' => env('NOTIFICATION_RETRY_MAX_DELAY', 24),
        'exponential_multiplier' => env('NOTIFICATION_RETRY_MULTIPLIER', 2.0),

        // Failure categorization
        'permanent_failure_codes' => [
            'email' => ['550', '551', '553', 'bounced', 'rejected'],
            'sms' => ['invalid_number', 'blocked', 'undeliverable'],
            'push' => ['invalid_token', 'unregistered'],
        ],

        // Channel fallback
        'enable_fallback' => env('NOTIFICATION_ENABLE_FALLBACK', true),
        'fallback_chains' => [
            'email' => ['sms'], // If email fails, try SMS
            'sms' => ['email'], // If SMS fails, try email
            'push' => ['email', 'sms'], // If push fails, try email then SMS
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Template Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for notification template management and rendering.
    |
    */

    'templates' => [
        'cache_enabled' => env('NOTIFICATION_TEMPLATE_CACHE', true),
        'cache_ttl' => env('NOTIFICATION_TEMPLATE_CACHE_TTL', 3600), // 1 hour
        'default_locale' => env('NOTIFICATION_DEFAULT_LOCALE', 'da'),
        'supported_locales' => ['da', 'en', 'de', 'sv', 'no'],

        // Template paths
        'email_path' => env('NOTIFICATION_EMAIL_TEMPLATE_PATH', 'emails/notifications'),
        'sms_path' => env('NOTIFICATION_SMS_TEMPLATE_PATH', 'sms/notifications'),
        'tenant_override_path' => env('NOTIFICATION_TENANT_TEMPLATE_PATH', 'emails/tenant'),

        // Template versioning
        'enable_versioning' => env('NOTIFICATION_TEMPLATE_VERSIONING', true),
        'default_version' => env('NOTIFICATION_TEMPLATE_DEFAULT_VERSION', 'v1'),

        // A/B testing
        'ab_testing_enabled' => env('NOTIFICATION_AB_TESTING', false),
        'ab_test_sample_size' => env('NOTIFICATION_AB_TEST_SAMPLE', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Smart Scheduling Configuration
    |--------------------------------------------------------------------------
    |
    | AI-powered timing optimization and intelligent scheduling.
    |
    */

    'smart_scheduling' => [
        'enabled' => env('NOTIFICATION_SMART_SCHEDULING', true),

        // Quiet hours
        'default_quiet_start' => env('NOTIFICATION_QUIET_START', '22:00'),
        'default_quiet_end' => env('NOTIFICATION_QUIET_END', '08:00'),

        // Business hours optimization
        'optimize_for_business_hours' => env('NOTIFICATION_OPTIMIZE_BUSINESS_HOURS', true),
        'weekend_delay_enabled' => env('NOTIFICATION_WEEKEND_DELAY', true),
        'holiday_delay_enabled' => env('NOTIFICATION_HOLIDAY_DELAY', true),

        // Learning and optimization
        'engagement_tracking' => env('NOTIFICATION_ENGAGEMENT_TRACKING', true),
        'optimal_time_learning' => env('NOTIFICATION_OPTIMAL_TIME_LEARNING', true),
        'learning_sample_size' => env('NOTIFICATION_LEARNING_SAMPLE_SIZE', 100),

        // Delivery window optimization
        'delivery_window_optimization' => env('NOTIFICATION_DELIVERY_WINDOW_OPT', true),
        'max_delivery_delay_hours' => env('NOTIFICATION_MAX_DELIVERY_DELAY', 6),
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for optimizing notification system performance.
    |
    */

    'performance' => [
        'enable_caching' => env('NOTIFICATION_ENABLE_CACHING', true),
        'cache_driver' => env('NOTIFICATION_CACHE_DRIVER', 'redis'),

        // Database optimization
        'enable_read_replicas' => env('NOTIFICATION_READ_REPLICAS', false),
        'connection_pooling' => env('NOTIFICATION_CONNECTION_POOLING', true),
        'query_timeout' => env('NOTIFICATION_QUERY_TIMEOUT', 30),

        // Memory management
        'enable_chunking' => env('NOTIFICATION_ENABLE_CHUNKING', true),
        'chunk_size' => env('NOTIFICATION_CHUNK_SIZE', 1000),
        'memory_cleanup_frequency' => env('NOTIFICATION_MEMORY_CLEANUP', 100),

        // Parallel processing
        'enable_parallel_processing' => env('NOTIFICATION_PARALLEL_PROCESSING', false),
        'max_parallel_workers' => env('NOTIFICATION_MAX_PARALLEL_WORKERS', 4),
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for notification analytics and reporting.
    |
    */

    'analytics' => [
        'enabled' => env('NOTIFICATION_ANALYTICS_ENABLED', true),
        'detailed_tracking' => env('NOTIFICATION_DETAILED_TRACKING', true),
        'real_time_metrics' => env('NOTIFICATION_REALTIME_METRICS', true),

        // Data retention
        'raw_data_retention_days' => env('NOTIFICATION_RAW_RETENTION', 90),
        'aggregated_data_retention_days' => env('NOTIFICATION_AGGREGATED_RETENTION', 365),
        'analytics_cleanup_enabled' => env('NOTIFICATION_ANALYTICS_CLEANUP', true),

        // Metrics collection
        'collect_delivery_metrics' => env('NOTIFICATION_COLLECT_DELIVERY_METRICS', true),
        'collect_engagement_metrics' => env('NOTIFICATION_COLLECT_ENGAGEMENT_METRICS', true),
        'collect_cost_metrics' => env('NOTIFICATION_COLLECT_COST_METRICS', true),
        'collect_performance_metrics' => env('NOTIFICATION_COLLECT_PERFORMANCE_METRICS', true),

        // Dashboard and reporting
        'dashboard_enabled' => env('NOTIFICATION_DASHBOARD_ENABLED', true),
        'daily_reports' => env('NOTIFICATION_DAILY_REPORTS', true),
        'weekly_reports' => env('NOTIFICATION_WEEKLY_REPORTS', true),
        'anomaly_detection' => env('NOTIFICATION_ANOMALY_DETECTION', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | GDPR Compliance Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for GDPR compliance and data protection.
    |
    */

    'gdpr' => [
        'compliance_enabled' => env('NOTIFICATION_GDPR_COMPLIANCE', true),
        'require_explicit_consent' => env('NOTIFICATION_REQUIRE_CONSENT', true),
        'double_opt_in' => env('NOTIFICATION_DOUBLE_OPT_IN', false),

        // Consent management
        'consent_expiry_months' => env('NOTIFICATION_CONSENT_EXPIRY', 24),
        'consent_renewal_reminder' => env('NOTIFICATION_CONSENT_RENEWAL_REMINDER', true),
        'granular_consent' => env('NOTIFICATION_GRANULAR_CONSENT', true),

        // Data retention
        'auto_cleanup_enabled' => env('NOTIFICATION_AUTO_CLEANUP', true),
        'cleanup_after_days' => env('NOTIFICATION_CLEANUP_DAYS', 365),
        'anonymize_after_days' => env('NOTIFICATION_ANONYMIZE_DAYS', 730),

        // Privacy features
        'data_minimization' => env('NOTIFICATION_DATA_MINIMIZATION', true),
        'encryption_at_rest' => env('NOTIFICATION_ENCRYPTION_AT_REST', true),
        'audit_trail' => env('NOTIFICATION_AUDIT_TRAIL', true),

        // Rights compliance
        'right_to_access' => env('NOTIFICATION_RIGHT_TO_ACCESS', true),
        'right_to_rectification' => env('NOTIFICATION_RIGHT_TO_RECTIFICATION', true),
        'right_to_erasure' => env('NOTIFICATION_RIGHT_TO_ERASURE', true),
        'right_to_portability' => env('NOTIFICATION_RIGHT_TO_PORTABILITY', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Configuration
    |--------------------------------------------------------------------------
    |
    | Security settings for notification delivery and content protection.
    |
    */

    'security' => [
        'encrypt_content' => env('NOTIFICATION_ENCRYPT_CONTENT', false),
        'sign_messages' => env('NOTIFICATION_SIGN_MESSAGES', false),
        'verify_ssl' => env('NOTIFICATION_VERIFY_SSL', true),

        // Content security
        'sanitize_content' => env('NOTIFICATION_SANITIZE_CONTENT', true),
        'max_content_length' => env('NOTIFICATION_MAX_CONTENT_LENGTH', 65535),
        'allow_html' => env('NOTIFICATION_ALLOW_HTML', true),
        'strip_scripts' => env('NOTIFICATION_STRIP_SCRIPTS', true),

        // Rate limiting and DDoS protection
        'rate_limiting_enabled' => env('NOTIFICATION_RATE_LIMITING', true),
        'ddos_protection' => env('NOTIFICATION_DDOS_PROTECTION', true),
        'max_requests_per_minute' => env('NOTIFICATION_MAX_REQUESTS_PER_MINUTE', 1000),

        // Webhook security
        'webhook_signature_verification' => env('NOTIFICATION_WEBHOOK_VERIFY', true),
        'webhook_ip_whitelist' => env('NOTIFICATION_WEBHOOK_IP_WHITELIST', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for system monitoring and alerting.
    |
    */

    'monitoring' => [
        'enabled' => env('NOTIFICATION_MONITORING_ENABLED', true),
        'health_check_enabled' => env('NOTIFICATION_HEALTH_CHECK', true),
        'alerting_enabled' => env('NOTIFICATION_ALERTING_ENABLED', true),

        // Health check thresholds
        'queue_size_warning' => env('NOTIFICATION_QUEUE_WARNING', 10000),
        'queue_size_critical' => env('NOTIFICATION_QUEUE_CRITICAL', 50000),
        'failure_rate_warning' => env('NOTIFICATION_FAILURE_RATE_WARNING', 10), // percent
        'failure_rate_critical' => env('NOTIFICATION_FAILURE_RATE_CRITICAL', 25), // percent
        'processing_delay_warning' => env('NOTIFICATION_DELAY_WARNING', 300), // seconds
        'processing_delay_critical' => env('NOTIFICATION_DELAY_CRITICAL', 900), // seconds

        // Alert channels
        'alert_email' => env('NOTIFICATION_ALERT_EMAIL', 'admin@firmafrisor.dk'),
        'alert_slack_webhook' => env('NOTIFICATION_ALERT_SLACK_WEBHOOK'),
        'alert_sms_number' => env('NOTIFICATION_ALERT_SMS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Testing and Development
    |--------------------------------------------------------------------------
    |
    | Settings for testing and development environments.
    |
    */

    'testing' => [
        'sandbox_mode' => env('NOTIFICATION_SANDBOX_MODE', false),
        'test_mode' => env('NOTIFICATION_TEST_MODE', false),
        'log_all_notifications' => env('NOTIFICATION_LOG_ALL', false),
        'fake_delivery' => env('NOTIFICATION_FAKE_DELIVERY', false),

        // Test settings
        'test_email_recipients' => env('NOTIFICATION_TEST_EMAILS', 'test@firmafrisor.dk'),
        'test_sms_numbers' => env('NOTIFICATION_TEST_SMS', '+4512345678'),
        'override_timing' => env('NOTIFICATION_OVERRIDE_TIMING', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature Flags
    |--------------------------------------------------------------------------
    |
    | Feature flags for enabling/disabling specific functionality.
    |
    */

    'features' => [
        'smart_timing' => env('NOTIFICATION_FEATURE_SMART_TIMING', true),
        'ab_testing' => env('NOTIFICATION_FEATURE_AB_TESTING', false),
        'machine_learning' => env('NOTIFICATION_FEATURE_ML', false),
        'advanced_analytics' => env('NOTIFICATION_FEATURE_ADVANCED_ANALYTICS', true),
        'webhook_delivery' => env('NOTIFICATION_FEATURE_WEBHOOKS', false),
        'third_party_integrations' => env('NOTIFICATION_FEATURE_INTEGRATIONS', false),
    ],
];