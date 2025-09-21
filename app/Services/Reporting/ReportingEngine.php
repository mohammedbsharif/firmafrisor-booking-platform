<?php

namespace App\Services\Reporting;

use App\Models\Tenant\Booking;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Service;
use App\Models\Tenant\User;
use App\Models\Tenant\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ReportingEngine
{
    protected DataExportService $exportService;
    protected AnalyticsService $analyticsService;
    protected VisualizationService $visualizationService;

    public function __construct(
        DataExportService $exportService,
        AnalyticsService $analyticsService,
        VisualizationService $visualizationService
    ) {
        $this->exportService = $exportService;
        $this->analyticsService = $analyticsService;
        $this->visualizationService = $visualizationService;
    }

    /**
     * Generate executive dashboard data
     */
    public function getExecutiveDashboard(array $dateRange = null): array
    {
        $cacheKey = 'exec_dashboard_' . ($dateRange ? implode('_', $dateRange) : 'default');

        return Cache::remember($cacheKey, 300, function () use ($dateRange) {
            $startDate = $dateRange[0] ?? now()->startOfMonth();
            $endDate = $dateRange[1] ?? now()->endOfMonth();

            return [
                'overview' => $this->getOverviewMetrics($startDate, $endDate),
                'revenue_trends' => $this->getRevenueTrends($startDate, $endDate),
                'booking_trends' => $this->getBookingTrends($startDate, $endDate),
                'capacity_metrics' => $this->getCapacityMetrics($startDate, $endDate),
                'customer_metrics' => $this->getCustomerMetrics($startDate, $endDate),
                'staff_performance' => $this->getStaffPerformance($startDate, $endDate),
                'alerts' => $this->getBusinessAlerts($startDate, $endDate)
            ];
        });
    }

    /**
     * Get overview metrics for dashboard
     */
    protected function getOverviewMetrics($startDate, $endDate): array
    {
        $currentPeriod = $this->getPeriodMetrics($startDate, $endDate);
        $previousPeriod = $this->getPreviousPeriodMetrics($startDate, $endDate);

        return [
            'total_revenue' => [
                'value' => $currentPeriod['revenue'],
                'change' => $this->calculatePercentageChange($currentPeriod['revenue'], $previousPeriod['revenue']),
                'formatted' => number_format($currentPeriod['revenue'], 0) . ' DKK'
            ],
            'total_bookings' => [
                'value' => $currentPeriod['bookings'],
                'change' => $this->calculatePercentageChange($currentPeriod['bookings'], $previousPeriod['bookings']),
                'formatted' => number_format($currentPeriod['bookings'])
            ],
            'conversion_rate' => [
                'value' => $currentPeriod['conversion_rate'],
                'change' => $currentPeriod['conversion_rate'] - $previousPeriod['conversion_rate'],
                'formatted' => number_format($currentPeriod['conversion_rate'], 1) . '%'
            ],
            'average_booking_value' => [
                'value' => $currentPeriod['avg_booking_value'],
                'change' => $this->calculatePercentageChange($currentPeriod['avg_booking_value'], $previousPeriod['avg_booking_value']),
                'formatted' => number_format($currentPeriod['avg_booking_value'], 0) . ' DKK'
            ],
            'capacity_utilization' => [
                'value' => $currentPeriod['capacity_utilization'],
                'change' => $currentPeriod['capacity_utilization'] - $previousPeriod['capacity_utilization'],
                'formatted' => number_format($currentPeriod['capacity_utilization'], 1) . '%'
            ],
            'cancellation_rate' => [
                'value' => $currentPeriod['cancellation_rate'],
                'change' => $currentPeriod['cancellation_rate'] - $previousPeriod['cancellation_rate'],
                'formatted' => number_format($currentPeriod['cancellation_rate'], 1) . '%'
            ]
        ];
    }

    /**
     * Get metrics for a specific period
     */
    protected function getPeriodMetrics($startDate, $endDate): array
    {
        $bookings = Booking::whereBetween('start_time', [$startDate, $endDate]);

        $totalBookings = $bookings->count();
        $completedBookings = $bookings->where('status', Booking::STATUS_COMPLETED)->count();
        $cancelledBookings = $bookings->where('status', Booking::STATUS_CANCELLED)->count();
        $totalRevenue = $bookings->where('status', Booking::STATUS_COMPLETED)->sum('total_amount');

        return [
            'revenue' => $totalRevenue,
            'bookings' => $totalBookings,
            'completed_bookings' => $completedBookings,
            'cancelled_bookings' => $cancelledBookings,
            'conversion_rate' => $totalBookings > 0 ? ($completedBookings / $totalBookings) * 100 : 0,
            'cancellation_rate' => $totalBookings > 0 ? ($cancelledBookings / $totalBookings) * 100 : 0,
            'avg_booking_value' => $completedBookings > 0 ? $totalRevenue / $completedBookings : 0,
            'capacity_utilization' => $this->calculateCapacityUtilization($startDate, $endDate)
        ];
    }

    /**
     * Get previous period metrics for comparison
     */
    protected function getPreviousPeriodMetrics($startDate, $endDate): array
    {
        $periodLength = $startDate->diffInDays($endDate);
        $previousStart = $startDate->copy()->subDays($periodLength + 1);
        $previousEnd = $startDate->copy()->subDay();

        return $this->getPeriodMetrics($previousStart, $previousEnd);
    }

    /**
     * Calculate percentage change between two values
     */
    protected function calculatePercentageChange($current, $previous): float
    {
        if ($previous == 0) {
            return $current > 0 ? 100 : 0;
        }

        return (($current - $previous) / $previous) * 100;
    }

    /**
     * Calculate capacity utilization
     */
    protected function calculateCapacityUtilization($startDate, $endDate): float
    {
        // Calculate total available booking slots vs booked slots
        $totalSlots = $this->calculateTotalAvailableSlots($startDate, $endDate);
        $bookedSlots = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereNotIn('status', [Booking::STATUS_CANCELLED])
            ->count();

        return $totalSlots > 0 ? ($bookedSlots / $totalSlots) * 100 : 0;
    }

    /**
     * Calculate total available booking slots for period
     */
    protected function calculateTotalAvailableSlots($startDate, $endDate): int
    {
        // This would integrate with the availability engine
        // For now, estimate based on staff working hours
        $workingDaysInPeriod = $this->getWorkingDaysInPeriod($startDate, $endDate);
        $averageStaffCount = User::where('is_active', true)->count();
        $averageSlotsPerDayPerStaff = 8; // 8-hour workday with 1-hour slots

        return $workingDaysInPeriod * $averageStaffCount * $averageSlotsPerDayPerStaff;
    }

    /**
     * Get working days in period (excluding weekends and holidays)
     */
    protected function getWorkingDaysInPeriod($startDate, $endDate): int
    {
        $period = CarbonPeriod::create($startDate, $endDate);
        $workingDays = 0;

        foreach ($period as $date) {
            if (!$date->isWeekend()) {
                $workingDays++;
            }
        }

        return $workingDays;
    }

    /**
     * Get revenue trends data
     */
    protected function getRevenueTrends($startDate, $endDate): array
    {
        $dailyRevenue = Booking::select(
                DB::raw('DATE(start_time) as date'),
                DB::raw('SUM(total_amount) as revenue'),
                DB::raw('COUNT(*) as bookings')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->where('status', Booking::STATUS_COMPLETED)
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return [
            'daily_revenue' => $dailyRevenue->map(function ($item) {
                return [
                    'date' => $item->date,
                    'revenue' => $item->revenue,
                    'bookings' => $item->bookings,
                    'avg_value' => $item->bookings > 0 ? $item->revenue / $item->bookings : 0
                ];
            })->toArray(),
            'revenue_by_service' => $this->getRevenueByService($startDate, $endDate),
            'revenue_by_location' => $this->getRevenueByLocation($startDate, $endDate),
            'revenue_by_source' => $this->getRevenueBySource($startDate, $endDate)
        ];
    }

    /**
     * Get revenue breakdown by service
     */
    protected function getRevenueByService($startDate, $endDate): array
    {
        return Booking::select(
                'services.name',
                DB::raw('SUM(bookings.total_amount) as revenue'),
                DB::raw('COUNT(*) as bookings'),
                DB::raw('AVG(bookings.total_amount) as avg_value')
            )
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('bookings.status', Booking::STATUS_COMPLETED)
            ->groupBy('services.id', 'services.name')
            ->orderBy('revenue', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get revenue breakdown by location
     */
    protected function getRevenueByLocation($startDate, $endDate): array
    {
        return Booking::select(
                'locations.name',
                DB::raw('SUM(bookings.total_amount) as revenue'),
                DB::raw('COUNT(*) as bookings')
            )
            ->join('locations', 'bookings.location_id', '=', 'locations.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('bookings.status', Booking::STATUS_COMPLETED)
            ->groupBy('locations.id', 'locations.name')
            ->orderBy('revenue', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get revenue breakdown by booking source
     */
    protected function getRevenueBySource($startDate, $endDate): array
    {
        return Booking::select(
                'booking_source',
                DB::raw('SUM(total_amount) as revenue'),
                DB::raw('COUNT(*) as bookings')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->where('status', Booking::STATUS_COMPLETED)
            ->groupBy('booking_source')
            ->orderBy('revenue', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get booking trends data
     */
    protected function getBookingTrends($startDate, $endDate): array
    {
        return [
            'hourly_distribution' => $this->getHourlyBookingDistribution($startDate, $endDate),
            'daily_patterns' => $this->getDailyBookingPatterns($startDate, $endDate),
            'status_breakdown' => $this->getBookingStatusBreakdown($startDate, $endDate),
            'source_analysis' => $this->getBookingSourceAnalysis($startDate, $endDate),
            'advance_booking_analysis' => $this->getAdvanceBookingAnalysis($startDate, $endDate)
        ];
    }

    /**
     * Get hourly booking distribution
     */
    protected function getHourlyBookingDistribution($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('HOUR(start_time) as hour'),
                DB::raw('COUNT(*) as bookings'),
                DB::raw('AVG(total_amount) as avg_value')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->toArray();
    }

    /**
     * Get daily booking patterns
     */
    protected function getDailyBookingPatterns($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('DAYOFWEEK(start_time) as day_of_week'),
                DB::raw('COUNT(*) as bookings'),
                DB::raw('SUM(total_amount) as revenue')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->where('status', Booking::STATUS_COMPLETED)
            ->groupBy('day_of_week')
            ->orderBy('day_of_week')
            ->get()
            ->toArray();
    }

    /**
     * Get booking status breakdown
     */
    protected function getBookingStatusBreakdown($startDate, $endDate): array
    {
        return Booking::select(
                'status',
                DB::raw('COUNT(*) as count'),
                DB::raw('COUNT(*) * 100.0 / (SELECT COUNT(*) FROM bookings WHERE start_time BETWEEN ? AND ?) as percentage')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->setBindings([$startDate, $endDate, $startDate, $endDate])
            ->groupBy('status')
            ->get()
            ->toArray();
    }

    /**
     * Get booking source analysis
     */
    protected function getBookingSourceAnalysis($startDate, $endDate): array
    {
        return Booking::select(
                'booking_source',
                DB::raw('COUNT(*) as bookings'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END) as cancelled'),
                DB::raw('AVG(total_amount) as avg_value')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('booking_source')
            ->get()
            ->toArray();
    }

    /**
     * Get advance booking analysis
     */
    protected function getAdvanceBookingAnalysis($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('DATEDIFF(start_time, created_at) as days_advance'),
                DB::raw('COUNT(*) as bookings')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('days_advance')
            ->orderBy('days_advance')
            ->get()
            ->toArray();
    }

    /**
     * Get capacity metrics
     */
    protected function getCapacityMetrics($startDate, $endDate): array
    {
        return [
            'utilization_by_hour' => $this->getCapacityUtilizationByHour($startDate, $endDate),
            'utilization_by_day' => $this->getCapacityUtilizationByDay($startDate, $endDate),
            'utilization_by_staff' => $this->getCapacityUtilizationByStaff($startDate, $endDate),
            'peak_times' => $this->getPeakTimes($startDate, $endDate),
            'underutilized_slots' => $this->getUnderutilizedSlots($startDate, $endDate)
        ];
    }

    /**
     * Get capacity utilization by hour
     */
    protected function getCapacityUtilizationByHour($startDate, $endDate): array
    {
        // This would integrate with availability engine for accurate slot calculation
        return Booking::select(
                DB::raw('HOUR(start_time) as hour'),
                DB::raw('COUNT(*) as booked_slots'),
                DB::raw('10 as available_slots'), // Placeholder - would be calculated dynamically
                DB::raw('COUNT(*) / 10.0 * 100 as utilization_rate')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereNotIn('status', [Booking::STATUS_CANCELLED])
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->toArray();
    }

    /**
     * Get capacity utilization by day of week
     */
    protected function getCapacityUtilizationByDay($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('DAYOFWEEK(start_time) as day_of_week'),
                DB::raw('COUNT(*) as booked_slots'),
                DB::raw('70 as available_slots'), // Placeholder - would be calculated dynamically
                DB::raw('COUNT(*) / 70.0 * 100 as utilization_rate')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereNotIn('status', [Booking::STATUS_CANCELLED])
            ->groupBy('day_of_week')
            ->orderBy('day_of_week')
            ->get()
            ->toArray();
    }

    /**
     * Get capacity utilization by staff
     */
    protected function getCapacityUtilizationByStaff($startDate, $endDate): array
    {
        return Booking::select(
                'users.name',
                DB::raw('COUNT(*) as booked_slots'),
                DB::raw('40 as available_slots'), // Placeholder - would be calculated from availability rules
                DB::raw('COUNT(*) / 40.0 * 100 as utilization_rate'),
                DB::raw('SUM(total_amount) as revenue')
            )
            ->join('users', 'bookings.assigned_staff_id', '=', 'users.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->whereNotIn('bookings.status', [Booking::STATUS_CANCELLED])
            ->groupBy('users.id', 'users.name')
            ->orderBy('utilization_rate', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get peak times analysis
     */
    protected function getPeakTimes($startDate, $endDate): array
    {
        $hourlyData = $this->getHourlyBookingDistribution($startDate, $endDate);
        $dailyData = $this->getDailyBookingPatterns($startDate, $endDate);

        return [
            'peak_hour' => collect($hourlyData)->sortByDesc('bookings')->first(),
            'peak_day' => collect($dailyData)->sortByDesc('bookings')->first(),
            'busiest_periods' => $this->getBusiestPeriods($startDate, $endDate)
        ];
    }

    /**
     * Get busiest periods
     */
    protected function getBusiestPeriods($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('DATE(start_time) as date'),
                DB::raw('HOUR(start_time) as hour'),
                DB::raw('COUNT(*) as bookings')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('date', 'hour')
            ->orderBy('bookings', 'desc')
            ->limit(10)
            ->get()
            ->toArray();
    }

    /**
     * Get underutilized slots
     */
    protected function getUnderutilizedSlots($startDate, $endDate): array
    {
        // This would integrate with availability engine to find available but unbooked slots
        return [
            'empty_time_slots' => $this->getEmptyTimeSlots($startDate, $endDate),
            'low_demand_periods' => $this->getLowDemandPeriods($startDate, $endDate)
        ];
    }

    /**
     * Get empty time slots
     */
    protected function getEmptyTimeSlots($startDate, $endDate): array
    {
        // Placeholder implementation - would integrate with availability engine
        return [];
    }

    /**
     * Get low demand periods
     */
    protected function getLowDemandPeriods($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('DAYOFWEEK(start_time) as day_of_week'),
                DB::raw('HOUR(start_time) as hour'),
                DB::raw('COUNT(*) as bookings')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('day_of_week', 'hour')
            ->having('bookings', '<', 2) // Less than 2 bookings considered low demand
            ->orderBy('bookings')
            ->get()
            ->toArray();
    }

    /**
     * Get customer metrics
     */
    protected function getCustomerMetrics($startDate, $endDate): array
    {
        return [
            'acquisition' => $this->getCustomerAcquisition($startDate, $endDate),
            'retention' => $this->getCustomerRetention($startDate, $endDate),
            'lifetime_value' => $this->getCustomerLifetimeValue($startDate, $endDate),
            'demographics' => $this->getCustomerDemographics($startDate, $endDate),
            'behavior_patterns' => $this->getCustomerBehaviorPatterns($startDate, $endDate)
        ];
    }

    /**
     * Get customer acquisition metrics
     */
    protected function getCustomerAcquisition($startDate, $endDate): array
    {
        $newCustomers = Customer::whereBetween('created_at', [$startDate, $endDate])->count();
        $returningCustomers = Booking::select('customer_id')
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereExists(function ($query) use ($startDate) {
                $query->select(DB::raw(1))
                    ->from('bookings as b2')
                    ->whereColumn('b2.customer_id', 'bookings.customer_id')
                    ->where('b2.start_time', '<', $startDate);
            })
            ->distinct()
            ->count();

        return [
            'new_customers' => $newCustomers,
            'returning_customers' => $returningCustomers,
            'acquisition_rate' => $newCustomers + $returningCustomers > 0 ?
                ($newCustomers / ($newCustomers + $returningCustomers)) * 100 : 0,
            'customer_sources' => $this->getCustomerSources($startDate, $endDate)
        ];
    }

    /**
     * Get customer sources
     */
    protected function getCustomerSources($startDate, $endDate): array
    {
        return Booking::select(
                'booking_source',
                DB::raw('COUNT(DISTINCT customer_id) as customers')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('booking_source')
            ->orderBy('customers', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get customer retention metrics
     */
    protected function getCustomerRetention($startDate, $endDate): array
    {
        // Implementation for customer retention analysis
        return [
            'repeat_customer_rate' => $this->getRepeatCustomerRate($startDate, $endDate),
            'retention_by_cohort' => $this->getRetentionByCohort($startDate, $endDate),
            'churn_analysis' => $this->getChurnAnalysis($startDate, $endDate)
        ];
    }

    /**
     * Get repeat customer rate
     */
    protected function getRepeatCustomerRate($startDate, $endDate): float
    {
        $totalCustomers = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->distinct('customer_id')
            ->count();

        $repeatCustomers = Booking::select('customer_id')
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('customer_id')
            ->having(DB::raw('COUNT(*)'), '>', 1)
            ->count();

        return $totalCustomers > 0 ? ($repeatCustomers / $totalCustomers) * 100 : 0;
    }

    /**
     * Get retention by cohort
     */
    protected function getRetentionByCohort($startDate, $endDate): array
    {
        // Cohort analysis implementation
        return [];
    }

    /**
     * Get churn analysis
     */
    protected function getChurnAnalysis($startDate, $endDate): array
    {
        // Customer churn analysis implementation
        return [];
    }

    /**
     * Get customer lifetime value
     */
    protected function getCustomerLifetimeValue($startDate, $endDate): array
    {
        $customerMetrics = Customer::select(
                'customers.id',
                DB::raw('COUNT(bookings.id) as total_bookings'),
                DB::raw('SUM(bookings.total_amount) as total_spent'),
                DB::raw('AVG(bookings.total_amount) as avg_booking_value'),
                DB::raw('DATEDIFF(MAX(bookings.start_time), MIN(bookings.start_time)) as customer_lifespan_days')
            )
            ->join('bookings', 'customers.id', '=', 'bookings.customer_id')
            ->where('bookings.status', Booking::STATUS_COMPLETED)
            ->groupBy('customers.id')
            ->get();

        return [
            'average_ltv' => $customerMetrics->avg('total_spent'),
            'median_ltv' => $customerMetrics->median('total_spent'),
            'ltv_distribution' => $this->getLtvDistribution($customerMetrics),
            'high_value_customers' => $customerMetrics->where('total_spent', '>', 5000)->count()
        ];
    }

    /**
     * Get LTV distribution
     */
    protected function getLtvDistribution($customerMetrics): array
    {
        $ranges = [
            '0-500' => 0,
            '500-1000' => 0,
            '1000-2500' => 0,
            '2500-5000' => 0,
            '5000+' => 0
        ];

        foreach ($customerMetrics as $customer) {
            $ltv = $customer->total_spent;
            if ($ltv <= 500) $ranges['0-500']++;
            elseif ($ltv <= 1000) $ranges['500-1000']++;
            elseif ($ltv <= 2500) $ranges['1000-2500']++;
            elseif ($ltv <= 5000) $ranges['2500-5000']++;
            else $ranges['5000+']++;
        }

        return $ranges;
    }

    /**
     * Get customer demographics
     */
    protected function getCustomerDemographics($startDate, $endDate): array
    {
        // Implementation for customer demographics analysis
        return [];
    }

    /**
     * Get customer behavior patterns
     */
    protected function getCustomerBehaviorPatterns($startDate, $endDate): array
    {
        return [
            'booking_frequency' => $this->getBookingFrequency($startDate, $endDate),
            'preferred_times' => $this->getCustomerPreferredTimes($startDate, $endDate),
            'service_preferences' => $this->getServicePreferences($startDate, $endDate)
        ];
    }

    /**
     * Get booking frequency patterns
     */
    protected function getBookingFrequency($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('COUNT(*) as booking_count'),
                DB::raw('COUNT(DISTINCT customer_id) as customers')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('customer_id')
            ->groupBy(DB::raw('COUNT(*)'))
            ->orderBy('booking_count')
            ->get()
            ->toArray();
    }

    /**
     * Get customer preferred times
     */
    protected function getCustomerPreferredTimes($startDate, $endDate): array
    {
        return Booking::select(
                DB::raw('HOUR(start_time) as hour'),
                DB::raw('COUNT(DISTINCT customer_id) as unique_customers'),
                DB::raw('COUNT(*) as total_bookings')
            )
            ->whereBetween('start_time', [$startDate, $endDate])
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->toArray();
    }

    /**
     * Get service preferences
     */
    protected function getServicePreferences($startDate, $endDate): array
    {
        return Booking::select(
                'services.name',
                DB::raw('COUNT(DISTINCT bookings.customer_id) as unique_customers'),
                DB::raw('COUNT(*) as total_bookings')
            )
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->groupBy('services.id', 'services.name')
            ->orderBy('unique_customers', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get staff performance metrics
     */
    protected function getStaffPerformance($startDate, $endDate): array
    {
        return User::select(
                'users.id',
                'users.name',
                DB::raw('COUNT(bookings.id) as total_bookings'),
                DB::raw('SUM(CASE WHEN bookings.status = "completed" THEN 1 ELSE 0 END) as completed_bookings'),
                DB::raw('SUM(CASE WHEN bookings.status = "cancelled" THEN 1 ELSE 0 END) as cancelled_bookings'),
                DB::raw('SUM(bookings.total_amount) as revenue'),
                DB::raw('AVG(bookings.total_amount) as avg_booking_value'),
                DB::raw('AVG(bookings.customer_rating) as avg_rating'),
                DB::raw('SUM(bookings.actual_duration_minutes) / COUNT(bookings.id) as avg_service_time')
            )
            ->leftJoin('bookings', 'users.id', '=', 'bookings.assigned_staff_id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('users.is_active', true)
            ->groupBy('users.id', 'users.name')
            ->orderBy('revenue', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get business alerts
     */
    protected function getBusinessAlerts($startDate, $endDate): array
    {
        $alerts = [];

        // Low capacity utilization alert
        $capacityUtilization = $this->calculateCapacityUtilization($startDate, $endDate);
        if ($capacityUtilization < 60) {
            $alerts[] = [
                'type' => 'warning',
                'title' => 'Low Capacity Utilization',
                'message' => "Capacity utilization is only {$capacityUtilization}%. Consider marketing campaigns or adjusted scheduling.",
                'priority' => 'medium'
            ];
        }

        // High cancellation rate alert
        $metrics = $this->getPeriodMetrics($startDate, $endDate);
        if ($metrics['cancellation_rate'] > 20) {
            $alerts[] = [
                'type' => 'error',
                'title' => 'High Cancellation Rate',
                'message' => "Cancellation rate is {$metrics['cancellation_rate']}%. Review booking policies and customer communication.",
                'priority' => 'high'
            ];
        }

        // Revenue decline alert
        $previousMetrics = $this->getPreviousPeriodMetrics($startDate, $endDate);
        $revenueChange = $this->calculatePercentageChange($metrics['revenue'], $previousMetrics['revenue']);
        if ($revenueChange < -15) {
            $alerts[] = [
                'type' => 'error',
                'title' => 'Revenue Decline',
                'message' => "Revenue has declined by {$revenueChange}% compared to the previous period.",
                'priority' => 'high'
            ];
        }

        return $alerts;
    }

    /**
     * Generate business intelligence report
     */
    public function generateBusinessIntelligenceReport(array $options = []): array
    {
        $startDate = $options['start_date'] ?? now()->startOfMonth();
        $endDate = $options['end_date'] ?? now()->endOfMonth();
        $format = $options['format'] ?? 'json';

        $reportData = [
            'report_info' => [
                'title' => 'Business Intelligence Report',
                'period' => "{$startDate->format('Y-m-d')} to {$endDate->format('Y-m-d')}",
                'generated_at' => now()->toISOString(),
                'generated_by' => auth()->user()->name ?? 'System'
            ],
            'executive_summary' => $this->getOverviewMetrics($startDate, $endDate),
            'revenue_analysis' => $this->getRevenueTrends($startDate, $endDate),
            'booking_analysis' => $this->getBookingTrends($startDate, $endDate),
            'customer_analysis' => $this->getCustomerMetrics($startDate, $endDate),
            'staff_performance' => $this->getStaffPerformance($startDate, $endDate),
            'capacity_analysis' => $this->getCapacityMetrics($startDate, $endDate),
            'recommendations' => $this->generateRecommendations($startDate, $endDate)
        ];

        if ($format !== 'json') {
            return $this->exportService->exportReport($reportData, $format);
        }

        return $reportData;
    }

    /**
     * Generate business recommendations based on data
     */
    protected function generateRecommendations($startDate, $endDate): array
    {
        $recommendations = [];
        $metrics = $this->getPeriodMetrics($startDate, $endDate);

        // Capacity optimization recommendations
        if ($metrics['capacity_utilization'] < 70) {
            $recommendations[] = [
                'category' => 'Capacity Optimization',
                'title' => 'Increase Marketing Efforts',
                'description' => 'Consider targeted marketing campaigns during low-demand periods to improve capacity utilization.',
                'priority' => 'medium',
                'estimated_impact' => 'Could increase revenue by 10-15%'
            ];
        }

        // Pricing optimization recommendations
        if ($metrics['avg_booking_value'] < 500) {
            $recommendations[] = [
                'category' => 'Pricing Strategy',
                'title' => 'Review Service Pricing',
                'description' => 'Consider implementing premium service packages or reviewing current pricing structure.',
                'priority' => 'medium',
                'estimated_impact' => 'Could increase average booking value by 20%'
            ];
        }

        // Customer retention recommendations
        $repeatRate = $this->getRepeatCustomerRate($startDate, $endDate);
        if ($repeatRate < 40) {
            $recommendations[] = [
                'category' => 'Customer Retention',
                'title' => 'Implement Loyalty Program',
                'description' => 'Create a customer loyalty program to encourage repeat bookings and increase customer lifetime value.',
                'priority' => 'high',
                'estimated_impact' => 'Could improve retention by 25%'
            ];
        }

        return $recommendations;
    }
}