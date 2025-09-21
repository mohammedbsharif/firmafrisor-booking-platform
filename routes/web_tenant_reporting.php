<?php

use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\ScheduledReportsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Reporting Routes
|--------------------------------------------------------------------------
|
| These routes handle all reporting and analytics functionality for the
| multi-tenant booking platform. All routes are prefixed with 'admin'
| and require authentication and appropriate permissions.
|
*/

Route::middleware(['auth', 'tenant', 'permission:view-reports'])->prefix('admin')->group(function () {

    // Main Reports Dashboard
    Route::get('/reports', [ReportsController::class, 'index'])->name('admin.reports.index');

    // Real-time Dashboard Data
    Route::get('/reports/dashboard-data', [ReportsController::class, 'getDashboardData'])->name('admin.reports.dashboard-data');
    Route::get('/reports/real-time', [ReportsController::class, 'getRealTimeDashboard'])->name('admin.reports.real-time');

    // Business Intelligence Reports
    Route::get('/reports/business-intelligence', [ReportsController::class, 'businessIntelligence'])->name('admin.reports.business-intelligence');
    Route::get('/reports/operational', [ReportsController::class, 'operational'])->name('admin.reports.operational');

    // Analytics API Endpoints
    Route::prefix('reports/api')->group(function () {
        Route::get('/revenue-analytics', [ReportsController::class, 'revenueAnalytics'])->name('admin.reports.api.revenue-analytics');
        Route::get('/booking-analytics', [ReportsController::class, 'bookingAnalytics'])->name('admin.reports.api.booking-analytics');
        Route::get('/customer-analytics', [ReportsController::class, 'customerAnalytics'])->name('admin.reports.api.customer-analytics');
        Route::get('/service-performance', [ReportsController::class, 'servicePerformance'])->name('admin.reports.api.service-performance');
        Route::get('/staff-performance', [ReportsController::class, 'staffPerformance'])->name('admin.reports.api.staff-performance');
        Route::get('/chart-data', [ReportsController::class, 'getChartData'])->name('admin.reports.api.chart-data');
        Route::get('/kpi-cards', [ReportsController::class, 'getKpiCards'])->name('admin.reports.api.kpi-cards');
    });

    // Custom Report Generation
    Route::post('/reports/custom', [ReportsController::class, 'createCustomReport'])->name('admin.reports.custom');

    // GDPR Data Export
    Route::post('/reports/gdpr-export', [ReportsController::class, 'exportGdprData'])
        ->name('admin.reports.gdpr-export')
        ->middleware('permission:export-customer-data');

    // File Downloads
    Route::get('/reports/download/{file}', [ReportsController::class, 'download'])->name('admin.reports.download');

    // Export Management
    Route::get('/reports/export-statistics', [ReportsController::class, 'exportStatistics'])->name('admin.reports.export-statistics');
    Route::post('/reports/cleanup-exports', [ReportsController::class, 'cleanupExports'])
        ->name('admin.reports.cleanup-exports')
        ->middleware('permission:manage-exports');
});

/*
|--------------------------------------------------------------------------
| Scheduled Reports Routes
|--------------------------------------------------------------------------
|
| Routes for managing scheduled reports - automated report generation
| and delivery system.
|
*/

Route::middleware(['auth', 'tenant', 'permission:manage-scheduled-reports'])->prefix('admin/reports')->group(function () {

    // Scheduled Reports Management
    Route::resource('scheduled', ScheduledReportsController::class, [
        'names' => [
            'index' => 'admin.reports.scheduled.index',
            'create' => 'admin.reports.scheduled.create',
            'store' => 'admin.reports.scheduled.store',
            'show' => 'admin.reports.scheduled.show',
            'edit' => 'admin.reports.scheduled.edit',
            'update' => 'admin.reports.scheduled.update',
            'destroy' => 'admin.reports.scheduled.destroy',
        ]
    ]);

    // Scheduled Report Actions
    Route::post('/scheduled/{scheduledReport}/toggle', [ScheduledReportsController::class, 'toggle'])->name('admin.reports.scheduled.toggle');
    Route::post('/scheduled/{scheduledReport}/generate', [ScheduledReportsController::class, 'generateNow'])->name('admin.reports.scheduled.generate');
    Route::get('/scheduled/{scheduledReport}/preview', [ScheduledReportsController::class, 'preview'])->name('admin.reports.scheduled.preview');

    // Report Templates
    Route::get('/templates', [ScheduledReportsController::class, 'getTemplates'])->name('admin.reports.templates');

    // Process Due Reports (Manual Trigger)
    Route::post('/process-due', [ScheduledReportsController::class, 'processDueReports'])
        ->name('admin.reports.process-due')
        ->middleware('permission:process-scheduled-reports');
});

/*
|--------------------------------------------------------------------------
| API Routes for Scheduled Reports
|--------------------------------------------------------------------------
|
| API endpoints for scheduled reports management, useful for external
| integrations or JavaScript applications.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->prefix('api/admin/reports')->group(function () {

    // Scheduled Reports API
    Route::get('/scheduled', [ScheduledReportsController::class, 'apiIndex']);
    Route::post('/scheduled', [ScheduledReportsController::class, 'apiStore']);
    Route::get('/scheduled/{scheduledReport}', [ScheduledReportsController::class, 'apiShow']);
    Route::put('/scheduled/{scheduledReport}', [ScheduledReportsController::class, 'apiUpdate']);
    Route::delete('/scheduled/{scheduledReport}', [ScheduledReportsController::class, 'apiDestroy']);

    // Scheduled Report Actions API
    Route::post('/scheduled/{scheduledReport}/toggle', [ScheduledReportsController::class, 'toggle']);
    Route::post('/scheduled/{scheduledReport}/generate', [ScheduledReportsController::class, 'generateNow']);
    Route::get('/scheduled/{scheduledReport}/preview', [ScheduledReportsController::class, 'preview']);

    // Templates API
    Route::get('/templates', [ScheduledReportsController::class, 'getTemplates']);
});

/*
|--------------------------------------------------------------------------
| Customer Data Export Routes
|--------------------------------------------------------------------------
|
| Routes specifically for GDPR compliance and customer data exports.
| These require special permissions and logging.
|
*/

Route::middleware(['auth', 'tenant', 'permission:export-customer-data'])->prefix('admin/customers')->group(function () {

    // GDPR Data Export for specific customer
    Route::post('/{customer}/export-data', function(\App\Models\Tenant\Customer $customer, \Illuminate\Http\Request $request) {
        $request->validate([
            'format' => 'in:json,pdf,excel',
            'include_bookings' => 'boolean',
            'include_communications' => 'boolean',
        ]);

        $exportService = app(\App\Services\DataExportService::class);

        $options = [
            'format' => $request->get('format', 'json'),
            'include_bookings' => $request->boolean('include_bookings', true),
            'include_communications' => $request->boolean('include_communications', true),
        ];

        $result = $exportService->exportCustomerData($customer->id, $options);

        // Log the export for audit purposes
        activity()
            ->causedBy(auth()->user())
            ->performedOn($customer)
            ->withProperties([
                'export_format' => $options['format'],
                'file_path' => $result['file_path'],
                'gdpr_request' => true,
            ])
            ->log('Customer data exported for GDPR compliance');

        return response()->download(storage_path('app/' . $result['file_path']));

    })->name('admin.customers.export-data');

    // Bulk customer data export
    Route::post('/bulk-export', function(\Illuminate\Http\Request $request) {
        $request->validate([
            'customer_ids' => 'required|array',
            'customer_ids.*' => 'exists:customers,id',
            'format' => 'in:json,pdf,excel',
        ]);

        $exportService = app(\App\Services\DataExportService::class);
        $customers = \App\Models\Tenant\Customer::whereIn('id', $request->customer_ids)->get();

        $reports = [];
        foreach ($customers as $customer) {
            $result = $exportService->exportCustomerData($customer->id, [
                'format' => $request->get('format', 'json'),
            ]);

            $reports["customer_{$customer->id}"] = [
                'data' => $result['data'],
                'format' => $request->get('format', 'json'),
            ];
        }

        $zipPath = $exportService->batchExport($reports, [
            'create_zip' => true,
            'zip_filename' => 'bulk_customer_export_' . now()->format('Y-m-d_H-i-s') . '.zip',
        ]);

        return response()->download(storage_path('app/' . $zipPath['zip_file']));

    })->name('admin.customers.bulk-export');
});

/*
|--------------------------------------------------------------------------
| Report Webhook Routes
|--------------------------------------------------------------------------
|
| Routes for external systems to trigger report generation or receive
| report completion notifications.
|
*/

Route::middleware(['auth:sanctum', 'tenant'])->prefix('api/webhooks/reports')->group(function () {

    // Trigger report generation via webhook
    Route::post('/generate', function(\Illuminate\Http\Request $request) {
        $request->validate([
            'report_type' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'format' => 'in:pdf,excel,csv,json',
            'webhook_url' => 'nullable|url',
        ]);

        $reportingService = app(\App\Services\ReportingService::class);
        $exportService = app(\App\Services\DataExportService::class);

        $startDate = \Carbon\Carbon::parse($request->start_date);
        $endDate = \Carbon\Carbon::parse($request->end_date);

        // Generate report data
        $reportData = match ($request->report_type) {
            'executive_dashboard' => $reportingService->getExecutiveDashboard($startDate, $endDate),
            'business_intelligence' => $reportingService->generateBusinessIntelligenceReport($startDate, $endDate),
            'operational' => $reportingService->generateOperationalReport($startDate),
            default => throw new \InvalidArgumentException('Invalid report type'),
        };

        // Export the report
        $filePath = $exportService->export($reportData, $request->get('format', 'pdf'), [
            'title' => ucwords(str_replace('_', ' ', $request->report_type)) . ' Report',
            'filename' => $request->report_type . '_webhook_' . now()->format('Y-m-d_H-i-s'),
        ]);

        $response = [
            'success' => true,
            'report_type' => $request->report_type,
            'file_path' => $filePath,
            'download_url' => route('admin.reports.download', ['file' => base64_encode($filePath)]),
            'generated_at' => now()->toISOString(),
        ];

        // Send webhook notification if URL provided
        if ($request->webhook_url) {
            try {
                $client = new \GuzzleHttp\Client();
                $client->post($request->webhook_url, [
                    'json' => $response,
                    'timeout' => 30,
                ]);
            } catch (\Exception $e) {
                \Log::warning('Failed to send webhook notification', [
                    'url' => $request->webhook_url,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json($response);

    })->name('api.webhooks.reports.generate');

    // Report completion webhook endpoint
    Route::post('/completed', function(\Illuminate\Http\Request $request) {
        // This endpoint receives notifications when reports are completed
        // Useful for external systems to know when reports are ready

        $request->validate([
            'report_id' => 'required|string',
            'status' => 'required|in:completed,failed',
            'file_path' => 'required_if:status,completed|string',
            'error_message' => 'required_if:status,failed|string',
        ]);

        // Log the webhook notification
        \Log::info('Report completion webhook received', $request->all());

        // You could trigger additional processing here
        // such as sending notifications to users, updating external systems, etc.

        return response()->json(['received' => true]);

    })->name('api.webhooks.reports.completed');
});