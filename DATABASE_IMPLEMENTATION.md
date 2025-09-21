# Database Schema Implementation for Firmafrisør Booking Platform

## Overview

This document describes the complete database schema implementation for the multi-tenant booking platform with GDPR compliance, performance optimization, and comprehensive audit tracking.

## Architecture

### Multi-Tenant Structure
- **Central Database**: Manages tenants, domains, and usage statistics
- **Tenant Databases**: Individual databases per company with full isolation

### Key Features
- ✅ GDPR-compliant encryption for PII data
- ✅ Comprehensive audit logging
- ✅ Performance-optimized indexes
- ✅ Soft deletes for data retention
- ✅ Searchable hashes for encrypted fields
- ✅ Automated booking workflows
- ✅ Multi-location support
- ✅ Advanced availability management

## Database Structure

### Central Database Tables

#### 1. `tenants`
- **Purpose**: Core tenant management
- **Key Features**:
  - Subscription management (trial, active, suspended)
  - Usage limits and quotas
  - Feature flags
  - GDPR compliance tracking
  - Billing information

#### 2. `domains`
- **Purpose**: Domain management for each tenant
- **Key Features**:
  - Primary domain designation
  - SSL certificate tracking
  - Domain verification system

#### 3. `tenant_usage_stats`
- **Purpose**: Track usage metrics for billing and analytics
- **Metrics**: Users, bookings, storage, API calls, etc.

### Tenant Database Tables

#### 1. `users` (Staff Management)
- **Purpose**: Staff member management
- **Key Features**:
  - Role-based access (admin, manager, staff)
  - Working hours and availability
  - Commission tracking
  - Two-factor authentication
  - Skill specialties

#### 2. `customers` (GDPR-Compliant Customer Data)
- **Purpose**: Customer information with full GDPR compliance
- **Key Features**:
  - Encrypted PII (names, email, phone)
  - Searchable hashes for lookups
  - Consent tracking
  - Loyalty points
  - Customer segmentation
  - Data anonymization support

#### 3. `locations`
- **Purpose**: Multi-location support
- **Key Features**:
  - Geographic coordinates
  - Operating hours
  - Capacity management
  - Amenities tracking

#### 4. `services`
- **Purpose**: Service catalog management
- **Key Features**:
  - Variable pricing support
  - Duration and buffer times
  - Skill requirements
  - Popularity tracking
  - Image gallery

#### 5. `availability_rules`
- **Purpose**: Complex availability management
- **Key Features**:
  - Staff and location availability
  - Recurring schedules
  - Break periods
  - Service restrictions
  - Priority system

#### 6. `blackout_dates`
- **Purpose**: Holiday and vacation management
- **Key Features**:
  - Recurring holidays
  - Approval workflow
  - Affected booking handling

#### 7. `bookings` (Core Booking Engine)
- **Purpose**: Central booking management
- **Key Features**:
  - Complete booking lifecycle
  - Payment tracking
  - Customer feedback
  - Rescheduling history
  - Source attribution
  - Performance metrics

#### 8. `action_tokens`
- **Purpose**: Secure customer actions (confirmations, cancellations)
- **Key Features**:
  - Time-limited tokens
  - Usage tracking
  - Multiple action types
  - Delivery confirmation

#### 9. `reminders`
- **Purpose**: Automated communication system
- **Key Features**:
  - Multi-channel delivery (email, SMS)
  - Engagement tracking
  - A/B testing support
  - Retry logic
  - Quiet hours respect

#### 10. `audit_logs`
- **Purpose**: Comprehensive audit trail
- **Key Features**:
  - All user actions
  - GDPR compliance tracking
  - Security event monitoring
  - Performance metrics
  - Data change tracking

## GDPR Compliance Features

### Encryption Implementation
```php
// Customer model with encrypted attributes
protected $encrypted = ['first_name', 'last_name', 'email', 'phone'];

// Automatic encryption/decryption
$customer->first_name = 'John'; // Automatically encrypted
echo $customer->first_name;     // Automatically decrypted
```

### Searchable Hashes
```php
// Find customer by encrypted email
$customer = Customer::findByEmailHash('john@example.com');
```

### Data Anonymization
```php
// GDPR-compliant data anonymization
$customer->anonymize(); // Replaces PII with anonymized data
```

### Consent Tracking
```php
// Record GDPR consent
$customer->recordGdprConsent('192.168.1.1', [
    'marketing_emails' => true,
    'analytics' => true
]);
```

## Performance Optimizations

### Strategic Indexing
```sql
-- High-performance booking queries
INDEX idx_booking_calendar (location_id, start_time, status);
INDEX idx_staff_schedule (assigned_staff_id, start_time, status);
INDEX idx_customer_bookings (customer_id, start_time);

-- Customer segmentation
INDEX idx_customer_value (total_spent, status);
INDEX idx_customer_activity (last_visit_at, status);
```

### Optimized Queries
- Composite indexes for complex filtering
- Covering indexes for frequently accessed data
- Proper foreign key constraints
- Efficient date range queries

## Security Features

### Access Control
- Role-based permissions (admin, manager, staff)
- Row-level security through tenant isolation
- API token authentication
- Two-factor authentication support

### Data Protection
- Encrypted storage for PII
- Secure token generation
- SQL injection prevention
- XSS protection

### Audit Trail
- Complete action logging
- IP address tracking
- Session monitoring
- GDPR-relevant action flagging

## Scalability Considerations

### Database Design
- Optimized for 100 tenants, 10k bookings/month per tenant
- Efficient pagination support
- Background job processing
- Cache-friendly queries

### Performance Monitoring
- Usage statistics tracking
- Performance metrics in audit logs
- Database optimization recommendations

## Migration Commands

### Central Database
```bash
# Run central database migrations
php artisan migrate --database=mysql --path=database/migrations/central

# Seed central database
php artisan db:seed --class=CentralDatabaseSeeder
```

### Tenant Databases
```bash
# Run tenant migrations (via Stancl/Tenancy)
php artisan tenants:migrate

# Seed tenant database
php artisan tenants:seed --class=TenantDatabaseSeeder
```

## Model Relationships

### Key Relationships
```php
// Booking relationships
Booking -> Customer (belongsTo)
Booking -> Service (belongsTo)
Booking -> Location (belongsTo)
Booking -> User (assignedStaff)
Booking -> ActionTokens (hasMany)
Booking -> Reminders (hasMany)

// Customer relationships
Customer -> Bookings (hasMany)
Customer -> ActionTokens (hasMany)
Customer -> Reminders (hasMany)

// Staff relationships
User -> AssignedBookings (hasMany)
User -> AvailabilityRules (hasMany)
User -> BlackoutDates (hasMany)
```

## Usage Examples

### Creating a Booking
```php
$booking = Booking::create([
    'customer_id' => $customer->id,
    'service_id' => $service->id,
    'location_id' => $location->id,
    'assigned_staff_id' => $staff->id,
    'start_time' => '2024-01-15 10:00:00',
    'end_time' => '2024-01-15 11:00:00',
    'service_price' => $service->base_price,
    'total_amount' => $service->base_price,
    'booking_source' => 'online',
]);
```

### Finding Available Time Slots
```php
$availableSlots = AvailabilityRule::active()
    ->forLocation($locationId)
    ->forUser($staffId)
    ->byDate($date)
    ->available()
    ->get();
```

### Customer Segmentation
```php
// High-value customers
$vipCustomers = Customer::active()
    ->highValue(1000)
    ->vip()
    ->get();

// Re-engagement targets
$reEngagement = Customer::active()
    ->reEngagement(60, 180)
    ->marketingOptIn('email')
    ->get();
```

## Maintenance Tasks

### Regular Cleanup
```php
// Clean expired tokens (run daily)
ActionToken::expired()->delete();

// Update customer activity metrics (run daily)
Customer::chunk(100, function ($customers) {
    foreach ($customers as $customer) {
        $customer->updateDaysSinceLastVisit();
    }
});
```

### GDPR Compliance
```php
// Find customers eligible for data deletion
$eligibleCustomers = Customer::eligibleForPermanentDeletion()->get();

// Anonymize old customer data
$oldCustomers = Customer::where('last_visit_at', '<', now()->subYears(2))->get();
foreach ($oldCustomers as $customer) {
    $customer->anonymize();
}
```

## Files Created

### Migrations
- `database/migrations/central/` - Central database migrations
- `database/migrations/tenant/` - Tenant database migrations

### Models
- `app/Models/Central/` - Central database models
- `app/Models/Tenant/` - Tenant database models

### Traits
- `app/Traits/EncryptedAttributes.php` - GDPR encryption
- `app/Traits/GdprCompliant.php` - GDPR compliance features

### Seeders
- `database/seeders/CentralDatabaseSeeder.php`
- `database/seeders/TenantDatabaseSeeder.php`

This implementation provides a robust, scalable, and GDPR-compliant foundation for the Firmafrisør booking platform with comprehensive audit trails and performance optimization.