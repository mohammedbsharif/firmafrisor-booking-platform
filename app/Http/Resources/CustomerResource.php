<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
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
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender,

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

            // Customer preferences
            'preferred_language' => $this->preferred_language,
            'communication_preferences' => $this->communication_preferences,
            'marketing_consent' => $this->marketing_consent,

            // Statistics
            'total_visits' => $this->total_visits,
            'total_spent' => [
                'amount' => $this->total_spent,
                'formatted' => number_format($this->total_spent, 0) . ' DKK',
            ],
            'average_rating_given' => $this->average_rating_given,
            'last_visit_at' => $this->last_visit_at?->toISOString(),

            // Customer status
            'is_active' => $this->is_active,
            'is_vip' => $this->is_vip,
            'loyalty_tier' => $this->loyalty_tier,
            'referral_source' => $this->referral_source,

            // Notes and tags
            'notes' => $this->notes,
            'tags' => $this->tags,
            'allergies' => $this->allergies,
            'medical_conditions' => $this->medical_conditions,

            // Timestamps
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}