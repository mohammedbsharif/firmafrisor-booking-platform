<?php

namespace App\Listeners;

use App\Events\Booking\BookingRescheduled;
use App\Mail\BookingRescheduledMail;
use App\Models\Tenant\Reminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class HandleBookingRescheduled implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     */
    public function handle(BookingRescheduled $event): void
    {
        $booking = $event->booking;
        $originalData = $event->originalData;

        try {
            // Send rescheduled notification email
            if ($booking->customer->email) {
                Mail::to($booking->customer->email)
                    ->queue(new BookingRescheduledMail($booking, $originalData));

                Log::info('Booking rescheduled email queued', [
                    'booking_id' => $booking->id,
                    'customer_email' => $booking->customer->email,
                ]);
            }

            // Cancel old reminders and schedule new ones
            $this->updateReminders($booking);

            // Log the reschedule action
            $this->logRescheduleAction($booking, $originalData);

        } catch (\Exception $e) {
            Log::error('Failed to handle booking reschedule', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);

            // Re-throw to mark job as failed
            throw $e;
        }
    }

    /**
     * Update reminder notifications
     */
    protected function updateReminders($booking): void
    {
        // Cancel existing reminders
        Reminder::where('booking_id', $booking->id)
            ->where('sent_at', null)
            ->update(['is_active' => false]);

        // Schedule new reminders
        $reminderTime24h = $booking->start_time->subHours(24);
        if ($reminderTime24h->isFuture()) {
            Reminder::create([
                'booking_id' => $booking->id,
                'type' => 'email',
                'scheduled_at' => $reminderTime24h,
                'message' => 'Reminder: Your rescheduled appointment is tomorrow at ' . $booking->start_time->format('H:i'),
                'is_active' => true,
            ]);
        }

        $reminderTime2h = $booking->start_time->subHours(2);
        if ($reminderTime2h->isFuture()) {
            Reminder::create([
                'booking_id' => $booking->id,
                'type' => 'sms',
                'scheduled_at' => $reminderTime2h,
                'message' => 'Your appointment is in 2 hours at ' . $booking->start_time->format('H:i'),
                'is_active' => true,
            ]);
        }

        Log::info('Reminders updated for rescheduled booking', [
            'booking_id' => $booking->id,
        ]);
    }

    /**
     * Log the reschedule action for audit trail
     */
    protected function logRescheduleAction($booking, $originalData): void
    {
        activity()
            ->performedOn($booking)
            ->withProperties([
                'action' => 'rescheduled',
                'original_start_time' => $originalData['start_time'],
                'original_end_time' => $originalData['end_time'],
                'new_start_time' => $booking->start_time,
                'new_end_time' => $booking->end_time,
                'reschedule_count' => $booking->reschedule_count,
            ])
            ->log('Booking rescheduled');
    }
}