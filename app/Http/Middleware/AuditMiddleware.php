<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use App\Services\Audit\SecurityEventService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class AuditMiddleware
{
    protected AuditLogger $auditLogger;
    protected SecurityEventService $securityService;

    public function __construct(AuditLogger $auditLogger, SecurityEventService $securityService)
    {
        $this->auditLogger = $auditLogger;
        $this->securityService = $securityService;
    }

    /**
     * Handle an incoming request
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);

        // Pre-request security checks
        $this->performPreRequestSecurityChecks($request);

        // Process the request
        $response = $next($request);

        // Post-request audit logging
        $this->performPostRequestAudit($request, $response, $startTime);

        return $response;
    }

    /**
     * Perform security checks before processing request
     */
    protected function performPreRequestSecurityChecks(Request $request): void
    {
        $ipAddress = $request->ip();

        // Check if IP is blocked
        if (Cache::has("blocked_ip:{$ipAddress}")) {
            abort(403, 'Access denied');
        }

        // Check if IP is rate limited
        if (Cache::has("rate_limited:{$ipAddress}")) {
            abort(429, 'Too Many Requests');
        }

        // Check for SQL injection attempts
        if ($this->securityService->detectSqlInjection($request->all())) {
            $this->auditLogger->logSecurityViolation('SQL injection attempt detected', [
                'ip_address' => $ipAddress,
                'url' => $request->fullUrl(),
                'input_data' => $this->sanitizeInputForLogging($request->all()),
            ]);
            abort(400, 'Bad Request');
        }

        // Check for XSS attempts
        if ($this->securityService->detectXssAttempt($request->all())) {
            $this->auditLogger->logSecurityViolation('XSS attempt detected', [
                'ip_address' => $ipAddress,
                'url' => $request->fullUrl(),
                'input_data' => $this->sanitizeInputForLogging($request->all()),
            ]);
            abort(400, 'Bad Request');
        }

        // Check for brute force attacks
        if ($request->is('*/login') && $this->securityService->detectBruteForceAttack($ipAddress, 'ip')) {
            abort(429, 'Too Many Login Attempts');
        }

        // Check for credential stuffing
        if ($request->is('*/login') && $this->securityService->detectCredentialStuffing()) {
            abort(429, 'Suspicious Activity Detected');
        }

        // Check for data scraping
        if ($this->securityService->detectDataScraping()) {
            abort(429, 'Rate Limit Exceeded');
        }

        // Track request rate
        $this->trackRequestRate($ipAddress);
    }

    /**
     * Perform audit logging after request processing
     */
    protected function performPostRequestAudit(Request $request, Response $response, float $startTime): void
    {
        $executionTime = round((microtime(true) - $startTime) * 1000, 2);

        // Skip audit logging for certain routes
        if ($this->shouldSkipAudit($request)) {
            return;
        }

        $auditData = [
            'category' => $this->determineCategory($request),
            'action' => $this->determineAction($request, $response),
            'description' => $this->generateDescription($request, $response),
            'severity' => $this->determineSeverity($request, $response),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'route' => optional($request->route())->getName(),
            'execution_time_ms' => $executionTime,
            'response_status' => $response->getStatusCode(),
            'response_size' => strlen($response->getContent()),
            'memory_usage_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
            'source' => $this->detectSource($request),
            'business_process' => $this->detectBusinessProcess($request),
        ];

        // Add request data for specific routes
        if ($this->shouldLogRequestData($request)) {
            $auditData['metadata'] = [
                'request_data' => $this->sanitizeInputForLogging($request->all()),
                'query_parameters' => $request->query(),
            ];
        }

        // Add response data for API requests
        if ($request->is('api/*') && $response->getStatusCode() >= 400) {
            $auditData['metadata']['response_data'] = [
                'status' => $response->getStatusCode(),
                'error' => $this->extractErrorFromResponse($response),
            ];
        }

        // Log authentication events
        if ($this->isAuthenticationEvent($request)) {
            $this->logAuthenticationEvent($request, $response, $auditData);
        }

        // Log data access events
        if ($this->isDataAccessEvent($request)) {
            $this->logDataAccessEvent($request, $response, $auditData);
        }

        // Log administrative events
        if ($this->isAdministrativeEvent($request)) {
            $this->logAdministrativeEvent($request, $response, $auditData);
        }

        // Log security events
        if ($this->isSecurityEvent($request, $response)) {
            $this->logSecurityEvent($request, $response, $auditData);
        }

        // Log general audit event
        $this->auditLogger->log($auditData);

        // Perform post-request security analysis
        $this->performPostRequestSecurityAnalysis($request, $response);
    }

    /**
     * Log authentication events
     */
    protected function logAuthenticationEvent(Request $request, Response $response, array $baseData): void
    {
        $eventType = $this->getAuthenticationEventType($request, $response);

        $authData = array_merge($baseData, [
            'category' => AuditLogger::CATEGORY_AUTHENTICATION,
            'action' => $eventType,
            'gdpr_relevant' => true,
            'is_sensitive' => true,
        ]);

        // Add specific authentication context
        if ($eventType === 'login_failed') {
            $authData['metadata']['failure_reason'] = $this->extractFailureReason($response);
        }

        if ($request->has('email')) {
            $authData['metadata']['attempted_email'] = $request->input('email');
        }

        $this->auditLogger->logAuthentication($eventType, $authData);
    }

    /**
     * Log data access events
     */
    protected function logDataAccessEvent(Request $request, Response $response, array $baseData): void
    {
        $dataType = $this->detectDataType($request);
        $purpose = $this->detectAccessPurpose($request);

        $accessData = array_merge($baseData, [
            'category' => AuditLogger::CATEGORY_DATA_ACCESS,
            'gdpr_relevant' => $this->isGdprRelevantData($dataType),
            'is_sensitive' => $this->isSensitiveData($dataType),
            'legal_basis' => $this->determineLegalBasis($request, $dataType),
        ]);

        $this->auditLogger->logDataAccess($dataType, $purpose, $accessData);
    }

    /**
     * Log administrative events
     */
    protected function logAdministrativeEvent(Request $request, Response $response, array $baseData): void
    {
        $action = $this->getAdministrativeAction($request);
        $description = $this->getAdministrativeDescription($request, $response);

        $adminData = array_merge($baseData, [
            'category' => AuditLogger::CATEGORY_ADMINISTRATION,
            'severity' => AuditLogger::LEVEL_HIGH,
            'requires_notification' => true,
            'is_sensitive' => true,
        ]);

        $this->auditLogger->logAdministrativeAction($action, $description, $adminData);
    }

    /**
     * Log security events
     */
    protected function logSecurityEvent(Request $request, Response $response, array $baseData): void
    {
        $violation = $this->detectSecurityViolation($request, $response);

        if ($violation) {
            $securityData = array_merge($baseData, [
                'category' => AuditLogger::CATEGORY_SECURITY,
                'severity' => AuditLogger::LEVEL_HIGH,
                'requires_notification' => true,
                'is_sensitive' => true,
            ]);

            $this->auditLogger->logSecurityViolation($violation, $securityData);
        }
    }

    /**
     * Perform post-request security analysis
     */
    protected function performPostRequestSecurityAnalysis(Request $request, Response $response): void
    {
        $userId = auth()->id();

        // Check for account takeover indicators
        if ($userId && $this->securityService->detectAccountTakeover($userId)) {
            // Handled by SecurityEventService
        }

        // Update user activity rate tracking
        if ($userId) {
            $this->updateUserActivityRate($userId);
        }

        // Track failed authentication attempts
        if ($this->isFailedAuthentication($request, $response)) {
            $this->trackFailedAuthentication($request);
        }
    }

    /**
     * Helper methods
     */

    protected function shouldSkipAudit(Request $request): bool
    {
        $skipRoutes = [
            'health-check',
            'ping',
            'status',
            'metrics',
        ];

        $routeName = optional($request->route())->getName();

        return in_array($routeName, $skipRoutes) ||
               $request->is('assets/*') ||
               $request->is('css/*') ||
               $request->is('js/*') ||
               $request->is('images/*');
    }

    protected function determineCategory(Request $request): string
    {
        if ($request->is('*/login') || $request->is('*/logout') || $request->is('*/register')) {
            return AuditLogger::CATEGORY_AUTHENTICATION;
        }

        if ($request->is('admin/*')) {
            return AuditLogger::CATEGORY_ADMINISTRATION;
        }

        if ($request->is('api/bookings/*') || $request->is('*/bookings/*')) {
            return AuditLogger::CATEGORY_BOOKING;
        }

        if ($request->is('api/customers/*') || $request->is('*/customers/*')) {
            return AuditLogger::CATEGORY_DATA_ACCESS;
        }

        return AuditLogger::CATEGORY_SYSTEM;
    }

    protected function determineAction(Request $request, Response $response): string
    {
        $method = $request->method();
        $status = $response->getStatusCode();

        if ($status >= 400) {
            return 'error_' . strtolower($method);
        }

        return match($method) {
            'GET' => 'viewed',
            'POST' => 'created',
            'PUT', 'PATCH' => 'updated',
            'DELETE' => 'deleted',
            default => strtolower($method),
        };
    }

    protected function generateDescription(Request $request, Response $response): string
    {
        $action = $this->determineAction($request, $response);
        $resource = $this->extractResourceName($request);

        return ucfirst($action) . ' ' . $resource;
    }

    protected function determineSeverity(Request $request, Response $response): string
    {
        $status = $response->getStatusCode();

        if ($status >= 500) return AuditLogger::LEVEL_HIGH;
        if ($status >= 400) return AuditLogger::LEVEL_MEDIUM;
        if ($request->is('admin/*')) return AuditLogger::LEVEL_MEDIUM;

        return AuditLogger::LEVEL_LOW;
    }

    protected function detectSource(Request $request): string
    {
        if ($request->is('api/*')) return 'api';
        if ($request->header('X-Mobile-App')) return 'mobile_app';
        return 'web';
    }

    protected function detectBusinessProcess(Request $request): ?string
    {
        if ($request->is('*/bookings/*')) return 'booking_management';
        if ($request->is('*/customers/*')) return 'customer_management';
        if ($request->is('*/users/*')) return 'user_management';
        if ($request->is('admin/*')) return 'administration';

        return null;
    }

    protected function shouldLogRequestData(Request $request): bool
    {
        return $request->isMethod('POST') ||
               $request->isMethod('PUT') ||
               $request->isMethod('PATCH') ||
               $request->is('api/*');
    }

    protected function sanitizeInputForLogging(array $data): array
    {
        $sensitiveFields = [
            'password', 'password_confirmation', 'token', 'secret',
            'credit_card', 'ssn', 'bank_account', 'two_factor_code'
        ];

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $sensitiveFields)) {
                $data[$key] = '[REDACTED]';
            }
        }

        return $data;
    }

    protected function extractErrorFromResponse(Response $response): ?string
    {
        $content = $response->getContent();

        if ($content) {
            $decoded = json_decode($content, true);
            return $decoded['message'] ?? $decoded['error'] ?? null;
        }

        return null;
    }

    protected function isAuthenticationEvent(Request $request): bool
    {
        return $request->is('*/login') ||
               $request->is('*/logout') ||
               $request->is('*/register') ||
               $request->is('*/verify-2fa') ||
               $request->is('*/password/*');
    }

    protected function isDataAccessEvent(Request $request): bool
    {
        return $request->is('*/customers/*') ||
               $request->is('*/bookings/*') ||
               $request->is('*/export/*') ||
               $request->is('api/customers/*') ||
               $request->is('api/bookings/*');
    }

    protected function isAdministrativeEvent(Request $request): bool
    {
        return $request->is('admin/*') ||
               $request->is('*/settings/*') ||
               $request->is('*/configuration/*');
    }

    protected function isSecurityEvent(Request $request, Response $response): bool
    {
        return $response->getStatusCode() === 403 ||
               $response->getStatusCode() === 401 ||
               $request->is('*/admin/*') && !auth()->user()?->isAdmin();
    }

    protected function getAuthenticationEventType(Request $request, Response $response): string
    {
        if ($request->is('*/login')) {
            return $response->getStatusCode() === 200 ? 'login' : 'login_failed';
        }

        if ($request->is('*/logout')) {
            return 'logout';
        }

        if ($request->is('*/register')) {
            return $response->getStatusCode() === 201 ? 'register' : 'register_failed';
        }

        if ($request->is('*/verify-2fa')) {
            return $response->getStatusCode() === 200 ? '2fa_verified' : '2fa_failed';
        }

        return 'auth_unknown';
    }

    protected function extractFailureReason(Response $response): ?string
    {
        return $this->extractErrorFromResponse($response);
    }

    protected function detectDataType(Request $request): string
    {
        if ($request->is('*/customers/*')) return 'customer';
        if ($request->is('*/bookings/*')) return 'booking';
        if ($request->is('*/users/*')) return 'user';

        return 'unknown';
    }

    protected function detectAccessPurpose(Request $request): string
    {
        if ($request->isMethod('GET')) return 'view';
        if ($request->isMethod('POST')) return 'create';
        if ($request->isMethod('PUT') || $request->isMethod('PATCH')) return 'update';
        if ($request->isMethod('DELETE')) return 'delete';
        if ($request->is('*/export/*')) return 'export';

        return 'unknown';
    }

    protected function isGdprRelevantData(string $dataType): bool
    {
        return in_array($dataType, ['customer', 'user', 'booking']);
    }

    protected function isSensitiveData(string $dataType): bool
    {
        return in_array($dataType, ['customer', 'user']);
    }

    protected function determineLegalBasis(Request $request, string $dataType): string
    {
        // Simplified legal basis determination
        if ($request->is('*/export/*')) return 'data_subject_request';
        if ($dataType === 'booking') return 'contract';
        return 'legitimate_interest';
    }

    protected function getAdministrativeAction(Request $request): string
    {
        $path = $request->path();

        if (str_contains($path, 'users')) return 'user_management';
        if (str_contains($path, 'settings')) return 'settings_change';
        if (str_contains($path, 'configuration')) return 'configuration_change';

        return 'admin_action';
    }

    protected function getAdministrativeDescription(Request $request, Response $response): string
    {
        $action = $this->getAdministrativeAction($request);
        $method = $request->method();

        return "Administrative {$action} via {$method}";
    }

    protected function detectSecurityViolation(Request $request, Response $response): ?string
    {
        if ($response->getStatusCode() === 403) {
            return 'Access denied';
        }

        if ($response->getStatusCode() === 401) {
            return 'Unauthorized access attempt';
        }

        return null;
    }

    protected function trackRequestRate(string $ipAddress): void
    {
        $key = "request_rate:{$ipAddress}";
        $currentRate = Cache::get($key, 0);
        Cache::put($key, $currentRate + 1, 60); // Track for 1 minute
    }

    protected function updateUserActivityRate(int $userId): void
    {
        $key = "user_activity_rate:{$userId}";
        $currentRate = Cache::get($key, 0);
        Cache::put($key, $currentRate + 1, 300); // Track for 5 minutes
    }

    protected function isFailedAuthentication(Request $request, Response $response): bool
    {
        return $request->is('*/login') && $response->getStatusCode() !== 200;
    }

    protected function trackFailedAuthentication(Request $request): void
    {
        $email = $request->input('email');
        if ($email) {
            $key = "failed_auth:{$email}";
            $failures = Cache::get($key, 0);
            Cache::put($key, $failures + 1, 900); // Track for 15 minutes
        }
    }

    protected function extractResourceName(Request $request): string
    {
        $path = $request->path();
        $segments = explode('/', $path);

        // Try to extract meaningful resource name
        foreach ($segments as $segment) {
            if (in_array($segment, ['bookings', 'customers', 'users', 'services'])) {
                return $segment;
            }
        }

        return 'resource';
    }
}