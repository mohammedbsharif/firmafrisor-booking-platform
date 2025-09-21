<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PerformanceController;

/*
|--------------------------------------------------------------------------
| Performance Monitoring Routes
|--------------------------------------------------------------------------
|
| API routes for performance monitoring, dashboard, and analytics.
| These routes are protected and require admin access.
|
*/

Route::middleware(['api', 'auth:sanctum'])->prefix('api/performance')->group(function () {

    // Dashboard and overview routes
    Route::get('/dashboard', [PerformanceController::class, 'dashboard'])->name('performance.dashboard');
    Route::get('/health', [PerformanceController::class, 'health'])->name('performance.health');
    Route::get('/metrics', [PerformanceController::class, 'metrics'])->name('performance.metrics');

    // Historical data and trends
    Route::get('/trends', [PerformanceController::class, 'trends'])->name('performance.trends');
    Route::get('/report', [PerformanceController::class, 'report'])->name('performance.report');

    // Alerts and monitoring
    Route::get('/alerts', [PerformanceController::class, 'alerts'])->name('performance.alerts');
    Route::post('/alerts/acknowledge', [PerformanceController::class, 'acknowledgeAlert'])->name('performance.alerts.acknowledge');

    // Analysis endpoints
    Route::get('/slow-endpoints', [PerformanceController::class, 'slowEndpoints'])->name('performance.slow-endpoints');
    Route::get('/errors', [PerformanceController::class, 'errors'])->name('performance.errors');
    Route::get('/resources', [PerformanceController::class, 'resources'])->name('performance.resources');
    Route::get('/capacity', [PerformanceController::class, 'capacity'])->name('performance.capacity');

    // Frontend performance
    Route::get('/web-vitals', [PerformanceController::class, 'webVitals'])->name('performance.web-vitals');

    // Load testing
    Route::post('/load-test', [PerformanceController::class, 'quickLoadTest'])->name('performance.load-test');

    // Export and reporting
    Route::post('/export', [PerformanceController::class, 'export'])->name('performance.export');

    // Optimization
    Route::get('/recommendations', [PerformanceController::class, 'recommendations'])->name('performance.recommendations');
});

// Public health check endpoint (no authentication required)
Route::get('/health', function () {
    return response()->json([
        'status' => 'healthy',
        'timestamp' => now()->toISOString(),
        'version' => config('app.version', '1.0.0'),
        'environment' => config('app.env'),
    ]);
})->name('health.check');

// Performance middleware test endpoint
Route::middleware(['api', 'performance.tracker'])->get('/api/performance-test', function () {
    // Simulate some work
    usleep(rand(50000, 200000)); // 50-200ms delay

    return response()->json([
        'message' => 'Performance test endpoint',
        'timestamp' => now()->toISOString(),
        'random_delay' => true,
    ]);
})->name('performance.test');