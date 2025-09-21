# Firmafrisør Availability Engine

A sophisticated, high-performance availability engine and slot generation system for the Firmafrisør booking platform. Built to handle complex scheduling scenarios with sub-second response times.

## Features

### Core Capabilities
- **Sub-second slot generation** for any query range
- **Complex availability rules** with weekly schedules, blackouts, and capacity management
- **Timezone handling** with proper CET/CEST DST transitions
- **Capacity management** supporting multiple bookings per slot
- **Buffer time handling** for service preparation and cleanup
- **Business rules enforcement** with configurable lead times and booking horizons
- **Atomic booking operations** to prevent race conditions

### Performance Optimizations
- **Intelligent caching** with Redis/memory-based storage
- **Pre-calculated availability** for popular time slots
- **Efficient database queries** with proper indexing
- **Batch operations** to minimize database round trips
- **Cache invalidation** strategies for real-time updates

## Architecture

### Core Components

```
AvailabilityEngine
├── SlotGenerator          # Time slot generation algorithms
├── TimezoneHandler        # CET/CEST timezone management
├── CapacityManager        # Capacity and conflict checking
├── ScheduleCalculator     # Weekly schedule processing
├── AvailabilityCache      # High-performance caching layer
└── BookingLock           # Atomic operation handling
```

### Service Integration

The availability engine integrates seamlessly with existing services:

- **BookingService**: Enhanced with atomic locking and availability validation
- **Location Management**: Operating hours and capacity handling
- **Service Configuration**: Duration, buffers, and business rules
- **Staff Scheduling**: Availability and skill-based assignment

## Installation & Setup

### 1. Register Service Provider

Add to `config/app.php`:

```php
'providers' => [
    // ...
    App\Providers\AvailabilityServiceProvider::class,
],
```

### 2. Publish Configuration

```bash
php artisan vendor:publish --tag=availability-config
```

### 3. Configure Environment

```env
# Availability Engine Settings
AVAILABILITY_TIMEZONE=Europe/Copenhagen
AVAILABILITY_MIN_ADVANCE_HOURS=2
AVAILABILITY_MAX_ADVANCE_DAYS=60
AVAILABILITY_CACHE_ENABLED=true
AVAILABILITY_CACHE_TTL=15
AVAILABILITY_LOCKING_ENABLED=true
```

### 4. Database Migrations

The engine works with existing booking system tables and adds support for:

- `availability_rules` - Custom scheduling rules
- `blackout_dates` - Holiday and maintenance periods
- Enhanced `locations` table with capacity settings

## Usage Examples

### Basic Slot Generation

```php
use App\Services\Availability\AvailabilityEngine;

$availabilityEngine = app(AvailabilityEngine::class);

// Get available slots for a service
$slots = $availabilityEngine->generateAvailableSlots(
    serviceId: 1,
    locationId: 1,
    startDate: Carbon::parse('2024-01-20'),
    endDate: Carbon::parse('2024-01-27'),
    staffId: null, // Any available staff
    options: ['slot_interval' => 15] // 15-minute intervals
);

// Response format
[
    'slots' => [
        [
            'start_time' => '09:00',
            'end_time' => '10:00',
            'start_datetime' => '2024-01-20T09:00:00Z',
            'end_datetime' => '2024-01-20T10:00:00Z',
            'duration_minutes' => 60,
            'date' => '2024-01-20',
            'day_name' => 'Saturday',
            'timezone' => 'Europe/Copenhagen'
        ],
        // ... more slots
    ],
    'metadata' => [
        'execution_time_ms' => 45.67,
        'total_slots_generated' => 156,
        'available_slots_count' => 89,
        'timezone' => 'Europe/Copenhagen',
        'cache_ttl_minutes' => 15
    ]
]
```

### Check Specific Slot Availability

```php
$isAvailable = $availabilityEngine->isSlotAvailable(
    serviceId: 1,
    locationId: 1,
    startTime: Carbon::parse('2024-01-20 14:00:00'),
    endTime: Carbon::parse('2024-01-20 15:00:00'),
    staffId: 5
);
```

### Get Availability Summary

```php
$summary = $availabilityEngine->getAvailabilitySummary(
    serviceId: 1,
    locationId: 1,
    startDate: Carbon::parse('2024-01-20'),
    endDate: Carbon::parse('2024-01-27')
);

// Response format
[
    '2024-01-20' => [
        'date' => '2024-01-20',
        'day_name' => 'Saturday',
        'available_slots' => 12,
        'first_available' => '09:00',
        'last_available' => '17:00',
        'is_available' => true
    ],
    // ... more days
]
```

### Find Next Available Slot

```php
$nextSlot = $availabilityEngine->getNextAvailableSlot(
    serviceId: 1,
    locationId: 1,
    afterTime: Carbon::now()->addHours(2), // Optional: search after specific time
    staffId: null // Optional: specific staff member
);
```

### Atomic Booking Creation

```php
use App\Services\Availability\BookingLock;

$bookingLock = app(BookingLock::class);

$booking = $bookingLock->withSlotLock(
    locationId: 1,
    startTime: Carbon::parse('2024-01-20 14:00:00'),
    endTime: Carbon::parse('2024-01-20 15:00:00'),
    callback: function () use ($bookingData) {
        // Double-check availability within the lock
        if (!$availabilityEngine->isSlotAvailable(...)) {
            throw new \RuntimeException('Slot no longer available');
        }

        // Create booking safely
        return $bookingService->createBooking($bookingData);
    },
    staffId: 5,
    ttlSeconds: 30
);
```

## API Integration

### REST Endpoints

The availability engine provides REST endpoints for frontend integration:

```
GET /api/availability/slots
POST /api/availability/check
GET /api/availability/summary
GET /api/availability/next-available
POST /api/bookings/create-with-lock
```

### Example API Usage

```javascript
// Get available slots
const response = await fetch('/api/availability/slots', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
        service_id: 1,
        location_id: 1,
        start_date: '2024-01-20',
        end_date: '2024-01-27',
        slot_interval: 15
    })
});

const { slots, metadata } = await response.json();
```

## Configuration Options

### Business Rules

```php
// config/availability.php
'business_rules' => [
    'min_advance_hours' => 2,        // Minimum booking advance time
    'max_advance_days' => 60,        // Maximum booking horizon
    'default_slot_duration' => 30,   // Default slot length in minutes
    'min_slot_duration' => 15,       // Minimum allowed slot duration
]
```

### Caching Configuration

```php
'cache' => [
    'enabled' => true,
    'default_ttl_minutes' => 15,     // General cache TTL
    'slot_cache_ttl_minutes' => 30,  // Slot-specific cache TTL
    'capacity_cache_ttl_minutes' => 5, // Capacity cache TTL
    'warm_up_enabled' => false,      // Pre-generate popular slots
]
```

### Performance Tuning

```php
'performance' => [
    'batch_query_size' => 100,       // Database batch size
    'max_execution_time_seconds' => 10, // Query timeout
    'enable_query_optimization' => true,
    'preload_relationships' => true,
]
```

## Timezone Handling

The engine provides robust timezone support for Denmark:

### DST Transitions

```php
use App\Services\Availability\TimezoneHandler;

$timezoneHandler = app(TimezoneHandler::class);

// Check if date is during DST
$isDST = $timezoneHandler->isDST(Carbon::parse('2024-06-15'));

// Handle DST transitions automatically
$adjustedTime = $timezoneHandler->handleDSTTransition(
    Carbon::parse('2024-03-31 02:30:00') // Spring forward
);

// Calculate duration accounting for DST
$duration = $timezoneHandler->diffInMinutesWithDST(
    Carbon::parse('2024-03-31 01:00:00'),
    Carbon::parse('2024-03-31 04:00:00') // Crosses DST transition
);
```

## Capacity Management

### Multiple Bookings Per Slot

```php
use App\Services\Availability\CapacityManager;

$capacityManager = app(CapacityManager::class);

// Check available capacity
$availableCapacity = $capacityManager->getAvailableCapacity(
    location: $location,
    startTime: Carbon::parse('2024-01-20 14:00:00'),
    endTime: Carbon::parse('2024-01-20 15:00:00')
);

// Get capacity utilization details
$utilization = $capacityManager->getCapacityUtilization(
    location: $location,
    startTime: Carbon::parse('2024-01-20 14:00:00'),
    endTime: Carbon::parse('2024-01-20 15:00:00')
);
```

### Staff Allocation

```php
// Find available staff for a service
$availableStaff = $capacityManager->findAvailableStaff(
    location: $location,
    startTime: Carbon::parse('2024-01-20 14:00:00'),
    endTime: Carbon::parse('2024-01-20 15:00:00'),
    service: $service // Optional: filter by required skills
);

// Optimal staff allocation for multiple bookings
$allocations = $capacityManager->calculateOptimalStaffAllocation(
    location: $location,
    bookingRequests: [
        [
            'start_time' => '2024-01-20 14:00:00',
            'end_time' => '2024-01-20 15:00:00',
            'service_id' => 1,
            'priority' => 1
        ],
        // ... more requests
    ]
);
```

## Advanced Features

### Custom Availability Rules

```php
use App\Models\Tenant\AvailabilityRule;

// Create operating hours rule
AvailabilityRule::create([
    'location_id' => 1,
    'type' => 'hours',
    'days_of_week' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
    'start_time' => '09:00',
    'end_time' => '17:00',
    'is_active' => true
]);

// Create break period rule
AvailabilityRule::create([
    'location_id' => 1,
    'type' => 'break',
    'days_of_week' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
    'start_time' => '12:00',
    'end_time' => '13:00',
    'is_active' => true
]);

// Create holiday hours override
AvailabilityRule::create([
    'location_id' => 1,
    'type' => 'holiday',
    'specific_date' => '2024-12-24', // Christmas Eve
    'start_time' => '09:00',
    'end_time' => '12:00',
    'is_active' => true
]);
```

### Blackout Dates

```php
use App\Models\Tenant\BlackoutDate;

// Create vacation blackout
BlackoutDate::create([
    'location_id' => 1,
    'name' => 'Summer Vacation',
    'start_date' => '2024-07-15',
    'end_date' => '2024-07-29',
    'type' => 'vacation',
    'is_active' => true
]);

// Create staff-specific blackout
BlackoutDate::create([
    'location_id' => 1,
    'user_id' => 5, // Specific staff member
    'name' => 'Training Day',
    'start_date' => '2024-02-15',
    'end_date' => '2024-02-15',
    'type' => 'training',
    'is_active' => true
]);
```

## Performance Monitoring

### Cache Statistics

```php
$stats = $availabilityEngine->getCacheStats();

[
    'hits' => 1250,
    'misses' => 180,
    'hit_rate' => 87.4,
    'keys_warmed' => 45,
    'redis_memory_usage' => '2.1MB',
    'timestamp' => '2024-01-20T10:30:00Z'
]
```

### Cache Management

```php
// Clear cache for specific location
$availabilityEngine->clearLocationCache(1);

// Clear cache for specific service
$availabilityEngine->clearServiceCache(1);

// Warm up cache for popular queries
$availabilityCache = app(AvailabilityCache::class);
$availabilityCache->warmUpCache($locations, $services, $daysAhead = 7);
```

## Testing

The availability engine includes comprehensive unit tests:

```bash
# Run availability engine tests
php artisan test --filter=AvailabilityEngine

# Run with coverage
php artisan test --filter=AvailabilityEngine --coverage
```

### Example Test

```php
/** @test */
public function it_generates_available_slots_respecting_business_rules()
{
    $service = Service::factory()->create([
        'duration_minutes' => 60,
        'advance_booking_hours' => 24
    ]);

    $location = Location::factory()->create(['capacity' => 2]);

    $slots = $this->availabilityEngine->generateAvailableSlots(
        $service->id,
        $location->id,
        Carbon::tomorrow(),
        Carbon::tomorrow()->addWeek()
    );

    $this->assertNotEmpty($slots['slots']);
    $this->assertArrayHasKey('metadata', $slots);
}
```

## Troubleshooting

### Common Issues

1. **Slow Performance**
   - Enable Redis caching
   - Increase cache TTL values
   - Check database indexing
   - Monitor query execution times

2. **Cache Misses**
   - Verify Redis connection
   - Check cache key generation
   - Monitor cache invalidation patterns

3. **DST Issues**
   - Verify timezone configuration
   - Check DST transition handling
   - Test around transition dates

4. **Race Conditions**
   - Enable booking locks
   - Increase lock TTL if needed
   - Monitor lock acquisition failures

### Debug Mode

Enable debug mode for detailed logging:

```env
AVAILABILITY_DEBUG_MODE=true
AVAILABILITY_LOG_LEVEL=debug
```

## Migration Guide

### From Basic BookingService

1. **Install Availability Engine**
   ```bash
   php artisan vendor:publish --tag=availability-config
   ```

2. **Update Controllers**
   ```php
   // Before
   $slots = $bookingService->generateTimeSlots($serviceId, $locationId, $date);

   // After
   $slots = $availabilityEngine->generateAvailableSlots(
       $serviceId, $locationId, $startDate, $endDate
   );
   ```

3. **Enable Caching**
   ```php
   // Update config/availability.php
   'cache' => ['enabled' => true]
   ```

4. **Add Atomic Bookings**
   ```php
   $booking = $bookingLock->withSlotLock(
       $locationId, $startTime, $endTime,
       fn() => $bookingService->createBooking($data)
   );
   ```

## Support

For issues and questions:

1. Check the troubleshooting section above
2. Review the configuration options
3. Enable debug logging to trace issues
4. Monitor cache and performance statistics

The availability engine is designed to scale with your business needs while maintaining sub-second response times for all availability queries.