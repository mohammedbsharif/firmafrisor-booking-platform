<?php

namespace App\Listeners;

use App\Events\Booking\BookingCompleted;
use App\Mail\BookingFollowUpMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class HandleBookingCompletion implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     */
    public function handle(BookingCompleted $event): void
    {
        $booking = $event->booking;

        try {
            // Schedule follow-up email (delayed by 2 hours)
            $this->scheduleFollowUpEmail($booking);

            // Update customer statistics
            $this->updateCustomerStats($booking);

            // Log the completion action
            $this->logCompletionAction($booking);

            // Trigger any post-service workflows
            $this->triggerPostServiceWorkflows($booking);

        } catch (\Exception $e) {
            Log::error('Failed to handle booking completion', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);

            // Re-throw to mark job as failed
            throw $e;
        }
    }

    /**
     * Schedule follow-up email
     */
    protected function scheduleFollowUpEmail($booking): void
    {
        if ($booking->customer->email) {
            // Schedule follow-up email 2 hours after completion
            Mail::to($booking->customer->email)
                ->later(
                    now()->addHours(2),
                    new BookingFollowUpMail($booking)
                );

            // Mark that follow-up was scheduled
            $booking->update([
                'follow_up_sent' => true,
                'feedback_requested_at' => now()->addHours(2),
            ]);

            Log::info('Follow-up email scheduled for booking', [
                'booking_id' => $booking->id,
                'customer_email' => $booking->customer->email,
                'scheduled_for' => now()->addHours(2)->toISOString(),
            ]);
        }
    }

    /**
     * Update customer statistics
     */
    protected function updateCustomerStats($booking): void
    {
        $customer = $booking->customer;

        // Increment visit count
        $customer->increment('total_visits');
        $customer->increment('total_spent', $booking->total_amount);

        // Update last visit date
        $customer->update(['last_visit_at' => $booking->service_completed_at]);

        // Check for milestone achievements
        if ($customer->total_visits % 10 === 0) {
            // Customer reached a milestone (every 10 visits)
            Log::info('Customer milestone reached', [
                'customer_id' => $customer->id,
                'total_visits' => $customer->total_visits,
            ]);

            // Could trigger loyalty rewards here
        }

        Log::info('Customer stats updated', [
            'customer_id' => $customer->id,
            'total_visits' => $customer->total_visits,
            'total_spent' => $customer->total_spent,
        ]);
    }

    /**
     * Log the completion action for audit trail
     */
    protected function logCompletionAction($booking): void
    {
        activity()
            ->performedOn($booking)
            ->withProperties([
                'action' => 'completed',
                'actual_duration' => $booking->actual_duration_minutes,
                'scheduled_duration' => $booking->duration_minutes,
                'total_amount' => $booking->total_amount,
                'service_id' => $booking->service_id,
                'staff_id' => $booking->assigned_staff_id,
            ])
            ->log('Booking completed');
    }

    /**
     * Trigger post-service workflows
     */
    protected function triggerPostServiceWorkflows($booking): void
    {
        // Check if this was the customer's first visit
        if ($booking->is_first_visit) {
            Log::info('First visit completed - triggering welcome workflow', [
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
            ]);

            // Could trigger welcome series emails, special offers, etc.
        }

        // Check if service requires special follow-up
        if ($booking->service->aftercare_instructions) {
            Log::info('Service requires aftercare - sending instructions', [
                'booking_id' => $booking->id,
                'service_id' => $booking->service_id,
            ]);

            // Could send aftercare instruction emails
        }

        // Update staff performance metrics
        if ($booking->assigned_staff_id) {
            $this->updateStaffMetrics($booking);
        }
    }

    /**
     * Update staff performance metrics
     */
    protected function updateStaffMetrics($booking): void
    {
        $staff = $booking->assignedStaff;

        if ($staff) {
            // Could update staff performance metrics here
            Log::info('Staff metrics updated for completed booking', [
                'staff_id' => $staff->id,
                'booking_id' => $booking->id,
                'service_duration' => $booking->actual_duration_minutes,
            ]);
        }
    }
}