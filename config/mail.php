<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers may be configured in the "mailers"
    | array. Examples of each type of mailer are provided below.
    |
    */

    'default' => env('MAIL_MAILER', 'smtp'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses",
    |            "postmark", "log", "array", "failover", "roundrobin"
    |
    */

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN'),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'mailgun' => [
            'transport' => 'mailgun',
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'noreply@firmafrisor.dk'),
        'name' => env('MAIL_FROM_NAME', 'Firmafrisør'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Markdown Mail Settings
    |--------------------------------------------------------------------------
    |
    | If you are using Markdown based email rendering, you may configure your
    | theme and component paths here, allowing you to customize the design
    | of the emails. Or, you may simply stick with the Laravel defaults!
    |
    */

    'markdown' => [
        'theme' => 'default',

        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Testing Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for email testing and development.
    |
    */

    'test_email' => env('MAIL_TEST_EMAIL', 'test@firmafrisor.dk'),

    /*
    |--------------------------------------------------------------------------
    | Tenant Email Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for tenant-specific email settings.
    |
    */

    'tenant' => [
        'allow_custom_smtp' => env('MAIL_TENANT_CUSTOM_SMTP', true),
        'require_verification' => env('MAIL_TENANT_REQUIRE_VERIFICATION', true),
        'max_daily_emails' => env('MAIL_TENANT_DAILY_LIMIT', 1000),
        'rate_limit_per_minute' => env('MAIL_TENANT_RATE_LIMIT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for email queue processing.
    |
    */

    'queue' => [
        'connection' => env('MAIL_QUEUE_CONNECTION', 'database'),
        'queue' => env('MAIL_QUEUE_NAME', 'emails'),
        'retry_after' => env('MAIL_QUEUE_RETRY_AFTER', 300), // 5 minutes
        'max_tries' => env('MAIL_QUEUE_MAX_TRIES', 3),
        'backoff' => [30, 300, 900], // 30 seconds, 5 minutes, 15 minutes
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Tracking Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for email delivery tracking and analytics.
    |
    */

    'tracking' => [
        'enabled' => env('MAIL_TRACKING_ENABLED', true),
        'track_opens' => env('MAIL_TRACK_OPENS', true),
        'track_clicks' => env('MAIL_TRACK_CLICKS', true),
        'pixel_url' => env('MAIL_TRACKING_PIXEL_URL', '/email/track'),
        'webhook_secret' => env('MAIL_WEBHOOK_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Content Security
    |--------------------------------------------------------------------------
    |
    | Security settings for email content and delivery.
    |
    */

    'security' => [
        'verify_ssl' => env('MAIL_VERIFY_SSL', true),
        'encrypt_content' => env('MAIL_ENCRYPT_CONTENT', false),
        'sign_emails' => env('MAIL_SIGN_EMAILS', false),
        'max_attachment_size' => env('MAIL_MAX_ATTACHMENT_SIZE', 10485760), // 10MB
        'allowed_attachment_types' => [
            'ics', 'pdf', 'jpg', 'jpeg', 'png', 'gif'
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | GDPR Compliance
    |--------------------------------------------------------------------------
    |
    | Settings for GDPR compliance in email handling.
    |
    */

    'gdpr' => [
        'retention_days' => env('MAIL_GDPR_RETENTION_DAYS', 365),
        'anonymize_after_days' => env('MAIL_GDPR_ANONYMIZE_DAYS', 730),
        'require_consent' => env('MAIL_GDPR_REQUIRE_CONSENT', true),
        'include_unsubscribe' => env('MAIL_GDPR_INCLUDE_UNSUBSCRIBE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Templates Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for email template system.
    |
    */

    'templates' => [
        'cache_enabled' => env('MAIL_TEMPLATE_CACHE', true),
        'cache_ttl' => env('MAIL_TEMPLATE_CACHE_TTL', 3600), // 1 hour
        'custom_templates_path' => env('MAIL_CUSTOM_TEMPLATES_PATH', 'emails/tenant'),
        'fallback_locale' => env('MAIL_FALLBACK_LOCALE', 'da'),
        'supported_locales' => ['da', 'en'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Delivery Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for email delivery optimization and reliability.
    |
    */

    'delivery' => [
        'batch_size' => env('MAIL_BATCH_SIZE', 100),
        'delay_between_batches' => env('MAIL_BATCH_DELAY', 60), // seconds
        'max_retries' => env('MAIL_MAX_RETRIES', 3),
        'retry_delay' => env('MAIL_RETRY_DELAY', 300), // 5 minutes
        'bounce_handling' => env('MAIL_BOUNCE_HANDLING', true),
        'suppress_bounced_emails' => env('MAIL_SUPPRESS_BOUNCED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Provider Settings
    |--------------------------------------------------------------------------
    |
    | Specific settings for different email service providers.
    |
    */

    'providers' => [
        'sendgrid' => [
            'api_key' => env('SENDGRID_API_KEY'),
            'webhook_verify' => env('SENDGRID_WEBHOOK_VERIFY', true),
        ],
        'mailgun' => [
            'domain' => env('MAILGUN_DOMAIN'),
            'secret' => env('MAILGUN_SECRET'),
            'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
            'scheme' => env('MAILGUN_SCHEME', 'https'),
        ],
        'postmark' => [
            'token' => env('POSTMARK_TOKEN'),
            'webhook_secret' => env('POSTMARK_WEBHOOK_SECRET'),
        ],
        'ses' => [
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'eu-west-1'),
            'configuration_set' => env('SES_CONFIGURATION_SET'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Booking Email Specific Settings
    |--------------------------------------------------------------------------
    |
    | Configuration specific to booking system emails.
    |
    */

    'booking' => [
        'confirmation' => [
            'enabled' => env('MAIL_CONFIRMATION_ENABLED', true),
            'delay' => env('MAIL_CONFIRMATION_DELAY', 0), // immediate
            'attach_ics' => env('MAIL_CONFIRMATION_ATTACH_ICS', true),
        ],
        'reminder' => [
            'enabled' => env('MAIL_REMINDER_ENABLED', true),
            'hours_ahead' => env('MAIL_REMINDER_HOURS_AHEAD', 24),
            'second_reminder_hours' => env('MAIL_REMINDER_SECOND_HOURS', 2),
            'attach_ics' => env('MAIL_REMINDER_ATTACH_ICS', true),
        ],
        'follow_up' => [
            'enabled' => env('MAIL_FOLLOW_UP_ENABLED', true),
            'hours_after' => env('MAIL_FOLLOW_UP_HOURS_AFTER', 24),
            'max_hours_after' => env('MAIL_FOLLOW_UP_MAX_HOURS', 168), // 1 week
        ],
        'cancellation' => [
            'enabled' => env('MAIL_CANCELLATION_ENABLED', true),
            'attach_ics' => env('MAIL_CANCELLATION_ATTACH_ICS', true),
        ],
        'rescheduled' => [
            'enabled' => env('MAIL_RESCHEDULED_ENABLED', true),
            'attach_ics' => env('MAIL_RESCHEDULED_ATTACH_ICS', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Analytics and Reporting
    |--------------------------------------------------------------------------
    |
    | Configuration for email analytics and reporting features.
    |
    */

    'analytics' => [
        'enabled' => env('MAIL_ANALYTICS_ENABLED', true),
        'retention_days' => env('MAIL_ANALYTICS_RETENTION', 90),
        'aggregate_daily' => env('MAIL_ANALYTICS_AGGREGATE_DAILY', true),
        'track_user_agent' => env('MAIL_ANALYTICS_TRACK_USER_AGENT', true),
        'track_ip_address' => env('MAIL_ANALYTICS_TRACK_IP', false), // GDPR consideration
    ],

];