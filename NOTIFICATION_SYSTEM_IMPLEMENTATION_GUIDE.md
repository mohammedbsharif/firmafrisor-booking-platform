# Firmafrisør Notification System - Implementation Guide

## Overview

This comprehensive notification system provides automated reminders and notifications for the Firmafrisør booking platform. It features multi-channel delivery (email, SMS, push), smart scheduling optimization, GDPR compliance, and high-performance queue processing.

## 🚀 Key Features

### Core Functionality
- **Automated Booking Reminders**: Confirmation, 24h, 2h, and check-in reminders
- **Staff Notifications**: New bookings, daily schedules, no-show alerts
- **Multi-Channel Delivery**: Email, SMS, and push notifications
- **Smart Scheduling**: Optimizes delivery timing for maximum engagement
- **GDPR Compliance**: Consent management and data protection
- **High Performance**: Handles 10,000+ monthly bookings with reliability

### Advanced Features
- **Template Management**: Customizable templates with versioning
- **Retry Logic**: Exponential backoff for failed deliveries
- **Rate Limiting**: Prevents spam and respects API limits
- **Analytics**: Delivery tracking and engagement metrics
- **Queue Optimization**: Priority-based processing with load balancing

## 📊 System Architecture

### Database Schema
```
notification_templates      - Template management with versioning
notification_queue          - High-performance processing queue
notification_preferences    - Customer channel preferences
notification_analytics      - Delivery metrics and engagement data
notification_delivery_logs  - Detailed delivery tracking
tenant_notification_settings - Tenant-specific configuration
```

### Service Architecture
```
NotificationScheduler       - Central scheduling orchestrator
ScheduleOptimizer          - Smart timing optimization
NotificationDeliveryService - Multi-channel delivery engine
EmailChannel/SmsChannel    - Channel-specific implementations
ReminderService            - Reminder-specific logic
```

## 🛠 Installation & Setup

### 1. Database Migration
```bash
php artisan migrate --path=database/migrations/2024_09_20_100000_enhance_notification_system.php
```

### 2. Default Templates Setup
```php
// Run this in a seeder or artisan command
NotificationTemplate::createDefaultTemplatesForTenant($tenantId);
```

### 3. Environment Configuration
Add to your `.env` file:
```env
# Notification System
NOTIFICATION_QUEUE_DRIVER=database
NOTIFICATION_MAX_RETRIES=3
NOTIFICATION_RATE_LIMIT_EMAIL=1000
NOTIFICATION_RATE_LIMIT_SMS=100

# Email Configuration (if not already set)
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-email
MAIL_PASSWORD=your-password
MAIL_ENCRYPTION=tls
```

### 4. Service Provider Registration
Add to `config/app.php`:
```php
'providers' => [
    // ... other providers
    App\Providers\NotificationServiceProvider::class,
],
```

## ⚙️ Cron Jobs Configuration

### cPanel Setup
Copy the configuration from `storage/cron/notification-cron-config.txt` to your cPanel cron jobs:

```bash
# High Priority - Every minute
* * * * * cd /path/to/project && php artisan notifications:process-high-priority

# Standard Queue - Every 2 minutes
*/2 * * * * cd /path/to/project && php artisan notifications:process-queue --queue=standard

# Maintenance - Daily at 2 AM
0 2 * * * cd /path/to/project && php artisan notifications:maintenance
```

### Testing Cron Jobs
```bash
# Test queue processing
php artisan notifications:process-queue --queue=standard --batch-size=10

# Test high priority processing
php artisan notifications:process-high-priority --batch-size=5

# Check system health
php artisan notifications:health-check
```

## 📝 Usage Examples

### Scheduling Booking Reminders
```php
use App\Services\Notifications\NotificationScheduler;

$scheduler = app(NotificationScheduler::class);

// Schedule all reminders for a booking
$reminders = $scheduler->scheduleBookingReminders($booking);

// Cancel reminders when booking is cancelled
$scheduler->cancelBookingReminders($booking->id);

// Reschedule when booking time changes
$scheduler->rescheduleBookingReminders($booking);
```

### Staff Notifications
```php
// New booking alert
$scheduler->scheduleStaffNotification(
    'new_booking_staff',
    ['booking' => $booking],
    $tenantId
);

// Daily schedule summary
$scheduler->scheduleStaffNotification(
    'daily_schedule_staff',
    ['date' => now(), 'appointments' => $appointments],
    $tenantId
);
```

### Promotional Campaigns
```php
// Send promotional notification to customer segment
$scheduler->schedulePromotionalNotification(
    'loyalty_reward',
    $customerIds,
    [
        'campaign_id' => 'summer_promo_2024',
        'offer_title' => '20% Off Summer Services',
        'offer_code' => 'SUMMER20',
        'expiry_date' => '2024-08-31',
    ],
    $tenantId,
    now()->addHours(2) // Send in 2 hours
);
```

### Custom Templates
```php
// Create custom template
$template = NotificationTemplate::create([
    'tenant_id' => $tenantId,
    'name' => 'custom_reminder',
    'channel' => 'email',
    'subject' => 'Custom Reminder - {{service_name}}',
    'body_html' => '<h2>Hello {{customer_name}}</h2><p>...</p>',
    'body_text' => 'Hello {{customer_name}}, ...',
    'is_active' => true,
]);
```

## 🎯 Template Variables

### Booking-Related Variables
```
{{customer_name}}         - Customer first name
{{customer_full_name}}    - Customer full name
{{business_name}}         - Business name
{{booking_number}}        - Booking reference
{{service_name}}          - Service name
{{appointment_date}}      - Appointment date (d/m/Y)
{{appointment_time}}      - Appointment time (H:i)
{{appointment_datetime}}  - Full date and time
{{location_name}}         - Location name
{{staff_name}}            - Staff member name
{{view_booking_url}}      - View booking URL
{{reschedule_url}}        - Reschedule URL
{{cancel_url}}            - Cancel URL
```

### Staff Variables
```
{{staff_name}}            - Staff member name
{{today_date}}            - Today's date
{{total_appointments}}    - Total appointments
{{schedule_summary}}      - Schedule summary HTML
{{first_appointment}}     - First appointment time
{{last_appointment}}      - Last appointment time
```

### Promotional Variables
```
{{offer_title}}           - Offer title
{{offer_description}}     - Offer description
{{discount_amount}}       - Discount amount
{{offer_code}}            - Promo code
{{expiry_date}}           - Offer expiry
{{claim_url}}             - Claim offer URL
```

## 🛡 GDPR Compliance

### Consent Management
```php
// Check if customer has marketing consent
$preferences = NotificationPreferences::where('customer_id', $customerId)->first();
if ($preferences && $preferences->marketing_consent_at) {
    // Can send promotional notifications
}

// Manage unsubscribes
$preferences->update([
    'email_unsubscribed_at' => now(),
    'unsubscribe_reason' => 'Customer request',
]);
```

### Data Retention
The system automatically cleans up old notifications based on retention policies:
- Completed notifications: 30 days (configurable)
- Failed notifications: 7 days
- Analytics data: 365 days
- Customer preferences: Kept until customer deletion

### Legal Basis Tracking
Each notification tracks its legal basis:
- `legitimate_interest`: Booking confirmations, reminders
- `consent`: Marketing and promotional content
- `contract`: Service-related communications

## 📊 Monitoring & Analytics

### System Health Monitoring
```bash
# Check overall system health
php artisan notifications:health-check

# View queue status
php artisan queue:stats

# Monitor delivery rates
php artisan notifications:analytics --period=24h
```

### Performance Metrics
- **Delivery Rate**: Percentage of successfully delivered notifications
- **Average Delivery Time**: Time from queue to delivery
- **Channel Performance**: Success rates per channel
- **Engagement Metrics**: Open rates, click rates
- **Error Rates**: Failed deliveries by reason

### Dashboard Integration
```php
// Get delivery statistics for admin dashboard
$deliveryService = app(NotificationDeliveryService::class);
$stats = $deliveryService->getDeliveryStats($tenantId, '24h');

// Example response:
[
    'total_sent' => 156,
    'total_delivered' => 152,
    'total_failed' => 4,
    'delivery_rate' => 97.4,
    'channel_breakdown' => [
        'email' => ['sent' => 140, 'delivered' => 138, 'failed' => 2],
        'sms' => ['sent' => 16, 'delivered' => 14, 'failed' => 2],
    ]
]
```

## 🔧 Configuration Options

### Tenant Settings
```php
// Configure reminder timing per tenant
$settings = [
    'reminder_timing' => [
        'booking_confirmation' => 0,      // Immediate
        'appointment_reminder_24h' => -24, // 24 hours before
        'appointment_reminder_2h' => -2,   // 2 hours before
    ],
    'business_hours' => [
        'start' => '08:00',
        'end' => '18:00',
    ],
    'rate_limits' => [
        'email_per_hour' => 500,
        'sms_per_hour' => 50,
    ],
    'quiet_hours' => [
        'start' => '22:00',
        'end' => '08:00',
    ],
];
```

### Customer Preferences
```php
// Customer notification preferences
$preferences = [
    'email_enabled' => true,
    'sms_enabled' => false,
    'push_enabled' => true,
    'preferred_start_time' => '09:00',
    'preferred_end_time' => '17:00',
    'timezone' => 'Europe/Copenhagen',
    'notification_types' => [
        'appointment_reminder_24h' => true,
        'appointment_reminder_2h' => false,
        'follow_up_survey' => true,
        'promotional' => false,
    ],
];
```

## 🚨 Troubleshooting

### Common Issues

**1. Notifications Not Sending**
```bash
# Check queue status
php artisan queue:failed

# Retry failed jobs
php artisan notifications:retry-failed

# Check SMTP configuration
php artisan notifications:health-check
```

**2. Performance Issues**
```bash
# Monitor queue size
php artisan queue:stats

# Check database locks
php artisan notifications:maintenance

# Optimize database
php artisan notifications:maintenance --vacuum
```

**3. Template Issues**
```bash
# Validate template syntax
php artisan notifications:validate-templates

# Reset to default templates
php artisan notifications:reset-templates --tenant-id=1
```

### Logging
Monitor these log files:
- `storage/logs/laravel.log` - General application logs
- `storage/logs/notifications.log` - Notification-specific logs
- `storage/logs/queue.log` - Queue processing logs

### Performance Optimization

**For High Volume Tenants:**
1. Increase cron job frequency
2. Use multiple worker processes
3. Implement Redis for queue backend
4. Consider dedicated notification servers

**For Shared Hosting:**
1. Reduce batch sizes
2. Increase processing intervals
3. Monitor resource usage
4. Use lightweight templates

## 🔄 Upgrade Path

### From Basic Reminder System
1. Run database migration
2. Update existing reminder records
3. Configure cron jobs
4. Test with small tenant group
5. Roll out to all tenants

### Future Enhancements
- **SMS Integration**: Twilio, Vonage, or local providers
- **Push Notifications**: Firebase Cloud Messaging
- **Advanced Analytics**: Machine learning for optimal timing
- **A/B Testing**: Template and timing optimization
- **Multi-language Support**: Localized templates

## 📞 Support

For implementation support:
1. Check logs first (`storage/logs/`)
2. Run health checks (`php artisan notifications:health-check`)
3. Verify cron job execution
4. Test with debug mode enabled
5. Contact system administrator if issues persist

## 📄 License

This notification system is part of the Firmafrisør booking platform and follows the same licensing terms.