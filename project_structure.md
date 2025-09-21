# Firmafrisør Project Structure

## Recommended Directory Structure

```
firmafrisor/
├── .env                           # Environment configuration
├── .env.example                   # Environment template
├── .htaccess                      # cPanel URL rewriting
├── composer.json                  # PHP dependencies
├── artisan                        # Laravel CLI
├── public/                        # Web root (point cPanel here)
│   ├── index.php                  # Application entry point
│   ├── .htaccess                  # URL rewriting
│   ├── css/                       # Compiled CSS
│   ├── js/                        # Compiled JS
│   └── favicon.ico
├── app/
│   ├── Console/
│   │   └── Commands/
│   │       ├── SendReminders.php  # Cron job for email reminders
│   │       ├── CleanupExpiredTokens.php
│   │       └── ProcessErasureRequests.php
│   ├── Domain/                    # Domain-driven design
│   │   ├── Tenant/
│   │   │   ├── Models/
│   │   │   │   ├── Tenant.php
│   │   │   │   └── TenantDomain.php
│   │   │   ├── Services/
│   │   │   │   └── TenantService.php
│   │   │   └── Repositories/
│   │   │       └── TenantRepository.php
│   │   ├── Booking/
│   │   │   ├── Models/
│   │   │   │   ├── Booking.php
│   │   │   │   └── ActionToken.php
│   │   │   ├── Services/
│   │   │   │   ├── BookingService.php
│   │   │   │   └── TokenService.php
│   │   │   ├── Repositories/
│   │   │   │   └── BookingRepository.php
│   │   │   └── Events/
│   │   │       ├── BookingCreated.php
│   │   │       ├── BookingCancelled.php
│   │   │       └── BookingRescheduled.php
│   │   ├── Availability/
│   │   │   ├── Models/
│   │   │   │   ├── AvailabilityRule.php
│   │   │   │   └── BlackoutDate.php
│   │   │   ├── Services/
│   │   │   │   └── AvailabilityService.php
│   │   │   └── DTOs/
│   │   │       └── TimeSlot.php
│   │   ├── Staff/
│   │   │   ├── Models/
│   │   │   │   ├── Staff.php
│   │   │   │   └── StaffSession.php
│   │   │   ├── Services/
│   │   │   │   ├── AuthService.php
│   │   │   │   └── TotpService.php
│   │   │   └── Middleware/
│   │   │       ├── AuthenticateStaff.php
│   │   │       └── RequireTwoFactor.php
│   │   ├── Customer/
│   │   │   ├── Models/
│   │   │   │   └── Customer.php
│   │   │   ├── Services/
│   │   │   │   ├── CustomerService.php
│   │   │   │   └── ErasureService.php
│   │   │   └── Repositories/
│   │   │       └── CustomerRepository.php
│   │   ├── Location/
│   │   │   ├── Models/
│   │   │   │   ├── Location.php
│   │   │   │   └── Service.php
│   │   │   └── Services/
│   │   │       └── LocationService.php
│   │   ├── Notification/
│   │   │   ├── Models/
│   │   │   │   └── Reminder.php
│   │   │   ├── Services/
│   │   │   │   ├── EmailService.php
│   │   │   │   └── CalendarService.php
│   │   │   ├── Jobs/
│   │   │   │   ├── SendBookingConfirmation.php
│   │   │   │   ├── SendReminder.php
│   │   │   │   └── SendCancellationNotice.php
│   │   │   └── Templates/
│   │   │       ├── booking_confirmation.blade.php
│   │   │       ├── reminder_48h.blade.php
│   │   │       └── reminder_2h.blade.php
│   │   └── Audit/
│   │       ├── Models/
│   │       │   ├── AuditLog.php
│   │       │   └── ErasureRequest.php
│   │       ├── Services/
│   │       │   └── AuditService.php
│   │       └── Middleware/
│   │           └── AuditMiddleware.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/
│   │   │   │   ├── BookingController.php      # Customer booking API
│   │   │   │   ├── AvailabilityController.php # Available slots API
│   │   │   │   └── ActionController.php       # Token-based actions
│   │   │   ├── Staff/
│   │   │   │   ├── AuthController.php         # Staff login/2FA
│   │   │   │   ├── DashboardController.php    # Staff dashboard
│   │   │   │   ├── BookingController.php      # Staff booking management
│   │   │   │   ├── AvailabilityController.php # Staff availability
│   │   │   │   └── CustomerController.php     # Customer management
│   │   │   └── PublicController.php           # Landing pages
│   │   ├── Middleware/
│   │   │   ├── TenantResolver.php             # Subdomain routing
│   │   │   ├── EncryptCookies.php
│   │   │   ├── VerifyCsrfToken.php
│   │   │   └── TrustProxies.php
│   │   ├── Requests/
│   │   │   ├── CreateBookingRequest.php
│   │   │   ├── UpdateAvailabilityRequest.php
│   │   │   └── StaffLoginRequest.php
│   │   └── Resources/
│   │       ├── BookingResource.php
│   │       ├── AvailabilityResource.php
│   │       └── StaffResource.php
│   ├── Services/
│   │   ├── EncryptionService.php              # GDPR encryption
│   │   ├── CacheService.php                   # Performance caching
│   │   └── ValidationService.php             # Input validation
│   ├── Exceptions/
│   │   ├── TenantNotFoundException.php
│   │   ├── BookingConflictException.php
│   │   └── InvalidTokenException.php
│   └── Providers/
│       ├── AppServiceProvider.php
│       ├── TenantServiceProvider.php
│       └── EncryptionServiceProvider.php
├── resources/
│   ├── views/
│   │   ├── layouts/
│   │   │   ├── app.blade.php                  # Main layout
│   │   │   └── staff.blade.php                # Staff layout
│   │   ├── public/
│   │   │   ├── booking/
│   │   │   │   ├── index.blade.php            # Booking form
│   │   │   │   ├── confirmation.blade.php     # Booking confirmation
│   │   │   │   ├── reschedule.blade.php       # Reschedule form
│   │   │   │   └── cancel.blade.php           # Cancel form
│   │   │   └── landing.blade.php              # Company landing page
│   │   ├── staff/
│   │   │   ├── auth/
│   │   │   │   ├── login.blade.php            # Staff login
│   │   │   │   └── two-factor.blade.php       # 2FA verification
│   │   │   ├── dashboard.blade.php            # Staff dashboard
│   │   │   ├── bookings/
│   │   │   │   ├── index.blade.php            # Booking list
│   │   │   │   ├── show.blade.php             # Booking details
│   │   │   │   └── edit.blade.php             # Edit booking
│   │   │   ├── availability/
│   │   │   │   ├── index.blade.php            # Availability settings
│   │   │   │   └── blackouts.blade.php        # Blackout dates
│   │   │   └── customers/
│   │   │       ├── index.blade.php            # Customer list
│   │   │       └── show.blade.php             # Customer details
│   │   └── emails/
│   │       ├── booking/
│   │       │   ├── confirmation.blade.php     # Confirmation email
│   │       │   ├── reminder.blade.php         # Reminder email
│   │       │   └── cancellation.blade.php     # Cancellation email
│   │       └── staff/
│   │           └── two-factor-setup.blade.php
│   ├── css/
│   │   └── app.css                            # Tailwind CSS
│   └── js/
│       ├── app.js                             # Main JS
│       ├── booking.js                         # Booking form logic
│       └── staff-dashboard.js                 # Staff dashboard
├── database/
│   ├── migrations/
│   │   ├── 2024_01_01_000001_create_tenants_table.php
│   │   ├── 2024_01_01_000002_create_tenant_domains_table.php
│   │   ├── 2024_01_01_000003_create_locations_table.php
│   │   ├── 2024_01_01_000004_create_services_table.php
│   │   ├── 2024_01_01_000005_create_staff_table.php
│   │   ├── 2024_01_01_000006_create_customers_table.php
│   │   ├── 2024_01_01_000007_create_bookings_table.php
│   │   ├── 2024_01_01_000008_create_availability_rules_table.php
│   │   ├── 2024_01_01_000009_create_blackout_dates_table.php
│   │   ├── 2024_01_01_000010_create_action_tokens_table.php
│   │   ├── 2024_01_01_000011_create_reminders_table.php
│   │   ├── 2024_01_01_000012_create_audit_logs_table.php
│   │   └── 2024_01_01_000013_create_erasure_requests_table.php
│   ├── seeders/
│   │   ├── DatabaseSeeder.php
│   │   ├── TenantSeeder.php
│   │   └── DemoDataSeeder.php
│   └── factories/
│       ├── TenantFactory.php
│       ├── BookingFactory.php
│       └── StaffFactory.php
├── storage/
│   ├── app/
│   │   ├── audit/                             # Audit log files
│   │   └── backups/                           # Database backups
│   ├── framework/
│   │   ├── cache/
│   │   ├── sessions/
│   │   └── views/
│   └── logs/
│       └── laravel.log
├── routes/
│   ├── web.php                                # Web routes
│   ├── api.php                                # API routes
│   └── staff.php                              # Staff routes
├── config/
│   ├── app.php
│   ├── database.php
│   ├── cache.php
│   ├── mail.php
│   ├── tenant.php                             # Tenant configuration
│   └── gdpr.php                               # GDPR settings
├── tests/
│   ├── Feature/
│   │   ├── BookingTest.php
│   │   ├── AvailabilityTest.php
│   │   ├── StaffAuthTest.php
│   │   └── GdprComplianceTest.php
│   ├── Unit/
│   │   ├── Services/
│   │   │   ├── AvailabilityServiceTest.php
│   │   │   ├── EncryptionServiceTest.php
│   │   │   └── BookingServiceTest.php
│   │   └── Models/
│   │       ├── BookingTest.php
│   │       └── TenantTest.php
│   └── TestCase.php
└── cron/
    ├── send_reminders.php                     # Cron wrapper
    ├── cleanup_tokens.php                     # Token cleanup
    └── process_erasure_requests.php           # GDPR cleanup
```

## cPanel Configuration

### .htaccess (Web Root)
```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.php [L]

# Security headers
Header always set X-Content-Type-Options nosniff
Header always set X-Frame-Options DENY
Header always set X-XSS-Protection "1; mode=block"
Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
Header always set Referrer-Policy "strict-origin-when-cross-origin"

# Cache static assets
<FilesMatch "\.(css|js|png|jpg|jpeg|gif|ico|svg)$">
    ExpiresActive On
    ExpiresDefault "access plus 1 month"
</FilesMatch>
```

### Cron Jobs Setup
```bash
# Send email reminders every 5 minutes
*/5 * * * * /usr/local/bin/php /path/to/firmafrisor/cron/send_reminders.php

# Cleanup expired tokens daily at 2 AM
0 2 * * * /usr/local/bin/php /path/to/firmafrisor/cron/cleanup_tokens.php

# Process GDPR erasure requests daily at 3 AM
0 3 * * * /usr/local/bin/php /path/to/firmafrisor/cron/process_erasure_requests.php

# Database backup weekly at 4 AM Sunday
0 4 * * 0 /usr/local/bin/mysqldump -u username -p database_name | gzip > /path/to/backups/backup_$(date +\%Y\%m\%d).sql.gz
```

## Environment Configuration

### .env.example
```ini
APP_NAME="Firmafrisør"
APP_ENV=production
APP_KEY=base64:GENERATE_32_BYTE_KEY
APP_DEBUG=false
APP_URL=https://firmafrisor.dk

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=firmafrisor_production
DB_USERNAME=firmafrisor_user
DB_PASSWORD=SECURE_PASSWORD

# Tenant-specific encryption
TENANT_ENCRYPTION_KEY=GENERATE_SEPARATE_KEY

# Email configuration
MAIL_MAILER=smtp
MAIL_HOST=mail.firmafrisor.dk
MAIL_PORT=587
MAIL_USERNAME=noreply@firmafrisor.dk
MAIL_PASSWORD=EMAIL_PASSWORD
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@firmafrisor.dk
MAIL_FROM_NAME="Firmafrisør"

# Cache configuration
CACHE_DRIVER=file
SESSION_DRIVER=file
QUEUE_CONNECTION=database

# Security settings
SESSION_LIFETIME=480
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=strict

# GDPR settings
GDPR_DATA_RETENTION_DAYS=1095
GDPR_AUTO_CLEANUP_ENABLED=true
GDPR_ENCRYPTION_ALGORITHM=aes-256-gcm

# Performance settings
DB_CONNECTION_POOL_SIZE=10
CACHE_TTL_TENANT_CONFIG=3600
CACHE_TTL_AVAILABILITY=1800
CACHE_TTL_SLOTS=300
```