<?php

namespace App\Services\Notifications;

use App\Models\Tenant\Reminder;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Reminder-specific business logic service
 * Handles reminder creation, scheduling, and lifecycle management
 */
class ReminderService
{
    /**
     * Create reminder for a specific booking and type
     */
    public function createReminder(Booking $booking, string $type, array $options = []): Reminder
    {
        $scheduleTime = $this->calculateReminderTime($booking, $type, $options);

        $reminder = Reminder::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'notification_type' => $type,
            'scheduled_for' => $scheduleTime,
            'priority' => $this->determinePriority($type),
            'channels' => $this->determineChannels($type, $booking->customer),
            'template_name' => $type,
            'template_variables' => $this->buildTemplateVariables($booking),
            'subject' => $this->generateSubject($type, $booking),
            'message' => $this->generateMessage($type, $booking),
            'respect_quiet_hours' => $this->shouldRespectQuietHours($type),
            'is_promotional' => $this->isPromotionalType($type),
            'legal_basis' => $this->getLegalBasis($type),
        ]);

        Log::info('Reminder created', [
            'reminder_id' => $reminder->id,
            'booking_id' => $booking->id,
            'type' => $type,
            'scheduled_for' => $scheduleTime->toISOString(),
        ]);

        return $reminder;
    }

    /**
     * Calculate when reminder should be sent
     */
    protected function calculateReminderTime(Booking $booking, string $type, array $options = []): Carbon
    {
        $appointmentTime = Carbon::parse($booking->scheduled_at);

        // Default timing configuration
        $timingConfig = [
            'booking_confirmation' => 0, // Immediate
            'appointment_reminder_24h' => -24, // 24 hours before
            'appointment_reminder_2h' => -2, // 2 hours before
            'check_in_reminder' => -0.25, // 15 minutes before
            'follow_up_survey' => 24, // 24 hours after
            'rebooking_suggestion' => 720, // 30 days after
        ];

        $hoursOffset = $options['hours_offset'] ?? $timingConfig[$type] ?? 0;

        if ($hoursOffset === 0) {
            return now();
        }

        return $appointmentTime->copy()->addHours($hoursOffset);
    }

    /**
     * Determine reminder priority
     */
    protected function determinePriority(string $type): string
    {
        $highPriorityTypes = [
            'booking_confirmation',
            'cancellation_notification',
            'schedule_change',
        ];

        return in_array($type, $highPriorityTypes) ? 'high' : 'normal';
    }

    /**
     * Determine appropriate channels for reminder
     */
    protected function determineChannels(string $type, Customer $customer): array
    {
        $preferences = $customer->notificationPreferences;

        // Default channel preferences by type
        $defaultChannels = [
            'booking_confirmation' => ['email'],
            'appointment_reminder_24h' => ['email'],
            'appointment_reminder_2h' => ['sms', 'email'],
            'check_in_reminder' => ['push', 'sms'],
            'follow_up_survey' => ['email'],
            'rebooking_suggestion' => ['email'],
        ];

        $channels = $defaultChannels[$type] ?? ['email'];

        // Filter based on customer preferences if available
        if ($preferences) {
            $availableChannels = [];

            foreach ($channels as $channel) {
                switch ($channel) {
                    case 'email':
                        if ($preferences->email_enabled) {
                            $availableChannels[] = $channel;
                        }
                        break;
                    case 'sms':
                        if ($preferences->sms_enabled && $customer->phone_encrypted) {
                            $availableChannels[] = $channel;
                        }
                        break;
                    case 'push':
                        if ($preferences->push_enabled) {
                            $availableChannels[] = $channel;
                        }
                        break;
                }
            }

            return $availableChannels ?: ['email']; // Fallback to email
        }

        return $channels;
    }

    /**
     * Build template variables for reminder
     */
    protected function buildTemplateVariables(Booking $booking): array
    {
        $customer = $booking->customer;
        $service = $booking->service;
        $location = $booking->location;
        $staff = $booking->assignedStaff;

        return [
            'customer_name' => $customer ? decrypt($customer->name_encrypted) : '',
            'customer_full_name' => $customer ? decrypt($customer->name_encrypted) : '',
            'business_name' => tenant('name') ?? 'Firmafrisør',
            'business_email' => tenant('email') ?? 'kontakt@firmafrisor.dk',
            'booking_number' => $booking->uuid,
            'service_name' => $service?->name ?? '',
            'service_duration' => $service?->duration_minutes ?? $booking->duration_minutes,
            'appointment_date' => Carbon::parse($booking->scheduled_at)->format('d/m/Y'),
            'appointment_time' => Carbon::parse($booking->scheduled_at)->format('H:i'),
            'appointment_datetime' => Carbon::parse($booking->scheduled_at)->format('d/m/Y H:i'),
            'location_name' => $location?->name ?? '',
            'location_address' => $location?->address ?? '',
            'staff_name' => $staff ? decrypt($staff->name_encrypted) : '',
            'booking_notes' => $booking->notes ?? '',
            'view_booking_url' => $this->generateBookingUrl($booking, 'view'),
            'reschedule_url' => $this->generateBookingUrl($booking, 'reschedule'),
            'cancel_url' => $this->generateBookingUrl($booking, 'cancel'),
        ];
    }

    /**
     * Generate booking action URLs
     */
    protected function generateBookingUrl(Booking $booking, string $action): string
    {
        $baseUrl = tenant_url();

        switch ($action) {
            case 'view':
                return $baseUrl . '/booking/' . $booking->uuid;
            case 'reschedule':
                return $baseUrl . '/booking/' . $booking->uuid . '/reschedule';
            case 'cancel':
                return $baseUrl . '/booking/' . $booking->uuid . '/cancel';
            default:
                return $baseUrl . '/booking/' . $booking->uuid;
        }
    }

    /**
     * Generate subject line for reminder
     */
    protected function generateSubject(string $type, Booking $booking): string
    {
        $service = $booking->service;
        $businessName = tenant('name') ?? 'Firmafrisør';

        $subjects = [
            'booking_confirmation' => 'Booking Confirmation - ' . ($service?->name ?? 'Appointment'),
            'appointment_reminder_24h' => 'Appointment Reminder - Tomorrow',
            'appointment_reminder_2h' => 'Appointment Starting Soon',
            'check_in_reminder' => 'Check-in Reminder',
            'follow_up_survey' => 'How was your experience at ' . $businessName . '?',
            'rebooking_suggestion' => 'Time for your next appointment?',
        ];

        return $subjects[$type] ?? 'Notification from ' . $businessName;
    }

    /**
     * Generate message content for reminder
     */
    protected function generateMessage(string $type, Booking $booking): string
    {
        $customerName = $booking->customer ? decrypt($booking->customer->name_encrypted) : 'Customer';
        $serviceName = $booking->service?->name ?? 'appointment';
        $businessName = tenant('name') ?? 'Firmafrisør';

        $messages = [
            'booking_confirmation' => "Hi {$customerName}, your {$serviceName} booking has been confirmed.",
            'appointment_reminder_24h' => "Hi {$customerName}, this is a reminder that you have a {$serviceName} appointment tomorrow.",
            'appointment_reminder_2h' => "Hi {$customerName}, your {$serviceName} appointment starts in 2 hours.",
            'check_in_reminder' => "Hi {$customerName}, your appointment is starting soon. Please check in when you arrive.",
            'follow_up_survey' => "Hi {$customerName}, thank you for visiting {$businessName}. We'd love to hear about your experience!",
            'rebooking_suggestion' => "Hi {$customerName}, it's been a while since your last visit. Ready for your next {$serviceName}?",
        ];

        return $messages[$type] ?? "Hi {$customerName}, you have a notification from {$businessName}.";
    }

    /**
     * Check if reminder type should respect quiet hours
     */
    protected function shouldRespectQuietHours(string $type): bool
    {
        $immediateTypes = [
            'booking_confirmation',
            'cancellation_notification',
            'schedule_change',
        ];

        return !in_array($type, $immediateTypes);
    }

    /**
     * Check if reminder type is promotional
     */
    protected function isPromotionalType(string $type): bool
    {
        $promotionalTypes = [
            'rebooking_suggestion',
            'promotion_offer',
            'loyalty_reward',
            'birthday_greeting',
        ];

        return in_array($type, $promotionalTypes);
    }

    /**
     * Get legal basis for reminder type
     */
    protected function getLegalBasis(string $type): string
    {
        return $this->isPromotionalType($type) ? 'consent' : 'legitimate_interest';
    }

    /**
     * Cancel all reminders for a booking
     */
    public function cancelBookingReminders(int $bookingId): int
    {
        return Reminder::where('booking_id', $bookingId)
            ->whereIn('status', ['pending', 'scheduled'])
            ->update(['status' => 'cancelled']);
    }

    /**
     * Get reminders due for processing
     */
    public function getDueReminders(int $limit = 100): \Illuminate\Database\Eloquent\Collection
    {
        return Reminder::where('status', 'pending')
            ->where('scheduled_for', '<=', now())
            ->orderBy('priority', 'desc')
            ->orderBy('scheduled_for')
            ->limit($limit)
            ->get();
    }

    /**
     * Mark reminder as processed
     */
    public function markAsProcessed(Reminder $reminder): void
    {
        $reminder->update([
            'status' => 'sent',
            'processed_at' => now(),
        ]);
    }

    /**
     * Mark reminder as failed
     */
    public function markAsFailed(Reminder $reminder, string $reason): void
    {
        $reminder->markAsFailed($reason);
    }

    /**
     * Get reminder statistics
     */
    public function getStats(int $tenantId, string $period = '24h'): array
    {
        $startTime = match($period) {
            '1h' => now()->subHour(),
            '24h' => now()->subDay(),
            '7d' => now()->subWeek(),
            '30d' => now()->subMonth(),
            default => now()->subDay(),
        };

        return [
            'pending' => Reminder::where('tenant_id', $tenantId)
                ->where('status', 'pending')
                ->where('created_at', '>=', $startTime)
                ->count(),
            'sent' => Reminder::where('tenant_id', $tenantId)
                ->where('status', 'sent')
                ->where('processed_at', '>=', $startTime)
                ->count(),
            'failed' => Reminder::where('tenant_id', $tenantId)
                ->where('status', 'failed')
                ->where('created_at', '>=', $startTime)
                ->count(),
        ];
    }
}