<?php

namespace App\Listeners;

use App\Events\Booking\BookingCreated;
use App\Events\Booking\BookingConfirmed;
use App\Mail\BookingConfirmationMail;
use App\Models\Tenant\Reminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class SendBookingConfirmation implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     */
    public function handle(BookingCreated|BookingConfirmed $event): void
    {
        $booking = $event->booking;

        try {
            // Send confirmation email to customer
            if ($booking->customer->email) {
                Mail::to($booking->customer->email)
                    ->queue(new BookingConfirmationMail($booking));

                // Update booking confirmation status
                $booking->update(['confirmation_sent' => true]);

                Log::info('Booking confirmation email queued', [
                    'booking_id' => $booking->id,
                    'customer_email' => $booking->customer->email,
                ]);
            }

            // Schedule reminder notifications
            $this->scheduleReminders($booking);

        } catch (\Exception $e) {
            Log::error('Failed to send booking confirmation', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);

            // Re-throw to mark job as failed
            throw $e;
        }
    }

    /**
     * Schedule reminder notifications
     */
    protected function scheduleReminders($booking): void
    {
        // Schedule 24-hour reminder
        $reminderTime24h = $booking->start_time->subHours(24);
        if ($reminderTime24h->isFuture()) {
            Reminder::create([
                'booking_id' => $booking->id,
                'type' => 'email',
                'scheduled_at' => $reminderTime24h,
                'message' => 'Your appointment is tomorrow at ' . $booking->start_time->format('H:i'),
                'is_active' => true,
            ]);
        }

        // Schedule 2-hour reminder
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

        Log::info('Reminders scheduled for booking', [
            'booking_id' => $booking->id,
            'reminder_24h' => $reminderTime24h->toISOString(),
            'reminder_2h' => $reminderTime2h->toISOString(),
        ]);
    }
}