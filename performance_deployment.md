# Performance Optimization & Deployment Guide

## Performance Optimization Strategies

### 1. Database Optimization

#### Indexing Strategy
```sql
-- Multi-tenant optimized indexes
CREATE INDEX idx_bookings_tenant_scheduled ON bookings(tenant_id, scheduled_at);
CREATE INDEX idx_bookings_staff_date ON bookings(staff_id, scheduled_at);
CREATE INDEX idx_availability_staff_day ON availability_rules(staff_id, day_of_week, is_active);
CREATE INDEX idx_blackouts_tenant_dates ON blackout_dates(tenant_id, start_date, end_date);
CREATE INDEX idx_customers_tenant_email ON customers(tenant_id, email_hash);

-- Covering indexes for common queries
CREATE INDEX idx_bookings_availability_check
ON bookings(staff_id, scheduled_at, duration_minutes, status);

-- Partial indexes for active records only
CREATE INDEX idx_staff_active ON staff(tenant_id, is_active) WHERE is_active = 1;
CREATE INDEX idx_services_active ON services(tenant_id, is_active) WHERE is_active = 1;
```

#### Query Optimization
```php
// Optimized availability query with minimal data fetching
$availableStaff = Staff::select('id', 'tenant_id')
    ->where('tenant_id', $tenantId)
    ->where('is_active', true)
    ->whereExists(function ($query) use ($locationId) {
        $query->select(DB::raw(1))
              ->from('staff_locations')
              ->whereColumn('staff_locations.staff_id', 'staff.id')
              ->where('staff_locations.location_id', $locationId);
    })
    ->get();

// Use raw queries for complex availability calculations
$slots = DB::select("
    SELECT
        ar.staff_id,
        ar.start_time,
        ar.end_time,
        ar.max_concurrent_bookings,
        COUNT(b.id) as existing_bookings
    FROM availability_rules ar
    LEFT JOIN bookings b ON b.staff_id = ar.staff_id
        AND DATE(b.scheduled_at) = ?
        AND b.status = 'confirmed'
    WHERE ar.staff_id IN (?)
        AND ar.day_of_week = ?
        AND ar.is_active = 1
    GROUP BY ar.id
    HAVING existing_bookings < ar.max_concurrent_bookings
", [$date, $staffIds, $dayOfWeek]);
```

### 2. Caching Strategy

#### Multi-Level Caching
```php
class CacheService
{
    private const TTL_TENANT_CONFIG = 3600;    // 1 hour
    private const TTL_AVAILABILITY = 1800;     // 30 minutes
    private const TTL_SLOTS = 300;             // 5 minutes
    private const TTL_STAFF_DATA = 900;        // 15 minutes

    /**
     * Cache tenant configuration data
     */
    public function getTenantConfig(int $tenantId): array
    {
        return cache()->remember(
            "tenant_config:{$tenantId}",
            self::TTL_TENANT_CONFIG,
            fn() => $this->loadTenantConfig($tenantId)
        );
    }

    /**
     * Cache availability rules with tag invalidation
     */
    public function getAvailabilityRules(int $staffId, Carbon $date): Collection
    {
        $cacheKey = "availability_rules:{$staffId}:{$date->format('Y-m-d')}";

        return cache()->tags(['availability', "staff:{$staffId}"])
            ->remember($cacheKey, self::TTL_AVAILABILITY, function () use ($staffId, $date) {
                return AvailabilityRule::where('staff_id', $staffId)
                    ->where('day_of_week', $date->dayOfWeek)
                    ->where('is_active', true)
                    ->get();
            });
    }

    /**
     * Invalidate caches when data changes
     */
    public function invalidateStaffCache(int $staffId): void
    {
        cache()->tags(["staff:{$staffId}"])->flush();
    }

    /**
     * Warm up critical caches during off-peak hours
     */
    public function warmUpCaches(): void
    {
        $activeTenants = Tenant::where('status', 'active')->get();

        foreach ($activeTenants as $tenant) {
            // Warm tenant config
            $this->getTenantConfig($tenant->id);

            // Warm tomorrow's availability for all active staff
            $tomorrow = now()->addDay();
            $activeStaff = Staff::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->get();

            foreach ($activeStaff as $staff) {
                $this->getAvailabilityRules($staff->id, $tomorrow);
            }
        }
    }
}
```

### 3. Application Performance

#### Memory Optimization
```php
class BookingController extends Controller
{
    /**
     * Optimized booking list with pagination and selective loading
     */
    public function index(Request $request): JsonResponse
    {
        $bookings = Booking::select([
                'id', 'uuid', 'scheduled_at', 'status',
                'customer_id', 'staff_id', 'service_id'
            ])
            ->where('tenant_id', $this->getCurrentTenant()->id)
            ->with([
                'customer:id,name_encrypted', // Only load needed fields
                'staff:id,name_encrypted',
                'service:id,name,duration_minutes'
            ])
            ->when($request->date, function ($query, $date) {
                $query->whereDate('scheduled_at', $date);
            })
            ->orderBy('scheduled_at')
            ->paginate(50); // Reasonable page size

        // Decrypt customer data in batches
        $this->decryptCustomerData($bookings->items());

        return response()->json($bookings);
    }

    /**
     * Batch decrypt customer data to reduce encryption overhead
     */
    private function decryptCustomerData(array $bookings): void
    {
        $tenantId = $this->getCurrentTenant()->id;
        $encryption = app(EncryptionService::class);

        foreach ($bookings as $booking) {
            if ($booking->customer) {
                $booking->customer->name = $encryption->decrypt(
                    $booking->customer->name_encrypted,
                    $tenantId
                );
                unset($booking->customer->name_encrypted);
            }
        }
    }
}
```

#### Slot Generation Optimization
```php
/**
 * Highly optimized slot generation algorithm
 * Target: < 1 second for 30-day availability calculation
 */
class OptimizedAvailabilityService extends AvailabilityService
{
    /**
     * Batch slot generation for multiple days
     */
    public function getBulkAvailabilityOptimized(
        int $tenantId,
        int $serviceId,
        int $locationId,
        Carbon $startDate,
        Carbon $endDate
    ): array {
        // Pre-load all required data in single queries
        $dataContext = $this->preloadAvailabilityData(
            $tenantId, $serviceId, $locationId, $startDate, $endDate
        );

        $availability = [];
        $period = CarbonPeriod::create($startDate, $endDate);

        foreach ($period as $date) {
            $availability[$date->format('Y-m-d')] = $this->calculateDayAvailability(
                $date, $dataContext
            );
        }

        return $availability;
    }

    /**
     * Pre-load all data needed for availability calculation
     */
    private function preloadAvailabilityData(
        int $tenantId,
        int $serviceId,
        int $locationId,
        Carbon $startDate,
        Carbon $endDate
    ): array {
        return [
            'service' => $this->getServiceDetails($serviceId),
            'staff' => $this->getAvailableStaff($tenantId, $serviceId, $locationId),
            'rules' => $this->getAvailabilityRulesForPeriod($tenantId, $startDate, $endDate),
            'blackouts' => $this->getBlackoutsForPeriod($tenantId, $locationId, $startDate, $endDate),
            'bookings' => $this->getBookingsForPeriod($tenantId, $startDate, $endDate)
        ];
    }

    /**
     * Calculate availability for single day using pre-loaded data
     */
    private function calculateDayAvailability(Carbon $date, array $context): array
    {
        $dayOfWeek = $date->dayOfWeek;
        $dateStr = $date->format('Y-m-d');

        $dayRules = $context['rules']->where('day_of_week', $dayOfWeek);
        $dayBlackouts = $context['blackouts']->filter(function ($blackout) use ($dateStr) {
            return $blackout->start_date <= $dateStr && $blackout->end_date >= $dateStr;
        });
        $dayBookings = $context['bookings']->filter(function ($booking) use ($dateStr) {
            return Carbon::parse($booking->scheduled_at)->format('Y-m-d') === $dateStr;
        });

        $totalSlots = 0;
        $firstAvailable = null;
        $lastAvailable = null;

        foreach ($dayRules as $rule) {
            $slots = $this->generateSlotsForStaffOptimized(
                $rule,
                $dayBlackouts->where('staff_id', $rule->staff_id)
                    ->merge($dayBlackouts->whereNull('staff_id')),
                $dayBookings->where('staff_id', $rule->staff_id),
                $context['service'],
                $date
            );

            $totalSlots += $slots->count();

            if ($slots->isNotEmpty()) {
                $first = $slots->first()->start_time;
                $last = $slots->last()->start_time;

                if (!$firstAvailable || $first < $firstAvailable) {
                    $firstAvailable = $first;
                }
                if (!$lastAvailable || $last > $lastAvailable) {
                    $lastAvailable = $last;
                }
            }
        }

        return [
            'date' => $dateStr,
            'available_slots' => $totalSlots,
            'first_available' => $firstAvailable,
            'last_available' => $lastAvailable
        ];
    }
}
```

## cPanel Deployment Configuration

### 1. Directory Structure for cPanel
```
public_html/
├── .htaccess                    # Main rewrite rules
├── index.php                    # Laravel entry point
├── css/                         # Compiled assets
├── js/
└── favicon.ico

firmafrisor/ (outside public_html)
├── app/
├── config/
├── database/
├── resources/
├── storage/
├── vendor/
├── .env
└── composer.json
```

### 2. .htaccess Configuration
```apache
# public_html/.htaccess
RewriteEngine On

# Handle subdomain tenant routing
RewriteCond %{HTTP_HOST} ^([^.]+)\.firmafrisor\.dk$ [NC]
RewriteCond %1 !^(www|mail|ftp|cpanel)$ [NC]
RewriteRule ^(.*)$ index.php?subdomain=%1&path=$1 [QSA,L]

# Handle main domain
RewriteCond %{HTTP_HOST} ^(www\.)?firmafrisor\.dk$ [NC]
RewriteRule ^(.*)$ index.php?path=$1 [QSA,L]

# Security headers
Header always set X-Content-Type-Options nosniff
Header always set X-Frame-Options DENY
Header always set X-XSS-Protection "1; mode=block"
Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
Header always set Referrer-Policy "strict-origin-when-cross-origin"

# GZIP compression
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript application/javascript application/json
</IfModule>

# Browser caching
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresByType text/css "access plus 1 month"
    ExpiresByType application/javascript "access plus 1 month"
    ExpiresByType image/png "access plus 1 month"
    ExpiresByType image/jpg "access plus 1 month"
    ExpiresByType image/jpeg "access plus 1 month"
    ExpiresByType image/gif "access plus 1 month"
    ExpiresByType image/ico "access plus 1 month"
    ExpiresByType image/svg+xml "access plus 1 month"
</IfModule>

# Block access to sensitive files
<FilesMatch "^\.">
    Order allow,deny
    Deny from all
</FilesMatch>

<FilesMatch "\.(env|log|sql|md)$">
    Order allow,deny
    Deny from all
</FilesMatch>
```

### 3. Cron Job Configuration
```bash
# /etc/cron.d/firmafrisor

# Send email reminders every 5 minutes
*/5 * * * * /usr/local/bin/php /home/username/firmafrisor/artisan schedule:run

# Database backup daily at 2 AM
0 2 * * * /usr/local/bin/mysqldump -u dbuser -p'password' dbname | gzip > /home/username/backups/backup_$(date +\%Y\%m\%d).sql.gz

# Cleanup old logs weekly
0 3 * * 0 find /home/username/firmafrisor/storage/logs -name "*.log" -mtime +30 -delete

# GDPR cleanup monthly
0 4 1 * * /usr/local/bin/php /home/username/firmafrisor/artisan gdpr:cleanup
```

### 4. Production Environment Setup
```env
# .env production configuration
APP_NAME="Firmafrisør"
APP_ENV=production
APP_KEY=base64:your_32_byte_key_here
APP_DEBUG=false
APP_URL=https://firmafrisor.dk

# Database
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=firmafrisor_prod
DB_USERNAME=firmafrisor_user
DB_PASSWORD=secure_password_here

# Caching
CACHE_DRIVER=file
SESSION_DRIVER=file
QUEUE_CONNECTION=database

# Mail
MAIL_MAILER=smtp
MAIL_HOST=mail.firmafrisor.dk
MAIL_PORT=587
MAIL_USERNAME=noreply@firmafrisor.dk
MAIL_PASSWORD=mail_password
MAIL_ENCRYPTION=tls

# Security
SESSION_LIFETIME=480
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=strict

# Performance
OPCACHE_ENABLE=true
APP_TIMEZONE=Europe/Copenhagen

# Logging
LOG_CHANNEL=daily
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=warning
```

### 5. Monitoring & Health Checks

#### Health Check Endpoint
```php
// routes/web.php
Route::get('/health', function () {
    $checks = [
        'database' => $this->checkDatabase(),
        'cache' => $this->checkCache(),
        'storage' => $this->checkStorage(),
        'mail' => $this->checkMail()
    ];

    $healthy = collect($checks)->every(fn($check) => $check['status'] === 'ok');

    return response()->json([
        'status' => $healthy ? 'healthy' : 'unhealthy',
        'timestamp' => now()->toISOString(),
        'checks' => $checks
    ], $healthy ? 200 : 503);
});
```

#### Performance Monitoring
```php
// app/Http/Middleware/PerformanceMonitoring.php
class PerformanceMonitoring
{
    public function handle($request, Closure $next)
    {
        $start = microtime(true);
        $response = $next($request);
        $duration = (microtime(true) - $start) * 1000;

        // Log slow requests
        if ($duration > 300) { // 300ms threshold
            Log::warning('Slow request detected', [
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'duration_ms' => $duration,
                'memory_mb' => memory_get_peak_usage(true) / 1024 / 1024
            ]);
        }

        // Add performance headers
        $response->headers->set('X-Response-Time', round($duration, 2) . 'ms');

        return $response;
    }
}
```

### 6. Deployment Checklist

#### Pre-Deployment
- [ ] Run `composer install --no-dev --optimize-autoloader`
- [ ] Run `php artisan config:cache`
- [ ] Run `php artisan route:cache`
- [ ] Run `php artisan view:cache`
- [ ] Compile assets with `npm run production`
- [ ] Run database migrations
- [ ] Test all critical paths
- [ ] Verify SSL certificate
- [ ] Configure DNS records

#### Post-Deployment
- [ ] Verify health check endpoint
- [ ] Test booking flow end-to-end
- [ ] Verify email delivery
- [ ] Check cron job execution
- [ ] Monitor error logs
- [ ] Test subdomain routing
- [ ] Verify GDPR compliance features
- [ ] Load test with expected traffic

#### Backup Strategy
```bash
#!/bin/bash
# backup.sh - Comprehensive backup script

DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR="/home/username/backups"

# Database backup
mysqldump -u dbuser -p'password' firmafrisor_prod | gzip > "$BACKUP_DIR/db_$DATE.sql.gz"

# File backup (excluding vendor and node_modules)
tar -czf "$BACKUP_DIR/files_$DATE.tar.gz" \
    --exclude="vendor" \
    --exclude="node_modules" \
    --exclude="storage/logs" \
    /home/username/firmafrisor

# Cleanup old backups (keep 30 days)
find "$BACKUP_DIR" -name "*.gz" -mtime +30 -delete
```

This comprehensive architecture provides a solid foundation for the Firmafrisør booking platform that can handle the specified requirements while remaining maintainable and scalable within cPanel hosting constraints.