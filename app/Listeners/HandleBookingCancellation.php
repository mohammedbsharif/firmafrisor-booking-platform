<?php

namespace App\Listeners;

use App\Events\Booking\BookingCancelled;
use App\Mail\BookingCancellationMail;
use App\Models\Tenant\Reminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class HandleBookingCancellation implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     */
    public function handle(BookingCancelled $event): void
    {
        $booking = $event->booking;

        try {
            // Send cancellation notification email
            if ($booking->customer->email) {
                Mail::to($booking->customer->email)
                    ->queue(new BookingCancellationMail($booking));

                Log::info('Booking cancellation email queued', [
                    'booking_id' => $booking->id,
                    'customer_email' => $booking->customer->email,
                ]);
            }

            // Cancel all pending reminders
            $this->cancelReminders($booking);

            // Log the cancellation action
            $this->logCancellationAction($booking);

            // Update availability calendar if needed
            $this->updateAvailabilityCalendar($booking);

        } catch (\Exception $e) {
            Log::error('Failed to handle booking cancellation', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);

            // Re-throw to mark job as failed
            throw $e;
        }
    }

    /**
     * Cancel all pending reminders
     */
    protected function cancelReminders($booking): void
    {
        $cancelledCount = Reminder::where('booking_id', $booking->id)
            ->where('sent_at', null)
            ->update([
                'is_active' => false,
                'cancelled_at' => now(),
                'cancellation_reason' => 'booking_cancelled',
            ]);

        Log::info('Reminders cancelled for booking', [
            'booking_id' => $booking->id,
            'cancelled_count' => $cancelledCount,
        ]);
    }

    /**
     * Log the cancellation action for audit trail
     */
    protected function logCancellationAction($booking): void
    {
        activity()
            ->performedOn($booking)
            ->withProperties([
                'action' => 'cancelled',
                'cancellation_reason' => $booking->cancellation_reason,
                'cancelled_by' => $booking->cancelled_by_user_id,
                'original_start_time' => $booking->start_time,
                'original_total_amount' => $booking->total_amount,
                'payment_status' => $booking->payment_status,
            ])
            ->log('Booking cancelled');
    }

    /**
     * Update availability calendar to reflect cancelled slot
     */
    protected function updateAvailabilityCalendar($booking): void
    {
        // This method would integrate with calendar sync services
        // For now, we'll just log that the slot is available again
        Log::info('Time slot now available due to cancellation', [
            'booking_id' => $booking->id,
            'location_id' => $booking->location_id,
            'start_time' => $booking->start_time,
            'end_time' => $booking->end_time,
        ]);

        // Future implementation could:
        // - Update external calendar systems (Google Calendar, Outlook)
        // - Notify waitlisted customers
        // - Send availability notifications to staff
    }
}