<?php

return [
    /*
    |--------------------------------------------------------------------------
    | GDPR Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains configuration options for GDPR compliance features
    | including data retention policies, contact information, and legal settings.
    |
    */
    
    /**
     * Data Controller Information
     */
    'controller_name' => env('GDPR_CONTROLLER_NAME', config('app.name')),
    'controller_address' => env('GDPR_CONTROLLER_ADDRESS', ''),
    'controller_phone' => env('GDPR_CONTROLLER_PHONE', ''),
    'controller_email' => env('GDPR_CONTROLLER_EMAIL', ''),
    
    /**
     * Data Protection Officer (DPO)
     */
    'dpo_name' => env('GDPR_DPO_NAME', ''),
    'dpo_email' => env('GDPR_DPO_EMAIL', env('MAIL_FROM_ADDRESS')),
    'dpo_phone' => env('GDPR_DPO_PHONE', ''),
    
    /**
     * Administrative Settings
     */
    'admin_email' => env('GDPR_ADMIN_EMAIL', env('MAIL_FROM_ADDRESS')),
    'compliance_team_emails' => explode(',', env('GDPR_COMPLIANCE_TEAM_EMAILS', '')),
    
    /**
     * Data Retention Policies (in days)
     */
    'data_retention_days' => [
        'customer_data' => [
            'active_customers' => env('GDPR_RETENTION_ACTIVE_CUSTOMERS', 2555), // 7 years
            'inactive_customers' => env('GDPR_RETENTION_INACTIVE_CUSTOMERS', 1095), // 3 years
            'anonymized_customers' => env('GDPR_RETENTION_ANONYMIZED_CUSTOMERS', 365), // 1 year
        ],
        'booking_data' => [
            'completed_bookings' => env('GDPR_RETENTION_COMPLETED_BOOKINGS', 1825), // 5 years (accounting)
            'cancelled_bookings' => env('GDPR_RETENTION_CANCELLED_BOOKINGS', 365), // 1 year
        ],
        'communication_data' => [
            'emails' => env('GDPR_RETENTION_EMAILS', 1095), // 3 years
            'sms' => env('GDPR_RETENTION_SMS', 365), // 1 year
            'marketing_communications' => env('GDPR_RETENTION_MARKETING', 90), // 3 months after opt-out
        ],
        'consent_data' => [
            'withdrawn_consents' => env('GDPR_RETENTION_WITHDRAWN_CONSENTS', 2555), // 7 years
        ],
        'audit_data' => [
            'gdpr_requests' => env('GDPR_RETENTION_GDPR_REQUESTS', 2555), // 7 years
            'audit_logs' => env('GDPR_RETENTION_AUDIT_LOGS', 2555), // 7 years
            'security_events' => env('GDPR_RETENTION_SECURITY_EVENTS', 365), // 1 year
        ],
        'session_data' => [
            'login_attempts' => env('GDPR_RETENTION_LOGIN_ATTEMPTS', 90), // 3 months
            'user_sessions' => env('GDPR_RETENTION_USER_SESSIONS', 30), // 1 month
            'action_tokens' => env('GDPR_RETENTION_ACTION_TOKENS', 7), // 1 week
        ],
    ],
    
    /**
     * Data Subject Request Settings
     */
    'request_response_days' => env('GDPR_REQUEST_RESPONSE_DAYS', 30), // GDPR requirement: 30 days
    'request_extension_days' => env('GDPR_REQUEST_EXTENSION_DAYS', 60), // Maximum extension: 2 months
    'auto_process_simple_requests' => env('GDPR_AUTO_PROCESS_SIMPLE', true),
    'require_identity_verification' => env('GDPR_REQUIRE_IDENTITY_VERIFICATION', true),
    
    /**
     * Consent Management
     */
    'consent_granularity' => [
        'marketing_email' => [
            'name' => 'Email Marketing',
            'description' => 'Receive promotional emails about our services and offers',
            'required' => false,
        ],
        'marketing_sms' => [
            'name' => 'SMS Marketing',
            'description' => 'Receive promotional SMS messages',
            'required' => false,
        ],
        'analytics' => [
            'name' => 'Analytics',
            'description' => 'Allow us to analyze website usage to improve our services',
            'required' => false,
        ],
        'cookies_functional' => [
            'name' => 'Functional Cookies',
            'description' => 'Remember your preferences and settings',
            'required' => false,
        ],
        'service_delivery' => [
            'name' => 'Service Delivery',
            'description' => 'Process your bookings and provide our services',
            'required' => true,
        ],
    ],
    
    /**
     * Cookie Configuration
     */
    'cookie_categories' => [
        'essential' => [
            'name' => 'Essential Cookies',
            'description' => 'Necessary for the website to function properly',
            'required' => true,
            'duration' => 'Session',
        ],
        'analytics' => [
            'name' => 'Analytics Cookies',
            'description' => 'Help us understand how visitors use our website',
            'required' => false,
            'duration' => '2 years',
        ],
        'marketing' => [
            'name' => 'Marketing Cookies',
            'description' => 'Used to track visitors across websites for marketing purposes',
            'required' => false,
            'duration' => '1 year',
        ],
        'functional' => [
            'name' => 'Functional Cookies',
            'description' => 'Enable enhanced functionality and personalization',
            'required' => false,
            'duration' => '1 year',
        ],
    ],
    
    /**
     * Privacy Policy and Terms
     */
    'privacy_policy_version' => env('GDPR_PRIVACY_POLICY_VERSION', '1.0'),
    'privacy_policy_effective_date' => env('GDPR_PRIVACY_POLICY_DATE', '2024-01-01'),
    'terms_version' => env('GDPR_TERMS_VERSION', '1.0'),
    'terms_effective_date' => env('GDPR_TERMS_DATE', '2024-01-01'),
    
    /**
     * Security Settings
     */
    'encryption' => [
        'algorithm' => 'aes-256-gcm',
        'key_rotation_days' => env('GDPR_KEY_ROTATION_DAYS', 365),
    ],
    
    /**
     * Breach Notification Settings
     */
    'breach_notification' => [
        'authority_notification_hours' => 72, // GDPR requirement
        'customer_notification_required' => true,
        'high_risk_threshold' => 'high', // When to notify customers
        'authority_email' => env('GDPR_AUTHORITY_EMAIL', 'dt@datatilsynet.dk'), // Danish DPA
    ],
    
    /**
     * Data Export Settings
     */
    'export' => [
        'default_format' => 'json',
        'available_formats' => ['json', 'xml', 'csv'],
        'file_retention_days' => 30,
        'max_file_size_mb' => 100,
        'compression_enabled' => true,
    ],
    
    /**
     * Automated Processing
     */
    'automation' => [
        'daily_retention_cleanup' => env('GDPR_DAILY_CLEANUP', true),
        'weekly_compliance_report' => env('GDPR_WEEKLY_REPORT', true),
        'monthly_data_audit' => env('GDPR_MONTHLY_AUDIT', true),
        'auto_expire_consents' => env('GDPR_AUTO_EXPIRE_CONSENTS', true),
    ],
    
    /**
     * Legal Basis Mappings
     */
    'legal_basis' => [
        'consent' => [
            'name' => 'Consent',
            'description' => 'The individual has given clear consent for you to process their personal data for a specific purpose',
            'article' => 'Article 6(1)(a)',
        ],
        'contract' => [
            'name' => 'Contract',
            'description' => 'Processing is necessary for a contract you have with the individual',
            'article' => 'Article 6(1)(b)',
        ],
        'legal_obligation' => [
            'name' => 'Legal Obligation',
            'description' => 'Processing is necessary for you to comply with the law',
            'article' => 'Article 6(1)(c)',
        ],
        'vital_interests' => [
            'name' => 'Vital Interests',
            'description' => 'Processing is necessary to protect someone\'s life',
            'article' => 'Article 6(1)(d)',
        ],
        'public_task' => [
            'name' => 'Public Task',
            'description' => 'Processing is necessary for you to perform a task in the public interest',
            'article' => 'Article 6(1)(e)',
        ],
        'legitimate_interests' => [
            'name' => 'Legitimate Interests',
            'description' => 'Processing is necessary for your legitimate interests',
            'article' => 'Article 6(1)(f)',
        ],
    ],
    
    /**
     * Data Categories
     */
    'data_categories' => [
        'personal_identifiers' => [
            'name' => 'Personal Identifiers',
            'description' => 'Name, email address, phone number',
            'fields' => ['first_name', 'last_name', 'email', 'phone'],
        ],
        'demographic_data' => [
            'name' => 'Demographic Data',
            'description' => 'Age, gender, date of birth',
            'fields' => ['date_of_birth', 'gender'],
        ],
        'preference_data' => [
            'name' => 'Preference Data',
            'description' => 'Service preferences, communication preferences',
            'fields' => ['service_preferences', 'language_preference'],
        ],
        'behavioral_data' => [
            'name' => 'Behavioral Data',
            'description' => 'Booking history, usage patterns',
            'fields' => ['booking_history', 'last_visit_at'],
        ],
        'technical_data' => [
            'name' => 'Technical Data',
            'description' => 'IP address, browser information, session data',
            'fields' => ['ip_address', 'user_agent', 'session_id'],
        ],
    ],
    
    /**
     * Third Party Processors
     */
    'processors' => [
        // Email service provider
        'email_service' => [
            'name' => 'Email Service Provider',
            'purpose' => 'Sending transactional and marketing emails',
            'data_transferred' => ['email', 'name'],
            'safeguards' => 'Standard Contractual Clauses',
            'dpa_signed' => true,
        ],
        // SMS service provider
        'sms_service' => [
            'name' => 'SMS Service Provider',
            'purpose' => 'Sending booking reminders and notifications',
            'data_transferred' => ['phone', 'name'],
            'safeguards' => 'Standard Contractual Clauses',
            'dpa_signed' => true,
        ],
        // Analytics service
        'analytics_service' => [
            'name' => 'Analytics Service',
            'purpose' => 'Website analytics and performance monitoring',
            'data_transferred' => ['ip_address', 'usage_data'],
            'safeguards' => 'Privacy Shield / Adequacy Decision',
            'dpa_signed' => true,
        ],
    ],
    
    /**
     * Compliance Monitoring
     */
    'monitoring' => [
        'enable_access_logging' => env('GDPR_ACCESS_LOGGING', true),
        'enable_consent_tracking' => env('GDPR_CONSENT_TRACKING', true),
        'enable_deletion_tracking' => env('GDPR_DELETION_TRACKING', true),
        'log_data_exports' => env('GDPR_LOG_EXPORTS', true),
        'alert_overdue_requests' => env('GDPR_ALERT_OVERDUE', true),
    ],
    
    /**
     * Feature Flags
     */
    'features' => [
        'enable_customer_portal' => env('GDPR_CUSTOMER_PORTAL', true),
        'enable_auto_deletion' => env('GDPR_AUTO_DELETION', false),
        'enable_breach_detection' => env('GDPR_BREACH_DETECTION', true),
        'enable_consent_renewal' => env('GDPR_CONSENT_RENEWAL', true),
        'enable_data_minimization' => env('GDPR_DATA_MINIMIZATION', true),
    ],
];