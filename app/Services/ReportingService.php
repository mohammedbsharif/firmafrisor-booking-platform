<?php

namespace App\Services;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Service;
use App\Models\Tenant\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class ReportingService
{
    protected DataExportService $exportService;
    protected AnalyticsService $analyticsService;

    public function __construct(
        DataExportService $exportService,
        AnalyticsService $analyticsService
    ) {
        $this->exportService = $exportService;
        $this->analyticsService = $analyticsService;
    }

    /**
     * Generate executive dashboard data
     */
    public function getExecutiveDashboard(Carbon $startDate = null, Carbon $endDate = null): array
    {
        $startDate = $startDate ?? now()->startOfMonth();
        $endDate = $endDate ?? now()->endOfMonth();

        $cacheKey = "executive_dashboard_{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}";

        return Cache::remember($cacheKey, 300, function () use ($startDate, $endDate) {
            return [
                'kpis' => $this->getKPIs($startDate, $endDate),
                'revenue_analytics' => $this->getRevenueAnalytics($startDate, $endDate),
                'booking_analytics' => $this->getBookingAnalytics($startDate, $endDate),
                'customer_analytics' => $this->getCustomerAnalytics($startDate, $endDate),
                'service_performance' => $this->getServicePerformance($startDate, $endDate),
                'staff_performance' => $this->getStaffPerformance($startDate, $endDate),
                'capacity_utilization' => $this->getCapacityUtilization($startDate, $endDate),
                'trends' => $this->getTrends($startDate, $endDate),
                'alerts' => $this->getAlerts(),
            ];
        });
    }

    /**
     * Get key performance indicators
     */
    public function getKPIs(Carbon $startDate, Carbon $endDate): array
    {
        $currentPeriod = $this->getPeriodBookings($startDate, $endDate);
        $previousPeriod = $this->getPreviousPeriodBookings($startDate, $endDate);

        $currentRevenue = $currentPeriod->sum('total_amount');
        $previousRevenue = $previousPeriod->sum('total_amount');
        $revenueGrowth = $previousRevenue > 0 ? (($currentRevenue - $previousRevenue) / $previousRevenue) * 100 : 0;

        $currentBookings = $currentPeriod->count();
        $previousBookings = $previousPeriod->count();
        $bookingGrowth = $previousBookings > 0 ? (($currentBookings - $previousBookings) / $previousBookings) * 100 : 0;

        $avgBookingValue = $currentBookings > 0 ? $currentRevenue / $currentBookings : 0;
        $previousAvgValue = $previousBookings > 0 ? $previousRevenue / $previousBookings : 0;
        $avgValueGrowth = $previousAvgValue > 0 ? (($avgBookingValue - $previousAvgValue) / $previousAvgValue) * 100 : 0;

        return [
            'total_revenue' => [
                'value' => $currentRevenue,
                'growth' => round($revenueGrowth, 1),
                'formatted' => number_format($currentRevenue, 0) . ' DKK',
            ],
            'total_bookings' => [
                'value' => $currentBookings,
                'growth' => round($bookingGrowth, 1),
                'formatted' => number_format($currentBookings),
            ],
            'avg_booking_value' => [
                'value' => $avgBookingValue,
                'growth' => round($avgValueGrowth, 1),
                'formatted' => number_format($avgBookingValue, 0) . ' DKK',
            ],
            'completion_rate' => [
                'value' => $this->getCompletionRate($currentPeriod),
                'growth' => $this->getCompletionRateGrowth($startDate, $endDate),
                'formatted' => round($this->getCompletionRate($currentPeriod), 1) . '%',
            ],
            'customer_retention' => [
                'value' => $this->getCustomerRetentionRate($startDate, $endDate),
                'growth' => $this->getRetentionRateGrowth($startDate, $endDate),
                'formatted' => round($this->getCustomerRetentionRate($startDate, $endDate), 1) . '%',
            ],
            'capacity_utilization' => [
                'value' => $this->getCurrentCapacityUtilization(),
                'growth' => $this->getCapacityUtilizationGrowth($startDate, $endDate),
                'formatted' => round($this->getCurrentCapacityUtilization(), 1) . '%',
            ],
        ];
    }

    /**
     * Generate comprehensive business intelligence report
     */
    public function generateBusinessIntelligenceReport(
        Carbon $startDate,
        Carbon $endDate,
        array $includeSection = []
    ): array {
        $sections = $includeSection ?: [
            'revenue_analytics',
            'booking_performance',
            'customer_analytics',
            'service_performance',
            'staff_performance',
            'capacity_analysis',
            'cancellation_analysis',
            'marketing_analytics',
        ];

        $report = [
            'metadata' => [
                'generated_at' => now(),
                'period' => [
                    'start' => $startDate->toDateString(),
                    'end' => $endDate->toDateString(),
                    'days' => $startDate->diffInDays($endDate) + 1,
                ],
                'sections' => $sections,
            ],
        ];

        foreach ($sections as $section) {
            $report[$section] = $this->generateReportSection($section, $startDate, $endDate);
        }

        return $report;
    }

    /**
     * Generate operational reports
     */
    public function generateOperationalReport(Carbon $date): array
    {
        return [
            'daily_schedule' => $this->getDailySchedule($date),
            'booking_summary' => $this->getBookingSummary($date),
            'customer_activity' => $this->getCustomerActivity($date),
            'service_utilization' => $this->getServiceUtilization($date),
            'staff_workload' => $this->getStaffWorkload($date),
            'no_shows' => $this->getNoShows($date),
            'cancellations' => $this->getCancellations($date),
            'reminders_sent' => $this->getRemindersSent($date),
            'revenue_breakdown' => $this->getRevenueBreakdown($date),
        ];
    }

    /**
     * Generate custom report based on template
     */
    public function generateCustomReport(array $template, Carbon $startDate, Carbon $endDate): array
    {
        $report = [
            'template' => $template,
            'metadata' => [
                'generated_at' => now(),
                'period' => [
                    'start' => $startDate->toDateString(),
                    'end' => $endDate->toDateString(),
                ],
            ],
            'data' => [],
        ];

        foreach ($template['fields'] as $field) {
            $report['data'][$field['name']] = $this->getCustomFieldData($field, $startDate, $endDate);
        }

        if (isset($template['groupBy'])) {
            $report['data'] = $this->groupReportData($report['data'], $template['groupBy']);
        }

        if (isset($template['charts'])) {
            $report['charts'] = $this->generateReportCharts($template['charts'], $report['data']);
        }

        return $report;
    }

    /**
     * Export report in specified format
     */
    public function exportReport(array $reportData, string $format, array $options = []): string
    {
        return $this->exportService->export($reportData, $format, $options);
    }

    /**
     * Get revenue analytics
     */
    protected function getRevenueAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        return $this->analyticsService->getRevenueAnalytics($startDate, $endDate);
    }

    /**
     * Get booking analytics
     */
    protected function getBookingAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        return $this->analyticsService->getBookingAnalytics($startDate, $endDate);
    }

    /**
     * Get customer analytics
     */
    protected function getCustomerAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        return $this->analyticsService->getCustomerAnalytics($startDate, $endDate);
    }

    /**
     * Get service performance metrics
     */
    protected function getServicePerformance(Carbon $startDate, Carbon $endDate): array
    {
        return $this->analyticsService->getServicePerformance($startDate, $endDate);
    }

    /**
     * Get staff performance metrics
     */
    protected function getStaffPerformance(Carbon $startDate, Carbon $endDate): array
    {
        return $this->analyticsService->getStaffPerformance($startDate, $endDate);
    }

    /**
     * Get capacity utilization metrics
     */
    protected function getCapacityUtilization(Carbon $startDate, Carbon $endDate): array
    {
        return $this->analyticsService->getCapacityUtilization($startDate, $endDate);
    }

    /**
     * Get trend analysis
     */
    protected function getTrends(Carbon $startDate, Carbon $endDate): array
    {
        return $this->analyticsService->getTrends($startDate, $endDate);
    }

    /**
     * Get system alerts and anomalies
     */
    protected function getAlerts(): array
    {
        return $this->analyticsService->getAlerts();
    }

    /**
     * Get bookings for period
     */
    protected function getPeriodBookings(Carbon $startDate, Carbon $endDate): Collection
    {
        return Booking::with(['customer', 'service', 'assignedStaff'])
            ->whereBetween('start_time', [$startDate, $endDate])
            ->get();
    }

    /**
     * Get previous period bookings for comparison
     */
    protected function getPreviousPeriodBookings(Carbon $startDate, Carbon $endDate): Collection
    {
        $periodLength = $startDate->diffInDays($endDate);
        $previousStart = $startDate->copy()->subDays($periodLength + 1);
        $previousEnd = $startDate->copy()->subDays(1);

        return Booking::with(['customer', 'service', 'assignedStaff'])
            ->whereBetween('start_time', [$previousStart, $previousEnd])
            ->get();
    }

    /**
     * Calculate completion rate
     */
    protected function getCompletionRate(Collection $bookings): float
    {
        $total = $bookings->count();
        if ($total === 0) return 0;

        $completed = $bookings->where('status', Booking::STATUS_COMPLETED)->count();
        return ($completed / $total) * 100;
    }

    /**
     * Get completion rate growth
     */
    protected function getCompletionRateGrowth(Carbon $startDate, Carbon $endDate): float
    {
        $currentRate = $this->getCompletionRate($this->getPeriodBookings($startDate, $endDate));
        $previousRate = $this->getCompletionRate($this->getPreviousPeriodBookings($startDate, $endDate));

        return $previousRate > 0 ? (($currentRate - $previousRate) / $previousRate) * 100 : 0;
    }

    /**
     * Get customer retention rate
     */
    protected function getCustomerRetentionRate(Carbon $startDate, Carbon $endDate): float
    {
        $perioStartBookings = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->distinct('customer_id')
            ->pluck('customer_id');

        $previousPeriodEnd = $startDate->copy()->subDays(1);
        $previousPeriodStart = $previousPeriodEnd->copy()->subDays($startDate->diffInDays($endDate));

        $previousPeriodCustomers = Booking::whereBetween('start_time', [$previousPeriodStart, $previousPeriodEnd])
            ->distinct('customer_id')
            ->pluck('customer_id');

        $returningCustomers = $perioStartBookings->intersect($previousPeriodCustomers)->count();
        $previousTotal = $previousPeriodCustomers->count();

        return $previousTotal > 0 ? ($returningCustomers / $previousTotal) * 100 : 0;
    }

    /**
     * Get retention rate growth
     */
    protected function getRetentionRateGrowth(Carbon $startDate, Carbon $endDate): float
    {
        $currentRate = $this->getCustomerRetentionRate($startDate, $endDate);

        $periodLength = $startDate->diffInDays($endDate);
        $previousStart = $startDate->copy()->subDays($periodLength + 1);
        $previousEnd = $startDate->copy()->subDays(1);

        $previousRate = $this->getCustomerRetentionRate($previousStart, $previousEnd);

        return $previousRate > 0 ? (($currentRate - $previousRate) / $previousRate) * 100 : 0;
    }

    /**
     * Get current capacity utilization
     */
    protected function getCurrentCapacityUtilization(): float
    {
        // This would need actual capacity data - simplified calculation
        $today = now()->startOfDay();
        $todayBookings = Booking::whereDate('start_time', $today)
            ->where('status', '!=', Booking::STATUS_CANCELLED)
            ->sum('duration_minutes');

        // Assuming 8 hours per day capacity per staff member
        $staffCount = User::where('role', 'staff')->count();
        $totalCapacity = $staffCount * 8 * 60; // 8 hours in minutes

        return $totalCapacity > 0 ? ($todayBookings / $totalCapacity) * 100 : 0;
    }

    /**
     * Get capacity utilization growth
     */
    protected function getCapacityUtilizationGrowth(Carbon $startDate, Carbon $endDate): float
    {
        // Simplified calculation - would need historical capacity data
        return 0;
    }

    /**
     * Generate report section
     */
    protected function generateReportSection(string $section, Carbon $startDate, Carbon $endDate): array
    {
        return match ($section) {
            'revenue_analytics' => $this->getRevenueAnalytics($startDate, $endDate),
            'booking_performance' => $this->getBookingPerformance($startDate, $endDate),
            'customer_analytics' => $this->getCustomerAnalytics($startDate, $endDate),
            'service_performance' => $this->getServicePerformance($startDate, $endDate),
            'staff_performance' => $this->getStaffPerformance($startDate, $endDate),
            'capacity_analysis' => $this->getCapacityUtilization($startDate, $endDate),
            'cancellation_analysis' => $this->getCancellationAnalysis($startDate, $endDate),
            'marketing_analytics' => $this->getMarketingAnalytics($startDate, $endDate),
            default => [],
        };
    }

    /**
     * Get booking performance metrics
     */
    protected function getBookingPerformance(Carbon $startDate, Carbon $endDate): array
    {
        $bookings = $this->getPeriodBookings($startDate, $endDate);

        return [
            'total_bookings' => $bookings->count(),
            'confirmed_bookings' => $bookings->where('status', Booking::STATUS_CONFIRMED)->count(),
            'completed_bookings' => $bookings->where('status', Booking::STATUS_COMPLETED)->count(),
            'cancelled_bookings' => $bookings->where('status', Booking::STATUS_CANCELLED)->count(),
            'no_show_bookings' => $bookings->where('status', Booking::STATUS_NO_SHOW)->count(),
            'completion_rate' => $this->getCompletionRate($bookings),
            'cancellation_rate' => $this->getCancellationRate($bookings),
            'no_show_rate' => $this->getNoShowRate($bookings),
            'avg_booking_value' => $bookings->avg('total_amount'),
            'booking_source_breakdown' => $this->getBookingSourceBreakdown($bookings),
            'daily_booking_counts' => $this->getDailyBookingCounts($startDate, $endDate),
        ];
    }

    /**
     * Get cancellation analysis
     */
    protected function getCancellationAnalysis(Carbon $startDate, Carbon $endDate): array
    {
        $cancelledBookings = Booking::whereBetween('cancelled_at', [$startDate, $endDate])
            ->with(['customer', 'service'])
            ->get();

        return [
            'total_cancellations' => $cancelledBookings->count(),
            'cancellation_reasons' => $cancelledBookings->groupBy('cancellation_reason')
                ->map->count()
                ->sortDesc(),
            'cancellation_patterns' => $this->getCancellationPatterns($cancelledBookings),
            'revenue_impact' => $cancelledBookings->sum('total_amount'),
            'time_to_cancellation' => $this->getAverageCancellationTime($cancelledBookings),
            'service_cancellation_rates' => $this->getServiceCancellationRates($startDate, $endDate),
        ];
    }

    /**
     * Get marketing analytics
     */
    protected function getMarketingAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        $bookings = $this->getPeriodBookings($startDate, $endDate);

        return [
            'utm_source_performance' => $bookings->groupBy('utm_source')
                ->map(function ($group) {
                    return [
                        'bookings' => $group->count(),
                        'revenue' => $group->sum('total_amount'),
                        'avg_value' => $group->avg('total_amount'),
                    ];
                }),
            'utm_campaign_performance' => $bookings->groupBy('utm_campaign')
                ->map(function ($group) {
                    return [
                        'bookings' => $group->count(),
                        'revenue' => $group->sum('total_amount'),
                        'conversion_rate' => $this->calculateConversionRate($group),
                    ];
                }),
            'first_visit_conversions' => $bookings->where('is_first_visit', true)->count(),
            'referral_effectiveness' => $this->getReferralEffectiveness($startDate, $endDate),
        ];
    }

    /**
     * Get cancellation rate
     */
    protected function getCancellationRate(Collection $bookings): float
    {
        $total = $bookings->count();
        if ($total === 0) return 0;

        $cancelled = $bookings->where('status', Booking::STATUS_CANCELLED)->count();
        return ($cancelled / $total) * 100;
    }

    /**
     * Get no-show rate
     */
    protected function getNoShowRate(Collection $bookings): float
    {
        $total = $bookings->count();
        if ($total === 0) return 0;

        $noShows = $bookings->where('status', Booking::STATUS_NO_SHOW)->count();
        return ($noShows / $total) * 100;
    }

    /**
     * Get booking source breakdown
     */
    protected function getBookingSourceBreakdown(Collection $bookings): array
    {
        return $bookings->groupBy('booking_source')
            ->map->count()
            ->toArray();
    }

    /**
     * Get daily booking counts
     */
    protected function getDailyBookingCounts(Carbon $startDate, Carbon $endDate): array
    {
        $period = CarbonPeriod::create($startDate, $endDate);
        $counts = [];

        foreach ($period as $date) {
            $counts[$date->toDateString()] = Booking::whereDate('start_time', $date)->count();
        }

        return $counts;
    }

    /**
     * Additional helper methods would continue here...
     */
    protected function getCancellationPatterns(Collection $bookings): array
    {
        return [
            'by_day_of_week' => $bookings->groupBy(function ($booking) {
                return $booking->cancelled_at->dayOfWeek;
            })->map->count(),
            'by_hour' => $bookings->groupBy(function ($booking) {
                return $booking->cancelled_at->hour;
            })->map->count(),
            'by_advance_notice' => $bookings->groupBy(function ($booking) {
                $hours = $booking->cancelled_at->diffInHours($booking->start_time);
                if ($hours < 24) return 'less_than_24h';
                if ($hours < 48) return '24_48h';
                if ($hours < 168) return '2_7_days';
                return 'more_than_week';
            })->map->count(),
        ];
    }

    protected function getAverageCancellationTime(Collection $bookings): array
    {
        $times = $bookings->map(function ($booking) {
            return $booking->cancelled_at->diffInHours($booking->start_time);
        });

        return [
            'average_hours' => $times->avg(),
            'median_hours' => $times->median(),
            'min_hours' => $times->min(),
            'max_hours' => $times->max(),
        ];
    }

    protected function getServiceCancellationRates(Carbon $startDate, Carbon $endDate): array
    {
        return Service::withCount([
            'bookings as total_bookings' => function ($query) use ($startDate, $endDate) {
                $query->whereBetween('start_time', [$startDate, $endDate]);
            },
            'bookings as cancelled_bookings' => function ($query) use ($startDate, $endDate) {
                $query->whereBetween('start_time', [$startDate, $endDate])
                      ->where('status', Booking::STATUS_CANCELLED);
            }
        ])
        ->get()
        ->map(function ($service) {
            $rate = $service->total_bookings > 0
                ? ($service->cancelled_bookings / $service->total_bookings) * 100
                : 0;

            return [
                'service_name' => $service->name,
                'total_bookings' => $service->total_bookings,
                'cancelled_bookings' => $service->cancelled_bookings,
                'cancellation_rate' => round($rate, 2),
            ];
        })
        ->sortByDesc('cancellation_rate')
        ->values()
        ->toArray();
    }

    protected function calculateConversionRate(Collection $bookings): float
    {
        // This would need tracking of inquiries/visits vs bookings
        // Simplified calculation for now
        return 0;
    }

    protected function getReferralEffectiveness(Carbon $startDate, Carbon $endDate): array
    {
        return Customer::whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('referral_source')
            ->selectRaw('referral_source, count(*) as count, avg(total_spent) as avg_value')
            ->get()
            ->toArray();
    }

    protected function getCustomFieldData(array $field, Carbon $startDate, Carbon $endDate): mixed
    {
        // Implementation for custom field data extraction
        return [];
    }

    protected function groupReportData(array $data, array $groupBy): array
    {
        // Implementation for grouping report data
        return $data;
    }

    protected function generateReportCharts(array $chartConfigs, array $data): array
    {
        // Implementation for chart generation
        return [];
    }

    // Additional operational report methods
    protected function getDailySchedule(Carbon $date): array
    {
        return Booking::with(['customer', 'service', 'assignedStaff'])
            ->whereDate('start_time', $date)
            ->orderBy('start_time')
            ->get()
            ->map(function ($booking) {
                return [
                    'time' => $booking->start_time->format('H:i'),
                    'customer_name' => $booking->customer->full_name,
                    'service_name' => $booking->service->name,
                    'staff_name' => $booking->assignedStaff->name,
                    'duration' => $booking->duration_minutes,
                    'status' => $booking->status,
                    'amount' => $booking->total_amount,
                ];
            })
            ->toArray();
    }

    protected function getBookingSummary(Carbon $date): array
    {
        $bookings = Booking::whereDate('start_time', $date)->get();

        return [
            'total' => $bookings->count(),
            'confirmed' => $bookings->where('status', Booking::STATUS_CONFIRMED)->count(),
            'completed' => $bookings->where('status', Booking::STATUS_COMPLETED)->count(),
            'cancelled' => $bookings->where('status', Booking::STATUS_CANCELLED)->count(),
            'no_show' => $bookings->where('status', Booking::STATUS_NO_SHOW)->count(),
            'total_revenue' => $bookings->sum('total_amount'),
            'avg_booking_value' => $bookings->avg('total_amount'),
        ];
    }

    protected function getCustomerActivity(Carbon $date): array
    {
        return [
            'new_customers' => Customer::whereDate('created_at', $date)->count(),
            'returning_customers' => Booking::whereDate('start_time', $date)
                ->whereHas('customer', function ($query) use ($date) {
                    $query->where('created_at', '<', $date->startOfDay());
                })
                ->distinct('customer_id')
                ->count(),
            'vip_bookings' => Booking::whereDate('start_time', $date)
                ->where('vip_treatment', true)
                ->count(),
        ];
    }

    protected function getServiceUtilization(Carbon $date): array
    {
        return Service::withCount([
            'bookings as daily_bookings' => function ($query) use ($date) {
                $query->whereDate('start_time', $date);
            }
        ])
        ->orderByDesc('daily_bookings')
        ->get()
        ->map(function ($service) {
            return [
                'service_name' => $service->name,
                'bookings' => $service->daily_bookings,
                'duration_total' => $service->daily_bookings * $service->duration_minutes,
            ];
        })
        ->toArray();
    }

    protected function getStaffWorkload(Carbon $date): array
    {
        return User::where('role', 'staff')
            ->withCount([
                'assignedBookings as daily_bookings' => function ($query) use ($date) {
                    $query->whereDate('start_time', $date);
                }
            ])
            ->get()
            ->map(function ($staff) use ($date) {
                $bookings = Booking::where('assigned_staff_id', $staff->id)
                    ->whereDate('start_time', $date)
                    ->get();

                return [
                    'staff_name' => $staff->name,
                    'bookings' => $bookings->count(),
                    'total_minutes' => $bookings->sum('duration_minutes'),
                    'revenue' => $bookings->sum('total_amount'),
                ];
            })
            ->toArray();
    }

    protected function getNoShows(Carbon $date): array
    {
        return Booking::with(['customer', 'service'])
            ->whereDate('start_time', $date)
            ->where('status', Booking::STATUS_NO_SHOW)
            ->get()
            ->map(function ($booking) {
                return [
                    'customer_name' => $booking->customer->full_name,
                    'service_name' => $booking->service->name,
                    'time' => $booking->start_time->format('H:i'),
                    'lost_revenue' => $booking->total_amount,
                ];
            })
            ->toArray();
    }

    protected function getCancellations(Carbon $date): array
    {
        return Booking::with(['customer', 'service'])
            ->whereDate('cancelled_at', $date)
            ->get()
            ->map(function ($booking) {
                return [
                    'customer_name' => $booking->customer->full_name,
                    'service_name' => $booking->service->name,
                    'cancelled_at' => $booking->cancelled_at->format('H:i'),
                    'reason' => $booking->cancellation_reason,
                    'lost_revenue' => $booking->total_amount,
                ];
            })
            ->toArray();
    }

    protected function getRemindersSent(Carbon $date): array
    {
        // This would integrate with the reminder system
        return [
            'email_reminders' => 0,
            'sms_reminders' => 0,
            'app_notifications' => 0,
        ];
    }

    protected function getRevenueBreakdown(Carbon $date): array
    {
        $bookings = Booking::with('service')
            ->whereDate('start_time', $date)
            ->where('status', Booking::STATUS_COMPLETED)
            ->get();

        return [
            'by_service' => $bookings->groupBy('service.name')
                ->map(function ($group) {
                    return [
                        'bookings' => $group->count(),
                        'revenue' => $group->sum('total_amount'),
                    ];
                }),
            'by_payment_method' => $bookings->groupBy('payment_method')
                ->map(function ($group) {
                    return [
                        'bookings' => $group->count(),
                        'revenue' => $group->sum('total_amount'),
                    ];
                }),
            'total_revenue' => $bookings->sum('total_amount'),
            'avg_transaction' => $bookings->avg('total_amount'),
        ];
    }
}