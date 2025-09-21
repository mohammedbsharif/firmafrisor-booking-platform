<?php

namespace App\Events\Booking;

use App\Models\Tenant\Booking;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BookingRescheduled implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $booking;
    public $originalData;

    /**
     * Create a new event instance.
     */
    public function __construct(Booking $booking, array $originalData)
    {
        $this->booking = $booking;
        $this->originalData = $originalData;
    }

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.' . tenant('id') . '.bookings'),
            new PrivateChannel('user.' . $this->booking->assigned_staff_id),
            new PrivateChannel('customer.' . $this->booking->customer_id),
        ];
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->booking->id,
            'booking_number' => $this->booking->booking_number,
            'customer_name' => $this->booking->customer->name,
            'service_name' => $this->booking->service->name,
            'new_start_time' => $this->booking->start_time->toISOString(),
            'new_end_time' => $this->booking->end_time->toISOString(),
            'original_start_time' => $this->originalData['start_time']->toISOString(),
            'original_end_time' => $this->originalData['end_time']->toISOString(),
            'reschedule_count' => $this->booking->reschedule_count,
            'status' => $this->booking->status,
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'booking.rescheduled';
    }
}