<?php

namespace App\Services\Auth;

use App\Models\Tenant\User;
use App\Models\Tenant\LoginAttempt;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\UserSession;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Http\Request;

class AuthenticationService
{
    protected TwoFactorService $twoFactorService;
    protected SessionService $sessionService;
    protected PasswordService $passwordService;

    public function __construct(
        TwoFactorService $twoFactorService,
        SessionService $sessionService,
        PasswordService $passwordService
    ) {
        $this->twoFactorService = $twoFactorService;
        $this->sessionService = $sessionService;
        $this->passwordService = $passwordService;
    }

    /**
     * Attempt to authenticate a user with email and password
     */
    public function attemptLogin(string $email, string $password, Request $request, bool $remember = false): array
    {
        $ipAddress = $request->ip();
        $userAgent = $request->header('User-Agent');

        // Check rate limiting
        if ($this->isRateLimited($email, $ipAddress)) {
            LoginAttempt::recordAttempt($email, $ipAddress, 'blocked', $userAgent, 'Rate limited');
            SecurityEvent::logSuspiciousActivity(
                null,
                'Rate limit exceeded for email: ' . $email,
                ['email' => $email, 'ip' => $ipAddress]
            );

            return [
                'success' => false,
                'error' => 'Too many login attempts. Please try again later.',
                'code' => 'RATE_LIMITED'
            ];
        }

        // Find user
        $user = User::where('email', $email)->first();

        if (!$user) {
            LoginAttempt::recordAttempt($email, $ipAddress, 'failed', $userAgent, 'User not found');
            return [
                'success' => false,
                'error' => 'Invalid credentials.',
                'code' => 'INVALID_CREDENTIALS'
            ];
        }

        // Check if account is locked
        if ($user->isAccountLocked()) {
            LoginAttempt::recordAttempt($email, $ipAddress, 'blocked', $userAgent, 'Account locked');
            SecurityEvent::logSuspiciousActivity(
                $user->id,
                'Login attempt on locked account',
                ['email' => $email, 'ip' => $ipAddress],
                SecurityEvent::SEVERITY_HIGH
            );

            return [
                'success' => false,
                'error' => 'Account is locked. Please contact support.',
                'code' => 'ACCOUNT_LOCKED'
            ];
        }

        // Check if account is active
        if (!$user->is_active) {
            LoginAttempt::recordAttempt($email, $ipAddress, 'blocked', $userAgent, 'Account inactive');
            return [
                'success' => false,
                'error' => 'Account is inactive.',
                'code' => 'ACCOUNT_INACTIVE'
            ];
        }

        // Verify password
        if (!Hash::check($password, $user->password)) {
            $user->incrementFailedLoginAttempts();
            LoginAttempt::recordAttempt($email, $ipAddress, 'failed', $userAgent, 'Invalid password');
            SecurityEvent::logLogin($user->id, false, ['reason' => 'Invalid password']);

            return [
                'success' => false,
                'error' => 'Invalid credentials.',
                'code' => 'INVALID_CREDENTIALS'
            ];
        }

        // Check if password must be changed
        if ($user->mustChangePassword()) {
            LoginAttempt::recordAttempt($email, $ipAddress, 'failed', $userAgent, 'Password expired');
            return [
                'success' => false,
                'error' => 'Password must be changed.',
                'code' => 'PASSWORD_EXPIRED',
                'user_id' => $user->id
            ];
        }

        // Reset failed login attempts
        $user->resetFailedLoginAttempts();

        // Check if 2FA is required
        if ($user->requiresTwoFactor() && $user->hasTwoFactorEnabled()) {
            // Create temporary session for 2FA
            $tempToken = $this->createTempSessionFor2FA($user, $request);

            LoginAttempt::recordAttempt($email, $ipAddress, 'two_factor_required', $userAgent);

            return [
                'success' => false,
                'requires_2fa' => true,
                'temp_token' => $tempToken,
                'backup_codes_available' => $this->twoFactorService->hasBackupCodes($user),
                'code' => 'TWO_FACTOR_REQUIRED'
            ];
        }

        // If 2FA is required but not set up, redirect to setup
        if ($user->requiresTwoFactor() && !$user->hasTwoFactorEnabled()) {
            $tempToken = $this->createTempSessionFor2FA($user, $request);

            return [
                'success' => false,
                'requires_2fa_setup' => true,
                'temp_token' => $tempToken,
                'code' => 'TWO_FACTOR_SETUP_REQUIRED'
            ];
        }

        // Complete login
        return $this->completeLogin($user, $request, $remember);
    }

    /**
     * Verify 2FA code and complete login
     */
    public function verify2FAAndLogin(string $tempToken, string $code, Request $request, bool $remember = false): array
    {
        $user = $this->getUserFromTempToken($tempToken);

        if (!$user) {
            return [
                'success' => false,
                'error' => 'Invalid or expired session.',
                'code' => 'INVALID_SESSION'
            ];
        }

        $verification = $this->twoFactorService->verifyCode($user, $code);

        if (!$verification['valid']) {
            LoginAttempt::recordAttempt(
                $user->email,
                $request->ip(),
                'failed',
                $request->header('User-Agent'),
                '2FA verification failed'
            );
            SecurityEvent::log(
                SecurityEvent::EVENT_2FA_FAILED,
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: ['method' => $verification['method'] ?? 'totp']
            );

            return [
                'success' => false,
                'error' => $verification['error'] ?? 'Invalid 2FA code.',
                'code' => 'INVALID_2FA_CODE'
            ];
        }

        // Clear temp session
        $this->clearTempSession($tempToken);

        // Complete login
        return $this->completeLogin($user, $request, $remember);
    }

    /**
     * Complete the login process
     */
    protected function completeLogin(User $user, Request $request, bool $remember = false): array
    {
        $ipAddress = $request->ip();
        $userAgent = $request->header('User-Agent');

        // Update user login information
        $user->updateLastLogin($ipAddress);

        // Create session
        $session = $this->sessionService->createSession($user, $request, $remember);

        // Log successful login
        LoginAttempt::recordAttempt($user->email, $ipAddress, 'success', $userAgent);
        SecurityEvent::logLogin($user->id, true, [
            'session_id' => $session->session_id,
            'device' => $session->device_info
        ]);

        // Check for suspicious activity
        $this->checkForSuspiciousActivity($user, $request);

        return [
            'success' => true,
            'user' => $user,
            'session' => $session,
            'token' => $session->session_id
        ];
    }

    /**
     * Logout user
     */
    public function logout(Request $request): bool
    {
        $user = $request->user();
        $sessionId = $request->bearerToken() ?? $request->session()->getId();

        if ($user && $sessionId) {
            // Invalidate session
            $this->sessionService->invalidateSession($sessionId);

            // Log logout
            SecurityEvent::logLogout($user->id, ['session_id' => $sessionId]);

            return true;
        }

        return false;
    }

    /**
     * Logout from all devices
     */
    public function logoutFromAllDevices(User $user): void
    {
        $this->sessionService->invalidateAllUserSessions($user->id);
        SecurityEvent::logLogout($user->id, ['type' => 'all_devices']);
    }

    /**
     * Check if login attempts are rate limited
     */
    protected function isRateLimited(string $email, string $ipAddress): bool
    {
        return LoginAttempt::isEmailRateLimited($email) ||
               LoginAttempt::isIpRateLimited($ipAddress);
    }

    /**
     * Create temporary session for 2FA verification
     */
    protected function createTempSessionFor2FA(User $user, Request $request): string
    {
        $token = Str::random(64);
        $key = "temp_2fa_session:{$token}";

        Cache::put($key, [
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'created_at' => now()->timestamp
        ], 300); // 5 minutes

        return $token;
    }

    /**
     * Get user from temporary 2FA token
     */
    protected function getUserFromTempToken(string $token): ?User
    {
        $key = "temp_2fa_session:{$token}";
        $sessionData = Cache::get($key);

        if (!$sessionData) {
            return null;
        }

        return User::find($sessionData['user_id']);
    }

    /**
     * Clear temporary 2FA session
     */
    protected function clearTempSession(string $token): void
    {
        $key = "temp_2fa_session:{$token}";
        Cache::forget($key);
    }

    /**
     * Check for suspicious activity patterns
     */
    protected function checkForSuspiciousActivity(User $user, Request $request): void
    {
        $ipAddress = $request->ip();

        // Check for login from new location/device
        $recentSessions = UserSession::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->get();

        $knownIps = $recentSessions->pluck('ip_address')->unique();

        if (!$knownIps->contains($ipAddress)) {
            SecurityEvent::logSuspiciousActivity(
                $user->id,
                'Login from new IP address',
                ['new_ip' => $ipAddress, 'known_ips' => $knownIps->toArray()],
                SecurityEvent::SEVERITY_MEDIUM
            );
        }

        // Check for multiple rapid logins from different IPs
        $recentLogins = SecurityEvent::where('user_id', $user->id)
            ->where('event_type', SecurityEvent::EVENT_LOGIN)
            ->where('occurred_at', '>=', now()->subHour())
            ->get();

        $uniqueIps = $recentLogins->pluck('ip_address')->unique();

        if ($uniqueIps->count() > 3) {
            SecurityEvent::logSuspiciousActivity(
                $user->id,
                'Multiple logins from different IPs within short timeframe',
                ['ips' => $uniqueIps->toArray()],
                SecurityEvent::SEVERITY_HIGH
            );
        }
    }

    /**
     * Get authentication statistics
     */
    public function getAuthStats(int $hours = 24): array
    {
        return [
            'login_attempts' => LoginAttempt::getStatistics($hours),
            'security_events' => SecurityEvent::getStatistics($hours),
        ];
    }
}