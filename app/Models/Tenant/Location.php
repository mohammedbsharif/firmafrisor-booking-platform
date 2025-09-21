<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Location extends Model
{
    use SoftDeletes, LogsActivity;

    protected $connection = 'tenant';

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'address_line_1',
        'address_line_2',
        'city',
        'postal_code',
        'state_province',
        'country',
        'phone',
        'email',
        'website',
        'latitude',
        'longitude',
        'operating_hours',
        'holiday_hours',
        'capacity',
        'advance_booking_days',
        'amenities',
        'equipment',
        'settings',
        'buffer_time_minutes',
        'allow_online_booking',
        'require_confirmation',
        'cancellation_hours',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'operating_hours' => 'array',
        'holiday_hours' => 'array',
        'amenities' => 'array',
        'equipment' => 'array',
        'settings' => 'array',
        'allow_online_booking' => 'boolean',
        'require_confirmation' => 'boolean',
    ];

    protected $attributes = [
        'is_active' => true,
        'country' => 'DK',
        'capacity' => 1,
        'advance_booking_days' => 30,
        'buffer_time_minutes' => 15,
        'allow_online_booking' => true,
        'require_confirmation' => false,
        'cancellation_hours' => 24,
    ];

    /**
     * Get activity log options
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'is_active', 'capacity', 'operating_hours'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get bookings for this location
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Get availability rules for this location
     */
    public function availabilityRules(): HasMany
    {
        return $this->hasMany(AvailabilityRule::class);
    }

    /**
     * Get blackout dates for this location
     */
    public function blackoutDates(): HasMany
    {
        return $this->hasMany(BlackoutDate::class);
    }

    /**
     * Get full address as string
     */
    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->address_line_1,
            $this->address_line_2,
            $this->city,
            $this->postal_code,
            $this->state_province,
            $this->country,
        ]);

        return implode(', ', $parts);
    }

    /**
     * Get operating hours for a specific day
     */
    public function getOperatingHours(int $dayOfWeek): ?array
    {
        $hours = $this->operating_hours ?? [];
        return $hours[$dayOfWeek] ?? null;
    }

    /**
     * Set operating hours for a specific day
     */
    public function setOperatingHours(int $dayOfWeek, ?array $hours): void
    {
        $operatingHours = $this->operating_hours ?? [];
        $operatingHours[$dayOfWeek] = $hours;
        $this->update(['operating_hours' => $operatingHours]);
    }

    /**
     * Check if location is open on a specific day
     */
    public function isOpenOnDay(int $dayOfWeek): bool
    {
        $hours = $this->getOperatingHours($dayOfWeek);
        return $hours !== null && !empty($hours);
    }

    /**
     * Get setting value
     */
    public function getSetting(string $key, $default = null)
    {
        return data_get($this->settings, $key, $default);
    }

    /**
     * Set setting value
     */
    public function setSetting(string $key, $value): void
    {
        $settings = $this->settings ?? [];
        data_set($settings, $key, $value);
        $this->update(['settings' => $settings]);
    }

    /**
     * Check if location has amenity
     */
    public function hasAmenity(string $amenity): bool
    {
        return in_array($amenity, $this->amenities ?? []);
    }

    /**
     * Add amenity
     */
    public function addAmenity(string $amenity): void
    {
        $amenities = $this->amenities ?? [];
        if (!in_array($amenity, $amenities)) {
            $amenities[] = $amenity;
            $this->update(['amenities' => $amenities]);
        }
    }

    /**
     * Remove amenity
     */
    public function removeAmenity(string $amenity): void
    {
        $amenities = $this->amenities ?? [];
        $amenities = array_values(array_filter($amenities, fn($a) => $a !== $amenity));
        $this->update(['amenities' => $amenities]);
    }

    /**
     * Check if location has equipment
     */
    public function hasEquipment(string $equipment): bool
    {
        return in_array($equipment, $this->equipment ?? []);
    }

    /**
     * Calculate distance to coordinates (in kilometers)
     */
    public function distanceTo(float $latitude, float $longitude): ?float
    {
        if (!$this->latitude || !$this->longitude) {
            return null;
        }

        $earthRadius = 6371; // Earth's radius in kilometers

        $latDiff = deg2rad($latitude - $this->latitude);
        $lonDiff = deg2rad($longitude - $this->longitude);

        $a = sin($latDiff / 2) * sin($latDiff / 2) +
             cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) *
             sin($lonDiff / 2) * sin($lonDiff / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Get upcoming bookings for today
     */
    public function getTodaysBookings()
    {
        return $this->bookings()
                   ->whereDate('start_time', today())
                   ->orderBy('start_time')
                   ->get();
    }

    /**
     * Get booking capacity for a specific time slot
     */
    public function getCapacityForTimeSlot(\DateTime $dateTime): int
    {
        // This could be enhanced to consider staff availability
        return $this->capacity;
    }

    /**
     * Check if online booking is allowed
     */
    public function allowsOnlineBooking(): bool
    {
        return $this->allow_online_booking && $this->is_active;
    }

    /**
     * Scope for active locations
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for locations allowing online booking
     */
    public function scopeOnlineBookingEnabled($query)
    {
        return $query->where('allow_online_booking', true)
                    ->where('is_active', true);
    }

    /**
     * Scope for locations near coordinates
     */
    public function scopeNear($query, float $latitude, float $longitude, float $radiusKm = 50)
    {
        return $query->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->whereRaw(
                        '(6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) <= ?',
                        [$latitude, $longitude, $latitude, $radiusKm]
                    );
    }

    /**
     * Scope for locations in city
     */
    public function scopeInCity($query, string $city)
    {
        return $query->where('city', 'like', '%' . $city . '%');
    }

    /**
     * Scope for locations with specific amenity
     */
    public function scopeWithAmenity($query, string $amenity)
    {
        return $query->whereJsonContains('amenities', $amenity);
    }
}