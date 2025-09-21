<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Service extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    protected $connection = 'tenant'; // Tenant database

    protected $fillable = [
        'name',
        'description',
        'category',
        'is_active',
        'base_price',
        'min_price',
        'max_price',
        'pricing_type',
        'duration_minutes',
        'buffer_time_minutes',
        'preparation_time_minutes',
        'online_booking_enabled',
        'requires_consultation',
        'advance_booking_hours',
        'cancellation_hours',
        'color_code',
        'tags',
        'requirements',
        'aftercare_instructions',
        'required_skills',
        'required_equipment',
        'staff_count_required',
        'images',
        'featured_image',
        'popularity_score',
        'average_rating',
        'total_bookings',
        'sort_order',
        'is_featured',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'base_price' => 'decimal:2',
        'min_price' => 'decimal:2',
        'max_price' => 'decimal:2',
        'online_booking_enabled' => 'boolean',
        'requires_consultation' => 'boolean',
        'is_featured' => 'boolean',
        'tags' => 'array',
        'requirements' => 'array',
        'aftercare_instructions' => 'array',
        'required_skills' => 'array',
        'required_equipment' => 'array',
        'images' => 'array',
        'average_rating' => 'decimal:2',
    ];

    protected $attributes = [
        'is_active' => true,
        'pricing_type' => 'fixed',
        'buffer_time_minutes' => 0,
        'preparation_time_minutes' => 0,
        'online_booking_enabled' => true,
        'requires_consultation' => false,
        'advance_booking_hours' => 24,
        'cancellation_hours' => 24,
        'staff_count_required' => 1,
        'popularity_score' => 0,
        'average_rating' => 0,
        'total_bookings' => 0,
        'sort_order' => 0,
        'is_featured' => false,
    ];

    /**
     * Get activity log options
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'price', 'duration_minutes', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get bookings for this service
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }


    /**
     * Get total duration including preparation and buffer time
     */
    public function getTotalDurationAttribute(): int
    {
        return $this->duration_minutes + $this->preparation_time_minutes + $this->buffer_time_minutes;
    }

    /**
     * Get formatted price
     */
    public function getFormattedPriceAttribute(): string
    {
        if ($this->pricing_type === 'variable' && $this->min_price && $this->max_price) {
            return number_format($this->min_price, 0) . '-' . number_format($this->max_price, 0) . ' DKK';
        }
        return number_format($this->base_price, 0) . ' DKK';
    }

    /**
     * Get formatted duration
     */
    public function getFormattedDurationAttribute(): string
    {
        $hours = intval($this->duration_minutes / 60);
        $minutes = $this->duration_minutes % 60;

        if ($hours > 0 && $minutes > 0) {
            return "{$hours}t {$minutes}m";
        } elseif ($hours > 0) {
            return "{$hours}t";
        } else {
            return "{$minutes}m";
        }
    }

    /**
     * Check if service can be booked at given time
     */
    public function canBeBookedAt(\DateTime $dateTime): bool
    {
        if (!$this->is_active || !$this->online_booking_enabled) {
            return false;
        }

        $now = now();

        // Check minimum advance booking time
        if ($dateTime < $now->addHours($this->advance_booking_hours)) {
            return false;
        }

        return true;
    }

    /**
     * Get price for booking (can be variable based on time, customer, etc.)
     */
    public function getPriceForBooking($customer = null, $dateTime = null): float
    {
        switch ($this->pricing_type) {
            case 'variable':
                // This could implement dynamic pricing logic
                return $this->base_price;
            case 'consultation':
                return 0; // Consultation services might be free
            default:
                return $this->base_price;
        }
    }

    /**
     * Add a tag
     */
    public function addTag(string $tag): void
    {
        $tags = $this->tags ?? [];
        if (!in_array($tag, $tags)) {
            $tags[] = $tag;
            $this->update(['tags' => $tags]);
        }
    }

    /**
     * Remove a tag
     */
    public function removeTag(string $tag): void
    {
        $tags = $this->tags ?? [];
        $tags = array_values(array_filter($tags, fn($t) => $t !== $tag));
        $this->update(['tags' => $tags]);
    }

    /**
     * Update service statistics after booking
     */
    public function updateBookingStats(float $rating = null): void
    {
        $this->increment('total_bookings');
        $this->increment('popularity_score');

        if ($rating !== null) {
            // Update average rating (simple average for now)
            $currentTotal = $this->average_rating * ($this->total_bookings - 1);
            $newAverage = ($currentTotal + $rating) / $this->total_bookings;
            $this->update(['average_rating' => round($newAverage, 2)]);
        }
    }

    /**
     * Scope for active services
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for online bookable services
     */
    public function scopeOnlineBookable($query)
    {
        return $query->where('online_booking_enabled', true);
    }

    /**
     * Scope for featured services
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope for services ordered by popularity
     */
    public function scopePopular($query)
    {
        return $query->orderByDesc('popularity_score');
    }

    /**
     * Scope for services with high ratings
     */
    public function scopeHighRated($query, float $minRating = 4.0)
    {
        return $query->where('average_rating', '>=', $minRating);
    }

    /**
     * Scope for services by category
     */
    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope for services within price range
     */
    public function scopePriceRange($query, float $minPrice, float $maxPrice)
    {
        return $query->where('base_price', '>=', $minPrice)
                    ->where('base_price', '<=', $maxPrice);
    }

    /**
     * Scope for services by duration
     */
    public function scopeByDuration($query, int $minMinutes, int $maxMinutes)
    {
        return $query->where('duration_minutes', '>=', $minMinutes)
                    ->where('duration_minutes', '<=', $maxMinutes);
    }
}