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

class AnalyticsService
{
    /**
     * Get comprehensive revenue analytics
     */
    public function getRevenueAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = "revenue_analytics_{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}";

        return Cache::remember($cacheKey, 1800, function () use ($startDate, $endDate) {
            $bookings = Booking::with(['service', 'customer'])
                ->whereBetween('start_time', [$startDate, $endDate])
                ->where('status', Booking::STATUS_COMPLETED)
                ->get();

            return [
                'total_revenue' => $bookings->sum('total_amount'),
                'average_transaction' => $bookings->avg('total_amount'),
                'total_transactions' => $bookings->count(),
                'revenue_by_day' => $this->getRevenueTrends($bookings, 'day'),
                'revenue_by_week' => $this->getRevenueTrends($bookings, 'week'),
                'revenue_by_month' => $this->getRevenueTrends($bookings, 'month'),
                'revenue_by_service' => $this->getRevenueByService($bookings),
                'revenue_by_staff' => $this->getRevenueByStaff($bookings),
                'revenue_by_customer_type' => $this->getRevenueByCustomerType($bookings),
                'payment_method_breakdown' => $this->getPaymentMethodBreakdown($bookings),
                'discount_impact' => $this->getDiscountImpact($bookings),
                'growth_metrics' => $this->getRevenueGrowthMetrics($startDate, $endDate),
            ];
        });
    }

    /**
     * Get booking analytics and performance metrics
     */
    public function getBookingAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = "booking_analytics_{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}";

        return Cache::remember($cacheKey, 1800, function () use ($startDate, $endDate) {
            $bookings = Booking::with(['service', 'customer', 'assignedStaff'])
                ->whereBetween('start_time', [$startDate, $endDate])
                ->get();

            return [
                'total_bookings' => $bookings->count(),
                'status_breakdown' => $this->getBookingStatusBreakdown($bookings),
                'source_breakdown' => $this->getBookingSourceBreakdown($bookings),
                'channel_performance' => $this->getChannelPerformance($bookings),
                'conversion_rates' => $this->getConversionRates($bookings),
                'booking_patterns' => $this->getBookingPatterns($bookings),
                'peak_times' => $this->getPeakTimes($bookings),
                'advance_booking_analysis' => $this->getAdvanceBookingAnalysis($bookings),
                'duration_analysis' => $this->getDurationAnalysis($bookings),
                'repeat_booking_rate' => $this->getRepeatBookingRate($startDate, $endDate),
            ];
        });
    }

    /**
     * Get customer analytics and behavior insights
     */
    public function getCustomerAnalytics(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = "customer_analytics_{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}";

        return Cache::remember($cacheKey, 1800, function () use ($startDate, $endDate) {
            return [
                'total_customers' => Customer::count(),
                'new_customers' => Customer::whereBetween('created_at', [$startDate, $endDate])->count(),
                'active_customers' => $this->getActiveCustomers($startDate, $endDate),
                'customer_lifetime_value' => $this->getCustomerLifetimeValue(),
                'customer_retention' => $this->getCustomerRetention($startDate, $endDate),
                'customer_segmentation' => $this->getCustomerSegmentation(),
                'loyalty_metrics' => $this->getLoyaltyMetrics(),
                'churn_analysis' => $this->getChurnAnalysis($startDate, $endDate),
                'demographics' => $this->getDemographics(),
                'geographic_distribution' => $this->getGeographicDistribution(),
            ];
        });
    }

    /**
     * Get service performance metrics
     */
    public function getServicePerformance(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = "service_performance_{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}";

        return Cache::remember($cacheKey, 1800, function () use ($startDate, $endDate) {
            return [
                'service_popularity' => $this->getServicePopularity($startDate, $endDate),
                'service_revenue' => $this->getServiceRevenue($startDate, $endDate),
                'service_ratings' => $this->getServiceRatings($startDate, $endDate),
                'service_efficiency' => $this->getServiceEfficiency($startDate, $endDate),
                'category_performance' => $this->getCategoryPerformance($startDate, $endDate),
                'price_optimization' => $this->getPriceOptimization($startDate, $endDate),
                'duration_accuracy' => $this->getDurationAccuracy($startDate, $endDate),
                'cancellation_rates' => $this->getServiceCancellationRates($startDate, $endDate),
            ];
        });
    }

    /**
     * Get staff performance metrics
     */
    public function getStaffPerformance(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = "staff_performance_{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}";

        return Cache::remember($cacheKey, 1800, function () use ($startDate, $endDate) {
            return [
                'staff_productivity' => $this->getStaffProductivity($startDate, $endDate),
                'staff_revenue' => $this->getStaffRevenue($startDate, $endDate),
                'staff_ratings' => $this->getStaffRatings($startDate, $endDate),
                'staff_utilization' => $this->getStaffUtilization($startDate, $endDate),
                'staff_efficiency' => $this->getStaffEfficiency($startDate, $endDate),
                'customer_preferences' => $this->getStaffCustomerPreferences($startDate, $endDate),
            ];
        });
    }

    /**
     * Get capacity utilization metrics
     */
    public function getCapacityUtilization(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = "capacity_utilization_{$startDate->format('Y-m-d')}_{$endDate->format('Y-m-d')}";

        return Cache::remember($cacheKey, 1800, function () use ($startDate, $endDate) {
            return [
                'overall_utilization' => $this->getOverallUtilization($startDate, $endDate),
                'daily_utilization' => $this->getDailyUtilization($startDate, $endDate),
                'hourly_utilization' => $this->getHourlyUtilization($startDate, $endDate),
                'staff_utilization' => $this->getIndividualStaffUtilization($startDate, $endDate),
                'peak_periods' => $this->getPeakPeriods($startDate, $endDate),
                'optimization_opportunities' => $this->getOptimizationOpportunities($startDate, $endDate),
            ];
        });
    }

    /**
     * Get trend analysis
     */
    public function getTrends(Carbon $startDate, Carbon $endDate): array
    {
        return [
            'booking_trends' => $this->getBookingTrends($startDate, $endDate),
            'revenue_trends' => $this->getRevenueTrendAnalysis($startDate, $endDate),
            'customer_trends' => $this->getCustomerTrends($startDate, $endDate),
            'seasonal_patterns' => $this->getSeasonalPatterns($startDate, $endDate),
            'forecasting' => $this->getForecastingData($startDate, $endDate),
        ];
    }

    /**
     * Get system alerts and anomalies
     */
    public function getAlerts(): array
    {
        return [
            'revenue_alerts' => $this->getRevenueAlerts(),
            'booking_alerts' => $this->getBookingAlerts(),
            'capacity_alerts' => $this->getCapacityAlerts(),
            'customer_alerts' => $this->getCustomerAlerts(),
            'staff_alerts' => $this->getStaffAlerts(),
        ];
    }

    // Helper methods for revenue analytics
    protected function getRevenueTrends(Collection $bookings, string $period): array
    {
        return $bookings->groupBy(function ($booking) use ($period) {
            return match ($period) {
                'day' => $booking->start_time->format('Y-m-d'),
                'week' => $booking->start_time->format('Y-W'),
                'month' => $booking->start_time->format('Y-m'),
                default => $booking->start_time->format('Y-m-d'),
            };
        })->map(function ($group) {
            return [
                'revenue' => $group->sum('total_amount'),
                'bookings' => $group->count(),
                'average' => $group->avg('total_amount'),
            ];
        })->toArray();
    }

    protected function getRevenueByService(Collection $bookings): array
    {
        return $bookings->groupBy('service.name')
            ->map(function ($group) {
                return [
                    'revenue' => $group->sum('total_amount'),
                    'bookings' => $group->count(),
                    'average_price' => $group->avg('total_amount'),
                    'percentage' => 0, // Will be calculated after
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->toArray();
    }

    protected function getRevenueByStaff(Collection $bookings): array
    {
        return $bookings->groupBy('assignedStaff.name')
            ->map(function ($group) {
                return [
                    'revenue' => $group->sum('total_amount'),
                    'bookings' => $group->count(),
                    'average_booking_value' => $group->avg('total_amount'),
                ];
            })
            ->sortByDesc('revenue')
            ->toArray();
    }

    protected function getRevenueByCustomerType(Collection $bookings): array
    {
        return [
            'new_customers' => $bookings->where('is_first_visit', true)->sum('total_amount'),
            'returning_customers' => $bookings->where('is_first_visit', false)->sum('total_amount'),
            'vip_customers' => $bookings->where('vip_treatment', true)->sum('total_amount'),
            'regular_customers' => $bookings->where('vip_treatment', false)->sum('total_amount'),
        ];
    }

    protected function getPaymentMethodBreakdown(Collection $bookings): array
    {
        return $bookings->groupBy('payment_method')
            ->map(function ($group) {
                return [
                    'revenue' => $group->sum('total_amount'),
                    'count' => $group->count(),
                    'percentage' => 0, // Will be calculated
                ];
            })
            ->toArray();
    }

    protected function getDiscountImpact(Collection $bookings): array
    {
        $withDiscounts = $bookings->where('discount_amount', '>', 0);

        return [
            'total_discounts_given' => $withDiscounts->sum('discount_amount'),
            'bookings_with_discounts' => $withDiscounts->count(),
            'average_discount' => $withDiscounts->avg('discount_amount'),
            'discount_percentage' => $withDiscounts->count() > 0
                ? ($withDiscounts->count() / $bookings->count()) * 100
                : 0,
        ];
    }

    protected function getRevenueGrowthMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $periodLength = $startDate->diffInDays($endDate) + 1;
        $previousStart = $startDate->copy()->subDays($periodLength);
        $previousEnd = $startDate->copy()->subDays(1);

        $currentRevenue = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->where('status', Booking::STATUS_COMPLETED)
            ->sum('total_amount');

        $previousRevenue = Booking::whereBetween('start_time', [$previousStart, $previousEnd])
            ->where('status', Booking::STATUS_COMPLETED)
            ->sum('total_amount');

        $growth = $previousRevenue > 0 ? (($currentRevenue - $previousRevenue) / $previousRevenue) * 100 : 0;

        return [
            'current_period_revenue' => $currentRevenue,
            'previous_period_revenue' => $previousRevenue,
            'growth_percentage' => round($growth, 2),
            'growth_amount' => $currentRevenue - $previousRevenue,
        ];
    }

    // Helper methods for booking analytics
    protected function getBookingStatusBreakdown(Collection $bookings): array
    {
        return $bookings->groupBy('status')
            ->map->count()
            ->toArray();
    }

    protected function getBookingSourceBreakdown(Collection $bookings): array
    {
        return $bookings->groupBy('booking_source')
            ->map(function ($group) {
                return [
                    'count' => $group->count(),
                    'revenue' => $group->sum('total_amount'),
                    'conversion_rate' => $this->calculateConversionRate($group),
                ];
            })
            ->toArray();
    }

    protected function getChannelPerformance(Collection $bookings): array
    {
        return $bookings->groupBy('booking_channel')
            ->map(function ($group) {
                return [
                    'bookings' => $group->count(),
                    'revenue' => $group->sum('total_amount'),
                    'average_value' => $group->avg('total_amount'),
                    'completion_rate' => $this->getCompletionRate($group),
                ];
            })
            ->toArray();
    }

    protected function getConversionRates(Collection $bookings): array
    {
        $total = $bookings->count();
        $confirmed = $bookings->where('status', Booking::STATUS_CONFIRMED)->count();
        $completed = $bookings->where('status', Booking::STATUS_COMPLETED)->count();
        $cancelled = $bookings->where('status', Booking::STATUS_CANCELLED)->count();

        return [
            'confirmation_rate' => $total > 0 ? ($confirmed / $total) * 100 : 0,
            'completion_rate' => $total > 0 ? ($completed / $total) * 100 : 0,
            'cancellation_rate' => $total > 0 ? ($cancelled / $total) * 100 : 0,
        ];
    }

    protected function getBookingPatterns(Collection $bookings): array
    {
        return [
            'by_day_of_week' => $bookings->groupBy(function ($booking) {
                return $booking->start_time->dayOfWeek;
            })->map->count(),
            'by_hour' => $bookings->groupBy(function ($booking) {
                return $booking->start_time->hour;
            })->map->count(),
            'by_month' => $bookings->groupBy(function ($booking) {
                return $booking->start_time->month;
            })->map->count(),
        ];
    }

    protected function getPeakTimes(Collection $bookings): array
    {
        $hourlyBookings = $bookings->groupBy(function ($booking) {
            return $booking->start_time->hour;
        })->map->count();

        $peakHour = $hourlyBookings->sortDesc()->keys()->first();

        $dailyBookings = $bookings->groupBy(function ($booking) {
            return $booking->start_time->dayOfWeek;
        })->map->count();

        $peakDay = $dailyBookings->sortDesc()->keys()->first();

        return [
            'peak_hour' => $peakHour,
            'peak_day' => $peakDay,
            'hourly_distribution' => $hourlyBookings->toArray(),
            'daily_distribution' => $dailyBookings->toArray(),
        ];
    }

    protected function getAdvanceBookingAnalysis(Collection $bookings): array
    {
        $advanceBookings = $bookings->map(function ($booking) {
            return $booking->created_at->diffInHours($booking->start_time);
        });

        return [
            'average_advance_hours' => $advanceBookings->avg(),
            'median_advance_hours' => $advanceBookings->median(),
            'same_day_bookings' => $bookings->filter(function ($booking) {
                return $booking->created_at->isSameDay($booking->start_time);
            })->count(),
        ];
    }

    protected function getDurationAnalysis(Collection $bookings): array
    {
        return [
            'average_duration' => $bookings->avg('duration_minutes'),
            'planned_vs_actual' => $this->getPlannedVsActualDuration($bookings),
            'duration_distribution' => $this->getDurationDistribution($bookings),
        ];
    }

    protected function getRepeatBookingRate(Carbon $startDate, Carbon $endDate): float
    {
        $totalBookings = Booking::whereBetween('start_time', [$startDate, $endDate])->count();

        $repeatBookings = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereHas('customer', function ($query) use ($startDate) {
                $query->where('created_at', '<', $startDate);
            })
            ->count();

        return $totalBookings > 0 ? ($repeatBookings / $totalBookings) * 100 : 0;
    }

    // Helper methods for customer analytics
    protected function getActiveCustomers(Carbon $startDate, Carbon $endDate): int
    {
        return Customer::whereHas('bookings', function ($query) use ($startDate, $endDate) {
            $query->whereBetween('start_time', [$startDate, $endDate]);
        })->count();
    }

    protected function getCustomerLifetimeValue(): array
    {
        $customers = Customer::selectRaw('
            AVG(total_spent) as average_ltv,
            MAX(total_spent) as max_ltv,
            MIN(total_spent) as min_ltv
        ')->first();

        return [
            'average' => $customers->average_ltv ?? 0,
            'maximum' => $customers->max_ltv ?? 0,
            'minimum' => $customers->min_ltv ?? 0,
        ];
    }

    protected function getCustomerRetention(Carbon $startDate, Carbon $endDate): array
    {
        // Customers who booked in previous period
        $previousPeriodCustomers = Booking::whereBetween('start_time', [
            $startDate->copy()->subDays($startDate->diffInDays($endDate) + 1),
            $startDate->copy()->subDays(1)
        ])->distinct('customer_id')->pluck('customer_id');

        // Customers who also booked in current period
        $retainedCustomers = Booking::whereBetween('start_time', [$startDate, $endDate])
            ->whereIn('customer_id', $previousPeriodCustomers)
            ->distinct('customer_id')
            ->count();

        $retentionRate = $previousPeriodCustomers->count() > 0
            ? ($retainedCustomers / $previousPeriodCustomers->count()) * 100
            : 0;

        return [
            'retention_rate' => round($retentionRate, 2),
            'retained_customers' => $retainedCustomers,
            'previous_period_customers' => $previousPeriodCustomers->count(),
        ];
    }

    protected function getCustomerSegmentation(): array
    {
        return [
            'vip_customers' => Customer::where('is_vip', true)->count(),
            'high_value' => Customer::where('total_spent', '>', 5000)->count(),
            'medium_value' => Customer::whereBetween('total_spent', [1000, 5000])->count(),
            'low_value' => Customer::where('total_spent', '<', 1000)->count(),
            'frequent_visitors' => Customer::where('total_visits', '>', 10)->count(),
            'new_customers' => Customer::where('total_visits', 1)->count(),
        ];
    }

    protected function getLoyaltyMetrics(): array
    {
        return [
            'average_loyalty_points' => Customer::avg('loyalty_points'),
            'total_loyalty_points' => Customer::sum('loyalty_points'),
            'customers_with_points' => Customer::where('loyalty_points', '>', 0)->count(),
        ];
    }

    protected function getChurnAnalysis(Carbon $startDate, Carbon $endDate): array
    {
        $churnedCustomers = Customer::where('last_visit_at', '<', $endDate->copy()->subDays(90))
            ->where('total_visits', '>', 1)
            ->count();

        $totalCustomers = Customer::where('total_visits', '>', 1)->count();

        return [
            'churned_customers' => $churnedCustomers,
            'churn_rate' => $totalCustomers > 0 ? ($churnedCustomers / $totalCustomers) * 100 : 0,
            'at_risk_customers' => Customer::whereBetween('days_since_last_visit', [60, 90])->count(),
        ];
    }

    protected function getDemographics(): array
    {
        return [
            'gender_distribution' => Customer::groupBy('gender')->selectRaw('gender, count(*) as count')->get()->pluck('count', 'gender')->toArray(),
            'age_distribution' => $this->getAgeDistribution(),
            'language_preferences' => Customer::groupBy('preferred_language')->selectRaw('preferred_language, count(*) as count')->get()->pluck('count', 'preferred_language')->toArray(),
        ];
    }

    protected function getGeographicDistribution(): array
    {
        // This would require additional customer address data
        return [
            'by_city' => [],
            'by_postal_code' => [],
        ];
    }

    // Service performance helper methods
    protected function getServicePopularity(Carbon $startDate, Carbon $endDate): array
    {
        return Service::withCount([
            'bookings as period_bookings' => function ($query) use ($startDate, $endDate) {
                $query->whereBetween('start_time', [$startDate, $endDate]);
            }
        ])
        ->orderByDesc('period_bookings')
        ->get()
        ->map(function ($service) {
            return [
                'name' => $service->name,
                'bookings' => $service->period_bookings,
                'category' => $service->category,
                'price' => $service->base_price,
            ];
        })
        ->toArray();
    }

    protected function getServiceRevenue(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('bookings.status', Booking::STATUS_COMPLETED)
            ->groupBy('services.id', 'services.name')
            ->selectRaw('
                services.name,
                SUM(bookings.total_amount) as revenue,
                COUNT(*) as bookings,
                AVG(bookings.total_amount) as average_value
            ')
            ->orderByDesc('revenue')
            ->get()
            ->toArray();
    }

    protected function getServiceRatings(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->whereNotNull('bookings.customer_rating')
            ->groupBy('services.id', 'services.name')
            ->selectRaw('
                services.name,
                AVG(bookings.customer_rating) as average_rating,
                COUNT(bookings.customer_rating) as rating_count
            ')
            ->orderByDesc('average_rating')
            ->get()
            ->toArray();
    }

    protected function getServiceEfficiency(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->whereNotNull('bookings.actual_duration_minutes')
            ->groupBy('services.id', 'services.name', 'services.duration_minutes')
            ->selectRaw('
                services.name,
                services.duration_minutes as planned_duration,
                AVG(bookings.actual_duration_minutes) as actual_duration,
                (AVG(bookings.actual_duration_minutes) / services.duration_minutes) * 100 as efficiency_percentage
            ')
            ->get()
            ->toArray();
    }

    protected function getCategoryPerformance(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->groupBy('services.category')
            ->selectRaw('
                services.category,
                COUNT(*) as bookings,
                SUM(bookings.total_amount) as revenue,
                AVG(bookings.total_amount) as average_value
            ')
            ->orderByDesc('revenue')
            ->get()
            ->toArray();
    }

    protected function getPriceOptimization(Carbon $startDate, Carbon $endDate): array
    {
        // Analysis of price vs demand correlation
        return [];
    }

    protected function getDurationAccuracy(Carbon $startDate, Carbon $endDate): array
    {
        $bookings = Booking::with('service')
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereNotNull('actual_duration_minutes')
            ->get();

        $accuracy = $bookings->map(function ($booking) {
            $planned = $booking->service->duration_minutes;
            $actual = $booking->actual_duration_minutes;
            return abs($planned - $actual) / $planned;
        });

        return [
            'average_accuracy' => (1 - $accuracy->avg()) * 100,
            'on_time_percentage' => $bookings->filter(function ($booking) {
                return abs($booking->service->duration_minutes - $booking->actual_duration_minutes) <= 5;
            })->count() / $bookings->count() * 100,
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
                'cancellation_rate' => round($rate, 2),
                'total_bookings' => $service->total_bookings,
                'cancelled_bookings' => $service->cancelled_bookings,
            ];
        })
        ->sortByDesc('cancellation_rate')
        ->values()
        ->toArray();
    }

    // Staff performance helper methods
    protected function getStaffProductivity(Carbon $startDate, Carbon $endDate): array
    {
        return User::where('role', 'staff')
            ->withCount([
                'assignedBookings as period_bookings' => function ($query) use ($startDate, $endDate) {
                    $query->whereBetween('start_time', [$startDate, $endDate]);
                }
            ])
            ->get()
            ->map(function ($staff) use ($startDate, $endDate) {
                $workingDays = $startDate->diffInWeekdays($endDate) + 1;
                $dailyAverage = $workingDays > 0 ? $staff->period_bookings / $workingDays : 0;

                return [
                    'name' => $staff->name,
                    'total_bookings' => $staff->period_bookings,
                    'daily_average' => round($dailyAverage, 1),
                    'productivity_score' => $this->calculateProductivityScore($staff->period_bookings, $workingDays),
                ];
            })
            ->toArray();
    }

    protected function getStaffRevenue(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('users', 'bookings.assigned_staff_id', '=', 'users.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->where('bookings.status', Booking::STATUS_COMPLETED)
            ->groupBy('users.id', 'users.name')
            ->selectRaw('
                users.name,
                SUM(bookings.total_amount) as revenue,
                COUNT(*) as bookings,
                AVG(bookings.total_amount) as average_booking_value
            ')
            ->orderByDesc('revenue')
            ->get()
            ->toArray();
    }

    protected function getStaffRatings(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('users', 'bookings.assigned_staff_id', '=', 'users.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->whereNotNull('bookings.customer_rating')
            ->groupBy('users.id', 'users.name')
            ->selectRaw('
                users.name,
                AVG(bookings.customer_rating) as average_rating,
                COUNT(bookings.customer_rating) as rating_count
            ')
            ->orderByDesc('average_rating')
            ->get()
            ->toArray();
    }

    protected function getStaffUtilization(Carbon $startDate, Carbon $endDate): array
    {
        // This would require working hours data for each staff member
        return [];
    }

    protected function getStaffEfficiency(Carbon $startDate, Carbon $endDate): array
    {
        return DB::table('bookings')
            ->join('users', 'bookings.assigned_staff_id', '=', 'users.id')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->whereBetween('bookings.start_time', [$startDate, $endDate])
            ->whereNotNull('bookings.actual_duration_minutes')
            ->groupBy('users.id', 'users.name')
            ->selectRaw('
                users.name,
                AVG(services.duration_minutes) as avg_planned_duration,
                AVG(bookings.actual_duration_minutes) as avg_actual_duration,
                (AVG(services.duration_minutes) / AVG(bookings.actual_duration_minutes)) * 100 as efficiency_score
            ')
            ->get()
            ->toArray();
    }

    protected function getStaffCustomerPreferences(Carbon $startDate, Carbon $endDate): array
    {
        // Analysis of repeat customers per staff member
        return [];
    }

    // Additional helper methods
    protected function calculateConversionRate(Collection $bookings): float
    {
        // This would need inquiry/visit tracking data
        return 0;
    }

    protected function getCompletionRate(Collection $bookings): float
    {
        $total = $bookings->count();
        $completed = $bookings->where('status', Booking::STATUS_COMPLETED)->count();

        return $total > 0 ? ($completed / $total) * 100 : 0;
    }

    protected function getPlannedVsActualDuration(Collection $bookings): array
    {
        $withActual = $bookings->whereNotNull('actual_duration_minutes');

        return [
            'average_planned' => $withActual->avg('duration_minutes'),
            'average_actual' => $withActual->avg('actual_duration_minutes'),
            'variance_percentage' => $this->calculateVariancePercentage($withActual),
        ];
    }

    protected function getDurationDistribution(Collection $bookings): array
    {
        return $bookings->groupBy(function ($booking) {
            $duration = $booking->duration_minutes;
            if ($duration <= 30) return '0-30 min';
            if ($duration <= 60) return '31-60 min';
            if ($duration <= 120) return '61-120 min';
            return '120+ min';
        })->map->count()->toArray();
    }

    protected function getAgeDistribution(): array
    {
        return Customer::whereNotNull('date_of_birth')
            ->get()
            ->groupBy(function ($customer) {
                $age = $customer->date_of_birth->age;
                if ($age < 25) return '18-24';
                if ($age < 35) return '25-34';
                if ($age < 45) return '35-44';
                if ($age < 55) return '45-54';
                if ($age < 65) return '55-64';
                return '65+';
            })
            ->map->count()
            ->toArray();
    }

    protected function calculateProductivityScore(int $bookings, int $workingDays): int
    {
        $dailyAverage = $workingDays > 0 ? $bookings / $workingDays : 0;

        // Score based on industry standards (example thresholds)
        if ($dailyAverage >= 8) return 5; // Excellent
        if ($dailyAverage >= 6) return 4; // Good
        if ($dailyAverage >= 4) return 3; // Average
        if ($dailyAverage >= 2) return 2; // Below average
        return 1; // Poor
    }

    protected function calculateVariancePercentage(Collection $bookings): float
    {
        $variances = $bookings->map(function ($booking) {
            $planned = $booking->duration_minutes;
            $actual = $booking->actual_duration_minutes;
            return abs($planned - $actual) / $planned * 100;
        });

        return $variances->avg();
    }

    // Capacity utilization helper methods
    protected function getOverallUtilization(Carbon $startDate, Carbon $endDate): float
    {
        // This would require working hours and capacity data
        return 0;
    }

    protected function getDailyUtilization(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getHourlyUtilization(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getIndividualStaffUtilization(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getPeakPeriods(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getOptimizationOpportunities(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    // Trend analysis helper methods
    protected function getBookingTrends(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getRevenueTrendAnalysis(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getCustomerTrends(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getSeasonalPatterns(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    protected function getForecastingData(Carbon $startDate, Carbon $endDate): array
    {
        return [];
    }

    // Alert helper methods
    protected function getRevenueAlerts(): array
    {
        return [];
    }

    protected function getBookingAlerts(): array
    {
        return [];
    }

    protected function getCapacityAlerts(): array
    {
        return [];
    }

    protected function getCustomerAlerts(): array
    {
        return [];
    }

    protected function getStaffAlerts(): array
    {
        return [];
    }
}