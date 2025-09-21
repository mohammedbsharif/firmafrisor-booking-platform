<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class VisualizationService
{
    /**
     * Generate chart data for various visualization types
     */
    public function generateChartData(array $data, string $chartType, array $options = []): array
    {
        return match ($chartType) {
            'line' => $this->generateLineChart($data, $options),
            'bar' => $this->generateBarChart($data, $options),
            'pie' => $this->generatePieChart($data, $options),
            'doughnut' => $this->generateDoughnutChart($data, $options),
            'area' => $this->generateAreaChart($data, $options),
            'scatter' => $this->generateScatterChart($data, $options),
            'heatmap' => $this->generateHeatmap($data, $options),
            'gauge' => $this->generateGaugeChart($data, $options),
            'funnel' => $this->generateFunnelChart($data, $options),
            'timeline' => $this->generateTimelineChart($data, $options),
            default => throw new \InvalidArgumentException("Unsupported chart type: {$chartType}"),
        };
    }

    /**
     * Generate line chart data for trends and time series
     */
    protected function generateLineChart(array $data, array $options = []): array
    {
        $datasets = [];
        $labels = [];

        if (isset($data['labels']) && isset($data['datasets'])) {
            // Pre-formatted data
            return $this->formatChartData($data, $options);
        }

        // Auto-format time series data
        if ($this->isTimeSeriesData($data)) {
            $labels = array_keys($data);
            $datasets[] = [
                'label' => $options['label'] ?? 'Data',
                'data' => array_values($data),
                'borderColor' => $options['color'] ?? '#4472C4',
                'backgroundColor' => $options['backgroundColor'] ?? 'rgba(68, 114, 196, 0.1)',
                'fill' => $options['fill'] ?? false,
                'tension' => $options['tension'] ?? 0.4,
            ];
        }

        return [
            'type' => 'line',
            'data' => [
                'labels' => $labels,
                'datasets' => $datasets,
            ],
            'options' => $this->getLineChartOptions($options),
        ];
    }

    /**
     * Generate bar chart data
     */
    protected function generateBarChart(array $data, array $options = []): array
    {
        $labels = [];
        $datasets = [];

        if (isset($data['labels']) && isset($data['datasets'])) {
            return $this->formatChartData($data, $options);
        }

        // Simple key-value data
        if ($this->isKeyValueData($data)) {
            $labels = array_keys($data);
            $datasets[] = [
                'label' => $options['label'] ?? 'Data',
                'data' => array_values($data),
                'backgroundColor' => $this->generateColorPalette(count($data), $options['colorScheme'] ?? 'default'),
                'borderColor' => $options['borderColor'] ?? '#ffffff',
                'borderWidth' => 1,
            ];
        }

        return [
            'type' => 'bar',
            'data' => [
                'labels' => $labels,
                'datasets' => $datasets,
            ],
            'options' => $this->getBarChartOptions($options),
        ];
    }

    /**
     * Generate pie chart data
     */
    protected function generatePieChart(array $data, array $options = []): array
    {
        $labels = array_keys($data);
        $values = array_values($data);

        return [
            'type' => 'pie',
            'data' => [
                'labels' => $labels,
                'datasets' => [
                    [
                        'data' => $values,
                        'backgroundColor' => $this->generateColorPalette(count($data), $options['colorScheme'] ?? 'default'),
                        'borderWidth' => 2,
                        'borderColor' => '#ffffff',
                    ],
                ],
            ],
            'options' => $this->getPieChartOptions($options),
        ];
    }

    /**
     * Generate doughnut chart data
     */
    protected function generateDoughnutChart(array $data, array $options = []): array
    {
        $pieData = $this->generatePieChart($data, $options);
        $pieData['type'] = 'doughnut';
        $pieData['options']['cutout'] = $options['cutout'] ?? '70%';

        return $pieData;
    }

    /**
     * Generate area chart data
     */
    protected function generateAreaChart(array $data, array $options = []): array
    {
        $lineData = $this->generateLineChart($data, $options);
        $lineData['data']['datasets'][0]['fill'] = true;
        $lineData['data']['datasets'][0]['backgroundColor'] = $options['backgroundColor'] ?? 'rgba(68, 114, 196, 0.3)';

        return $lineData;
    }

    /**
     * Generate scatter plot data
     */
    protected function generateScatterChart(array $data, array $options = []): array
    {
        return [
            'type' => 'scatter',
            'data' => [
                'datasets' => [
                    [
                        'label' => $options['label'] ?? 'Data Points',
                        'data' => $data,
                        'backgroundColor' => $options['color'] ?? '#4472C4',
                        'borderColor' => $options['borderColor'] ?? '#4472C4',
                        'pointRadius' => $options['pointRadius'] ?? 5,
                    ],
                ],
            ],
            'options' => $this->getScatterChartOptions($options),
        ];
    }

    /**
     * Generate heatmap data (for calendar/grid visualizations)
     */
    protected function generateHeatmap(array $data, array $options = []): array
    {
        return [
            'type' => 'heatmap',
            'data' => $data,
            'options' => [
                'colorScale' => $options['colorScale'] ?? [
                    'min' => '#f0f0f0',
                    'max' => '#4472C4',
                ],
                'cellSize' => $options['cellSize'] ?? 20,
                'gap' => $options['gap'] ?? 2,
            ],
        ];
    }

    /**
     * Generate gauge chart data
     */
    protected function generateGaugeChart(array $data, array $options = []): array
    {
        $value = is_array($data) ? $data['value'] : $data;
        $max = $options['max'] ?? 100;
        $min = $options['min'] ?? 0;

        return [
            'type' => 'gauge',
            'data' => [
                'value' => $value,
                'min' => $min,
                'max' => $max,
            ],
            'options' => [
                'colors' => $options['colors'] ?? [
                    ['color' => '#ff4444', 'range' => [0, 30]],
                    ['color' => '#ffaa00', 'range' => [30, 70]],
                    ['color' => '#00aa44', 'range' => [70, 100]],
                ],
                'title' => $options['title'] ?? '',
                'unit' => $options['unit'] ?? '',
            ],
        ];
    }

    /**
     * Generate funnel chart data
     */
    protected function generateFunnelChart(array $data, array $options = []): array
    {
        return [
            'type' => 'funnel',
            'data' => [
                'labels' => array_keys($data),
                'values' => array_values($data),
            ],
            'options' => [
                'colors' => $this->generateColorPalette(count($data), $options['colorScheme'] ?? 'gradient'),
                'showValues' => $options['showValues'] ?? true,
                'showPercentages' => $options['showPercentages'] ?? true,
            ],
        ];
    }

    /**
     * Generate timeline chart data
     */
    protected function generateTimelineChart(array $data, array $options = []): array
    {
        return [
            'type' => 'timeline',
            'data' => $data,
            'options' => [
                'height' => $options['height'] ?? 400,
                'margin' => $options['margin'] ?? ['top' => 20, 'right' => 20, 'bottom' => 30, 'left' => 50],
                'dateFormat' => $options['dateFormat'] ?? 'Y-m-d',
            ],
        ];
    }

    /**
     * Generate dashboard KPI cards
     */
    public function generateKPICards(array $kpis): array
    {
        return array_map(function ($kpi) {
            return [
                'title' => $kpi['title'],
                'value' => $kpi['value'],
                'formatted_value' => $kpi['formatted'] ?? $kpi['value'],
                'change' => $kpi['growth'] ?? 0,
                'trend' => $this->getTrendDirection($kpi['growth'] ?? 0),
                'color' => $this->getKPIColor($kpi['growth'] ?? 0),
                'icon' => $kpi['icon'] ?? 'chart-line',
            ];
        }, $kpis);
    }

    /**
     * Generate real-time dashboard data
     */
    public function generateRealTimeDashboard(): array
    {
        return [
            'live_bookings' => $this->getLiveBookingData(),
            'today_metrics' => $this->getTodayMetrics(),
            'alerts' => $this->getActiveAlerts(),
            'quick_stats' => $this->getQuickStats(),
            'recent_activity' => $this->getRecentActivity(),
        ];
    }

    /**
     * Generate responsive chart configurations
     */
    public function getResponsiveChartConfig(array $baseConfig, string $deviceType = 'desktop'): array
    {
        $responsiveOptions = match ($deviceType) {
            'mobile' => [
                'responsive' => true,
                'maintainAspectRatio' => false,
                'plugins' => [
                    'legend' => [
                        'position' => 'bottom',
                        'labels' => ['usePointStyle' => true, 'boxWidth' => 6],
                    ],
                ],
                'scales' => [
                    'x' => ['ticks' => ['maxTicksLimit' => 5]],
                    'y' => ['ticks' => ['maxTicksLimit' => 5]],
                ],
            ],
            'tablet' => [
                'responsive' => true,
                'maintainAspectRatio' => true,
                'aspectRatio' => 2,
                'plugins' => [
                    'legend' => ['position' => 'top'],
                ],
            ],
            default => [
                'responsive' => true,
                'maintainAspectRatio' => true,
                'aspectRatio' => 2.5,
            ],
        };

        return array_merge_recursive($baseConfig, ['options' => $responsiveOptions]);
    }

    /**
     * Helper methods
     */
    protected function formatChartData(array $data, array $options): array
    {
        // Apply common formatting and styling
        if (isset($data['datasets'])) {
            foreach ($data['datasets'] as &$dataset) {
                if (!isset($dataset['backgroundColor']) && isset($options['colors'])) {
                    $dataset['backgroundColor'] = $options['colors'];
                }
            }
        }

        return $data;
    }

    protected function isTimeSeriesData(array $data): bool
    {
        $keys = array_keys($data);

        // Check if keys look like dates
        foreach (array_slice($keys, 0, 3) as $key) {
            if (!$this->isDateLike($key)) {
                return false;
            }
        }

        return true;
    }

    protected function isKeyValueData(array $data): bool
    {
        return !empty($data) && !is_numeric(array_keys($data)[0]);
    }

    protected function isDateLike(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ||
               preg_match('/^\d{4}-\d{2}/', $value) ||
               preg_match('/^\d{4}-W\d{2}/', $value);
    }

    protected function generateColorPalette(int $count, string $scheme = 'default'): array
    {
        $palettes = [
            'default' => ['#4472C4', '#E70000', '#70AD47', '#FFC000', '#5B9BD5', '#A5A5A5', '#264478'],
            'blues' => ['#0066CC', '#0080FF', '#3399FF', '#66B2FF', '#99CCFF', '#CCE5FF'],
            'greens' => ['#006600', '#009900', '#00CC00', '#33FF33', '#66FF66', '#99FF99'],
            'warm' => ['#FF6B35', '#F7931E', '#FFD23F', '#06FFA5', '#118AB2', '#073B4C'],
            'gradient' => ['#FF6B6B', '#4ECDC4', '#45B7D1', '#96CEB4', '#FFEAA7', '#DDA0DD'],
        ];

        $colors = $palettes[$scheme] ?? $palettes['default'];

        // Repeat colors if needed
        while (count($colors) < $count) {
            $colors = array_merge($colors, $colors);
        }

        return array_slice($colors, 0, $count);
    }

    protected function getLineChartOptions(array $options): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => $options['maintainAspectRatio'] ?? true,
            'scales' => [
                'x' => [
                    'display' => true,
                    'title' => [
                        'display' => isset($options['xAxisLabel']),
                        'text' => $options['xAxisLabel'] ?? '',
                    ],
                ],
                'y' => [
                    'display' => true,
                    'title' => [
                        'display' => isset($options['yAxisLabel']),
                        'text' => $options['yAxisLabel'] ?? '',
                    ],
                ],
            ],
            'plugins' => [
                'legend' => [
                    'display' => $options['showLegend'] ?? true,
                    'position' => $options['legendPosition'] ?? 'top',
                ],
                'title' => [
                    'display' => isset($options['title']),
                    'text' => $options['title'] ?? '',
                ],
            ],
        ];
    }

    protected function getBarChartOptions(array $options): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => $options['maintainAspectRatio'] ?? true,
            'indexAxis' => $options['horizontal'] ?? false ? 'y' : 'x',
            'scales' => [
                'x' => [
                    'display' => true,
                    'title' => [
                        'display' => isset($options['xAxisLabel']),
                        'text' => $options['xAxisLabel'] ?? '',
                    ],
                ],
                'y' => [
                    'display' => true,
                    'beginAtZero' => true,
                    'title' => [
                        'display' => isset($options['yAxisLabel']),
                        'text' => $options['yAxisLabel'] ?? '',
                    ],
                ],
            ],
            'plugins' => [
                'legend' => [
                    'display' => $options['showLegend'] ?? true,
                ],
                'title' => [
                    'display' => isset($options['title']),
                    'text' => $options['title'] ?? '',
                ],
            ],
        ];
    }

    protected function getPieChartOptions(array $options): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => $options['maintainAspectRatio'] ?? true,
            'plugins' => [
                'legend' => [
                    'display' => $options['showLegend'] ?? true,
                    'position' => $options['legendPosition'] ?? 'right',
                ],
                'title' => [
                    'display' => isset($options['title']),
                    'text' => $options['title'] ?? '',
                ],
                'tooltip' => [
                    'callbacks' => [
                        'label' => 'function(context) { return context.label + ": " + context.parsed + " (" + Math.round(context.parsed / context.dataset.data.reduce((a, b) => a + b, 0) * 100) + "%)"; }',
                    ],
                ],
            ],
        ];
    }

    protected function getScatterChartOptions(array $options): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => $options['maintainAspectRatio'] ?? true,
            'scales' => [
                'x' => [
                    'type' => 'linear',
                    'position' => 'bottom',
                    'title' => [
                        'display' => isset($options['xAxisLabel']),
                        'text' => $options['xAxisLabel'] ?? '',
                    ],
                ],
                'y' => [
                    'title' => [
                        'display' => isset($options['yAxisLabel']),
                        'text' => $options['yAxisLabel'] ?? '',
                    ],
                ],
            ],
        ];
    }

    protected function getTrendDirection(float $change): string
    {
        if ($change > 0) return 'up';
        if ($change < 0) return 'down';
        return 'stable';
    }

    protected function getKPIColor(float $change): string
    {
        if ($change > 0) return 'success';
        if ($change < 0) return 'danger';
        return 'secondary';
    }

    protected function getLiveBookingData(): array
    {
        // Real-time booking data
        return [
            'today_bookings' => 15,
            'pending_confirmations' => 3,
            'checked_in' => 5,
            'in_progress' => 2,
        ];
    }

    protected function getTodayMetrics(): array
    {
        return [
            'revenue' => 2500,
            'bookings' => 15,
            'new_customers' => 3,
            'completion_rate' => 87.5,
        ];
    }

    protected function getActiveAlerts(): array
    {
        return [
            [
                'type' => 'warning',
                'message' => 'High cancellation rate detected',
                'action' => 'Review booking policies',
            ],
            [
                'type' => 'info',
                'message' => 'Peak time approaching',
                'action' => 'Prepare staff',
            ],
        ];
    }

    protected function getQuickStats(): array
    {
        return [
            'next_appointment' => '14:30',
            'available_slots_today' => 8,
            'staff_on_duty' => 4,
            'capacity_utilization' => 75,
        ];
    }

    protected function getRecentActivity(): array
    {
        return [
            [
                'time' => '13:45',
                'action' => 'Booking confirmed',
                'customer' => 'Anna Hansen',
            ],
            [
                'time' => '13:30',
                'action' => 'Customer checked in',
                'customer' => 'Lars Nielsen',
            ],
            [
                'time' => '13:15',
                'action' => 'New booking created',
                'customer' => 'Maria Pedersen',
            ],
        ];
    }

    /**
     * Export chart as image (for PDF reports)
     */
    public function exportChartAsImage(array $chartConfig, string $format = 'png', array $options = []): string
    {
        // This would integrate with a chart rendering service like Chart.js server-side rendering
        // or use a service like QuickChart.io

        $width = $options['width'] ?? 800;
        $height = $options['height'] ?? 400;

        // For now, return a placeholder
        return "data:image/{$format};base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==";
    }
}