<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant\ScheduledReport;
use App\Services\ScheduledReportService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class ScheduledReportsController extends Controller
{
    protected ScheduledReportService $scheduledReportService;

    public function __construct(ScheduledReportService $scheduledReportService)
    {
        $this->scheduledReportService = $scheduledReportService;
    }

    /**
     * Display scheduled reports
     */
    public function index()
    {
        $reports = $this->scheduledReportService->getScheduledReportsWithStatus();
        $templates = $this->scheduledReportService->getReportTemplates();

        return view('admin.reports.scheduled.index', [
            'reports' => $reports,
            'templates' => $templates,
        ]);
    }

    /**
     * Show the form for creating a new scheduled report
     */
    public function create()
    {
        $templates = $this->scheduledReportService->getReportTemplates();

        return view('admin.reports.scheduled.create', [
            'templates' => $templates,
        ]);
    }

    /**
     * Store a newly created scheduled report
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'report_type' => 'required|string',
            'schedule_type' => ['required', Rule::in(['daily', 'weekly', 'monthly', 'quarterly', 'yearly'])],
            'schedule_config' => 'nullable|array',
            'format' => ['required', Rule::in(['pdf', 'excel', 'csv', 'json'])],
            'recipients' => 'required|array|min:1',
            'recipients.*.email' => 'required|email',
            'recipients.*.name' => 'required|string',
            'filters' => 'nullable|array',
            'is_active' => 'boolean',
        ]);

        $errors = $this->scheduledReportService->validateReportConfig($validated);

        if (!empty($errors)) {
            return back()->withErrors($errors)->withInput();
        }

        try {
            $report = $this->scheduledReportService->createScheduledReport($validated);

            return redirect()
                ->route('admin.reports.scheduled.show', $report)
                ->with('success', 'Scheduled report created successfully.');

        } catch (\Exception $e) {
            return back()
                ->withErrors(['error' => 'Failed to create scheduled report: ' . $e->getMessage()])
                ->withInput();
        }
    }

    /**
     * Display the specified scheduled report
     */
    public function show(ScheduledReport $scheduledReport)
    {
        $history = $this->scheduledReportService->getReportHistory($scheduledReport);

        return view('admin.reports.scheduled.show', [
            'report' => $scheduledReport->load('creator'),
            'history' => $history,
        ]);
    }

    /**
     * Show the form for editing the specified scheduled report
     */
    public function edit(ScheduledReport $scheduledReport)
    {
        $templates = $this->scheduledReportService->getReportTemplates();

        return view('admin.reports.scheduled.edit', [
            'report' => $scheduledReport,
            'templates' => $templates,
        ]);
    }

    /**
     * Update the specified scheduled report
     */
    public function update(Request $request, ScheduledReport $scheduledReport)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'report_type' => 'required|string',
            'schedule_type' => ['required', Rule::in(['daily', 'weekly', 'monthly', 'quarterly', 'yearly'])],
            'schedule_config' => 'nullable|array',
            'format' => ['required', Rule::in(['pdf', 'excel', 'csv', 'json'])],
            'recipients' => 'required|array|min:1',
            'recipients.*.email' => 'required|email',
            'recipients.*.name' => 'required|string',
            'filters' => 'nullable|array',
            'is_active' => 'boolean',
        ]);

        $errors = $this->scheduledReportService->validateReportConfig($validated);

        if (!empty($errors)) {
            return back()->withErrors($errors)->withInput();
        }

        try {
            $report = $this->scheduledReportService->updateScheduledReport($scheduledReport, $validated);

            return redirect()
                ->route('admin.reports.scheduled.show', $report)
                ->with('success', 'Scheduled report updated successfully.');

        } catch (\Exception $e) {
            return back()
                ->withErrors(['error' => 'Failed to update scheduled report: ' . $e->getMessage()])
                ->withInput();
        }
    }

    /**
     * Remove the specified scheduled report
     */
    public function destroy(ScheduledReport $scheduledReport)
    {
        try {
            $this->scheduledReportService->deleteScheduledReport($scheduledReport);

            return redirect()
                ->route('admin.reports.scheduled.index')
                ->with('success', 'Scheduled report deleted successfully.');

        } catch (\Exception $e) {
            return back()
                ->withErrors(['error' => 'Failed to delete scheduled report: ' . $e->getMessage()]);
        }
    }

    /**
     * Toggle active status of scheduled report
     */
    public function toggle(ScheduledReport $scheduledReport): JsonResponse
    {
        try {
            $report = $this->scheduledReportService->toggleScheduledReport($scheduledReport);

            return response()->json([
                'success' => true,
                'is_active' => $report->is_active,
                'message' => $report->is_active ? 'Report activated' : 'Report deactivated',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to toggle report: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate report now (manual trigger)
     */
    public function generateNow(ScheduledReport $scheduledReport): JsonResponse
    {
        try {
            $result = $this->scheduledReportService->generateScheduledReport($scheduledReport);

            return response()->json([
                'success' => true,
                'message' => 'Report generated successfully',
                'file_path' => $result['file_path'],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Preview scheduled report
     */
    public function preview(ScheduledReport $scheduledReport): JsonResponse
    {
        try {
            $data = $this->scheduledReportService->previewScheduledReport($scheduledReport);

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to preview report: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all scheduled reports for API
     */
    public function apiIndex(): JsonResponse
    {
        $reports = $this->scheduledReportService->getScheduledReportsWithStatus();

        return response()->json([
            'reports' => $reports,
        ]);
    }

    /**
     * Get scheduled report details for API
     */
    public function apiShow(ScheduledReport $scheduledReport): JsonResponse
    {
        $history = $this->scheduledReportService->getReportHistory($scheduledReport);

        return response()->json([
            'report' => [
                'id' => $scheduledReport->id,
                'name' => $scheduledReport->name,
                'description' => $scheduledReport->description,
                'report_type' => $scheduledReport->report_type,
                'report_type_name' => $scheduledReport->report_type_name,
                'schedule_type' => $scheduledReport->schedule_type,
                'schedule_description' => $scheduledReport->schedule_description,
                'schedule_config' => $scheduledReport->schedule_config,
                'format' => $scheduledReport->format,
                'recipients' => $scheduledReport->recipients,
                'filters' => $scheduledReport->filters,
                'is_active' => $scheduledReport->is_active,
                'last_run_at' => $scheduledReport->last_run_at?->toISOString(),
                'next_run_at' => $scheduledReport->next_run_at?->toISOString(),
                'last_run_human' => $scheduledReport->last_run_human,
                'next_run_human' => $scheduledReport->next_run_human,
                'run_count' => $scheduledReport->run_count,
                'last_status' => $scheduledReport->last_status,
                'status_color' => $scheduledReport->status_color,
                'created_at' => $scheduledReport->created_at->toISOString(),
                'creator' => $scheduledReport->creator?->name,
            ],
            'history' => $history,
        ]);
    }

    /**
     * Create scheduled report via API
     */
    public function apiStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'report_type' => 'required|string',
            'schedule_type' => ['required', Rule::in(['daily', 'weekly', 'monthly', 'quarterly', 'yearly'])],
            'schedule_config' => 'nullable|array',
            'format' => ['required', Rule::in(['pdf', 'excel', 'csv', 'json'])],
            'recipients' => 'required|array|min:1',
            'recipients.*.email' => 'required|email',
            'recipients.*.name' => 'required|string',
            'filters' => 'nullable|array',
            'is_active' => 'boolean',
        ]);

        $errors = $this->scheduledReportService->validateReportConfig($validated);

        if (!empty($errors)) {
            return response()->json([
                'success' => false,
                'errors' => $errors,
            ], 422);
        }

        try {
            $report = $this->scheduledReportService->createScheduledReport($validated);

            return response()->json([
                'success' => true,
                'message' => 'Scheduled report created successfully',
                'report' => [
                    'id' => $report->id,
                    'name' => $report->name,
                    'next_run_at' => $report->next_run_at?->toISOString(),
                ],
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create scheduled report: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update scheduled report via API
     */
    public function apiUpdate(Request $request, ScheduledReport $scheduledReport): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'report_type' => 'required|string',
            'schedule_type' => ['required', Rule::in(['daily', 'weekly', 'monthly', 'quarterly', 'yearly'])],
            'schedule_config' => 'nullable|array',
            'format' => ['required', Rule::in(['pdf', 'excel', 'csv', 'json'])],
            'recipients' => 'required|array|min:1',
            'recipients.*.email' => 'required|email',
            'recipients.*.name' => 'required|string',
            'filters' => 'nullable|array',
            'is_active' => 'boolean',
        ]);

        $errors = $this->scheduledReportService->validateReportConfig($validated);

        if (!empty($errors)) {
            return response()->json([
                'success' => false,
                'errors' => $errors,
            ], 422);
        }

        try {
            $report = $this->scheduledReportService->updateScheduledReport($scheduledReport, $validated);

            return response()->json([
                'success' => true,
                'message' => 'Scheduled report updated successfully',
                'report' => [
                    'id' => $report->id,
                    'name' => $report->name,
                    'is_active' => $report->is_active,
                    'next_run_at' => $report->next_run_at?->toISOString(),
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update scheduled report: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete scheduled report via API
     */
    public function apiDestroy(ScheduledReport $scheduledReport): JsonResponse
    {
        try {
            $this->scheduledReportService->deleteScheduledReport($scheduledReport);

            return response()->json([
                'success' => true,
                'message' => 'Scheduled report deleted successfully',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete scheduled report: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get report templates
     */
    public function getTemplates(): JsonResponse
    {
        $templates = $this->scheduledReportService->getReportTemplates();

        return response()->json([
            'templates' => $templates,
        ]);
    }

    /**
     * Process due reports (for manual trigger)
     */
    public function processDueReports(): JsonResponse
    {
        try {
            $processedCount = $this->scheduledReportService->processDueReports();

            return response()->json([
                'success' => true,
                'message' => "Processed {$processedCount} due reports",
                'processed_count' => $processedCount,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to process due reports: ' . $e->getMessage(),
            ], 500);
        }
    }
}