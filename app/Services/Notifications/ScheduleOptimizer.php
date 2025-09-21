<?php

namespace App\Services\Notifications;

use App\Models\Tenant\Customer;
use App\Models\Tenant\NotificationPreferences;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Smart scheduling optimization engine
 * Optimizes notification timing based on customer behavior, preferences, and business rules
 */
class ScheduleOptimizer
{
    protected array $config;
    protected array $businessHours;
    protected array $holidayCalendar;

    public function __construct()
    {
        $this->config = $this->loadOptimizationConfig();
        $this->businessHours = $this->loadBusinessHours();
        $this->holidayCalendar = $this->loadHolidayCalendar();
    }

    /**
     * Optimize schedule time for maximum engagement
     */
    public function optimizeScheduleTime(
        Carbon $scheduledTime,
        string $notificationType,
        Customer $customer,
        int $tenantId
    ): Carbon {
        try {
            // Start with the requested time
            $optimizedTime = $scheduledTime->copy();

            // Apply customer preferences
            $optimizedTime = $this->applyCustomerPreferences($optimizedTime, $customer);

            // Apply quiet hours logic
            $optimizedTime = $this->applyQuietHoursLogic($optimizedTime, $notificationType, $tenantId);

            // Apply business hours constraints
            $optimizedTime = $this->applyBusinessHoursLogic($optimizedTime, $notificationType, $tenantId);

            // Apply weekend/holiday logic
            $optimizedTime = $this->applyHolidayLogic($optimizedTime, $notificationType, $tenantId);

            // Apply delivery time optimization
            $optimizedTime = $this->applyDeliveryTimeOptimization($optimizedTime, $customer, $notificationType);

            // Ensure minimum delay for non-immediate notifications
            $optimizedTime = $this->applyMinimumDelay($optimizedTime, $notificationType);

            Log::debug('Optimized notification schedule time', [
                'original' => $scheduledTime->toISOString(),
                'optimized' => $optimizedTime->toISOString(),
                'customer_id' => $customer->id,
                'type' => $notificationType,
                'delay_minutes' => $scheduledTime->diffInMinutes($optimizedTime),
            ]);

            return $optimizedTime;

        } catch (\Exception $e) {
            Log::warning('Failed to optimize schedule time, using original', [
                'error' => $e->getMessage(),
                'customer_id' => $customer->id,
                'type' => $notificationType,
            ]);

            return $scheduledTime;
        }
    }

    /**
     * Optimize promotional notification timing for maximum open rates
     */
    public function optimizePromotionalTime(
        Carbon $scheduledTime,
        Customer $customer,
        int $tenantId
    ): Carbon {
        $optimizedTime = $scheduledTime->copy();

        // Apply customer engagement patterns
        $optimizedTime = $this->applyEngagementPatterns($optimizedTime, $customer);

        // Apply promotional sending windows
        $optimizedTime = $this->applyPromotionalWindows($optimizedTime, $tenantId);

        // Spread promotional sends to avoid overwhelming
        $optimizedTime = $this->applyPromotionalSpread($optimizedTime, $customer, $tenantId);

        return $optimizedTime;
    }

    /**
     * Apply customer-specific preferences
     */
    protected function applyCustomerPreferences(Carbon $time, Customer $customer): Carbon
    {
        $preferences = $customer->notificationPreferences;

        if (!$preferences) {
            return $time;
        }

        // Apply customer's preferred time window
        if ($preferences->preferred_start_time && $preferences->preferred_end_time) {
            $preferredStart = Carbon::createFromTimeString($preferences->preferred_start_time);
            $preferredEnd = Carbon::createFromTimeString($preferences->preferred_end_time);

            $timeOfDay = $time->format('H:i:s');

            // If the scheduled time is outside preferred window, move it to the start of the window
            if ($timeOfDay < $preferredStart->format('H:i:s') || $timeOfDay > $preferredEnd->format('H:i:s')) {
                // Move to next available time in preference window
                $nextAvailable = $time->copy()->setTime(
                    $preferredStart->hour,
                    $preferredStart->minute,
                    $preferredStart->second
                );

                // If that time has passed today, move to tomorrow
                if ($nextAvailable <= now()) {
                    $nextAvailable->addDay();
                }

                $time = $nextAvailable;
            }
        }

        // Apply timezone preferences
        if ($preferences->timezone) {
            $time = $time->setTimezone($preferences->timezone);
        }

        // Avoid quiet days
        if ($preferences->quiet_days) {
            $quietDays = $preferences->quiet_days;
            while (in_array($time->dayOfWeek, $quietDays)) {
                $time->addDay();
            }
        }

        return $time;
    }

    /**
     * Apply quiet hours logic
     */
    protected function applyQuietHoursLogic(Carbon $time, string $notificationType, int $tenantId): Carbon
    {
        $quietHoursStart = $this->config['quiet_hours_start'] ?? '22:00';
        $quietHoursEnd = $this->config['quiet_hours_end'] ?? '08:00';

        // Some notification types ignore quiet hours
        $ignoreQuietHours = in_array($notificationType, [
            'booking_confirmation',
            'cancellation_notification',
            'emergency_alert',
        ]);

        if ($ignoreQuietHours) {
            return $time;
        }

        $timeOfDay = $time->format('H:i');

        // Check if time falls within quiet hours
        if ($this->isInQuietHours($timeOfDay, $quietHoursStart, $quietHoursEnd)) {
            // Move to the end of quiet hours
            $nextAvailable = $time->copy()->setTimeFromTimeString($quietHoursEnd);

            // If that time has passed today, move to tomorrow
            if ($nextAvailable <= now()) {
                $nextAvailable->addDay();
            }

            $time = $nextAvailable;
        }

        return $time;
    }

    /**
     * Apply business hours logic
     */
    protected function applyBusinessHoursLogic(Carbon $time, string $notificationType, int $tenantId): Carbon
    {
        $businessStart = $this->businessHours['start'] ?? '08:00';
        $businessEnd = $this->businessHours['end'] ?? '18:00';

        // Customer notifications can be sent outside business hours
        $customerNotifications = [
            'booking_confirmation',
            'appointment_reminder_24h',
            'appointment_reminder_2h',
            'follow_up_survey',
        ];

        if (in_array($notificationType, $customerNotifications)) {
            return $time;
        }

        // Staff and business notifications should respect business hours
        $timeOfDay = $time->format('H:i');

        if ($timeOfDay < $businessStart || $timeOfDay > $businessEnd) {
            $nextBusinessDay = $this->getNextBusinessDay($time);
            $time = $nextBusinessDay->setTimeFromTimeString($businessStart);
        }

        return $time;
    }

    /**
     * Apply holiday logic
     */
    protected function applyHolidayLogic(Carbon $time, string $notificationType, int $tenantId): Carbon
    {
        // Skip weekends for business notifications
        $businessNotifications = [
            'daily_schedule_staff',
            'revenue_summary_staff',
            'capacity_warning',
        ];

        if (in_array($notificationType, $businessNotifications) && $time->isWeekend()) {
            $time = $this->getNextBusinessDay($time);
        }

        // Skip holidays
        if ($this->isHoliday($time)) {
            $time = $this->getNextBusinessDay($time);
        }

        return $time;
    }

    /**
     * Apply delivery time optimization based on historical engagement
     */
    protected function applyDeliveryTimeOptimization(Carbon $time, Customer $customer, string $notificationType): Carbon
    {
        // Get customer's historical engagement patterns
        $engagementData = $this->getCustomerEngagementData($customer->id);

        if (!$engagementData) {
            return $time;
        }

        // Find optimal time based on open/click rates
        $optimalHour = $this->getOptimalHourForCustomer($customer->id, $notificationType);

        if ($optimalHour !== null) {
            // Adjust time to optimal hour while maintaining the same day
            $optimizedTime = $time->copy()->setHour($optimalHour)->setMinute(0)->setSecond(0);

            // Make sure we don't move the time to the past
            if ($optimizedTime <= now()) {
                return $time;
            }

            return $optimizedTime;
        }

        return $time;
    }

    /**
     * Apply minimum delay for processing
     */
    protected function applyMinimumDelay(Carbon $time, string $notificationType): Carbon
    {
        $minimumDelays = [
            'booking_confirmation' => 0, // Immediate
            'appointment_reminder_24h' => 5, // 5 minutes to allow for processing
            'appointment_reminder_2h' => 2, // 2 minutes
            'promotional' => 60, // 1 hour minimum for promotional
        ];

        $minimumMinutes = $minimumDelays[$notificationType] ?? 5;

        $minimumTime = now()->addMinutes($minimumMinutes);

        if ($time < $minimumTime) {
            return $minimumTime;
        }

        return $time;
    }

    /**
     * Apply engagement patterns for promotional content
     */
    protected function applyEngagementPatterns(Carbon $time, Customer $customer): Carbon
    {
        // Get customer's best engagement time from historical data
        $bestEngagementHour = $this->getBestEngagementHour($customer->id);

        if ($bestEngagementHour !== null) {
            $optimizedTime = $time->copy()->setHour($bestEngagementHour);

            // Make sure it's in the future
            if ($optimizedTime <= now()) {
                $optimizedTime->addDay();
            }

            return $optimizedTime;
        }

        return $time;
    }

    /**
     * Apply promotional sending windows
     */
    protected function applyPromotionalWindows(Carbon $time, int $tenantId): Carbon
    {
        // Best times for promotional content (general guidelines)
        $promotionalWindows = [
            'tuesday' => ['10:00', '14:00'],
            'wednesday' => ['10:00', '14:00'],
            'thursday' => ['10:00', '14:00'],
        ];

        $dayName = strtolower($time->dayName);

        // If it's not a good promotional day, move to next good day
        if (!isset($promotionalWindows[$dayName])) {
            while (!isset($promotionalWindows[strtolower($time->dayName)])) {
                $time->addDay();
            }
        }

        // Set optimal time for promotional content
        $window = $promotionalWindows[strtolower($time->dayName)];
        $optimalTime = $window[0]; // Use first optimal time

        $time = $time->setTimeFromTimeString($optimalTime);

        return $time;
    }

    /**
     * Apply promotional spread to avoid overwhelming customers
     */
    protected function applyPromotionalSpread(Carbon $time, Customer $customer, int $tenantId): Carbon
    {
        $cacheKey = "promotional_spread:{$tenantId}:{$time->format('Y-m-d-H')}";
        $sentInHour = Cache::get($cacheKey, 0);

        $maxPerHour = $this->config['max_promotional_per_hour'] ?? 100;

        if ($sentInHour >= $maxPerHour) {
            // Spread to next hour
            $time->addHour();
            $time->minute(0)->second(0);
        }

        // Increment counter
        Cache::put($cacheKey, $sentInHour + 1, now()->addDay());

        return $time;
    }

    /**
     * Helper methods
     */

    protected function isInQuietHours(string $timeOfDay, string $start, string $end): bool
    {
        if ($start < $end) {
            // Same day range (e.g., 22:00 - 23:59)
            return $timeOfDay >= $start && $timeOfDay <= $end;
        } else {
            // Overnight range (e.g., 22:00 - 08:00)
            return $timeOfDay >= $start || $timeOfDay <= $end;
        }
    }

    protected function getNextBusinessDay(Carbon $date): Carbon
    {
        $next = $date->copy()->addDay();

        while ($next->isWeekend() || $this->isHoliday($next)) {
            $next->addDay();
        }

        return $next;
    }

    protected function isHoliday(Carbon $date): bool
    {
        $dateString = $date->format('Y-m-d');
        return in_array($dateString, $this->holidayCalendar);
    }

    protected function getCustomerEngagementData(int $customerId): ?array
    {
        return Cache::remember("engagement_data:{$customerId}", 3600, function () use ($customerId) {
            // This would query notification analytics to get engagement patterns
            return null;
        });
    }

    protected function getOptimalHourForCustomer(int $customerId, string $notificationType): ?int
    {
        $cacheKey = "optimal_hour:{$customerId}:{$notificationType}";

        return Cache::remember($cacheKey, 86400, function () use ($customerId, $notificationType) {
            // This would analyze historical data to find the hour with highest engagement
            // For now, return some sensible defaults based on notification type
            switch ($notificationType) {
                case 'appointment_reminder_24h':
                    return 9; // 9 AM
                case 'appointment_reminder_2h':
                    return null; // Don't optimize short-term reminders
                case 'follow_up_survey':
                    return 14; // 2 PM
                case 'promotional':
                    return 10; // 10 AM
                default:
                    return null;
            }
        });
    }

    protected function getBestEngagementHour(int $customerId): ?int
    {
        return Cache::remember("best_engagement:{$customerId}", 86400, function () use ($customerId) {
            // This would analyze when the customer typically opens/clicks emails
            // Default to 10 AM if no data
            return 10;
        });
    }

    protected function loadOptimizationConfig(): array
    {
        return [
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '08:00',
            'max_promotional_per_hour' => 100,
            'engagement_analysis_days' => 90,
            'min_engagement_samples' => 5,
        ];
    }

    protected function loadBusinessHours(): array
    {
        return [
            'start' => '08:00',
            'end' => '18:00',
            'days' => [1, 2, 3, 4, 5], // Monday to Friday
        ];
    }

    protected function loadHolidayCalendar(): array
    {
        // Danish holidays for current year
        $year = now()->year;

        return [
            // Fixed holidays
            "{$year}-01-01", // New Year's Day
            "{$year}-12-25", // Christmas Day
            "{$year}-12-26", // Boxing Day

            // This would typically be loaded from a database or API
            // For now, just include major fixed holidays
        ];
    }

    /**
     * Batch optimization for multiple notifications
     */
    public function batchOptimize(array $notifications): array
    {
        $optimized = [];

        foreach ($notifications as $notification) {
            $optimizedTime = $this->optimizeScheduleTime(
                $notification['scheduled_time'],
                $notification['type'],
                $notification['customer'],
                $notification['tenant_id']
            );

            $optimized[] = array_merge($notification, [
                'optimized_time' => $optimizedTime,
            ]);
        }

        // Apply load balancing across the batch
        return $this->applyLoadBalancing($optimized);
    }

    /**
     * Apply load balancing to spread notifications evenly
     */
    protected function applyLoadBalancing(array $notifications): array
    {
        // Group notifications by hour
        $byHour = [];
        foreach ($notifications as $index => $notification) {
            $hour = $notification['optimized_time']->format('Y-m-d H:00');
            $byHour[$hour][] = ['index' => $index, 'notification' => $notification];
        }

        // Spread out notifications that are concentrated in the same hour
        foreach ($byHour as $hour => $hourNotifications) {
            if (count($hourNotifications) > 10) { // Threshold for spreading
                $this->spreadNotifications($hourNotifications, $notifications);
            }
        }

        return $notifications;
    }

    /**
     * Spread notifications across time to avoid server overload
     */
    protected function spreadNotifications(array $hourNotifications, array &$allNotifications): void
    {
        $intervalMinutes = 60 / count($hourNotifications);

        foreach ($hourNotifications as $i => $item) {
            $index = $item['index'];
            $notification = $item['notification'];

            // Add interval to spread notifications
            $offset = (int)($i * $intervalMinutes);
            $allNotifications[$index]['optimized_time'] = $notification['optimized_time']->copy()->addMinutes($offset);
        }
    }
}