<?php

namespace App\Services\Performance;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Performance analysis service for calculating statistics,
 * trends, and performance insights from collected metrics
 */
class PerformanceAnalyzer
{
    /**
     * Calculate response time statistics
     */
    public function calculateResponseTimeStats(array $metrics): array
    {
        $responseTimes = $this->extractMetricValues($metrics, 'response_time');

        if (empty($responseTimes)) {
            return $this->getEmptyStats();
        }

        sort($responseTimes);

        return [
            'count' => count($responseTimes),
            'min' => min($responseTimes),
            'max' => max($responseTimes),
            'average' => round(array_sum($responseTimes) / count($responseTimes), 2),
            'median' => $this->calculatePercentile($responseTimes, 50),
            'p95' => $this->calculatePercentile($responseTimes, 95),
            'p99' => $this->calculatePercentile($responseTimes, 99),
            'std_dev' => $this->calculateStandardDeviation($responseTimes)
        ];
    }

    /**
     * Calculate error rates
     */
    public function calculateErrorRates(array $metrics): array
    {
        $totalRequests = count($metrics);

        if ($totalRequests === 0) {
            return [
                'total_requests' => 0,
                'error_count' => 0,
                'error_rate' => 0,
                'error_breakdown' => []
            ];
        }

        $errorCount = 0;
        $errorBreakdown = [];

        foreach ($metrics as $metric) {
            $statusCode = $metric['status_code'] ?? 200;

            if ($statusCode >= 400) {
                $errorCount++;
                $errorType = $this->categorizeErrorCode($statusCode);
                $errorBreakdown[$errorType] = ($errorBreakdown[$errorType] ?? 0) + 1;
            }
        }

        return [
            'total_requests' => $totalRequests,
            'error_count' => $errorCount,
            'error_rate' => round(($errorCount / $totalRequests) * 100, 2),
            'error_breakdown' => $errorBreakdown
        ];
    }

    /**
     * Calculate availability percentage
     */
    public function calculateAvailability(array $metrics): float
    {
        $totalRequests = count($metrics);

        if ($totalRequests === 0) {
            return 100.0;
        }

        $successfulRequests = 0;

        foreach ($metrics as $metric) {
            $statusCode = $metric['status_code'] ?? 200;
            if ($statusCode < 500) { // 5xx errors affect availability
                $successfulRequests++;
            }
        }

        return round(($successfulRequests / $totalRequests) * 100, 3);
    }

    /**
     * Calculate trend for a specific metric
     */
    public function calculateTrend(array $metrics, string $metricName): array
    {
        $timeSeriesData = $this->groupMetricsByTime($metrics, $metricName, '1h');

        if (count($timeSeriesData) < 2) {
            return [
                'direction' => 'stable',
                'slope' => 0,
                'correlation' => 0,
                'data_points' => count($timeSeriesData)
            ];
        }

        $values = array_column($timeSeriesData, 'value');
        $timestamps = array_column($timeSeriesData, 'timestamp');

        // Convert timestamps to numeric values for correlation calculation
        $numericTimes = array_map(function($timestamp) {
            return Carbon::parse($timestamp)->timestamp;
        }, $timestamps);

        $correlation = $this->calculateCorrelation($numericTimes, $values);
        $slope = $this->calculateSlope($numericTimes, $values);

        return [
            'direction' => $this->determineTrendDirection($slope, $correlation),
            'slope' => round($slope, 4),
            'correlation' => round($correlation, 4),
            'data_points' => count($timeSeriesData),
            'latest_value' => end($values),
            'earliest_value' => reset($values),
            'change_percent' => $this->calculatePercentageChange(reset($values), end($values))
        ];
    }

    /**
     * Calculate throughput trend (requests per minute)
     */
    public function calculateThroughputTrend(array $metrics): array
    {
        $throughputData = $this->groupMetricsByTime($metrics, 'count', '1m');

        return [
            'current_rpm' => !empty($throughputData) ? end($throughputData)['value'] : 0,
            'average_rpm' => !empty($throughputData) ? array_sum(array_column($throughputData, 'value')) / count($throughputData) : 0,
            'peak_rpm' => !empty($throughputData) ? max(array_column($throughputData, 'value')) : 0,
            'trend' => $this->calculateTrend($metrics, 'count')
        ];
    }

    /**
     * Calculate availability trend
     */
    public function calculateAvailabilityTrend(array $metrics): array
    {
        $hourlyAvailability = [];
        $groupedMetrics = $this->groupMetricsByHour($metrics);

        foreach ($groupedMetrics as $hour => $hourMetrics) {
            $hourlyAvailability[] = [
                'timestamp' => $hour,
                'availability' => $this->calculateAvailability($hourMetrics)
            ];
        }

        return [
            'current_availability' => !empty($hourlyAvailability) ? end($hourlyAvailability)['availability'] : 100,
            'average_availability' => !empty($hourlyAvailability) ? array_sum(array_column($hourlyAvailability, 'availability')) / count($hourlyAvailability) : 100,
            'lowest_availability' => !empty($hourlyAvailability) ? min(array_column($hourlyAvailability, 'availability')) : 100,
            'hourly_data' => $hourlyAvailability
        ];
    }

    /**
     * Find peak traffic period
     */
    public function findPeakTrafficPeriod(array $metrics): array
    {
        $hourlyTraffic = $this->groupMetricsByHour($metrics);

        if (empty($hourlyTraffic)) {
            return [
                'period' => null,
                'request_count' => 0,
                'avg_response_time' => 0
            ];
        }

        $peakHour = '';
        $maxRequests = 0;

        foreach ($hourlyTraffic as $hour => $hourMetrics) {
            $requestCount = count($hourMetrics);
            if ($requestCount > $maxRequests) {
                $maxRequests = $requestCount;
                $peakHour = $hour;
            }
        }

        $peakMetrics = $hourlyTraffic[$peakHour] ?? [];

        return [
            'period' => $peakHour,
            'request_count' => $maxRequests,
            'avg_response_time' => $this->calculateAverage($peakMetrics, 'response_time'),
            'error_rate' => $this->calculateErrorRate($peakMetrics)
        ];
    }

    /**
     * Get slowest endpoints
     */
    public function getSlowestEndpoints(array $metrics, int $limit = 10): array
    {
        $endpointStats = [];

        foreach ($metrics as $metric) {
            $route = $metric['route'] ?? 'unknown';
            $responseTime = $metric['response_time'] ?? 0;

            if (!isset($endpointStats[$route])) {
                $endpointStats[$route] = [
                    'route' => $route,
                    'total_time' => 0,
                    'request_count' => 0,
                    'max_time' => 0,
                    'min_time' => PHP_FLOAT_MAX
                ];
            }

            $endpointStats[$route]['total_time'] += $responseTime;
            $endpointStats[$route]['request_count']++;
            $endpointStats[$route]['max_time'] = max($endpointStats[$route]['max_time'], $responseTime);
            $endpointStats[$route]['min_time'] = min($endpointStats[$route]['min_time'], $responseTime);
        }

        // Calculate averages and sort by slowest
        foreach ($endpointStats as &$stats) {
            $stats['avg_response_time'] = round($stats['total_time'] / $stats['request_count'], 2);
            if ($stats['min_time'] === PHP_FLOAT_MAX) {
                $stats['min_time'] = 0;
            }
            unset($stats['total_time']);
        }

        uasort($endpointStats, function($a, $b) {
            return $b['avg_response_time'] <=> $a['avg_response_time'];
        });

        return array_slice(array_values($endpointStats), 0, $limit);
    }

    /**
     * Get endpoints with most errors
     */
    public function getEndpointsWithMostErrors(array $metrics, int $limit = 10): array
    {
        $endpointErrors = [];

        foreach ($metrics as $metric) {
            $route = $metric['route'] ?? 'unknown';
            $statusCode = $metric['status_code'] ?? 200;

            if (!isset($endpointErrors[$route])) {
                $endpointErrors[$route] = [
                    'route' => $route,
                    'total_requests' => 0,
                    'error_count' => 0,
                    'error_breakdown' => []
                ];
            }

            $endpointErrors[$route]['total_requests']++;

            if ($statusCode >= 400) {
                $endpointErrors[$route]['error_count']++;
                $errorType = $this->categorizeErrorCode($statusCode);
                $endpointErrors[$route]['error_breakdown'][$errorType] =
                    ($endpointErrors[$route]['error_breakdown'][$errorType] ?? 0) + 1;
            }
        }

        // Calculate error rates and sort
        foreach ($endpointErrors as &$stats) {
            $stats['error_rate'] = round(($stats['error_count'] / $stats['total_requests']) * 100, 2);
        }

        uasort($endpointErrors, function($a, $b) {
            return $b['error_count'] <=> $a['error_count'];
        });

        return array_slice(array_values($endpointErrors), 0, $limit);
    }

    /**
     * Calculate average of a metric
     */
    public function calculateAverage(array $metrics, string $metricName): float
    {
        $values = $this->extractMetricValues($metrics, $metricName);

        if (empty($values)) {
            return 0;
        }

        return round(array_sum($values) / count($values), 2);
    }

    /**
     * Calculate percentile
     */
    public function calculatePercentile(array $metrics, string $metricName, int $percentile): float
    {
        if (is_string($metrics[0] ?? null)) {
            // If first parameter is already extracted values
            $values = $metrics;
        } else {
            $values = $this->extractMetricValues($metrics, $metricName);
        }

        if (empty($values)) {
            return 0;
        }

        sort($values);
        $index = ($percentile / 100) * (count($values) - 1);

        if (floor($index) == $index) {
            return $values[$index];
        }

        $lower = $values[floor($index)];
        $upper = $values[ceil($index)];
        return $lower + ($upper - $lower) * ($index - floor($index));
    }

    /**
     * Calculate error rate for a set of metrics
     */
    public function calculateErrorRate(array $metrics): float
    {
        $totalRequests = count($metrics);

        if ($totalRequests === 0) {
            return 0;
        }

        $errorCount = 0;
        foreach ($metrics as $metric) {
            if (($metric['status_code'] ?? 200) >= 400) {
                $errorCount++;
            }
        }

        return round(($errorCount / $totalRequests) * 100, 2);
    }

    /**
     * Extract metric values from array of metrics
     */
    protected function extractMetricValues(array $metrics, string $metricName): array
    {
        $values = [];

        foreach ($metrics as $metric) {
            if (isset($metric[$metricName]) && is_numeric($metric[$metricName])) {
                $values[] = (float) $metric[$metricName];
            }
        }

        return $values;
    }

    /**
     * Calculate standard deviation
     */
    protected function calculateStandardDeviation(array $values): float
    {
        if (count($values) < 2) {
            return 0;
        }

        $mean = array_sum($values) / count($values);
        $squareDiffs = array_map(function($value) use ($mean) {
            return pow($value - $mean, 2);
        }, $values);

        return round(sqrt(array_sum($squareDiffs) / count($values)), 2);
    }

    /**
     * Categorize error code
     */
    protected function categorizeErrorCode(int $statusCode): string
    {
        if ($statusCode >= 400 && $statusCode < 500) {
            return '4xx_client_errors';
        } elseif ($statusCode >= 500) {
            return '5xx_server_errors';
        }

        return 'unknown_errors';
    }

    /**
     * Group metrics by time interval
     */
    protected function groupMetricsByTime(array $metrics, string $metricName, string $interval): array
    {
        $grouped = [];
        $intervalSeconds = $this->getIntervalSeconds($interval);

        foreach ($metrics as $metric) {
            if (!isset($metric['timestamp'])) {
                continue;
            }

            $timestamp = Carbon::parse($metric['timestamp']);
            $bucket = $timestamp->floorSeconds($intervalSeconds);
            $bucketKey = $bucket->toISOString();

            if (!isset($grouped[$bucketKey])) {
                $grouped[$bucketKey] = [];
            }

            $grouped[$bucketKey][] = $metric;
        }

        // Calculate aggregated values
        $result = [];
        foreach ($grouped as $timestamp => $bucketMetrics) {
            if ($metricName === 'count') {
                $value = count($bucketMetrics);
            } else {
                $value = $this->calculateAverage($bucketMetrics, $metricName);
            }

            $result[] = [
                'timestamp' => $timestamp,
                'value' => $value
            ];
        }

        return $result;
    }

    /**
     * Group metrics by hour
     */
    protected function groupMetricsByHour(array $metrics): array
    {
        $grouped = [];

        foreach ($metrics as $metric) {
            if (!isset($metric['timestamp'])) {
                continue;
            }

            $hour = Carbon::parse($metric['timestamp'])->format('Y-m-d H:00:00');

            if (!isset($grouped[$hour])) {
                $grouped[$hour] = [];
            }

            $grouped[$hour][] = $metric;
        }

        return $grouped;
    }

    /**
     * Calculate correlation coefficient
     */
    protected function calculateCorrelation(array $x, array $y): float
    {
        $n = count($x);

        if ($n < 2 || count($y) !== $n) {
            return 0;
        }

        $sumX = array_sum($x);
        $sumY = array_sum($y);
        $sumXY = 0;
        $sumX2 = 0;
        $sumY2 = 0;

        for ($i = 0; $i < $n; $i++) {
            $sumXY += $x[$i] * $y[$i];
            $sumX2 += $x[$i] * $x[$i];
            $sumY2 += $y[$i] * $y[$i];
        }

        $numerator = ($n * $sumXY) - ($sumX * $sumY);
        $denominator = sqrt((($n * $sumX2) - ($sumX * $sumX)) * (($n * $sumY2) - ($sumY * $sumY)));

        if ($denominator == 0) {
            return 0;
        }

        return $numerator / $denominator;
    }

    /**
     * Calculate slope of linear regression
     */
    protected function calculateSlope(array $x, array $y): float
    {
        $n = count($x);

        if ($n < 2 || count($y) !== $n) {
            return 0;
        }

        $sumX = array_sum($x);
        $sumY = array_sum($y);
        $sumXY = 0;
        $sumX2 = 0;

        for ($i = 0; $i < $n; $i++) {
            $sumXY += $x[$i] * $y[$i];
            $sumX2 += $x[$i] * $x[$i];
        }

        $denominator = ($n * $sumX2) - ($sumX * $sumX);

        if ($denominator == 0) {
            return 0;
        }

        return (($n * $sumXY) - ($sumX * $sumY)) / $denominator;
    }

    /**
     * Determine trend direction
     */
    protected function determineTrendDirection(float $slope, float $correlation): string
    {
        $absCorrelation = abs($correlation);

        if ($absCorrelation < 0.3) {
            return 'stable';
        } elseif ($slope > 0) {
            return 'increasing';
        } else {
            return 'decreasing';
        }
    }

    /**
     * Calculate percentage change
     */
    protected function calculatePercentageChange(float $oldValue, float $newValue): float
    {
        if ($oldValue == 0) {
            return $newValue > 0 ? 100 : 0;
        }

        return round((($newValue - $oldValue) / $oldValue) * 100, 2);
    }

    /**
     * Get interval in seconds
     */
    protected function getIntervalSeconds(string $interval): int
    {
        $mapping = [
            '1m' => 60,
            '5m' => 300,
            '15m' => 900,
            '1h' => 3600,
            '6h' => 21600,
            '1d' => 86400
        ];

        return $mapping[$interval] ?? 3600;
    }

    /**
     * Get empty stats structure
     */
    protected function getEmptyStats(): array
    {
        return [
            'count' => 0,
            'min' => 0,
            'max' => 0,
            'average' => 0,
            'median' => 0,
            'p95' => 0,
            'p99' => 0,
            'std_dev' => 0
        ];
    }
}