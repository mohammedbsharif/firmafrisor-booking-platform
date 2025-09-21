<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReminderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'type' => $this->type,
            'message' => $this->message,
            'scheduled_at' => $this->scheduled_at->toISOString(),
            'sent_at' => $this->sent_at?->toISOString(),
            'delivery_status' => $this->delivery_status,
            'error_message' => $this->error_message,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}