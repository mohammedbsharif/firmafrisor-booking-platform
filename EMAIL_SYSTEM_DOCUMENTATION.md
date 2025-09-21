# Comprehensive Email System with ICS Calendar Invites

## Overview

The Firmafrisør booking platform includes a comprehensive email system with ICS calendar invites that handles all customer communication throughout the booking lifecycle. The system is designed for high-volume operations (10,000+ monthly bookings) with professional presentation, multi-tenant branding, and full GDPR compliance.

## Features

### 🎯 Core Email Types
- **Booking Confirmation** - Sent immediately after booking creation
- **Booking Reminders** - 48-hour and 2-hour configurable reminders
- **Booking Rescheduled** - Sent when appointments are moved
- **Booking Cancelled** - Sent when appointments are cancelled
- **Follow-up** - Post-appointment feedback and rebooking invitations

### 📅 ICS Calendar Integration
- RFC 5545 compliant VCALENDAR format
- Support for `METHOD:REQUEST`, `METHOD:CANCEL`
- Proper timezone handling (Europe/Copenhagen)
- Cross-platform calendar compatibility
- Reminder alarms embedded in calendar events

### 🎨 Multi-tenant Branding
- Custom logos, colors, and styling per salon
- Tenant-specific contact information
- Social media integration
- Custom email signatures
- Responsive design for mobile devices

### 🔒 GDPR Compliance
- Email delivery tracking with anonymization
- Unsubscribe mechanisms
- Data retention policies
- Secure token-based action links
- Privacy policy integration

## Architecture

### Services

#### EmailService (`App\Services\EmailService`)
Main orchestrator for all email operations:
- `sendBookingConfirmation(Booking $booking)`
- `sendBookingReminder(Booking $booking, int $hoursAhead)`
- `sendBookingRescheduled(Booking $booking, Carbon $oldStart, Carbon $oldEnd)`
- `sendBookingCancelled(Booking $booking, string $reason)`
- `sendBookingFollowUp(Booking $booking)`
- `sendBatchReminders(int $hoursAhead, int $limit)`
- `sendBatchFollowUps(int $hoursAfter, int $limit)`

#### IcsGenerator (`App\Services\IcsGenerator`)
Generates RFC 5545 compliant calendar invites:
- `generateBookingInvite(Booking $booking, string $method)`
- `generateCancellationInvite(Booking $booking)`
- `generateReminderInvite(Booking $booking)`

#### BrandingService (`App\Services\BrandingService`)
Manages tenant-specific branding:
- `getTenantBranding()`
- `generateEmailStyles(array $branding)`
- `getEmailSignature(array $branding)`

### Mail Classes

All mail classes support ICS attachments and tenant branding:

#### BookingConfirmationMail
```php
use App\Mail\BookingConfirmationMail;

$mail = new BookingConfirmationMail($booking, $icsContent, $branding);
Mail::to($customer->email)->send($mail);
```

#### BookingReminderMail
```php
use App\Mail\BookingReminderMail;

$mail = new BookingReminderMail($booking, $hoursAhead, $icsContent, $branding);
Mail::to($customer->email)->send($mail);
```

#### BookingRescheduledMail
```php
use App\Mail\BookingRescheduledMail;

$mail = new BookingRescheduledMail($booking, $oldStart, $oldEnd, $icsContent, $branding);
Mail::to($customer->email)->send($mail);
```

#### BookingCancelledMail
```php
use App\Mail\BookingCancelledMail;

$mail = new BookingCancelledMail($booking, $reason, $icsContent, $branding);
Mail::to($customer->email)->send($mail);
```

#### BookingFollowUpMail
```php
use App\Mail\BookingFollowUpMail;

$mail = new BookingFollowUpMail($booking, $branding);
Mail::to($customer->email)->send($mail);
```

### Queue Jobs

#### SendBookingEmail (`App\Jobs\SendBookingEmail`)
Handles asynchronous email delivery with:
- Retry logic with exponential backoff
- Tenant context management
- Email logging for tracking
- Error handling and reporting

### Models

#### EmailLog (`App\Models\Tenant\EmailLog`)
Tracks email delivery and engagement:
```php
// Email statistics
$stats = EmailLog::getEmailStatistics(30); // Last 30 days

// Delivery rates by type
$deliveryRate = EmailLog::getDeliveryRate('booking_confirmation', 30);
$openRate = EmailLog::getOpenRate('booking_reminder', 30);
$clickRate = EmailLog::getClickRate('booking_follow_up', 30);
```

## Email Templates

### Template Structure
```
resources/views/emails/
├── layouts/
│   └── base.blade.php              # Main email layout
└── booking/
    ├── confirmation.blade.php      # HTML confirmation
    ├── confirmation-text.blade.php # Plain text confirmation
    ├── reminder.blade.php          # HTML reminder
    ├── reminder-text.blade.php     # Plain text reminder
    ├── rescheduled.blade.php       # HTML rescheduled
    ├── rescheduled-text.blade.php  # Plain text rescheduled
    ├── cancelled.blade.php         # HTML cancelled
    ├── cancelled-text.blade.php    # Plain text cancelled
    ├── follow-up.blade.php         # HTML follow-up
    └── follow-up-text.blade.php    # Plain text follow-up
```

### Template Variables
All templates receive these variables:
- `$booking` - The booking model
- `$customer` - Customer information
- `$service` - Service details
- `$location` - Location information
- `$staff` - Assigned staff member
- `$business` - Tenant information
- `$branding` - Branding configuration
- `$cancellationUrl` - Secure cancellation link
- `$rescheduleUrl` - Secure reschedule link

### Danish Localization
All templates include Danish text with:
- Professional salon industry terminology
- Respectful and welcoming tone
- Clear action instructions
- GDPR-compliant language

## ICS Calendar Invites

### Calendar Event Properties
Each ICS file includes:
- **UID**: Unique identifier per booking
- **DTSTART/DTEND**: Local timezone times
- **SUMMARY**: Service and location name
- **DESCRIPTION**: Full booking details
- **LOCATION**: Salon address
- **ORGANIZER**: Salon contact information
- **ATTENDEE**: Customer information
- **CATEGORIES**: APPOINTMENT, BEAUTY, SALON
- **ALARMS**: 48-hour and 2-hour reminders

### Methods Supported
- `METHOD:REQUEST` - New bookings and updates
- `METHOD:CANCEL` - Cancellations
- Proper SEQUENCE handling for updates

### Example ICS Output
```ics
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Firmafrisør//Booking System//DA
METHOD:REQUEST
CALSCALE:GREGORIAN
BEGIN:VTIMEZONE
TZID:Europe/Copenhagen
...
END:VTIMEZONE
BEGIN:VEVENT
UID:booking-123-BK20241001@salon.firmafrisor.dk
DTSTAMP:20241001T120000Z
SEQUENCE:0
STATUS:CONFIRMED
DTSTART;TZID=Europe/Copenhagen:20241015T100000
DTEND;TZID=Europe/Copenhagen:20241015T120000
SUMMARY:Klipning og Styling - Salon Copenhagen
DESCRIPTION:Booking: BK20241001\nService: Klipning og Styling\n...
LOCATION:Salon Copenhagen, Store Kongensgade 1, 1264 København K
ORGANIZER;CN=Salon Copenhagen:mailto:kontakt@salon.dk
ATTENDEE;CN=Anna Hansen:mailto:anna@example.com
CATEGORIES:APPOINTMENT,BEAUTY,SALON
BEGIN:VALARM
TRIGGER:-P2D
ACTION:DISPLAY
DESCRIPTION:Frisørbesøg i morgen
END:VALARM
END:VEVENT
END:VCALENDAR
```

## Console Commands

### Send Reminders
```bash
# Send 24-hour reminders for all tenants
php artisan bookings:send-reminders

# Send 2-hour reminders with limit
php artisan bookings:send-reminders --hours=2 --limit=50

# Process specific tenant
php artisan bookings:send-reminders --tenant=salon-123
```

### Send Follow-ups
```bash
# Send follow-ups 24 hours after completion
php artisan bookings:send-follow-ups

# Send follow-ups 48 hours after with limit
php artisan bookings:send-follow-ups --hours=48 --limit=25

# Process specific tenant
php artisan bookings:send-follow-ups --tenant=salon-123
```

## Configuration

### Environment Variables
```env
# Basic mail configuration
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=noreply@firmafrisor.dk
MAIL_PASSWORD=your_password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@firmafrisor.dk
MAIL_FROM_NAME="Firmafrisør"

# Booking email settings
MAIL_CONFIRMATION_ENABLED=true
MAIL_CONFIRMATION_ATTACH_ICS=true
MAIL_REMINDER_ENABLED=true
MAIL_REMINDER_HOURS_AHEAD=24
MAIL_REMINDER_SECOND_HOURS=2
MAIL_FOLLOW_UP_ENABLED=true
MAIL_FOLLOW_UP_HOURS_AFTER=24

# Queue configuration
MAIL_QUEUE_CONNECTION=database
MAIL_QUEUE_NAME=emails
MAIL_QUEUE_MAX_TRIES=3

# Tracking and analytics
MAIL_TRACKING_ENABLED=true
MAIL_TRACK_OPENS=true
MAIL_TRACK_CLICKS=true

# GDPR compliance
MAIL_GDPR_RETENTION_DAYS=365
MAIL_GDPR_REQUIRE_CONSENT=true
MAIL_GDPR_INCLUDE_UNSUBSCRIBE=true
```

### Tenant Branding Configuration
Each tenant can configure:
```php
[
    'business_name' => 'Salon Copenhagen',
    'logo_url' => 'https://salon.dk/logo.png',
    'primary_color' => '#2563eb',
    'secondary_color' => '#1e40af',
    'accent_color' => '#f59e0b',
    'contact_email' => 'kontakt@salon.dk',
    'contact_phone' => '+45 12 34 56 78',
    'address' => 'Store Kongensgade 1, 1264 København K',
    'website' => 'https://salon.dk',
    'social_media' => [
        'facebook' => ['url' => 'https://facebook.com/salon', 'name' => 'Facebook'],
        'instagram' => ['url' => 'https://instagram.com/salon', 'name' => 'Instagram']
    ],
    'cancellation_policy' => 'Afbestilling skal ske senest 24 timer før tid.',
]
```

## Integration with Booking Events

### Automatic Email Triggers
The system integrates with booking lifecycle events:

#### On Booking Created
```php
use App\Services\EmailService;

$emailService = app(EmailService::class);
$emailService->sendBookingConfirmation($booking);
```

#### On Booking Rescheduled
```php
$oldStartTime = $booking->getOriginal('start_time');
$oldEndTime = $booking->getOriginal('end_time');

$emailService->sendBookingRescheduled($booking, $oldStartTime, $oldEndTime);
```

#### On Booking Cancelled
```php
$reason = 'Customer requested cancellation';
$emailService->sendBookingCancelled($booking, $reason);
```

#### On Booking Completed
```php
// Send follow-up after completion (typically via scheduled job)
$emailService->sendBookingFollowUp($booking);
```

## Scheduling and Automation

### Cron Schedule
Add to your server's crontab:
```bash
# Send reminders every hour
0 * * * * cd /path/to/app && php artisan bookings:send-reminders

# Send follow-ups twice daily
0 9,17 * * * cd /path/to/app && php artisan bookings:send-follow-ups
```

### Laravel Scheduler
In `app/Console/Kernel.php`:
```php
protected function schedule(Schedule $schedule)
{
    // Send 24-hour reminders every hour
    $schedule->command('bookings:send-reminders --hours=24')
             ->hourly()
             ->withoutOverlapping();

    // Send 2-hour reminders every 30 minutes
    $schedule->command('bookings:send-reminders --hours=2')
             ->everyThirtyMinutes()
             ->withoutOverlapping();

    // Send follow-ups twice daily
    $schedule->command('bookings:send-follow-ups')
             ->twiceDaily(9, 17)
             ->withoutOverlapping();
}
```

## Performance and Scaling

### Queue Processing
- Emails are processed asynchronously via Laravel queues
- Retry logic with exponential backoff
- Batch processing for high-volume operations
- Rate limiting to prevent provider throttling

### Caching
- Tenant branding cached for 1 hour
- Email templates cached when enabled
- ICS generation optimized for repeated events

### Database Optimization
- Indexed email logs for fast queries
- Partitioned logs by date for large datasets
- Automatic cleanup of old tracking data

### Monitoring
- Email delivery statistics
- Bounce rate monitoring
- Queue health tracking
- Performance metrics logging

## Security and Compliance

### Data Protection
- Encrypted email content (optional)
- Secure action tokens with expiration
- GDPR-compliant data retention
- Automatic anonymization after retention period

### Email Security
- SPF, DKIM, and DMARC support
- SSL/TLS encryption for SMTP
- Bounce handling and suppression
- Anti-spam compliance

### Access Control
- Tenant isolation for multi-tenancy
- Rate limiting per tenant
- Action token validation
- Audit logging for all email activity

## Testing

### Email Testing Tools
```php
use App\Services\EmailService;

// Test email configuration
$emailService = app(EmailService::class);
$result = $emailService->testEmailConfiguration();

// Test ICS generation
$icsGenerator = app(\App\Services\IcsGenerator::class);
$icsContent = $icsGenerator->generateBookingInvite($booking);
```

### Template Testing
```bash
# Test email templates in browser
php artisan serve
# Visit: http://localhost:8000/emails/preview
```

### Queue Testing
```bash
# Process email queue manually
php artisan queue:work --queue=emails --tries=3
```

## Troubleshooting

### Common Issues

#### Emails Not Sending
1. Check queue worker is running
2. Verify SMTP configuration
3. Check email logs for errors
4. Validate tenant email settings

#### ICS Files Not Opening
1. Verify MIME type is `text/calendar`
2. Check ICS format compliance
3. Test with different calendar clients
4. Validate timezone settings

#### Template Rendering Issues
1. Clear template cache
2. Check blade syntax
3. Verify variable availability
4. Test with minimal data

### Debugging Commands
```bash
# Check email queue status
php artisan queue:failed

# Retry failed email jobs
php artisan queue:retry all

# Monitor email processing
php artisan queue:monitor emails

# Check email statistics
php artisan tinker
>>> App\Models\Tenant\EmailLog::getEmailStatistics()
```

## Analytics and Reporting

### Email Metrics
- Delivery rates by email type
- Open rates and click rates
- Bounce rates and failures
- Customer engagement tracking

### Business Intelligence
- Peak email sending times
- Most effective reminder timing
- Customer response patterns
- ROI on follow-up emails

### Custom Reports
```php
use App\Models\Tenant\EmailLog;

// Monthly email summary
$stats = EmailLog::where('sent_at', '>=', now()->subMonth())
    ->groupBy('email_type')
    ->selectRaw('email_type, count(*) as total,
                 avg(opened_at IS NOT NULL) as open_rate,
                 avg(clicked_at IS NOT NULL) as click_rate')
    ->get();
```

## Future Enhancements

### Planned Features
- SMS integration for reminders
- Push notification support
- A/B testing for email content
- Advanced personalization
- Multi-language support expansion
- WhatsApp Business integration

### API Extensions
- Webhook support for email events
- Third-party integrations
- Custom email template uploads
- Advanced analytics API
- Real-time email status updates

This comprehensive email system ensures professional customer communication while maintaining scalability, security, and compliance with modern email standards and privacy regulations.