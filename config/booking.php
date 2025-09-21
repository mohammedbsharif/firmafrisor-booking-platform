<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Booking System Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains configuration options for the booking system,
    | including cancellation policies, reschedule limits, and token settings.
    |
    */

    'cancellation' => [
        /*
        |--------------------------------------------------------------------------
        | Default Cancellation Policy
        |--------------------------------------------------------------------------
        |
        | Default hours before appointment when cancellation is no longer allowed.
        | This can be overridden per service.
        |
        */
        'default_hours_before' => env('BOOKING_CANCEL_HOURS', 2),

        /*
        |--------------------------------------------------------------------------
        | Grace Period
        |--------------------------------------------------------------------------
        |
        | Minutes after booking creation when cancellation is always allowed,
        | regardless of the appointment time.
        |
        */
        'grace_period_minutes' => env('BOOKING_GRACE_PERIOD', 15),

        /*
        |--------------------------------------------------------------------------
        | Holiday Period Rules
        |--------------------------------------------------------------------------
        |
        | Extended cancellation notice required during holiday periods.
        |
        */
        'holiday_hours_before' => env('BOOKING_HOLIDAY_CANCEL_HOURS', 24),

        /*
        |--------------------------------------------------------------------------
        | Weekend Rules
        |--------------------------------------------------------------------------
        |
        | Extended cancellation notice required for weekend bookings.
        |
        */
        'weekend_hours_before' => env('BOOKING_WEEKEND_CANCEL_HOURS', 4),

        /*
        |--------------------------------------------------------------------------
        | Refund Policy
        |--------------------------------------------------------------------------
        |
        | Refund rules based on cancellation timing.
        |
        */
        'refund' => [
            'full_refund_hours' => env('BOOKING_FULL_REFUND_HOURS', 24),
            'partial_refund_hours' => env('BOOKING_PARTIAL_REFUND_HOURS', 12),
            'partial_refund_percentage' => env('BOOKING_PARTIAL_REFUND_PERCENT', 50),
        ],
    ],

    'reschedule' => [
        /*
        |--------------------------------------------------------------------------
        | Reschedule Limits
        |--------------------------------------------------------------------------
        |
        | Maximum number of times a booking can be rescheduled.
        |
        */
        'max_per_booking' => env('BOOKING_MAX_RESCHEDULES', 2),

        /*
        |--------------------------------------------------------------------------
        | Reschedule Notice Period
        |--------------------------------------------------------------------------
        |
        | Default hours before appointment when rescheduling is no longer allowed.
        |
        */
        'default_hours_before' => env('BOOKING_RESCHEDULE_HOURS', 2),

        /*
        |--------------------------------------------------------------------------
        | Reschedule Window
        |--------------------------------------------------------------------------
        |
        | Maximum days into the future a booking can be rescheduled to.
        |
        */
        'window_days' => env('BOOKING_RESCHEDULE_WINDOW_DAYS', 60),

        /*
        |--------------------------------------------------------------------------
        | Service Restrictions
        |--------------------------------------------------------------------------
        |
        | Whether reschedules must be to the same service and location.
        |
        */
        'same_service_only' => env('BOOKING_SAME_SERVICE_ONLY', true),
        'same_location_only' => env('BOOKING_SAME_LOCATION_ONLY', false),
    ],

    'tokens' => [
        /*
        |--------------------------------------------------------------------------
        | Token Security
        |--------------------------------------------------------------------------
        |
        | Security settings for action tokens.
        |
        */
        'length' => env('BOOKING_TOKEN_LENGTH', 64),
        'default_expiry_days' => env('BOOKING_TOKEN_EXPIRY_DAYS', 30),
        'validate_ip' => env('BOOKING_TOKEN_VALIDATE_IP', false),

        /*
        |--------------------------------------------------------------------------
        | Rate Limiting
        |--------------------------------------------------------------------------
        |
        | Rate limiting for token usage to prevent abuse.
        |
        */
        'rate_limit' => [
            'max_attempts' => env('BOOKING_TOKEN_MAX_ATTEMPTS', 10),
            'decay_minutes' => env('BOOKING_TOKEN_DECAY_MINUTES', 15),
            'daily_limit' => env('BOOKING_TOKEN_DAILY_LIMIT', 50),
        ],

        /*
        |--------------------------------------------------------------------------
        | Cleanup
        |--------------------------------------------------------------------------
        |
        | Settings for cleaning up expired tokens.
        |
        */
        'cleanup' => [
            'days_old' => env('BOOKING_TOKEN_CLEANUP_DAYS', 30),
            'batch_size' => env('BOOKING_TOKEN_CLEANUP_BATCH', 1000),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Holiday Periods
    |--------------------------------------------------------------------------
    |
    | Define holiday periods when special rules apply.
    | Format: ['start' => 'MM-DD', 'end' => 'MM-DD']
    |
    */
    'holiday_periods' => [
        // Christmas/New Year
        ['start' => '12-20', 'end' => '01-05'],
        // Easter (approximate - should be calculated dynamically)
        ['start' => '03-25', 'end' => '04-15'],
        // Summer vacation
        ['start' => '06-15', 'end' => '08-15'],
        // Fall vacation
        ['start' => '10-10', 'end' => '10-20'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Business Hours
    |--------------------------------------------------------------------------
    |
    | Default business hours for availability checking.
    | Can be overridden per location.
    |
    */
    'business_hours' => [
        'monday' => ['09:00', '17:00'],
        'tuesday' => ['09:00', '17:00'],
        'wednesday' => ['09:00', '17:00'],
        'thursday' => ['09:00', '17:00'],
        'friday' => ['09:00', '17:00'],
        'saturday' => ['10:00', '16:00'],
        'sunday' => null, // Closed
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification Settings
    |--------------------------------------------------------------------------
    |
    | Email and SMS notification configuration.
    |
    */
    'notifications' => [
        /*
        |--------------------------------------------------------------------------
        | Email Templates
        |--------------------------------------------------------------------------
        |
        | Email template configuration with Danish localization.
        |
        */
        'email' => [
            'from_name' => env('BOOKING_EMAIL_FROM_NAME', 'Firmafrisør'),
            'from_address' => env('BOOKING_EMAIL_FROM', 'noreply@firmafrisor.dk'),
            'reply_to' => env('BOOKING_EMAIL_REPLY_TO', 'kontakt@firmafrisor.dk'),
            'include_ics' => env('BOOKING_EMAIL_INCLUDE_ICS', true),
        ],

        /*
        |--------------------------------------------------------------------------
        | Reminder Timing
        |--------------------------------------------------------------------------
        |
        | When to send booking reminders.
        |
        */
        'reminders' => [
            'booking_confirmation' => 'immediate',
            'appointment_reminder' => '24_hours_before',
            'follow_up' => '24_hours_after',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Danish Localization
    |--------------------------------------------------------------------------
    |
    | Danish language settings and formatting.
    |
    */
    'localization' => [
        'locale' => 'da_DK',
        'timezone' => 'Europe/Copenhagen',
        'currency' => 'DKK',
        'date_format' => 'd/m/Y',
        'time_format' => 'H:i',
        'datetime_format' => 'd/m/Y H:i',
    ],

    /*
    |--------------------------------------------------------------------------
    | Performance Settings
    |--------------------------------------------------------------------------
    |
    | Performance optimization settings.
    |
    */
    'performance' => [
        'cache_ttl' => env('BOOKING_CACHE_TTL', 3600), // 1 hour
        'availability_cache' => env('BOOKING_AVAILABILITY_CACHE', 300), // 5 minutes
        'policy_cache' => env('BOOKING_POLICY_CACHE', 3600), // 1 hour
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Settings
    |--------------------------------------------------------------------------
    |
    | Additional security measures.
    |
    */
    'security' => [
        'enable_honeypot' => env('BOOKING_ENABLE_HONEYPOT', true),
        'csrf_protection' => env('BOOKING_CSRF_PROTECTION', true),
        'audit_logging' => env('BOOKING_AUDIT_LOGGING', true),
        'ip_whitelist' => env('BOOKING_IP_WHITELIST', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature Flags
    |--------------------------------------------------------------------------
    |
    | Enable/disable specific features.
    |
    */
    'features' => [
        'online_payments' => env('BOOKING_ONLINE_PAYMENTS', false),
        'recurring_bookings' => env('BOOKING_RECURRING', false),
        'group_bookings' => env('BOOKING_GROUP_BOOKINGS', false),
        'waitlist' => env('BOOKING_WAITLIST', false),
        'feedback_collection' => env('BOOKING_FEEDBACK', true),
        'calendar_integration' => env('BOOKING_CALENDAR_INTEGRATION', true),
    ],

];