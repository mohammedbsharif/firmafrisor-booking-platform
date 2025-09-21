<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Availability Engine Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the Firmafrisør availability engine.
    | These settings control slot generation, caching, and business rules.
    |
    */

    'timezone' => env('AVAILABILITY_TIMEZONE', 'Europe/Copenhagen'),

    /*
    |--------------------------------------------------------------------------
    | Business Rules
    |--------------------------------------------------------------------------
    */
    'business_rules' => [
        'min_advance_hours' => env('AVAILABILITY_MIN_ADVANCE_HOURS', 2),
        'max_advance_days' => env('AVAILABILITY_MAX_ADVANCE_DAYS', 60),
        'default_slot_duration' => env('AVAILABILITY_DEFAULT_SLOT_DURATION', 30),
        'min_slot_duration' => env('AVAILABILITY_MIN_SLOT_DURATION', 15),
        'max_slots_per_query' => env('AVAILABILITY_MAX_SLOTS_PER_QUERY', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Slot Generation
    |--------------------------------------------------------------------------
    */
    'slot_generation' => [
        'default_interval_minutes' => env('AVAILABILITY_SLOT_INTERVAL', 15),
        'max_slots_per_day' => env('AVAILABILITY_MAX_SLOTS_PER_DAY', 96),
        'round_to_interval' => env('AVAILABILITY_ROUND_TO_INTERVAL', true),
        'include_buffer_time' => env('AVAILABILITY_INCLUDE_BUFFER_TIME', true),
        'auto_optimize_intervals' => env('AVAILABILITY_AUTO_OPTIMIZE_INTERVALS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching Configuration
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => env('AVAILABILITY_CACHE_ENABLED', true),
        'default_ttl_minutes' => env('AVAILABILITY_CACHE_TTL', 15),
        'slot_cache_ttl_minutes' => env('AVAILABILITY_SLOT_CACHE_TTL', 30),
        'capacity_cache_ttl_minutes' => env('AVAILABILITY_CAPACITY_CACHE_TTL', 5),
        'schedule_cache_ttl_hours' => env('AVAILABILITY_SCHEDULE_CACHE_TTL', 24),
        'warm_up_enabled' => env('AVAILABILITY_CACHE_WARMUP', false),
        'warm_up_days_ahead' => env('AVAILABILITY_CACHE_WARMUP_DAYS', 7),
        'prefix' => env('AVAILABILITY_CACHE_PREFIX', 'availability'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Locking Configuration
    |--------------------------------------------------------------------------
    */
    'locking' => [
        'enabled' => env('AVAILABILITY_LOCKING_ENABLED', true),
        'default_ttl_seconds' => env('AVAILABILITY_LOCK_TTL', 30),
        'max_attempts' => env('AVAILABILITY_LOCK_MAX_ATTEMPTS', 5),
        'retry_delay_ms' => env('AVAILABILITY_LOCK_RETRY_DELAY', 100),
        'use_redis' => env('AVAILABILITY_LOCK_USE_REDIS', true),
        'cleanup_interval_minutes' => env('AVAILABILITY_LOCK_CLEANUP_INTERVAL', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Capacity Management
    |--------------------------------------------------------------------------
    */
    'capacity' => [
        'default_location_capacity' => env('AVAILABILITY_DEFAULT_CAPACITY', 1),
        'allow_overbooking' => env('AVAILABILITY_ALLOW_OVERBOOKING', false),
        'overbooking_percentage' => env('AVAILABILITY_OVERBOOKING_PERCENTAGE', 10),
        'capacity_buffer_slots' => env('AVAILABILITY_CAPACITY_BUFFER', 0),
        'check_staff_availability' => env('AVAILABILITY_CHECK_STAFF', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Operating Hours
    |--------------------------------------------------------------------------
    */
    'operating_hours' => [
        'default_schedule' => [
            'monday' => ['09:00', '17:00'],
            'tuesday' => ['09:00', '17:00'],
            'wednesday' => ['09:00', '17:00'],
            'thursday' => ['09:00', '17:00'],
            'friday' => ['09:00', '17:00'],
            'saturday' => ['10:00', '16:00'],
            'sunday' => null, // Closed
        ],
        'holiday_schedule' => [
            'new_years_day' => null,
            'easter_monday' => null,
            'prayer_day' => null,
            'ascension_day' => null,
            'whit_monday' => null,
            'constitution_day' => ['10:00', '14:00'],
            'christmas_eve' => ['09:00', '12:00'],
            'christmas_day' => null,
            'boxing_day' => null,
            'new_years_eve' => ['09:00', '15:00'],
        ],
        'break_periods' => [
            'lunch' => ['12:00', '13:00'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance Optimization
    |--------------------------------------------------------------------------
    */
    'performance' => [
        'batch_query_size' => env('AVAILABILITY_BATCH_SIZE', 100),
        'max_execution_time_seconds' => env('AVAILABILITY_MAX_EXECUTION_TIME', 10),
        'enable_query_optimization' => env('AVAILABILITY_OPTIMIZE_QUERIES', true),
        'preload_relationships' => env('AVAILABILITY_PRELOAD_RELATIONSHIPS', true),
        'use_database_indexing' => env('AVAILABILITY_USE_DB_INDEXING', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Timezone Handling
    |--------------------------------------------------------------------------
    */
    'timezone_handling' => [
        'dst_transition_handling' => env('AVAILABILITY_DST_HANDLING', true),
        'cache_dst_transitions' => env('AVAILABILITY_CACHE_DST', true),
        'validate_timezone_input' => env('AVAILABILITY_VALIDATE_TIMEZONE', true),
        'supported_timezones' => [
            'Europe/Copenhagen',
            'Europe/Berlin',
            'Europe/Stockholm',
            'Europe/Oslo',
            'UTC',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Service-Specific Rules
    |--------------------------------------------------------------------------
    */
    'service_rules' => [
        'respect_service_duration' => env('AVAILABILITY_RESPECT_SERVICE_DURATION', true),
        'enforce_buffer_times' => env('AVAILABILITY_ENFORCE_BUFFER_TIMES', true),
        'allow_service_overrides' => env('AVAILABILITY_ALLOW_SERVICE_OVERRIDES', true),
        'check_service_skills' => env('AVAILABILITY_CHECK_SERVICE_SKILLS', false),
        'service_preparation_time' => env('AVAILABILITY_SERVICE_PREP_TIME', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Blackout Dates
    |--------------------------------------------------------------------------
    */
    'blackout_dates' => [
        'respect_blackout_dates' => env('AVAILABILITY_RESPECT_BLACKOUTS', true),
        'check_recurring_blackouts' => env('AVAILABILITY_CHECK_RECURRING_BLACKOUTS', true),
        'blackout_buffer_minutes' => env('AVAILABILITY_BLACKOUT_BUFFER', 0),
        'staff_specific_blackouts' => env('AVAILABILITY_STAFF_BLACKOUTS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging and Monitoring
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'enabled' => env('AVAILABILITY_LOGGING_ENABLED', true),
        'log_level' => env('AVAILABILITY_LOG_LEVEL', 'info'),
        'log_slow_queries' => env('AVAILABILITY_LOG_SLOW_QUERIES', true),
        'slow_query_threshold_ms' => env('AVAILABILITY_SLOW_QUERY_THRESHOLD', 1000),
        'log_cache_performance' => env('AVAILABILITY_LOG_CACHE_PERFORMANCE', false),
        'log_locking_operations' => env('AVAILABILITY_LOG_LOCKING', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature Flags
    |--------------------------------------------------------------------------
    */
    'features' => [
        'express_booking' => env('AVAILABILITY_FEATURE_EXPRESS_BOOKING', false),
        'multi_location_booking' => env('AVAILABILITY_FEATURE_MULTI_LOCATION', false),
        'group_bookings' => env('AVAILABILITY_FEATURE_GROUP_BOOKINGS', false),
        'recurring_slots' => env('AVAILABILITY_FEATURE_RECURRING_SLOTS', false),
        'dynamic_pricing_slots' => env('AVAILABILITY_FEATURE_DYNAMIC_PRICING', false),
        'ai_slot_optimization' => env('AVAILABILITY_FEATURE_AI_OPTIMIZATION', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Error Handling
    |--------------------------------------------------------------------------
    */
    'error_handling' => [
        'graceful_degradation' => env('AVAILABILITY_GRACEFUL_DEGRADATION', true),
        'fallback_to_cache' => env('AVAILABILITY_FALLBACK_TO_CACHE', true),
        'retry_failed_operations' => env('AVAILABILITY_RETRY_OPERATIONS', true),
        'max_retry_attempts' => env('AVAILABILITY_MAX_RETRIES', 3),
        'circuit_breaker_enabled' => env('AVAILABILITY_CIRCUIT_BREAKER', false),
        'circuit_breaker_threshold' => env('AVAILABILITY_CIRCUIT_BREAKER_THRESHOLD', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Testing and Development
    |--------------------------------------------------------------------------
    */
    'testing' => [
        'enable_mock_data' => env('AVAILABILITY_ENABLE_MOCK_DATA', false),
        'mock_slow_operations' => env('AVAILABILITY_MOCK_SLOW_OPS', false),
        'debug_mode' => env('AVAILABILITY_DEBUG_MODE', false),
        'performance_profiling' => env('AVAILABILITY_PERFORMANCE_PROFILING', false),
        'stress_test_mode' => env('AVAILABILITY_STRESS_TEST_MODE', false),
    ],
];