<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Audit System Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains all the configuration options for the comprehensive
    | audit logging and security monitoring system.
    |
    */

    'enabled' => env('AUDIT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Logging Configuration
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'async_processing' => env('AUDIT_ASYNC_PROCESSING', true),
        'batch_processing' => env('AUDIT_BATCH_PROCESSING', true),
        'batch_size' => env('AUDIT_BATCH_SIZE', 50),
        'high_volume_threshold' => env('AUDIT_HIGH_VOLUME_THRESHOLD', 100), // events per minute

        // What to log
        'log_successful_requests' => env('AUDIT_LOG_SUCCESSFUL_REQUESTS', true),
        'log_failed_requests' => env('AUDIT_LOG_FAILED_REQUESTS', true),
        'log_system_events' => env('AUDIT_LOG_SYSTEM_EVENTS', true),
        'log_model_changes' => env('AUDIT_LOG_MODEL_CHANGES', true),

        // Performance settings
        'skip_assets' => env('AUDIT_SKIP_ASSETS', true),
        'skip_health_checks' => env('AUDIT_SKIP_HEALTH_CHECKS', true),
        'execution_time_threshold' => env('AUDIT_EXECUTION_TIME_THRESHOLD', 10000), // ms
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Monitoring
    |--------------------------------------------------------------------------
    */
    'security' => [
        'threat_detection_enabled' => env('AUDIT_THREAT_DETECTION', true),
        'automated_response_enabled' => env('AUDIT_AUTOMATED_RESPONSE', true),
        'behavioral_analysis_enabled' => env('AUDIT_BEHAVIORAL_ANALYSIS', true),

        // Threat thresholds
        'brute_force_threshold' => env('AUDIT_BRUTE_FORCE_THRESHOLD', 5),
        'brute_force_window_minutes' => env('AUDIT_BRUTE_FORCE_WINDOW', 15),
        'credential_stuffing_threshold' => env('AUDIT_CREDENTIAL_STUFFING_THRESHOLD', 20),
        'data_scraping_threshold' => env('AUDIT_DATA_SCRAPING_THRESHOLD', 100),
        'anomaly_score_threshold' => env('AUDIT_ANOMALY_THRESHOLD', 0.7),

        // IP blocking
        'ip_blocking_enabled' => env('AUDIT_IP_BLOCKING', true),
        'ip_block_duration_minutes' => env('AUDIT_IP_BLOCK_DURATION', 60),
        'rate_limit_duration_minutes' => env('AUDIT_RATE_LIMIT_DURATION', 15),

        // Account security
        'account_lockout_enabled' => env('AUDIT_ACCOUNT_LOCKOUT', true),
        'require_2fa_on_threat' => env('AUDIT_REQUIRE_2FA_ON_THREAT', true),
        'force_password_reset_on_takeover' => env('AUDIT_FORCE_PASSWORD_RESET', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Activity Tracking
    |--------------------------------------------------------------------------
    */
    'activity_tracking' => [
        'enabled' => env('AUDIT_ACTIVITY_TRACKING', true),
        'real_time_analysis' => env('AUDIT_REAL_TIME_ANALYSIS', true),
        'behavioral_baseline_enabled' => env('AUDIT_BEHAVIORAL_BASELINE', true),

        // User profiling
        'baseline_calculation_days' => env('AUDIT_BASELINE_DAYS', 30),
        'anomaly_detection_sensitivity' => env('AUDIT_ANOMALY_SENSITIVITY', 'medium'), // low, medium, high
        'risk_score_calculation_interval' => env('AUDIT_RISK_CALCULATION_INTERVAL', 'daily'),

        // Activity patterns
        'track_time_patterns' => env('AUDIT_TRACK_TIME_PATTERNS', true),
        'track_location_patterns' => env('AUDIT_TRACK_LOCATION_PATTERNS', true),
        'track_device_patterns' => env('AUDIT_TRACK_DEVICE_PATTERNS', true),
        'track_sequence_patterns' => env('AUDIT_TRACK_SEQUENCE_PATTERNS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Data Retention
    |--------------------------------------------------------------------------
    */
    'retention' => [
        'enabled' => env('AUDIT_RETENTION_ENABLED', true),
        'cleanup_schedule' => env('AUDIT_CLEANUP_SCHEDULE', 'weekly'),

        // Retention periods (in days)
        'audit_logs' => env('AUDIT_RETENTION_AUDIT_LOGS', 365),
        'security_events' => env('AUDIT_RETENTION_SECURITY_EVENTS', 90),
        'login_attempts' => env('AUDIT_RETENTION_LOGIN_ATTEMPTS', 30),
        'user_activities' => env('AUDIT_RETENTION_USER_ACTIVITIES', 180),
        'activity_anomalies' => env('AUDIT_RETENTION_ANOMALIES', 365),

        // Extended retention for critical events
        'critical_events' => env('AUDIT_RETENTION_CRITICAL', 2555), // 7 years
        'gdpr_events' => env('AUDIT_RETENTION_GDPR', 2555), // 7 years
        'compliance_events' => env('AUDIT_RETENTION_COMPLIANCE', 2555), // 7 years

        // Archival settings
        'archive_enabled' => env('AUDIT_ARCHIVE_ENABLED', true),
        'archive_threshold_days' => env('AUDIT_ARCHIVE_THRESHOLD', 90),
        'compression_enabled' => env('AUDIT_COMPRESSION_ENABLED', true),
        'archive_disk' => env('AUDIT_ARCHIVE_DISK', 'audit_archives'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compliance
    |--------------------------------------------------------------------------
    */
    'compliance' => [
        'gdpr_enabled' => env('AUDIT_GDPR_ENABLED', true),
        'pci_enabled' => env('AUDIT_PCI_ENABLED', false),
        'sox_enabled' => env('AUDIT_SOX_ENABLED', false),
        'hipaa_enabled' => env('AUDIT_HIPAA_ENABLED', false),

        // GDPR specific
        'gdpr_auto_classification' => env('AUDIT_GDPR_AUTO_CLASSIFICATION', true),
        'gdpr_legal_basis_required' => env('AUDIT_GDPR_LEGAL_BASIS_REQUIRED', true),
        'gdpr_breach_notification_threshold' => env('AUDIT_GDPR_BREACH_THRESHOLD', 72), // hours

        // Data subject rights
        'data_export_enabled' => env('AUDIT_DATA_EXPORT_ENABLED', true),
        'data_rectification_tracking' => env('AUDIT_DATA_RECTIFICATION_TRACKING', true),
        'data_erasure_tracking' => env('AUDIT_DATA_ERASURE_TRACKING', true),
        'consent_tracking' => env('AUDIT_CONSENT_TRACKING', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alerting & Notifications
    |--------------------------------------------------------------------------
    */
    'alerts' => [
        'enabled' => env('AUDIT_ALERTS_ENABLED', true),
        'real_time_alerts' => env('AUDIT_REAL_TIME_ALERTS', true),

        // Notification channels
        'channels' => [
            'email' => env('AUDIT_ALERTS_EMAIL', true),
            'slack' => env('AUDIT_ALERTS_SLACK', false),
            'webhook' => env('AUDIT_ALERTS_WEBHOOK', false),
            'sms' => env('AUDIT_ALERTS_SMS', false),
        ],

        // Alert thresholds
        'security_event_threshold' => env('AUDIT_SECURITY_ALERT_THRESHOLD', 'high'),
        'anomaly_alert_threshold' => env('AUDIT_ANOMALY_ALERT_THRESHOLD', 0.8),
        'failed_login_threshold' => env('AUDIT_FAILED_LOGIN_ALERT_THRESHOLD', 10),

        // Alert settings
        'admin_email' => env('AUDIT_ADMIN_EMAIL', env('MAIL_FROM_ADDRESS')),
        'slack_webhook' => env('AUDIT_SLACK_WEBHOOK'),
        'webhook_url' => env('AUDIT_WEBHOOK_URL'),
        'alert_rate_limit_minutes' => env('AUDIT_ALERT_RATE_LIMIT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance
    |--------------------------------------------------------------------------
    */
    'performance' => [
        'cache_enabled' => env('AUDIT_CACHE_ENABLED', true),
        'cache_driver' => env('AUDIT_CACHE_DRIVER', env('CACHE_DRIVER', 'redis')),
        'cache_ttl' => env('AUDIT_CACHE_TTL', 3600), // seconds

        // Query optimization
        'query_optimization' => env('AUDIT_QUERY_OPTIMIZATION', true),
        'index_optimization' => env('AUDIT_INDEX_OPTIMIZATION', true),
        'connection_pooling' => env('AUDIT_CONNECTION_POOLING', true),

        // Resource limits
        'memory_limit_mb' => env('AUDIT_MEMORY_LIMIT', 512),
        'execution_time_limit' => env('AUDIT_EXECUTION_TIME_LIMIT', 300), // seconds
        'max_concurrent_jobs' => env('AUDIT_MAX_CONCURRENT_JOBS', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Machine Learning
    |--------------------------------------------------------------------------
    */
    'machine_learning' => [
        'enabled' => env('AUDIT_ML_ENABLED', false),
        'model_training_enabled' => env('AUDIT_ML_TRAINING', false),
        'model_version' => env('AUDIT_ML_MODEL_VERSION', '1.0'),

        // Feature engineering
        'feature_engineering_enabled' => env('AUDIT_ML_FEATURE_ENGINEERING', false),
        'time_series_analysis' => env('AUDIT_ML_TIME_SERIES', false),
        'clustering_analysis' => env('AUDIT_ML_CLUSTERING', false),

        // Model settings
        'anomaly_detection_model' => env('AUDIT_ML_ANOMALY_MODEL', 'isolation_forest'),
        'classification_model' => env('AUDIT_ML_CLASSIFICATION_MODEL', 'random_forest'),
        'confidence_threshold' => env('AUDIT_ML_CONFIDENCE_THRESHOLD', 0.8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Integration
    |--------------------------------------------------------------------------
    */
    'integrations' => [
        // External SIEM
        'siem_enabled' => env('AUDIT_SIEM_ENABLED', false),
        'siem_endpoint' => env('AUDIT_SIEM_ENDPOINT'),
        'siem_api_key' => env('AUDIT_SIEM_API_KEY'),

        // Threat intelligence
        'threat_intel_enabled' => env('AUDIT_THREAT_INTEL_ENABLED', false),
        'threat_intel_feeds' => env('AUDIT_THREAT_INTEL_FEEDS', ''),
        'threat_intel_update_interval' => env('AUDIT_THREAT_INTEL_UPDATE_INTERVAL', 'hourly'),

        // Log forwarding
        'log_forwarding_enabled' => env('AUDIT_LOG_FORWARDING', false),
        'log_forwarding_endpoints' => env('AUDIT_LOG_FORWARDING_ENDPOINTS', ''),

        // External analytics
        'analytics_enabled' => env('AUDIT_ANALYTICS_ENABLED', false),
        'analytics_endpoint' => env('AUDIT_ANALYTICS_ENDPOINT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Advanced Features
    |--------------------------------------------------------------------------
    */
    'advanced' => [
        // Correlation analysis
        'event_correlation_enabled' => env('AUDIT_EVENT_CORRELATION', true),
        'correlation_time_window_minutes' => env('AUDIT_CORRELATION_WINDOW', 60),
        'correlation_confidence_threshold' => env('AUDIT_CORRELATION_THRESHOLD', 0.7),

        // Predictive analysis
        'predictive_analysis_enabled' => env('AUDIT_PREDICTIVE_ANALYSIS', false),
        'risk_prediction_model' => env('AUDIT_RISK_PREDICTION_MODEL', 'logistic_regression'),
        'prediction_horizon_days' => env('AUDIT_PREDICTION_HORIZON', 7),

        // Forensic analysis
        'forensic_mode_enabled' => env('AUDIT_FORENSIC_MODE', false),
        'forensic_data_collection' => env('AUDIT_FORENSIC_COLLECTION', false),
        'timeline_reconstruction' => env('AUDIT_TIMELINE_RECONSTRUCTION', false),

        // Privacy features
        'data_minimization' => env('AUDIT_DATA_MINIMIZATION', true),
        'automatic_pseudonymization' => env('AUDIT_AUTO_PSEUDONYMIZATION', false),
        'differential_privacy' => env('AUDIT_DIFFERENTIAL_PRIVACY', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sensitive Data Handling
    |--------------------------------------------------------------------------
    */
    'sensitive_data' => [
        'auto_redaction_enabled' => env('AUDIT_AUTO_REDACTION', true),
        'encryption_enabled' => env('AUDIT_ENCRYPTION_ENABLED', true),
        'encryption_key' => env('AUDIT_ENCRYPTION_KEY'),

        // Fields to redact
        'redacted_fields' => [
            'password',
            'password_confirmation',
            'token',
            'secret',
            'credit_card',
            'ssn',
            'social_security',
            'bank_account',
            'two_factor_secret',
            'backup_codes',
        ],

        // PII detection
        'pii_detection_enabled' => env('AUDIT_PII_DETECTION', true),
        'pii_patterns' => [
            'email' => '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/',
            'phone' => '/\b\d{3}-\d{3}-\d{4}\b/',
            'ssn' => '/\b\d{3}-\d{2}-\d{4}\b/',
            'credit_card' => '/\b\d{4}[-\s]?\d{4}[-\s]?\d{4}[-\s]?\d{4}\b/',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Development & Testing
    |--------------------------------------------------------------------------
    */
    'development' => [
        'debug_mode' => env('AUDIT_DEBUG_MODE', env('APP_DEBUG', false)),
        'verbose_logging' => env('AUDIT_VERBOSE_LOGGING', false),
        'test_mode' => env('AUDIT_TEST_MODE', env('APP_ENV') === 'testing'),

        // Testing features
        'mock_threat_intelligence' => env('AUDIT_MOCK_THREAT_INTEL', false),
        'simulate_threats' => env('AUDIT_SIMULATE_THREATS', false),
        'generate_test_data' => env('AUDIT_GENERATE_TEST_DATA', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring & Health Checks
    |--------------------------------------------------------------------------
    */
    'monitoring' => [
        'health_checks_enabled' => env('AUDIT_HEALTH_CHECKS', true),
        'performance_monitoring' => env('AUDIT_PERFORMANCE_MONITORING', true),
        'resource_monitoring' => env('AUDIT_RESOURCE_MONITORING', true),

        // Metrics
        'metrics_enabled' => env('AUDIT_METRICS_ENABLED', true),
        'metrics_endpoint' => env('AUDIT_METRICS_ENDPOINT', '/metrics'),
        'metrics_interval_seconds' => env('AUDIT_METRICS_INTERVAL', 60),

        // Health thresholds
        'cpu_threshold' => env('AUDIT_CPU_THRESHOLD', 80),
        'memory_threshold' => env('AUDIT_MEMORY_THRESHOLD', 80),
        'disk_threshold' => env('AUDIT_DISK_THRESHOLD', 85),
        'queue_threshold' => env('AUDIT_QUEUE_THRESHOLD', 1000),
    ],
];