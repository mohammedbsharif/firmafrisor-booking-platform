<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Performance Monitoring Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for performance monitoring, alerting, and optimization
    | for the Firmafrisør booking platform.
    |
    */

    'enabled' => env('PERFORMANCE_MONITORING_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Performance Targets
    |--------------------------------------------------------------------------
    |
    | Define performance targets for various system components.
    | These are used for alerting and optimization decisions.
    |
    */

    'targets' => [
        'api' => [
            'p95_response_time' => env('PERF_API_P95_TARGET', 300), // ms
            'p99_response_time' => env('PERF_API_P99_TARGET', 500), // ms
            'error_rate' => env('PERF_API_ERROR_RATE_TARGET', 0.1), // %
            'availability' => env('PERF_API_AVAILABILITY_TARGET', 99.9), // %
            'throughput' => env('PERF_API_THROUGHPUT_TARGET', 1000), // requests/minute
        ],

        'database' => [
            'query_time_p95' => env('PERF_DB_QUERY_P95_TARGET', 50), // ms
            'query_time_p99' => env('PERF_DB_QUERY_P99_TARGET', 100), // ms
            'connection_utilization' => env('PERF_DB_CONNECTION_UTIL_TARGET', 80), // %
            'slow_query_rate' => env('PERF_DB_SLOW_QUERY_RATE_TARGET', 1), // %
            'availability' => env('PERF_DB_AVAILABILITY_TARGET', 99.9), // %
        ],

        'frontend' => [
            'first_contentful_paint' => env('PERF_FE_FCP_TARGET', 1500), // ms
            'largest_contentful_paint' => env('PERF_FE_LCP_TARGET', 2500), // ms
            'cumulative_layout_shift' => env('PERF_FE_CLS_TARGET', 0.1),
            'first_input_delay' => env('PERF_FE_FID_TARGET', 100), // ms
            'time_to_interactive' => env('PERF_FE_TTI_TARGET', 3500), // ms
        ],

        'business' => [
            'availability_generation_time' => env('PERF_BIZ_AVAILABILITY_TIME_TARGET', 1000), // ms
            'booking_conversion_rate' => env('PERF_BIZ_CONVERSION_RATE_TARGET', 15), // %
            'customer_satisfaction' => env('PERF_BIZ_SATISFACTION_TARGET', 90), // %
        ],

        'system' => [
            'memory_usage' => env('PERF_SYS_MEMORY_TARGET', 80), // %
            'cpu_usage' => env('PERF_SYS_CPU_TARGET', 70), // %
            'disk_usage' => env('PERF_SYS_DISK_TARGET', 80), // %
            'queue_wait_time' => env('PERF_SYS_QUEUE_WAIT_TARGET', 30), // seconds
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for data collection, storage, and retention.
    |
    */

    'monitoring' => [
        'collection_interval' => env('PERF_COLLECTION_INTERVAL', 60), // seconds
        'batch_size' => env('PERF_BATCH_SIZE', 100),
        'retention_days' => env('PERF_RETENTION_DAYS', 90),
        'cache_ttl' => env('PERF_CACHE_TTL', 300), // seconds
        'realtime_enabled' => env('PERF_REALTIME_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alert Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for performance alerts and notifications.
    |
    */

    'alerts' => [
        'enabled' => env('PERF_ALERTS_ENABLED', true),
        'escalation_enabled' => env('PERF_ALERT_ESCALATION_ENABLED', true),
        'fatigue_prevention' => env('PERF_ALERT_FATIGUE_PREVENTION', true),
        'channels' => [
            'email' => env('PERF_ALERT_EMAIL_ENABLED', true),
            'slack' => env('PERF_ALERT_SLACK_ENABLED', false),
            'sms' => env('PERF_ALERT_SMS_ENABLED', false),
        ],
        'thresholds' => [
            'critical' => 95, // % of target
            'warning' => 80, // % of target
            'info' => 60, // % of target
        ],
        'escalation_time' => env('PERF_ALERT_ESCALATION_TIME', 300), // seconds
        'fatigue_window' => env('PERF_ALERT_FATIGUE_WINDOW', 3600), // seconds
        'fatigue_max_alerts' => env('PERF_ALERT_FATIGUE_MAX', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Optimization Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for automated performance optimizations.
    |
    */

    'optimization' => [
        'enabled' => env('PERF_OPTIMIZATION_ENABLED', true),
        'automatic_enabled' => env('PERF_AUTO_OPTIMIZATION_ENABLED', false),
        'cache_warming_enabled' => env('PERF_CACHE_WARMING_ENABLED', true),
        'query_optimization_enabled' => env('PERF_QUERY_OPTIMIZATION_ENABLED', true),
        'image_optimization_enabled' => env('PERF_IMAGE_OPTIMIZATION_ENABLED', true),
        'compression_enabled' => env('PERF_COMPRESSION_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Load Testing Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for load testing and capacity planning.
    |
    */

    'load_testing' => [
        'enabled' => env('PERF_LOAD_TESTING_ENABLED', false),
        'endpoint' => env('PERF_LOAD_TEST_ENDPOINT'),
        'max_users' => env('PERF_LOAD_TEST_MAX_USERS', 100),
        'ramp_up_time' => env('PERF_LOAD_TEST_RAMP_UP', 300), // seconds
        'test_duration' => env('PERF_LOAD_TEST_DURATION', 600), // seconds
    ],

    /*
    |--------------------------------------------------------------------------
    | cPanel Specific Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration optimized for shared hosting environments.
    |
    */

    'cpanel' => [
        'resource_aware' => env('PERF_CPANEL_RESOURCE_AWARE', true),
        'memory_limit_buffer' => env('PERF_CPANEL_MEMORY_BUFFER', 20), // % of limit
        'cpu_limit_buffer' => env('PERF_CPANEL_CPU_BUFFER', 15), // % of limit
        'io_limit_buffer' => env('PERF_CPANEL_IO_BUFFER', 25), // % of limit
        'connection_pooling' => env('PERF_CPANEL_CONNECTION_POOLING', true),
        'optimized_queries' => env('PERF_CPANEL_OPTIMIZED_QUERIES', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for performance dashboard and reporting.
    |
    */

    'dashboard' => [
        'enabled' => env('PERF_DASHBOARD_ENABLED', true),
        'refresh_interval' => env('PERF_DASHBOARD_REFRESH', 30), // seconds
        'chart_data_points' => env('PERF_DASHBOARD_DATA_POINTS', 100),
        'export_enabled' => env('PERF_DASHBOARD_EXPORT_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Integration Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for third-party integrations and services.
    |
    */

    'integrations' => [
        'lighthouse' => [
            'enabled' => env('PERF_LIGHTHOUSE_ENABLED', false),
            'api_key' => env('LIGHTHOUSE_API_KEY'),
            'frequency' => env('PERF_LIGHTHOUSE_FREQUENCY', 'daily'),
        ],
        'gtmetrix' => [
            'enabled' => env('PERF_GTMETRIX_ENABLED', false),
            'api_key' => env('GTMETRIX_API_KEY'),
            'username' => env('GTMETRIX_USERNAME'),
        ],
        'newrelic' => [
            'enabled' => env('PERF_NEWRELIC_ENABLED', false),
            'license_key' => env('NEWRELIC_LICENSE_KEY'),
        ],
    ],
];