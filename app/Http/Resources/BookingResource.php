<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_number' => $this->booking_number,
            'status' => $this->status,
            'payment_status' => $this->payment_status,

            // Timing information
            'start_time' => $this->start_time->toISOString(),
            'end_time' => $this->end_time->toISOString(),
            'timezone' => $this->timezone,
            'duration_minutes' => $this->duration_minutes,
            'actual_duration_minutes' => $this->actual_duration_minutes,

            // Related entities
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'service' => new ServiceResource($this->whenLoaded('service')),
            'location' => new LocationResource($this->whenLoaded('location')),
            'assigned_staff' => new UserResource($this->whenLoaded('assignedStaff')),
            'created_by_user' => new UserResource($this->whenLoaded('createdByUser')),

            // Pricing information
            'service_price' => [
                'amount' => $this->service_price,
                'formatted' => number_format($this->service_price, 0) . ' DKK',
            ],
            'additional_charges' => [
                'amount' => $this->additional_charges,
                'formatted' => number_format($this->additional_charges, 0) . ' DKK',
            ],
            'discount_amount' => [
                'amount' => $this->discount_amount,
                'formatted' => number_format($this->discount_amount, 0) . ' DKK',
            ],
            'discount_reason' => $this->discount_reason,
            'total_amount' => [
                'amount' => $this->total_amount,
                'formatted' => number_format($this->total_amount, 0) . ' DKK',
            ],

            // Payment information
            'payment_method' => $this->payment_method,
            'payment_reference' => $this->payment_reference,

            // Notes and feedback
            'customer_notes' => $this->customer_notes,
            'staff_notes' => $this->staff_notes,
            'service_notes' => $this->service_notes,
            'service_details' => $this->service_details,

            // Status tracking
            'checked_in_at' => $this->checked_in_at?->toISOString(),
            'service_started_at' => $this->service_started_at?->toISOString(),
            'service_completed_at' => $this->service_completed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancellation_reason' => $this->cancellation_reason,

            // Reschedule information
            'reschedule_count' => $this->reschedule_count,
            'original_booking_id' => $this->original_booking_id,

            // Booking source and tracking
            'booking_source' => $this->booking_source,
            'booking_channel' => $this->booking_channel,
            'utm_source' => $this->utm_source,
            'utm_campaign' => $this->utm_campaign,

            // Communication tracking
            'confirmation_sent' => $this->confirmation_sent,
            'reminder_sent' => $this->reminder_sent,
            'follow_up_sent' => $this->follow_up_sent,
            'last_reminder_sent_at' => $this->last_reminder_sent_at?->toISOString(),

            // Customer feedback
            'customer_rating' => $this->customer_rating,
            'customer_feedback' => $this->customer_feedback,
            'feedback_requested_at' => $this->feedback_requested_at?->toISOString(),
            'feedback_received_at' => $this->feedback_received_at?->toISOString(),

            // Flags
            'is_recurring' => $this->is_recurring,
            'recurring_group_id' => $this->recurring_group_id,
            'requires_consultation' => $this->requires_consultation,
            'is_first_visit' => $this->is_first_visit,
            'vip_treatment' => $this->vip_treatment,

            // Helper attributes
            'is_today' => $this->is_today,
            'is_past' => $this->is_past,
            'can_be_cancelled' => $this->canBeCancelled(),
            'can_be_rescheduled' => $this->canBeRescheduled(),
            'can_be_modified' => $this->canBeModified(),

            // Timestamps
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),

            // Related collections
            'reminders' => ReminderResource::collection($this->whenLoaded('reminders')),
            'action_tokens' => ActionTokenResource::collection($this->whenLoaded('actionTokens')),
        ];
    }
}