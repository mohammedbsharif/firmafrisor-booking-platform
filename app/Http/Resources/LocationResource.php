<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LocationResource extends JsonResource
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
            'is_active' => $this->is_active,

            // Address information
            'address' => [
                'line_1' => $this->address_line_1,
                'line_2' => $this->address_line_2,
                'city' => $this->city,
                'postal_code' => $this->postal_code,
                'state_province' => $this->state_province,
                'country' => $this->country,
                'full_address' => $this->full_address,
            ],

            // Contact information
            'phone' => $this->phone,
            'email' => $this->email,
            'website' => $this->website,

            // Geographic coordinates
            'coordinates' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ],

            // Operating information
            'operating_hours' => $this->operating_hours,
            'holiday_hours' => $this->holiday_hours,
            'capacity' => $this->capacity,
            'advance_booking_days' => $this->advance_booking_days,
            'buffer_time_minutes' => $this->buffer_time_minutes,

            // Booking settings
            'allow_online_booking' => $this->allow_online_booking,
            'require_confirmation' => $this->require_confirmation,
            'cancellation_hours' => $this->cancellation_hours,

            // Amenities and equipment
            'amenities' => $this->amenities,
            'equipment' => $this->equipment,

            // Settings
            'settings' => $this->settings,

            // Timestamps
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}