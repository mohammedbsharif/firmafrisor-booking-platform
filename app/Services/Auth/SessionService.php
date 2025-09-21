<?php

namespace App\Services\Auth;

use App\Models\Tenant\User;
use App\Models\Tenant\UserSession;
use App\Models\Tenant\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class SessionService
{
    /**
     * Create a new session for user
     */
    public function createSession(User $user, Request $request, bool $remember = false): UserSession
    {
        $sessionId = Str::random(128);
        $deviceFingerprint = $this->generateDeviceFingerprint($request);
        $locationData = $this->getLocationData($request->ip());

        // Session duration
        $lifetime = $remember
            ? config('auth.session.remember_lifetime', 43200) // 30 days in minutes
            : config('session.lifetime', 120); // 2 hours

        // Clean up old sessions for this user
        $this->cleanupOldSessions($user->id);

        // Create session record
        $session = UserSession::create([
            'user_id' => $user->id,
            'session_id' => $sessionId,
            'device_name' => $this->getDeviceName($request),
            'device_fingerprint' => $deviceFingerprint,
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'location_data' => $locationData,
            'is_current' => true,
            'last_activity' => now(),
            'expires_at' => now()->addMinutes($lifetime),
            'created_at' => now(),
        ]);

        // Mark as current session
        $session->markAsCurrent();

        // Store session in cache for quick access
        $this->cacheSession($session);

        return $session;
    }

    /**
     * Get session by ID
     */
    public function getSession(string $sessionId): ?UserSession
    {
        // Try cache first
        $cached = Cache::get("session:{$sessionId}");
        if ($cached) {
            return UserSession::find($cached['id']);
        }

        // Fallback to database
        $session = UserSession::where('session_id', $sessionId)->first();
        if ($session && $session->isActive()) {
            $this->cacheSession($session);
            return $session;
        }

        return null;
    }

    /**
     * Validate and refresh session
     */
    public function validateSession(string $sessionId, Request $request): array
    {
        $session = $this->getSession($sessionId);

        if (!$session) {
            return [
                'valid' => false,
                'error' => 'Session not found'
            ];
        }

        if ($session->isExpired()) {
            $this->invalidateSession($sessionId);
            SecurityEvent::log(
                SecurityEvent::EVENT_SESSION_EXPIRED,
                $session->user_id,
                SecurityEvent::SEVERITY_LOW,
                eventData: ['session_id' => $sessionId]
            );

            return [
                'valid' => false,
                'error' => 'Session expired'
            ];
        }

        // Check for session hijacking indicators
        $hijackingCheck = $this->checkSessionHijacking($session, $request);
        if (!$hijackingCheck['safe']) {
            $this->invalidateSession($sessionId);
            SecurityEvent::logSuspiciousActivity(
                $session->user_id,
                'Possible session hijacking detected',
                $hijackingCheck['reasons'],
                SecurityEvent::SEVERITY_CRITICAL
            );

            return [
                'valid' => false,
                'error' => 'Session security violation detected'
            ];
        }

        // Update last activity
        $this->updateSessionActivity($session, $request);

        return [
            'valid' => true,
            'session' => $session,
            'user' => $session->user
        ];
    }

    /**
     * Invalidate session
     */
    public function invalidateSession(string $sessionId): bool
    {
        $session = UserSession::where('session_id', $sessionId)->first();

        if ($session) {
            $session->invalidate();
            $this->removeCachedSession($sessionId);
            return true;
        }

        return false;
    }

    /**
     * Invalidate all sessions for user
     */
    public function invalidateAllUserSessions(int $userId, ?string $exceptSessionId = null): int
    {
        $query = UserSession::where('user_id', $userId)->active();

        if ($exceptSessionId) {
            $query->where('session_id', '!=', $exceptSessionId);
        }

        $sessions = $query->get();

        foreach ($sessions as $session) {
            $session->invalidate();
            $this->removeCachedSession($session->session_id);
        }

        return $sessions->count();
    }

    /**
     * Get active sessions for user
     */
    public function getUserActiveSessions(int $userId): \Illuminate\Database\Eloquent\Collection
    {
        return UserSession::where('user_id', $userId)
            ->active()
            ->orderBy('last_activity', 'desc')
            ->get();
    }

    /**
     * Get current session for user
     */
    public function getCurrentSession(int $userId): ?UserSession
    {
        return UserSession::where('user_id', $userId)
            ->current()
            ->active()
            ->first();
    }

    /**
     * Check concurrent session limit
     */
    public function checkConcurrentSessionLimit(User $user): array
    {
        $activeSessions = $this->getUserActiveSessions($user->id);
        $maxSessions = $user->max_concurrent_sessions;

        if ($activeSessions->count() >= $maxSessions) {
            // Invalidate oldest sessions to make room
            $sessionsToRemove = $activeSessions->sortBy('last_activity')
                ->take($activeSessions->count() - $maxSessions + 1);

            foreach ($sessionsToRemove as $session) {
                $this->invalidateSession($session->session_id);
            }

            SecurityEvent::log(
                'concurrent_session_limit_exceeded',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: [
                    'max_sessions' => $maxSessions,
                    'invalidated_sessions' => $sessionsToRemove->count()
                ]
            );

            return [
                'limit_exceeded' => true,
                'invalidated_count' => $sessionsToRemove->count()
            ];
        }

        return [
            'limit_exceeded' => false,
            'active_sessions' => $activeSessions->count(),
            'max_sessions' => $maxSessions
        ];
    }

    /**
     * Generate device fingerprint
     */
    protected function generateDeviceFingerprint(Request $request): string
    {
        $components = [
            $request->header('User-Agent', ''),
            $request->header('Accept-Language', ''),
            $request->header('Accept-Encoding', ''),
            $request->server('HTTP_X_FORWARDED_FOR', ''),
        ];

        return hash('sha256', implode('|', $components));
    }

    /**
     * Get device name from user agent
     */
    protected function getDeviceName(Request $request): ?string
    {
        $userAgent = $request->header('User-Agent', '');

        // Simple device detection
        if (preg_match('/Mobile|Android|iPhone|iPad/', $userAgent)) {
            if (preg_match('/iPhone/', $userAgent)) return 'iPhone';
            if (preg_match('/iPad/', $userAgent)) return 'iPad';
            if (preg_match('/Android/', $userAgent)) return 'Android Device';
            return 'Mobile Device';
        }

        if (preg_match('/Chrome/', $userAgent)) return 'Chrome Browser';
        if (preg_match('/Firefox/', $userAgent)) return 'Firefox Browser';
        if (preg_match('/Safari/', $userAgent)) return 'Safari Browser';
        if (preg_match('/Edge/', $userAgent)) return 'Edge Browser';

        return 'Desktop Computer';
    }

    /**
     * Get location data from IP
     */
    protected function getLocationData(string $ipAddress): ?array
    {
        // Skip for local/private IPs
        if (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }

        // This would integrate with a geolocation service
        // For now, return null - implement with your preferred service
        return null;
    }

    /**
     * Cache session for quick access
     */
    protected function cacheSession(UserSession $session): void
    {
        Cache::put(
            "session:{$session->session_id}",
            [
                'id' => $session->id,
                'user_id' => $session->user_id,
                'expires_at' => $session->expires_at->timestamp,
            ],
            now()->diffInSeconds($session->expires_at)
        );
    }

    /**
     * Remove cached session
     */
    protected function removeCachedSession(string $sessionId): void
    {
        Cache::forget("session:{$sessionId}");
    }

    /**
     * Update session activity
     */
    protected function updateSessionActivity(UserSession $session, Request $request): void
    {
        // Only update if last activity was more than 5 minutes ago
        if ($session->last_activity->addMinutes(5)->isPast()) {
            $session->update([
                'last_activity' => now(),
                'ip_address' => $request->ip(), // Track IP changes
            ]);

            // Update cache
            $this->cacheSession($session);
        }
    }

    /**
     * Check for session hijacking indicators
     */
    protected function checkSessionHijacking(UserSession $session, Request $request): array
    {
        $reasons = [];
        $safe = true;

        // Check device fingerprint change
        $currentFingerprint = $this->generateDeviceFingerprint($request);
        if ($session->device_fingerprint !== $currentFingerprint) {
            $reasons[] = 'Device fingerprint changed';
            // This might be too strict for some environments
            // $safe = false;
        }

        // Check for dramatic IP changes (different countries/regions)
        $currentIp = $request->ip();
        if ($session->ip_address !== $currentIp) {
            // This would need IP geolocation to determine if it's suspicious
            $reasons[] = "IP address changed from {$session->ip_address} to {$currentIp}";
        }

        // Check for impossible travel time
        if ($session->location_data && count($reasons) > 0) {
            // Calculate if the location change is physically possible
            // This requires geolocation data
        }

        // Check session age
        $sessionAge = $session->created_at->diffInHours(now());
        if ($sessionAge > 48) { // Sessions older than 48 hours are suspicious
            $reasons[] = 'Session age exceeds security threshold';
            $safe = false;
        }

        return [
            'safe' => $safe,
            'reasons' => $reasons
        ];
    }

    /**
     * Clean up old sessions for user
     */
    protected function cleanupOldSessions(int $userId): void
    {
        // Keep only the 10 most recent sessions
        UserSession::cleanupOldSessions($userId, 10);
    }

    /**
     * Force logout user from all devices
     */
    public function forceLogoutUser(int $userId, ?string $reason = null): array
    {
        $sessionCount = $this->invalidateAllUserSessions($userId);

        // Update user to force logout
        $user = User::find($userId);
        if ($user) {
            $user->update(['force_logout_at' => now()]);
        }

        SecurityEvent::log(
            'force_logout_all_devices',
            $userId,
            SecurityEvent::SEVERITY_HIGH,
            eventData: [
                'reason' => $reason,
                'sessions_invalidated' => $sessionCount
            ]
        );

        return [
            'success' => true,
            'sessions_invalidated' => $sessionCount,
            'message' => "User has been logged out from all devices."
        ];
    }

    /**
     * Get session statistics
     */
    public function getSessionStatistics(): array
    {
        $activeSessions = UserSession::active()->count();
        $totalSessions = UserSession::count();
        $uniqueUsers = UserSession::active()->distinct('user_id')->count();

        return [
            'active_sessions' => $activeSessions,
            'total_sessions' => $totalSessions,
            'unique_active_users' => $uniqueUsers,
            'average_sessions_per_user' => $uniqueUsers > 0 ? round($activeSessions / $uniqueUsers, 2) : 0,
        ];
    }

    /**
     * Clean up expired sessions
     */
    public function cleanupExpiredSessions(): int
    {
        return UserSession::cleanupExpired();
    }

    /**
     * Get suspicious sessions
     */
    public function getSuspiciousSessions(int $hours = 24): \Illuminate\Database\Eloquent\Collection
    {
        $suspiciousThreshold = now()->subHours($hours);

        return UserSession::where('created_at', '>=', $suspiciousThreshold)
            ->whereHas('user.securityEvents', function ($query) use ($suspiciousThreshold) {
                $query->where('is_suspicious', true)
                    ->where('occurred_at', '>=', $suspiciousThreshold);
            })
            ->with(['user'])
            ->get();
    }
}