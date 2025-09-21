# Secure Reschedule/Cancel Token System

## Overview

This document describes the comprehensive secure token system implemented for the Firmafrisør booking platform. The system allows customers to manage their bookings (reschedule/cancel) without creating accounts using secure one-time links.

## Architecture

### Core Components

1. **TokenService** - Central token management and validation
2. **PolicyService** - Business rules enforcement
3. **RescheduleService** - Reschedule logic and validation
4. **CancellationService** - Cancellation logic and refund handling
5. **ActionToken Model** - Enhanced with security features
6. **Vue.js Components** - Customer-facing interfaces

### Security Features

#### Token Security
- **Cryptographically secure random tokens** (64 characters)
- **One-time use with automatic invalidation**
- **Configurable expiration** (default: 30 days)
- **Action-specific tokens** (reschedule vs cancel vs combined)
- **Rate limiting** (5-10 attempts per 15 minutes)
- **IP address validation** (optional)
- **Comprehensive audit logging**

#### Bot Protection
- **Honeypot fields** in all forms
- **CSRF protection** on all endpoints
- **User agent validation**
- **Progressive delays** for repeated failures
- **Temporary lockouts** for suspicious activity

## Token Types

### 1. Reschedule Tokens (`booking_reschedule`)
- Allow customers to move their appointment
- Subject to reschedule policies (max 2 times, minimum notice)
- Include available time slot checking

### 2. Cancel Tokens (`booking_cancellation`)
- Allow customers to cancel their booking
- Subject to cancellation policies (minimum notice, refund rules)
- Handle automatic refund processing

### 3. Combined Tokens (`combined_action`)
- Single token for both reschedule and cancel actions
- Most common use case for customer convenience
- Routes to action selector interface

## Business Rules Implementation

### Cancellation Policies

```php
// Configuration in config/booking.php
'cancellation' => [
    'default_hours_before' => 2,        // Minimum notice
    'grace_period_minutes' => 15,       // Always allow within 15 min of booking
    'holiday_hours_before' => 24,       // Extended notice for holidays
    'weekend_hours_before' => 4,        // Extended notice for weekends
]
```

**Policy Enforcement:**
- ✅ Grace period for recent bookings (15 minutes after confirmation)
- ✅ Minimum notice period (2+ hours before appointment)
- ✅ Holiday/weekend specific rules
- ✅ Emergency cancellation handling
- ✅ Different policies per service type

### Reschedule Policies

```php
'reschedule' => [
    'max_per_booking' => 2,             // Maximum reschedules
    'default_hours_before' => 2,       // Minimum notice
    'window_days' => 60,                // How far into future
    'same_service_only' => true,        // Must be same service
]
```

**Policy Enforcement:**
- ✅ Maximum reschedules per booking (default: 2)
- ✅ Minimum notice period (default: 2 hours)
- ✅ Reschedule window restrictions (within 60 days)
- ✅ Same service duration requirement
- ✅ Location restrictions (if multiple locations)

### Refund Policies

```php
'refund' => [
    'full_refund_hours' => 24,          // Full refund if > 24h notice
    'partial_refund_hours' => 12,       // Partial refund if > 12h notice
    'partial_refund_percentage' => 50,  // 50% refund amount
]
```

## URL Structure

### Customer-Facing URLs
- `/r/{token}` - Reschedule interface
- `/c/{token}` - Cancellation interface
- `/action/{token}` - Combined action selector

### API Endpoints
- `GET /r/{token}/slots?date=YYYY-MM-DD` - Get available time slots
- `POST /r/{token}/preview` - Preview reschedule changes
- `POST /r/{token}` - Execute reschedule
- `POST /c/{token}` - Execute cancellation

## Customer Flow Implementation

### Reschedule Flow
1. **Token Validation** - Verify token is valid and action allowed
2. **Policy Checking** - Check reschedule limits and notice requirements
3. **Available Slots** - Show time slots for selected dates
4. **Selection** - Customer selects new time
5. **Validation** - Validate new time is available and allowed
6. **Execution** - Update booking with new details
7. **Confirmation** - Send updated confirmation email with new tokens
8. **Token Invalidation** - Invalidate used token

### Cancellation Flow
1. **Token Validation** - Verify token is valid and action allowed
2. **Policy Checking** - Check cancellation deadline and refund eligibility
3. **Confirmation** - Show cancellation impact and refund amount
4. **Reason Collection** - Optional cancellation reason
5. **Execution** - Cancel booking and process refund
6. **Confirmation** - Send cancellation confirmation email
7. **Calendar Cancellation** - Send ICS cancellation file
8. **Token Invalidation** - Invalidate all tokens for booking

## Error Handling

### Token Validation Errors
- `not_found` - Invalid or deleted token
- `expired` - Token past expiration date
- `already_used` - Token already consumed
- `rate_limited` - Too many attempts
- `invalid_action` - Action not allowed for token type

### Policy Violation Errors
- `already_cancelled` - Booking already cancelled
- `already_completed` - Booking already completed
- `too_late` - Past cancellation/reschedule deadline
- `max_reschedules_reached` - Hit reschedule limit
- `booking_started` - Appointment already started

### Business Logic Errors
- `booking_not_found` - Booking doesn't exist
- `service_unavailable` - Service no longer available
- `no_available_slots` - No alternative times available
- `invalid_datetime` - Invalid date/time format

## Vue.js Components

### RescheduleBooking.vue
- **Mobile-responsive** interface for selecting new times
- **Date picker** with available dates highlighted
- **Time slot selection** with real-time availability
- **Preview functionality** before confirming changes
- **Error handling** with user-friendly Danish messages

### CancellationBooking.vue
- **Cancellation confirmation** with impact preview
- **Refund calculation** display
- **Optional reason** selection
- **Policy explanation** in Danish
- **Confirmation checkbox** for legal protection

### ActionSelector.vue
- **Combined interface** for both actions
- **Action availability** checking
- **Quick actions** (add to calendar, share booking)
- **Support contact** integration

### TokenError.vue
- **User-friendly error messages** in Danish
- **Contextual help** based on error type
- **Recovery options** (retry, contact support)
- **Security event logging**

## Email Integration

### Enhanced Email Templates

All booking emails now include secure action links:

```php
// BookingConfirmationMail
$actionUrls = $this->actionToken->getActionUrls();
// Returns: [
//   'reschedule' => '/r/abc123...',
//   'cancel' => '/c/abc123...',
//   'combined' => '/action/abc123...'
// ]
```

### Danish Localization
- All customer messaging in Danish
- Date/time formatting for Danish locale (dd/mm/yyyy)
- Currency display in DKK
- Cultural tone and formality considerations

### ICS Calendar Files
- **Automatic calendar updates** for reschedules
- **Cancellation events** to remove from calendar
- **Proper timezone handling** (Europe/Copenhagen)

## Security Implementation

### Rate Limiting
```php
// TokenRateLimitMiddleware
- 10 attempts per 15 minutes per IP/token combination
- Progressive delays for failed attempts
- Temporary lockouts for suspicious activity
- Different limits for different action types
```

### Audit Logging
```php
// SecurityEvent logging for:
- Token validation attempts
- Failed authentication
- Policy violations
- Suspicious patterns
- Rate limiting events
```

### Data Protection
- **Token prefix logging** (first 8 chars only)
- **IP address tracking** with privacy considerations
- **GDPR compliance** for audit data
- **Automatic cleanup** of expired tokens

## Configuration

### Environment Variables
```bash
# Token Security
BOOKING_TOKEN_LENGTH=64
BOOKING_TOKEN_EXPIRY_DAYS=30
BOOKING_TOKEN_VALIDATE_IP=false

# Rate Limiting
BOOKING_TOKEN_MAX_ATTEMPTS=10
BOOKING_TOKEN_DECAY_MINUTES=15

# Business Rules
BOOKING_CANCEL_HOURS=2
BOOKING_RESCHEDULE_HOURS=2
BOOKING_MAX_RESCHEDULES=2
BOOKING_GRACE_PERIOD=15

# Refund Policy
BOOKING_FULL_REFUND_HOURS=24
BOOKING_PARTIAL_REFUND_HOURS=12
BOOKING_PARTIAL_REFUND_PERCENT=50
```

### Policy Configuration
```php
// config/booking.php - Centralized policy management
'holiday_periods' => [
    ['start' => '12-20', 'end' => '01-05'], // Christmas
    ['start' => '06-15', 'end' => '08-15'], // Summer
],

'business_hours' => [
    'monday' => ['09:00', '17:00'],
    'saturday' => ['10:00', '16:00'],
    'sunday' => null, // Closed
],
```

## Management & Monitoring

### Console Commands
```bash
# Cleanup expired tokens
php artisan tokens:manage cleanup --days=30

# Generate statistics report
php artisan tokens:manage stats

# Security health check
php artisan tokens:manage health

# Regenerate tokens for specific booking
php artisan tokens:manage regenerate --booking=123
```

### Scheduled Tasks
```php
// Automatic daily cleanup at 2 AM
$schedule->call(function () {
    app(TokenService::class)->cleanupExpiredTokens();
})->dailyAt('02:00');

// Weekly security health check
$schedule->call(function () {
    $health = app(TokenService::class)->checkTokenSecurity();
    if (!$health['healthy']) {
        // Send admin notification
    }
})->weekly()->mondays()->at('08:00');
```

### Health Monitoring
```php
// GET /token/health endpoint returns:
{
  "status": "healthy",
  "details": {
    "healthy": true,
    "issues": [],
    "stats": {...},
    "security_events": 5
  }
}
```

## Performance Optimization

### Caching Strategy
- **Policy caching** (1 hour TTL)
- **Availability caching** (5 minutes TTL)
- **Token validation caching** (prevented for security)

### Database Optimization
- **Composite indexes** on tokens table
- **Cleanup queries** optimized with LIMIT
- **Tenant isolation** for multi-tenant performance

### Frontend Optimization
- **Progressive loading** of time slots
- **Debounced API calls** for availability checking
- **Cached date calculations** in Vue components

## Testing Strategy

### Unit Tests
- Token generation and validation
- Policy enforcement logic
- Refund calculations
- Error handling scenarios

### Integration Tests
- Complete reschedule flows
- Complete cancellation flows
- Email sending with tokens
- Rate limiting behavior

### Security Tests
- Token brute force resistance
- Rate limiting effectiveness
- Input validation and sanitization
- CSRF protection verification

## Deployment Considerations

### Environment Setup
1. **Configure rate limiting** in load balancer/CDN
2. **Set up monitoring** for security events
3. **Configure email delivery** for confirmations
4. **Set up log aggregation** for audit trails

### Database Migration
```bash
# Enhanced ActionToken table already migrated
# Includes security fields and indexes
```

### Performance Monitoring
- **Token usage metrics** in application monitoring
- **Error rate tracking** for failed validations
- **Response time monitoring** for token endpoints

## Support & Troubleshooting

### Common Issues

1. **Token Expired/Invalid**
   - Solution: Generate new tokens from admin panel
   - Prevention: Monitor token usage patterns

2. **Rate Limiting Triggered**
   - Solution: Review security logs for patterns
   - Prevention: Educate customers about proper usage

3. **Policy Violations**
   - Solution: Review and adjust policies as needed
   - Prevention: Clear communication of rules to customers

### Admin Tools
- Token management interface in admin panel
- Booking action history viewing
- Policy override capabilities for special cases
- Security event dashboard

### Customer Support Integration
- Token lookup by booking number
- Manual token regeneration capability
- Override tools for policy exceptions
- Integration with help desk systems

## Future Enhancements

### Planned Features
1. **Multi-language support** beyond Danish/English
2. **Advanced scheduling** (recurring bookings)
3. **Group booking management**
4. **Integration with external calendars**
5. **Mobile app deep linking**

### Security Enhancements
1. **Device fingerprinting** for additional security
2. **Geographic restrictions** based on booking location
3. **Machine learning** for anomaly detection
4. **Additional 2FA options** for high-value bookings

This secure token system provides enterprise-grade security while maintaining excellent user experience for customers managing their bookings self-service.