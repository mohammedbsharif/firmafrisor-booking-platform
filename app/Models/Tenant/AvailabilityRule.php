<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailabilityRule extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'location_id',
        'user_id',
        'name',
        'type',
        'priority',
        'day_of_week',
        'specific_date',
        'effective_from',
        'effective_until',
        'start_time',
        'end_time',
        'slot_duration_minutes',
        'break_duration_minutes',
        'capacity',
        'is_available',
        'is_break',
        'recurrence_type',
        'recurrence_settings',
        'allowed_services',
        'blocked_services',
        'reason',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'specific_date' => 'date',
        'effective_from' => 'date',
        'effective_until' => 'date',
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',
        'is_available' => 'boolean',
        'is_break' => 'boolean',
        'is_active' => 'boolean',
        'recurrence_settings' => 'array',
        'allowed_services' => 'array',
        'blocked_services' => 'array',
    ];

    protected $attributes = [
        'type' => 'regular',
        'priority' => 0,
        'slot_duration_minutes' => 30,
        'break_duration_minutes' => 0,
        'capacity' => 1,
        'is_available' => true,
        'is_break' => false,
        'recurrence_type' => 'none',
        'is_active' => true,
    ];

    /**
     * Get the location this rule belongs to
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Get the user this rule belongs to
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if rule applies to a specific date
     */
    public function appliesTo(\DateTime $date): bool
    {
        if (!$this->is_active) {
            return false;
        }

        // Check if within effective date range
        if ($this->effective_from && $date < $this->effective_from) {
            return false;
        }

        if ($this->effective_until && $date > $this->effective_until) {
            return false;
        }

        // Check specific date
        if ($this->specific_date) {
            return $date->format('Y-m-d') === $this->specific_date->format('Y-m-d');
        }

        // Check day of week
        if ($this->day_of_week !== null) {
            return $date->format('w') == $this->day_of_week; // 0=Sunday, 6=Saturday
        }

        return false;
    }

    /**
     * Get time slots for this rule
     */
    public function getTimeSlots(): array
    {
        if (!$this->is_available || $this->is_break) {
            return [];
        }

        $slots = [];
        $current = $this->start_time;
        $end = $this->end_time;
        $slotDuration = $this->slot_duration_minutes;
        $breakDuration = $this->break_duration_minutes;

        while ($current->addMinutes($slotDuration) <= $end) {
            $slotEnd = clone $current;
            $slotEnd->addMinutes($slotDuration);

            $slots[] = [
                'start' => clone $current,
                'end' => clone $slotEnd,
                'capacity' => $this->capacity,
            ];

            $current->addMinutes($slotDuration + $breakDuration);
        }

        return $slots;
    }

    /**
     * Check if a service is allowed during this time
     */
    public function isServiceAllowed(int $serviceId): bool
    {
        // If specific services are allowed, check if service is in the list
        if (!empty($this->allowed_services)) {
            return in_array($serviceId, $this->allowed_services);
        }

        // If specific services are blocked, check if service is NOT in the list
        if (!empty($this->blocked_services)) {
            return !in_array($serviceId, $this->blocked_services);
        }

        // If no restrictions, all services are allowed
        return true;
    }

    /**
     * Scope for active rules
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for available time slots
     */
    public function scopeAvailable($query)
    {
        return $query->where('is_available', true)
                    ->where('is_break', false);
    }

    /**
     * Scope for rules by type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for rules by day of week
     */
    public function scopeByDayOfWeek($query, int $dayOfWeek)
    {
        return $query->where('day_of_week', $dayOfWeek);
    }

    /**
     * Scope for rules by date
     */
    public function scopeByDate($query, \DateTime $date)
    {
        return $query->where(function ($q) use ($date) {
            $q->where('specific_date', $date->format('Y-m-d'))
              ->orWhere(function ($subQ) use ($date) {
                  $subQ->where('day_of_week', $date->format('w'))
                       ->whereNull('specific_date');
              });
        });
    }

    /**
     * Scope for rules applicable to a date range
     */
    public function scopeDateRange($query, \DateTime $start, \DateTime $end)
    {
        return $query->where(function ($q) use ($start, $end) {
            $q->whereBetween('specific_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
              ->orWhere(function ($subQ) use ($start, $end) {
                  $subQ->whereNull('specific_date')
                       ->where(function ($dateQ) use ($start, $end) {
                           $dateQ->whereNull('effective_from')
                                ->orWhere('effective_from', '<=', $end->format('Y-m-d'));
                       })
                       ->where(function ($dateQ) use ($start, $end) {
                           $dateQ->whereNull('effective_until')
                                ->orWhere('effective_until', '>=', $start->format('Y-m-d'));
                       });
              });
        });
    }

    /**
     * Scope for rules by priority
     */
    public function scopeByPriority($query, string $direction = 'desc')
    {
        return $query->orderBy('priority', $direction);
    }

    /**
     * Scope for location rules
     */
    public function scopeForLocation($query, int $locationId)
    {
        return $query->where('location_id', $locationId);
    }

    /**
     * Scope for user rules
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}