<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'avatar' => $this->avatar,
            'timezone' => $this->timezone,
            'language' => $this->language,

            // Staff-specific information (when applicable)
            'title' => $this->title,
            'bio' => $this->bio,
            'skills' => $this->skills,
            'certifications' => $this->certifications,
            'specialties' => $this->specialties,

            // Working information
            'hire_date' => $this->hire_date?->toDateString(),
            'hourly_rate' => $this->hourly_rate,
            'commission_rate' => $this->commission_rate,

            // Statistics (if available)
            'total_bookings' => $this->total_bookings ?? 0,
            'average_rating' => $this->average_rating ?? 0,
            'total_revenue' => $this->total_revenue ?? 0,

            // Settings
            'settings' => $this->settings,
            'notification_preferences' => $this->notification_preferences,

            // Timestamps
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
            'last_login_at' => $this->last_login_at?->toISOString(),
        ];
    }
}