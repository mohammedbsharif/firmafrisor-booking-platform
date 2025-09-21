<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportingService;
use App\Services\DataExportService;
use App\Services\AnalyticsService;
use App\Services\VisualizationService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Response;
use Carbon\Carbon;

class ReportsController extends Controller
{
    protected ReportingService $reportingService;
    protected DataExportService $exportService;
    protected AnalyticsService $analyticsService;
    protected VisualizationService $visualizationService;

    public function __construct(
        ReportingService $reportingService,
        DataExportService $exportService,
        AnalyticsService $analyticsService,
        VisualizationService $visualizationService
    ) {
        $this->reportingService = $reportingService;
        $this->exportService = $exportService;
        $this->analyticsService = $analyticsService;
        $this->visualizationService = $visualizationService;
    }

    /**
     * Display the reports dashboard
     */
    public function index(Request $request)
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $dashboardData = $this->reportingService->getExecutiveDashboard($startDate, $endDate);

        return view('admin.reports.index', [
            'dashboardData' => $dashboardData,
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'availableReports' => $this->getAvailableReports(),
        ]);
    }

    /**
     * Get executive dashboard data via API
     */
    public function getDashboardData(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $data = $this->reportingService->getExecutiveDashboard($startDate, $endDate);

        return response()->json($data);
    }

    /**
     * Get real-time dashboard data
     */
    public function getRealTimeDashboard(): JsonResponse
    {
        $data = $this->visualizationService->generateRealTimeDashboard();

        return response()->json($data);
    }

    /**
     * Generate business intelligence report
     */
    public function businessIntelligence(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'sections' => 'array',
            'format' => 'in:view,pdf,excel,csv,json',
        ]);

        $startDate = Carbon::parse($request->start_date);
        $endDate = Carbon::parse($request->end_date);
        $sections = $request->get('sections', []);
        $format = $request->get('format', 'view');

        $reportData = $this->reportingService->generateBusinessIntelligenceReport(
            $startDate,
            $endDate,
            $sections
        );

        if ($format === 'view') {
            return view('admin.reports.business-intelligence', [
                'reportData' => $reportData,
                'startDate' => $startDate->toDateString(),
                'endDate' => $endDate->toDateString(),
                'sections' => $sections,
            ]);
        }

        // Export the report
        return $this->exportReport($reportData, $format, [
            'title' => 'Business Intelligence Report',
            'filename' => 'business_intelligence_' . $startDate->format('Y-m-d') . '_to_' . $endDate->format('Y-m-d'),
        ]);
    }

    /**
     * Generate operational report
     */
    public function operational(Request $request)
    {
        $request->validate([
            'date' => 'required|date',
            'format' => 'in:view,pdf,excel,csv,json',
        ]);

        $date = Carbon::parse($request->date);
        $format = $request->get('format', 'view');

        $reportData = $this->reportingService->generateOperationalReport($date);

        if ($format === 'view') {
            return view('admin.reports.operational', [
                'reportData' => $reportData,
                'date' => $date->toDateString(),
            ]);
        }

        return $this->exportReport($reportData, $format, [
            'title' => 'Operational Report',
            'filename' => 'operational_report_' . $date->format('Y-m-d'),
        ]);
    }

    /**
     * Get revenue analytics
     */
    public function revenueAnalytics(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $data = $this->analyticsService->getRevenueAnalytics($startDate, $endDate);

        return response()->json($data);
    }

    /**
     * Get booking analytics
     */
    public function bookingAnalytics(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $data = $this->analyticsService->getBookingAnalytics($startDate, $endDate);

        return response()->json($data);
    }

    /**
     * Get customer analytics
     */
    public function customerAnalytics(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $data = $this->analyticsService->getCustomerAnalytics($startDate, $endDate);

        return response()->json($data);
    }

    /**
     * Get service performance analytics
     */
    public function servicePerformance(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $data = $this->analyticsService->getServicePerformance($startDate, $endDate);

        return response()->json($data);
    }

    /**
     * Get staff performance analytics
     */
    public function staffPerformance(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $data = $this->analyticsService->getStaffPerformance($startDate, $endDate);

        return response()->json($data);
    }

    /**
     * Generate chart data
     */
    public function getChartData(Request $request): JsonResponse
    {
        $request->validate([
            'chart_type' => 'required|string',
            'data_source' => 'required|string',
            'start_date' => 'date',
            'end_date' => 'date',
        ]);

        $chartType = $request->chart_type;
        $dataSource = $request->data_source;
        $startDate = $request->start_date ? Carbon::parse($request->start_date) : now()->startOfMonth();
        $endDate = $request->end_date ? Carbon::parse($request->end_date) : now()->endOfMonth();

        $data = $this->getDataForChart($dataSource, $startDate, $endDate);
        $chartData = $this->visualizationService->generateChartData($data, $chartType, $request->only([
            'title', 'colors', 'xAxisLabel', 'yAxisLabel', 'showLegend'
        ]));

        return response()->json($chartData);
    }

    /**
     * Export GDPR customer data
     */
    public function exportGdprData(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'format' => 'in:json,pdf,excel',
        ]);

        $customerId = $request->customer_id;
        $format = $request->get('format', 'json');

        $exportData = $this->exportService->exportCustomerData($customerId, [
            'format' => $format,
        ]);

        return $this->downloadFile($exportData['file_path']);
    }

    /**
     * Download exported report file
     */
    public function download(Request $request)
    {
        $filePath = base64_decode($request->file);

        if (!Storage::exists($filePath)) {
            abort(404, 'File not found');
        }

        return $this->downloadFile($filePath);
    }

    /**
     * Get export statistics
     */
    public function exportStatistics(): JsonResponse
    {
        $stats = $this->exportService->getExportStatistics();

        return response()->json($stats);
    }

    /**
     * Clean up old exports
     */
    public function cleanupExports(Request $request): JsonResponse
    {
        $days = $request->get('days', 7);

        $this->exportService->cleanupOldExports($days);

        return response()->json([
            'message' => "Cleaned up exports older than {$days} days",
        ]);
    }

    /**
     * Create custom report
     */
    public function createCustomReport(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'template' => 'required|array',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'format' => 'in:pdf,excel,csv,json',
        ]);

        $startDate = Carbon::parse($request->start_date);
        $endDate = Carbon::parse($request->end_date);
        $template = $request->template;
        $format = $request->get('format', 'pdf');

        $reportData = $this->reportingService->generateCustomReport(
            $template,
            $startDate,
            $endDate
        );

        return $this->exportReport($reportData, $format, [
            'title' => $request->name,
            'filename' => str_replace(' ', '_', strtolower($request->name)) . '_' . now()->format('Y-m-d_H-i-s'),
        ]);
    }

    /**
     * Generate KPI cards data
     */
    public function getKpiCards(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date')) : now()->startOfMonth();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date')) : now()->endOfMonth();

        $kpis = $this->reportingService->getKPIs($startDate, $endDate);
        $cards = $this->visualizationService->generateKPICards($kpis);

        return response()->json($cards);
    }

    /**
     * Helper method to export reports
     */
    protected function exportReport(array $data, string $format, array $options = [])
    {
        try {
            $filePath = $this->exportService->export($data, $format, $options);

            if ($format === 'json') {
                return response()->json($data);
            }

            return $this->downloadFile($filePath);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to export report: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Helper method to download files
     */
    protected function downloadFile(string $filePath)
    {
        if (!Storage::exists($filePath)) {
            abort(404, 'File not found');
        }

        $fileName = basename($filePath);
        $mimeType = $this->getMimeType($filePath);

        return Response::make(Storage::get($filePath), 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Get MIME type for file
     */
    protected function getMimeType(string $filePath): string
    {
        $extension = pathinfo($filePath, PATHINFO_EXTENSION);

        return match ($extension) {
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv' => 'text/csv',
            'json' => 'application/json',
            'xml' => 'application/xml',
            default => 'application/octet-stream',
        };
    }

    /**
     * Get data for specific chart type
     */
    protected function getDataForChart(string $dataSource, Carbon $startDate, Carbon $endDate): array
    {
        return match ($dataSource) {
            'revenue_trends' => $this->analyticsService->getRevenueAnalytics($startDate, $endDate)['revenue_by_day'] ?? [],
            'booking_trends' => $this->analyticsService->getBookingAnalytics($startDate, $endDate)['booking_patterns']['by_day_of_week'] ?? [],
            'service_popularity' => $this->analyticsService->getServicePerformance($startDate, $endDate)['service_popularity'] ?? [],
            'customer_segments' => $this->analyticsService->getCustomerAnalytics($startDate, $endDate)['customer_segmentation'] ?? [],
            default => [],
        };
    }

    /**
     * Get available report types
     */
    protected function getAvailableReports(): array
    {
        return [
            [
                'name' => 'Executive Dashboard',
                'description' => 'High-level business metrics and KPIs',
                'route' => 'admin.reports.business-intelligence',
                'icon' => 'chart-line',
                'category' => 'Executive',
            ],
            [
                'name' => 'Daily Operations',
                'description' => 'Daily booking summary and staff workload',
                'route' => 'admin.reports.operational',
                'icon' => 'calendar-day',
                'category' => 'Operations',
            ],
            [
                'name' => 'Revenue Analysis',
                'description' => 'Detailed revenue trends and analytics',
                'route' => 'admin.reports.revenue-analytics',
                'icon' => 'coins',
                'category' => 'Financial',
            ],
            [
                'name' => 'Customer Insights',
                'description' => 'Customer behavior and retention analysis',
                'route' => 'admin.reports.customer-analytics',
                'icon' => 'users',
                'category' => 'Customer',
            ],
            [
                'name' => 'Service Performance',
                'description' => 'Service popularity and performance metrics',
                'route' => 'admin.reports.service-performance',
                'icon' => 'star',
                'category' => 'Services',
            ],
            [
                'name' => 'Staff Performance',
                'description' => 'Staff productivity and performance metrics',
                'route' => 'admin.reports.staff-performance',
                'icon' => 'user-tie',
                'category' => 'Staff',
            ],
        ];
    }
}