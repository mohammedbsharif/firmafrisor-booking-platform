<?php

namespace App\Providers;

use App\Services\Audit\AuditLogger;
use App\Services\Audit\SecurityEventService;
use App\Services\Audit\ActivityTracker;
use App\Services\Audit\ThreatDetector;
use App\Services\Audit\LogRetentionService;
use App\Http\Middleware\AuditMiddleware;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Console\Scheduling\Schedule;

class AuditServiceProvider extends ServiceProvider
{
    /**
     * Register services
     */
    public function register(): void
    {
        // Register audit services as singletons
        $this->app->singleton(SecurityEventService::class);
        $this->app->singleton(ActivityTracker::class);
        $this->app->singleton(ThreatDetector::class);
        $this->app->singleton(LogRetentionService::class);

        $this->app->singleton(AuditLogger::class, function ($app) {
            return new AuditLogger(
                $app->make(SecurityEventService::class),
                $app->make(ActivityTracker::class),
                $app->make(ThreatDetector::class),
                $app->make(LogRetentionService::class)
            );
        });

        // Register middleware
        $this->app->singleton(AuditMiddleware::class, function ($app) {
            return new AuditMiddleware(
                $app->make(AuditLogger::class),
                $app->make(SecurityEventService::class)
            );
        });

        // Register configuration
        $this->mergeConfigFrom(
            __DIR__.'/../../config/audit.php',
            'audit'
        );
    }

    /**
     * Bootstrap services
     */
    public function boot(): void
    {
        // Register gates for audit permissions
        $this->registerGates();

        // Register scheduled tasks
        $this->registerScheduledTasks();

        // Register middleware
        $this->registerMiddleware();

        // Register event listeners
        $this->registerEventListeners();

        // Register commands
        $this->registerCommands();

        // Publish configuration
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/audit.php' => config_path('audit.php'),
            ], 'audit-config');
        }
    }

    /**
     * Register authorization gates
     */
    protected function registerGates(): void
    {
        Gate::define('view-audit-logs', function ($user) {
            return in_array($user->role, ['admin', 'super_admin']);
        });

        Gate::define('export-audit-logs', function ($user) {
            return in_array($user->role, ['admin', 'super_admin']);
        });

        Gate::define('manage-security-alerts', function ($user) {
            return in_array($user->role, ['admin', 'super_admin']);
        });

        Gate::define('view-user-activity', function ($user) {
            return in_array($user->role, ['admin', 'super_admin']);
        });

        Gate::define('manage-audit-retention', function ($user) {
            return $user->role === 'super_admin';
        });

        Gate::define('view-compliance-reports', function ($user) {
            return in_array($user->role, ['admin', 'super_admin']);
        });

        Gate::define('manage-threat-intelligence', function ($user) {
            return $user->role === 'super_admin';
        });
    }

    /**
     * Register scheduled tasks
     */
    protected function registerScheduledTasks(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);

            // Daily retention cleanup
            $schedule->command('audit:retention-cleanup --force')
                ->daily()
                ->at('02:00')
                ->withoutOverlapping()
                ->runInBackground();

            // Weekly comprehensive statistics
            $schedule->command('audit:statistics --range=7d --detailed --export=json')
                ->weekly()
                ->sundays()
                ->at('03:00');

            // Hourly security monitoring
            $schedule->call(function () {
                $securityService = app(SecurityEventService::class);
                $stats = $securityService->getSecurityStatistics(1);

                // Alert on high security activity
                if ($stats['suspicious_events'] > 10) {
                    // Send alert to administrators
                    \Illuminate\Support\Facades\Log::channel('security')->warning(
                        'High security activity detected',
                        $stats
                    );
                }
            })->hourly();

            // Daily user risk assessment
            $schedule->call(function () {
                $this->updateUserRiskScores();
            })->daily()->at('01:00');

            // Weekly threat intelligence cleanup
            $schedule->call(function () {
                $this->cleanupExpiredThreatIntelligence();
            })->weekly()->mondays()->at('04:00');
        });
    }

    /**
     * Register middleware
     */
    protected function registerMiddleware(): void
    {
        $router = $this->app['router'];

        // Register audit middleware
        $router->aliasMiddleware('audit', AuditMiddleware::class);

        // Apply audit middleware to all routes by default
        $router->pushMiddlewareToGroup('web', AuditMiddleware::class);
        $router->pushMiddlewareToGroup('api', AuditMiddleware::class);
    }

    /**
     * Register event listeners
     */
    protected function registerEventListeners(): void
    {
        // Listen for model events to trigger audit logging
        $this->app['events']->listen('eloquent.created: *', function ($eventName, $models) {
            foreach ($models as $model) {
                $this->logModelEvent($model, 'created');
            }
        });

        $this->app['events']->listen('eloquent.updated: *', function ($eventName, $models) {
            foreach ($models as $model) {
                $this->logModelEvent($model, 'updated', $model->getOriginal(), $model->getAttributes());
            }
        });

        $this->app['events']->listen('eloquent.deleted: *', function ($eventName, $models) {
            foreach ($models as $model) {
                $this->logModelEvent($model, 'deleted', $model->getOriginal());
            }
        });

        // Listen for authentication events
        $this->app['events']->listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            $auditLogger = app(AuditLogger::class);
            $auditLogger->logAuthentication('login', [
                'user_id' => $event->user->id,
                'guard' => $event->guard,
                'remember' => $event->remember,
            ]);
        });

        $this->app['events']->listen(\Illuminate\Auth\Events\Logout::class, function ($event) {
            $auditLogger = app(AuditLogger::class);
            $auditLogger->logAuthentication('logout', [
                'user_id' => $event->user->id,
                'guard' => $event->guard,
            ]);
        });

        $this->app['events']->listen(\Illuminate\Auth\Events\Failed::class, function ($event) {
            $auditLogger = app(AuditLogger::class);
            $auditLogger->logAuthentication('login_failed', [
                'guard' => $event->guard,
                'credentials' => ['email' => $event->credentials['email'] ?? null],
            ]);
        });
    }

    /**
     * Register console commands
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Console\Commands\AuditRetentionCleanup::class,
                \App\Console\Commands\AuditStatistics::class,
            ]);
        }
    }

    /**
     * Log model events
     */
    protected function logModelEvent($model, string $action, array $oldValues = [], array $newValues = []): void
    {
        // Skip non-tenant models or if not in tenant context
        if (!$this->shouldLogModel($model)) {
            return;
        }

        try {
            $auditLogger = app(AuditLogger::class);
            $auditLogger->logModelChange(
                $model,
                $action,
                $oldValues,
                $newValues,
                auth()->id()
            );
        } catch (\Exception $e) {
            // Don't let audit logging break the application
            \Illuminate\Support\Facades\Log::error('Failed to log model event', [
                'model' => get_class($model),
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Determine if model should be logged
     */
    protected function shouldLogModel($model): bool
    {
        // Skip if not a tenant model
        if (!isset($model->connection) || $model->connection !== 'tenant') {
            return false;
        }

        // Skip certain models that generate too much noise
        $skipModels = [
            \App\Models\Tenant\AuditLog::class,
            \App\Models\Tenant\SecurityEvent::class,
            \App\Models\Tenant\LoginAttempt::class,
        ];

        return !in_array(get_class($model), $skipModels);
    }

    /**
     * Update user risk scores
     */
    protected function updateUserRiskScores(): void
    {
        try {
            // Get all tenants and update risk scores
            $tenants = \App\Models\Central\Tenant::all();

            foreach ($tenants as $tenant) {
                tenancy()->initialize($tenant);

                \Illuminate\Support\Facades\DB::table('user_risk_profiles')
                    ->join('users', 'user_risk_profiles.user_id', '=', 'users.id')
                    ->where('users.is_active', true)
                    ->chunk(100, function ($profiles) {
                        foreach ($profiles as $profile) {
                            $this->calculateUserRiskScore($profile->user_id);
                        }
                    });
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to update user risk scores', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Calculate individual user risk score
     */
    protected function calculateUserRiskScore(int $userId): void
    {
        $riskFactors = [
            'recent_anomalies' => \Illuminate\Support\Facades\DB::table('activity_anomalies')
                ->where('user_id', $userId)
                ->where('detected_at', '>=', now()->subDays(7))
                ->count() * 0.2,

            'failed_logins' => \App\Models\Tenant\SecurityEvent::where('user_id', $userId)
                ->where('event_type', \App\Models\Tenant\SecurityEvent::EVENT_LOGIN_FAILED)
                ->where('occurred_at', '>=', now()->subDays(7))
                ->count() * 0.1,

            'off_hours_activity' => \Illuminate\Support\Facades\DB::table('user_activities')
                ->where('user_id', $userId)
                ->where('created_at', '>=', now()->subDays(7))
                ->whereRaw('HOUR(created_at) < 6 OR HOUR(created_at) > 22')
                ->count() * 0.05,

            'security_events' => \App\Models\Tenant\SecurityEvent::where('user_id', $userId)
                ->where('occurred_at', '>=', now()->subDays(7))
                ->count() * 0.15,
        ];

        $riskScore = min(1.0, array_sum($riskFactors));
        $riskLevel = $this->determineRiskLevel($riskScore);

        \Illuminate\Support\Facades\DB::table('user_risk_profiles')
            ->updateOrInsert(
                ['user_id' => $userId],
                [
                    'risk_score' => $riskScore,
                    'risk_level' => $riskLevel,
                    'risk_factors' => json_encode($riskFactors),
                    'last_assessment_at' => now(),
                    'updated_at' => now(),
                ]
            );
    }

    /**
     * Determine risk level from score
     */
    protected function determineRiskLevel(float $score): string
    {
        if ($score >= 0.8) return 'critical';
        if ($score >= 0.6) return 'high';
        if ($score >= 0.3) return 'medium';
        return 'low';
    }

    /**
     * Cleanup expired threat intelligence
     */
    protected function cleanupExpiredThreatIntelligence(): void
    {
        try {
            $deleted = \Illuminate\Support\Facades\DB::table('threat_intelligence')
                ->where('is_active', true)
                ->where('expires_at', '<', now())
                ->update(['is_active' => false, 'updated_at' => now()]);

            \Illuminate\Support\Facades\Log::info('Cleaned up expired threat intelligence', [
                'deactivated_count' => $deleted,
            ]);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to cleanup threat intelligence', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}