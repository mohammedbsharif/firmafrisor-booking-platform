<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActionTokenResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'token' => $this->token,
            'action_type' => $this->action_type,
            'expires_at' => $this->expires_at->toISOString(),
            'used_at' => $this->used_at?->toISOString(),
            'is_expired' => $this->is_expired,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}