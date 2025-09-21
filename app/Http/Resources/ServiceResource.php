<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'is_active' => $this->is_active,

            // Pricing
            'pricing_type' => $this->pricing_type,
            'base_price' => [
                'amount' => $this->base_price,
                'formatted' => $this->formatted_price,
            ],
            'min_price' => $this->min_price,
            'max_price' => $this->max_price,

            // Duration and timing
            'duration_minutes' => $this->duration_minutes,
            'formatted_duration' => $this->formatted_duration,
            'total_duration' => $this->total_duration,
            'buffer_time_minutes' => $this->buffer_time_minutes,
            'preparation_time_minutes' => $this->preparation_time_minutes,

            // Booking settings
            'online_booking_enabled' => $this->online_booking_enabled,
            'requires_consultation' => $this->requires_consultation,
            'advance_booking_hours' => $this->advance_booking_hours,
            'cancellation_hours' => $this->cancellation_hours,

            // Visual and metadata
            'color_code' => $this->color_code,
            'featured_image' => $this->featured_image,
            'images' => $this->images,
            'tags' => $this->tags,

            // Requirements and instructions
            'requirements' => $this->requirements,
            'aftercare_instructions' => $this->aftercare_instructions,
            'required_skills' => $this->required_skills,
            'required_equipment' => $this->required_equipment,
            'staff_count_required' => $this->staff_count_required,

            // Statistics
            'popularity_score' => $this->popularity_score,
            'average_rating' => $this->average_rating,
            'total_bookings' => $this->total_bookings,

            // Display settings
            'sort_order' => $this->sort_order,
            'is_featured' => $this->is_featured,

            // Timestamps
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}