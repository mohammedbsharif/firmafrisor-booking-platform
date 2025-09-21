<?php

namespace App\Services\Notifications;

use App\Models\Tenant\Reminder;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\NotificationTemplate;
use App\Models\Tenant\NotificationQueue;
use App\Services\Notifications\ReminderService;
use App\Services\Notifications\ScheduleOptimizer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

/**
 * Central notification scheduling orchestrator
 * Handles all notification scheduling with smart timing and optimization
 */
class NotificationScheduler
{
    protected ReminderService $reminderService;
    protected ScheduleOptimizer $scheduleOptimizer;
    protected array $config;

    public function __construct(
        ReminderService $reminderService,
        ScheduleOptimizer $scheduleOptimizer
    ) {
        $this->reminderService = $reminderService;
        $this->scheduleOptimizer = $scheduleOptimizer;
        $this->config = $this->loadTenantConfig();
    }

    /**
     * Schedule all reminders for a booking
     */
    public function scheduleBookingReminders(Booking $booking): array
    {
        $scheduled = [];

        try {
            DB::beginTransaction();

            // Get tenant notification settings
            $settings = $this->getTenantSettings($booking->tenant_id);

            // Schedule each reminder type
            foreach ($this->getBookingReminderTypes() as $type => $config) {
                if ($this->shouldScheduleReminder($type, $booking, $settings)) {
                    $reminder = $this->scheduleReminder($type, $booking, $config);
                    if ($reminder) {
                        $scheduled[] = $reminder;
                    }
                }
            }

            DB::commit();

            Log::info('Scheduled booking reminders', [
                'booking_id' => $booking->id,
                'tenant_id' => $booking->tenant_id,
                'reminders_count' => count($scheduled),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to schedule booking reminders', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        return $scheduled;
    }

    /**
     * Schedule a single reminder
     */
    public function scheduleReminder(string $type, Booking $booking, array $config = []): ?Reminder
    {
        // Calculate optimal send time
        $scheduleFor = $this->calculateScheduleTime($type, $booking, $config);

        if (!$scheduleFor || $scheduleFor->isPast()) {
            Log::debug('Skipping reminder - schedule time in past', [
                'type' => $type,
                'booking_id' => $booking->id,
                'schedule_for' => $scheduleFor?->toISOString(),
            ]);
            return null;
        }

        // Apply smart scheduling optimization
        $scheduleFor = $this->scheduleOptimizer->optimizeScheduleTime(
            $scheduleFor,
            $type,
            $booking->customer,
            $booking->tenant_id
        );

        // Get template variables
        $variables = $this->buildTemplateVariables($booking);

        // Determine channels based on customer preferences and reminder type
        $channels = $this->determineChannels($type, $booking->customer, $config);

        // Create the reminder
        $reminder = Reminder::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'notification_type' => $type,
            'priority' => $this->determinePriority($type),
            'scheduled_for' => $scheduleFor,
            'channels' => $channels,
            'template_name' => $this->getTemplateName($type),
            'template_variables' => $variables,
            'subject' => $this->generateSubject($type, $variables),
            'message' => $this->generateMessage($type, $variables),
            'respect_quiet_hours' => $this->shouldRespectQuietHours($type),
            'is_promotional' => $this->isPromotional($type),
            'legal_basis' => $this->getLegalBasis($type),
        ]);

        // Add to processing queue if scheduled for near future
        if ($scheduleFor->diffInHours(now()) <= 24) {
            NotificationQueue::createFromReminder($reminder);
        }

        return $reminder;
    }

    /**
     * Schedule staff notifications
     */
    public function scheduleStaffNotification(string $type, array $data, int $tenantId): ?Reminder
    {
        try {
            // Get staff member(s) to notify
            $staff = $this->getStaffForNotification($type, $data, $tenantId);

            if ($staff->isEmpty()) {
                Log::warning('No staff found for notification', [
                    'type' => $type,
                    'tenant_id' => $tenantId,
                ]);
                return null;
            }

            // For now, send to all relevant staff (could be optimized to send individual notifications)
            $reminder = Reminder::create([
                'tenant_id' => $tenantId,
                'notification_type' => $type,
                'priority' => 'high', // Staff notifications are typically high priority
                'scheduled_for' => now(), // Most staff notifications are immediate
                'channels' => ['email'], // Staff notifications typically via email
                'template_name' => $type,
                'template_variables' => $this->buildStaffTemplateVariables($type, $data, $staff),
                'subject' => $this->generateStaffSubject($type, $data),
                'message' => $this->generateStaffMessage($type, $data),
                'respect_quiet_hours' => false, // Staff notifications can be sent anytime
                'is_promotional' => false,
                'legal_basis' => 'legitimate_interest',
            ]);

            // Add to high-priority queue for immediate processing
            NotificationQueue::createFromReminder($reminder);

            return $reminder;

        } catch (\Exception $e) {
            Log::error('Failed to schedule staff notification', [
                'type' => $type,
                'tenant_id' => $tenantId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Schedule promotional notifications
     */
    public function schedulePromotionalNotification(
        string $type,
        array $customerIds,
        array $data,
        int $tenantId,
        Carbon $scheduleFor = null
    ): array {
        $scheduled = [];
        $scheduleFor = $scheduleFor ?? now()->addHour(); // Default to 1 hour delay for promotional

        foreach ($customerIds as $customerId) {
            try {
                $customer = Customer::find($customerId);
                if (!$customer || !$this->hasMarketingConsent($customer)) {
                    continue;
                }

                // Apply promotional sending limits
                if (!$this->canSendPromotional($customer, $tenantId)) {
                    Log::debug('Skipping promotional - rate limit', [
                        'customer_id' => $customerId,
                        'type' => $type,
                    ]);
                    continue;
                }

                $optimizedTime = $this->scheduleOptimizer->optimizePromotionalTime(
                    $scheduleFor,
                    $customer,
                    $tenantId
                );

                $variables = $this->buildPromotionalVariables($customer, $data);

                $reminder = Reminder::create([
                    'tenant_id' => $tenantId,
                    'customer_id' => $customerId,
                    'notification_type' => $type,
                    'priority' => 'low',
                    'scheduled_for' => $optimizedTime,
                    'channels' => ['email'], // Promotional typically email-only
                    'template_name' => $type,
                    'template_variables' => $variables,
                    'subject' => $this->generatePromotionalSubject($type, $variables),
                    'message' => $this->generatePromotionalMessage($type, $variables),
                    'respect_quiet_hours' => true,
                    'is_promotional' => true,
                    'requires_consent' => true,
                    'legal_basis' => 'consent',
                    'campaign_id' => $data['campaign_id'] ?? null,
                ]);

                NotificationQueue::createFromReminder($reminder);
                $scheduled[] = $reminder;

            } catch (\Exception $e) {
                Log::error('Failed to schedule promotional notification', [
                    'customer_id' => $customerId,
                    'type' => $type,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Scheduled promotional notifications', [
            'type' => $type,
            'tenant_id' => $tenantId,
            'total_customers' => count($customerIds),
            'scheduled_count' => count($scheduled),
        ]);

        return $scheduled;
    }

    /**
     * Cancel all reminders for a booking
     */
    public function cancelBookingReminders(int $bookingId): int
    {
        $cancelled = Reminder::where('booking_id', $bookingId)
            ->whereIn('status', ['pending', 'scheduled'])
            ->update(['status' => 'cancelled']);

        // Also cancel any queued items
        NotificationQueue::whereHas('reminder', function ($query) use ($bookingId) {
            $query->where('booking_id', $bookingId);
        })->where('status', 'pending')->delete();

        return $cancelled;
    }

    /**
     * Reschedule reminders for a booking (when booking time changes)
     */
    public function rescheduleBookingReminders(Booking $booking): array
    {
        // Cancel existing reminders
        $this->cancelBookingReminders($booking->id);

        // Schedule new reminders
        return $this->scheduleBookingReminders($booking);
    }

    /**
     * Get booking reminder types and their configuration
     */
    protected function getBookingReminderTypes(): array
    {
        return [
            NotificationTemplate::TYPE_BOOKING_CONFIRMATION => [
                'offset_hours' => 0, // Immediate
                'channels' => ['email'],
                'required' => true,
            ],
            NotificationTemplate::TYPE_APPOINTMENT_REMINDER_24H => [
                'offset_hours' => -24, // 24 hours before
                'channels' => ['email'],
                'required' => true,
            ],
            NotificationTemplate::TYPE_APPOINTMENT_REMINDER_2H => [
                'offset_hours' => -2, // 2 hours before
                'channels' => ['sms', 'email'],
                'required' => false,
            ],
            NotificationTemplate::TYPE_CHECK_IN_REMINDER => [
                'offset_hours' => -0.25, // 15 minutes before
                'channels' => ['push', 'sms'],
                'required' => false,
            ],
        ];
    }

    /**
     * Calculate when to send a reminder
     */
    protected function calculateScheduleTime(string $type, Booking $booking, array $config): ?Carbon
    {
        $appointmentTime = Carbon::parse($booking->scheduled_at);
        $tenantSettings = $this->getTenantSettings($booking->tenant_id);

        // Get offset from tenant settings or default config
        $offsetHours = $tenantSettings['reminder_timing'][$type] ??
                      $config['offset_hours'] ?? 0;

        if ($offsetHours === 0) {
            return now(); // Immediate
        }

        return $appointmentTime->addHours($offsetHours);
    }

    /**
     * Determine which channels to use for a reminder
     */
    protected function determineChannels(string $type, Customer $customer, array $config): array
    {
        $preferences = $customer->notificationPreferences ?? null;
        $defaultChannels = $config['channels'] ?? ['email'];

        if (!$preferences) {
            return $defaultChannels;
        }

        $availableChannels = [];

        foreach ($defaultChannels as $channel) {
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

    /**
     * Build template variables for a booking
     */
    protected function buildTemplateVariables(Booking $booking): array
    {
        $customer = $booking->customer;
        $service = $booking->service;
        $location = $booking->location;
        $staff = $booking->assignedStaff;

        $variables = [
            'customer_name' => $customer ? $this->decryptField($customer->name_encrypted) : '',
            'customer_full_name' => $customer ? $this->decryptField($customer->name_encrypted) : '',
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
            'staff_name' => $staff ? $this->decryptField($staff->name_encrypted) : '',
            'booking_notes' => $booking->notes ?? '',
        ];

        // Add action URLs
        $variables = array_merge($variables, $this->generateActionUrls($booking));

        return $variables;
    }

    /**
     * Generate action URLs for booking
     */
    protected function generateActionUrls(Booking $booking): array
    {
        $baseUrl = tenant_url();

        return [
            'view_booking_url' => $baseUrl . '/booking/' . $booking->uuid,
            'reschedule_url' => $baseUrl . '/booking/' . $booking->uuid . '/reschedule',
            'cancel_url' => $baseUrl . '/booking/' . $booking->uuid . '/cancel',
        ];
    }

    /**
     * Safely decrypt encrypted fields
     */
    protected function decryptField(?string $encryptedValue): string
    {
        if (!$encryptedValue) {
            return '';
        }

        try {
            return decrypt($encryptedValue);
        } catch (\Exception $e) {
            Log::warning('Failed to decrypt field', ['error' => $e->getMessage()]);
            return '';
        }
    }

    /**
     * Get tenant notification settings
     */
    protected function getTenantSettings(int $tenantId): array
    {
        // This would typically come from a settings table or cache
        // For now, return defaults
        return [
            'reminder_timing' => [
                NotificationTemplate::TYPE_BOOKING_CONFIRMATION => 0,
                NotificationTemplate::TYPE_APPOINTMENT_REMINDER_24H => -24,
                NotificationTemplate::TYPE_APPOINTMENT_REMINDER_2H => -2,
                NotificationTemplate::TYPE_CHECK_IN_REMINDER => -0.25,
            ],
            'business_hours' => [
                'start' => '08:00',
                'end' => '18:00',
            ],
            'respect_quiet_hours' => true,
            'weekend_notifications' => false,
        ];
    }

    /**
     * Load tenant-specific configuration
     */
    protected function loadTenantConfig(): array
    {
        return [
            'max_retries' => 3,
            'retry_delay_minutes' => 15,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '08:00',
            'max_daily_promotional' => 1,
        ];
    }

    /**
     * Determine if we should schedule a reminder
     */
    protected function shouldScheduleReminder(string $type, Booking $booking, array $settings): bool
    {
        // Always schedule required reminders
        $typeConfig = $this->getBookingReminderTypes()[$type] ?? [];
        if ($typeConfig['required'] ?? false) {
            return true;
        }

        // Check customer preferences
        $preferences = $booking->customer->notificationPreferences ?? null;
        if ($preferences) {
            $typePreferences = $preferences->notification_types[$type] ?? null;
            if ($typePreferences === false) {
                return false;
            }
        }

        // Check if appointment is far enough in the future
        $scheduleTime = $this->calculateScheduleTime($type, $booking, $typeConfig);
        return $scheduleTime && $scheduleTime->isFuture();
    }

    /**
     * Additional helper methods would go here...
     */

    protected function determinePriority(string $type): string
    {
        $highPriority = [
            NotificationTemplate::TYPE_BOOKING_CONFIRMATION,
            NotificationTemplate::TYPE_CANCELLATION_NOTIFICATION,
            NotificationTemplate::TYPE_SCHEDULE_CHANGE,
        ];

        return in_array($type, $highPriority) ? 'high' : 'normal';
    }

    protected function shouldRespectQuietHours(string $type): bool
    {
        $immediateTypes = [
            NotificationTemplate::TYPE_BOOKING_CONFIRMATION,
            NotificationTemplate::TYPE_CANCELLATION_NOTIFICATION,
        ];

        return !in_array($type, $immediateTypes);
    }

    protected function isPromotional(string $type): bool
    {
        $promotionalTypes = [
            NotificationTemplate::TYPE_PROMOTION_OFFER,
            NotificationTemplate::TYPE_LOYALTY_REWARD,
            NotificationTemplate::TYPE_BIRTHDAY_GREETING,
            NotificationTemplate::TYPE_REBOOKING_SUGGESTION,
        ];

        return in_array($type, $promotionalTypes);
    }

    protected function getLegalBasis(string $type): string
    {
        return $this->isPromotional($type) ? 'consent' : 'legitimate_interest';
    }

    protected function getTemplateName(string $type): string
    {
        return $type;
    }

    protected function generateSubject(string $type, array $variables): string
    {
        // This would typically use templates, but for now return basic subjects
        $subjects = [
            NotificationTemplate::TYPE_BOOKING_CONFIRMATION => 'Booking Confirmation - {{service_name}}',
            NotificationTemplate::TYPE_APPOINTMENT_REMINDER_24H => 'Appointment Reminder - Tomorrow at {{appointment_time}}',
            NotificationTemplate::TYPE_APPOINTMENT_REMINDER_2H => 'Appointment Starting Soon',
        ];

        $subject = $subjects[$type] ?? 'Notification from {{business_name}}';

        foreach ($variables as $key => $value) {
            $subject = str_replace('{{' . $key . '}}', $value, $subject);
        }

        return $subject;
    }

    protected function generateMessage(string $type, array $variables): string
    {
        // This would typically use templates
        return "This is a {$type} notification.";
    }

    // Additional methods for staff notifications, promotional notifications, etc.
    // would be implemented here...

    protected function getStaffForNotification(string $type, array $data, int $tenantId)
    {
        // Implementation would depend on the notification type
        return collect([]);
    }

    protected function buildStaffTemplateVariables(string $type, array $data, $staff): array
    {
        return [];
    }

    protected function generateStaffSubject(string $type, array $data): string
    {
        return "Staff notification: {$type}";
    }

    protected function generateStaffMessage(string $type, array $data): string
    {
        return "Staff notification message";
    }

    protected function hasMarketingConsent(Customer $customer): bool
    {
        $preferences = $customer->notificationPreferences ?? null;
        return $preferences && $preferences->marketing_consent_at;
    }

    protected function canSendPromotional(Customer $customer, int $tenantId): bool
    {
        // Check daily limits, etc.
        return true;
    }

    protected function buildPromotionalVariables(Customer $customer, array $data): array
    {
        return array_merge([
            'customer_name' => $this->decryptField($customer->name_encrypted),
            'business_name' => tenant('name') ?? 'Firmafrisør',
        ], $data);
    }

    protected function generatePromotionalSubject(string $type, array $variables): string
    {
        return "Special offer from {{business_name}}";
    }

    protected function generatePromotionalMessage(string $type, array $variables): string
    {
        return "Promotional message";
    }
}