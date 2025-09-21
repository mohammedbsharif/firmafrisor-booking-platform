<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SupportController;
use App\Http\Controllers\Admin\AuditController;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
|
| These routes are for the admin panel of the central application
| and include tenant management, system administration, and monitoring.
|
*/

Route::middleware(['auth', 'admin'])->group(function () {
    // Admin dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');

    // Tenant management
    Route::prefix('tenants')->group(function () {
        Route::get('/', [TenantController::class, 'index'])->name('admin.tenants.index');
        Route::get('/create', [TenantController::class, 'create'])->name('admin.tenants.create');
        Route::post('/', [TenantController::class, 'store'])->name('admin.tenants.store');
        Route::get('/{tenant}', [TenantController::class, 'show'])->name('admin.tenants.show');
        Route::get('/{tenant}/edit', [TenantController::class, 'edit'])->name('admin.tenants.edit');
        Route::put('/{tenant}', [TenantController::class, 'update'])->name('admin.tenants.update');
        Route::delete('/{tenant}', [TenantController::class, 'destroy'])->name('admin.tenants.destroy');

        // Tenant actions
        Route::post('/{tenant}/suspend', [TenantController::class, 'suspend'])->name('admin.tenants.suspend');
        Route::post('/{tenant}/activate', [TenantController::class, 'activate'])->name('admin.tenants.activate');
        Route::post('/{tenant}/migrate', [TenantController::class, 'migrate'])->name('admin.tenants.migrate');
        Route::get('/{tenant}/impersonate', [TenantController::class, 'impersonate'])->name('admin.tenants.impersonate');

        // Tenant domains
        Route::get('/{tenant}/domains', [TenantController::class, 'domains'])->name('admin.tenants.domains');
        Route::post('/{tenant}/domains', [TenantController::class, 'addDomain'])->name('admin.tenants.domains.add');
        Route::delete('/{tenant}/domains/{domain}', [TenantController::class, 'removeDomain'])->name('admin.tenants.domains.remove');
    });

    // User management
    Route::prefix('users')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('admin.users.index');
        Route::get('/create', [UserController::class, 'create'])->name('admin.users.create');
        Route::post('/', [UserController::class, 'store'])->name('admin.users.store');
        Route::get('/{user}', [UserController::class, 'show'])->name('admin.users.show');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->name('admin.users.edit');
        Route::put('/{user}', [UserController::class, 'update'])->name('admin.users.update');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('admin.users.destroy');

        // User actions
        Route::post('/{user}/suspend', [UserController::class, 'suspend'])->name('admin.users.suspend');
        Route::post('/{user}/activate', [UserController::class, 'activate'])->name('admin.users.activate');
        Route::post('/{user}/impersonate', [UserController::class, 'impersonate'])->name('admin.users.impersonate');
    });

    // Subscription management
    Route::prefix('subscriptions')->group(function () {
        Route::get('/', [SubscriptionController::class, 'index'])->name('admin.subscriptions.index');
        Route::get('/{subscription}', [SubscriptionController::class, 'show'])->name('admin.subscriptions.show');
        Route::post('/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('admin.subscriptions.cancel');
        Route::post('/{subscription}/resume', [SubscriptionController::class, 'resume'])->name('admin.subscriptions.resume');
        Route::put('/{subscription}/plan', [SubscriptionController::class, 'changePlan'])->name('admin.subscriptions.change-plan');

        // Payment management
        Route::get('/{subscription}/payments', [SubscriptionController::class, 'payments'])->name('admin.subscriptions.payments');
        Route::post('/{subscription}/refund', [SubscriptionController::class, 'refund'])->name('admin.subscriptions.refund');
    });

    // System management
    Route::prefix('system')->group(function () {
        Route::get('/overview', [SystemController::class, 'overview'])->name('admin.system.overview');
        Route::get('/health', [SystemController::class, 'health'])->name('admin.system.health');
        Route::get('/logs', [SystemController::class, 'logs'])->name('admin.system.logs');
        Route::get('/cache', [SystemController::class, 'cache'])->name('admin.system.cache');
        Route::post('/cache/clear', [SystemController::class, 'clearCache'])->name('admin.system.cache.clear');

        // Database management
        Route::get('/database', [SystemController::class, 'database'])->name('admin.system.database');
        Route::post('/database/backup', [SystemController::class, 'backup'])->name('admin.system.database.backup');
        Route::post('/database/migrate', [SystemController::class, 'migrate'])->name('admin.system.database.migrate');

        // Configuration
        Route::get('/config', [SystemController::class, 'config'])->name('admin.system.config');
        Route::put('/config', [SystemController::class, 'updateConfig'])->name('admin.system.config.update');
    });

    // Reports and analytics
    Route::prefix('reports')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('admin.reports.index');
        Route::get('/revenue', [ReportController::class, 'revenue'])->name('admin.reports.revenue');
        Route::get('/usage', [ReportController::class, 'usage'])->name('admin.reports.usage');
        Route::get('/tenants', [ReportController::class, 'tenants'])->name('admin.reports.tenants');
        Route::get('/performance', [ReportController::class, 'performance'])->name('admin.reports.performance');

        // Export reports
        Route::get('/export/{type}', [ReportController::class, 'export'])->name('admin.reports.export');
    });

    // Support and tickets
    Route::prefix('support')->group(function () {
        Route::get('/', [SupportController::class, 'index'])->name('admin.support.index');
        Route::get('/tickets', [SupportController::class, 'tickets'])->name('admin.support.tickets');
        Route::get('/tickets/{ticket}', [SupportController::class, 'showTicket'])->name('admin.support.tickets.show');
        Route::post('/tickets/{ticket}/reply', [SupportController::class, 'replyToTicket'])->name('admin.support.tickets.reply');
        Route::post('/tickets/{ticket}/close', [SupportController::class, 'closeTicket'])->name('admin.support.tickets.close');

        // Knowledge base
        Route::get('/knowledge-base', [SupportController::class, 'knowledgeBase'])->name('admin.support.knowledge-base');
        Route::get('/announcements', [SupportController::class, 'announcements'])->name('admin.support.announcements');
        Route::post('/announcements', [SupportController::class, 'createAnnouncement'])->name('admin.support.announcements.create');
    });

    // GDPR compliance management
    Route::prefix('gdpr')->group(function () {
        Route::get('/', [SystemController::class, 'gdpr'])->name('admin.gdpr.index');
        Route::get('/data-requests', [SystemController::class, 'dataRequests'])->name('admin.gdpr.data-requests');
        Route::post('/data-requests/{request}/approve', [SystemController::class, 'approveDataRequest'])->name('admin.gdpr.data-requests.approve');
        Route::get('/audit-log', [SystemController::class, 'auditLog'])->name('admin.gdpr.audit-log');
        Route::get('/consent-tracking', [SystemController::class, 'consentTracking'])->name('admin.gdpr.consent-tracking');
    });

    // Audit and Security Management
    Route::prefix('audit')->middleware('can:view-audit-logs')->group(function () {
        Route::get('/dashboard', [AuditController::class, 'dashboard'])->name('admin.audit.dashboard');
        Route::post('/search', [AuditController::class, 'search'])->name('admin.audit.search');
        Route::get('/logs/{auditLog}', [AuditController::class, 'show'])->name('admin.audit.show');

        // Export functionality
        Route::post('/export', [AuditController::class, 'export'])
            ->middleware('can:export-audit-logs')
            ->name('admin.audit.export');

        // Security alerts
        Route::get('/security-alerts', [AuditController::class, 'securityAlerts'])
            ->middleware('can:manage-security-alerts')
            ->name('admin.audit.security-alerts');
        Route::put('/security-alerts/{alert}', [AuditController::class, 'updateAlert'])
            ->middleware('can:manage-security-alerts')
            ->name('admin.audit.security-alerts.update');

        // User activity
        Route::get('/users/{user}/activity', [AuditController::class, 'userActivity'])
            ->middleware('can:view-user-activity')
            ->name('admin.audit.user-activity');

        // Compliance reports
        Route::get('/compliance', [AuditController::class, 'complianceReport'])
            ->middleware('can:view-compliance-reports')
            ->name('admin.audit.compliance');

        // Threat intelligence
        Route::get('/threat-intelligence', [AuditController::class, 'threatIntelligence'])
            ->middleware('can:manage-threat-intelligence')
            ->name('admin.audit.threat-intelligence');

        // Performance metrics
        Route::get('/performance', [AuditController::class, 'performanceMetrics'])
            ->name('admin.audit.performance');

        // Retention management
        Route::post('/retention/trigger', [AuditController::class, 'triggerRetention'])
            ->middleware('can:manage-audit-retention')
            ->name('admin.audit.retention.trigger');
    });

    // API management (for future integrations)
    Route::prefix('api')->group(function () {
        Route::get('/keys', [SystemController::class, 'apiKeys'])->name('admin.api.keys');
        Route::post('/keys', [SystemController::class, 'createApiKey'])->name('admin.api.keys.create');
        Route::delete('/keys/{key}', [SystemController::class, 'revokeApiKey'])->name('admin.api.keys.revoke');
        Route::get('/usage', [SystemController::class, 'apiUsage'])->name('admin.api.usage');
    });
});