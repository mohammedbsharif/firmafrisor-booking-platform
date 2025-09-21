# Firmafrisør Technical Architecture

## Architecture Patterns

### 1. Multi-Tenant Strategy: Database-per-Schema
- **Single database** with tenant isolation via tenant_id columns
- **Row-Level Security (RLS)** implemented at application level
- **Subdomain routing** for tenant identification
- **Shared infrastructure** with isolated data

### 2. Domain-Driven Design (DDD)
```
Domain/
├── Tenant/           # Tenant management
├── Booking/          # Core booking logic
├── Availability/     # Scheduling engine
├── Staff/           # Staff management & auth
├── Customer/        # Customer data (minimal)
├── Notification/    # Email & reminders
└── Audit/          # GDPR compliance
```

### 3. Service Layer Pattern
- **Controllers** handle HTTP requests
- **Services** contain business logic
- **Repositories** handle data access
- **Events** for cross-domain communication

### 4. Security-First Architecture
- **Encryption at rest** for all PII
- **Secure tokens** for customer actions
- **Audit logging** for all staff actions
- **CSRF protection** and input validation

## Core Components

### Tenant Resolution Middleware
```php
class TenantResolutionMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $subdomain = $this->extractSubdomain($request);
        $tenant = $this->tenantRepository->findBySlug($subdomain);

        if (!$tenant || $tenant->status !== 'active') {
            throw new TenantNotFoundException();
        }

        // Set tenant context for the request
        app()->instance('current_tenant', $tenant);

        return $next($request);
    }
}
```

### Availability Engine
```php
class AvailabilityService
{
    public function getAvailableSlots(
        int $tenantId,
        int $serviceId,
        int $locationId,
        Carbon $date,
        ?int $staffId = null
    ): Collection {
        // 1. Get staff availability rules
        // 2. Check blackout dates
        // 3. Get existing bookings
        // 4. Calculate available slots
        // 5. Apply buffer times

        return $this->calculateSlots($availabilityRules, $bookings, $service);
    }
}
```

### Encryption Service
```php
class EncryptionService
{
    public function encrypt(string $value, int $tenantId): string
    {
        $key = $this->getTenantKey($tenantId);
        return encrypt($value, false, $key);
    }

    public function decrypt(string $encrypted, int $tenantId): string
    {
        $key = $this->getTenantKey($tenantId);
        return decrypt($encrypted, false, $key);
    }

    public function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
```

## Performance Optimizations

### 1. Caching Strategy
- **Tenant configuration**: 1 hour TTL
- **Availability rules**: 30 minutes TTL
- **Available slots**: 5 minutes TTL
- **Staff sessions**: Redis with proper expiry

### 2. Database Optimizations
- **Composite indexes** for multi-tenant queries
- **Partitioning** by tenant_id for large tables
- **Connection pooling** for concurrent requests
- **Query optimization** with proper EXPLAIN analysis

### 3. Memory Management
- **Lazy loading** for relationships
- **Pagination** for large datasets
- **Efficient data structures** for slot calculations
- **Garbage collection** optimization

## GDPR Compliance Architecture

### 1. Data Minimization
- **Only store necessary data**
- **Automatic cleanup** after booking completion
- **Configurable retention periods**
- **Anonymous analytics only**

### 2. Encryption Strategy
```php
// Tenant-specific encryption keys
$tenantKey = hash_pbkdf2('sha256', env('APP_KEY'), $tenantId, 10000, 32, true);

// Field-level encryption for PII
$encryptedEmail = $this->encryption->encrypt($email, $tenantId);
$emailHash = $this->encryption->hash($email); // For lookups
```

### 3. Right to Erasure
```php
class CustomerErasureService
{
    public function processErasureRequest(int $customerId): void
    {
        DB::transaction(function () use ($customerId) {
            // 1. Archive completed bookings (anonymized)
            // 2. Delete personal data
            // 3. Update audit logs
            // 4. Send confirmation
        });
    }
}
```

## Scalability Considerations

### 1. Horizontal Scaling
- **Stateless application design**
- **Database read replicas** for reporting
- **CDN integration** for static assets
- **Queue workers** for background jobs

### 2. Tenant Isolation
- **Separate database connections** per tenant (if needed)
- **Resource quotas** and rate limiting
- **Monitoring per tenant**
- **Backup strategies** per tenant

### 3. Performance Monitoring
- **APM integration** (New Relic, DataDog)
- **Database query monitoring**
- **Error tracking** (Sentry)
- **Custom metrics** for business KPIs