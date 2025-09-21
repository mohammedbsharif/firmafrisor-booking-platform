<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\SessionService;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\VerifyTwoFactorRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class AuthController extends Controller
{
    protected AuthenticationService $authService;
    protected SessionService $sessionService;

    public function __construct(
        AuthenticationService $authService,
        SessionService $sessionService
    ) {
        $this->authService = $authService;
        $this->sessionService = $sessionService;

        $this->middleware('throttle:login')->only(['login', 'verify2FA']);
    }

    /**
     * Show login form
     */
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    /**
     * Handle login attempt
     */
    public function login(LoginRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->authService->attemptLogin(
            $request->email,
            $request->password,
            $request,
            $request->boolean('remember')
        );

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->intended(route('dashboard'))
                ->with('success', 'Welcome back!');
        }

        // Handle different failure scenarios
        switch ($result['code']) {
            case 'TWO_FACTOR_REQUIRED':
                return redirect()->route('2fa.verify')
                    ->with('temp_token', $result['temp_token'])
                    ->with('backup_codes_available', $result['backup_codes_available']);

            case 'TWO_FACTOR_SETUP_REQUIRED':
                return redirect()->route('2fa.setup')
                    ->with('temp_token', $result['temp_token'])
                    ->with('info', '2FA setup is required for your account.');

            case 'PASSWORD_EXPIRED':
                return redirect()->route('password.change')
                    ->with('user_id', $result['user_id'])
                    ->with('warning', 'Your password has expired and must be changed.');

            case 'ACCOUNT_LOCKED':
                return redirect()->route('account.locked')
                    ->with('error', $result['error']);

            default:
                return back()
                    ->withInput($request->only('email', 'remember'))
                    ->withErrors(['email' => $result['error']]);
        }
    }

    /**
     * Show 2FA verification form
     */
    public function show2FAForm(): View
    {
        return view('auth.verify-2fa');
    }

    /**
     * Verify 2FA code and complete login
     */
    public function verify2FA(VerifyTwoFactorRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->authService->verify2FAAndLogin(
            $request->temp_token,
            $request->code,
            $request,
            $request->boolean('remember')
        );

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->intended(route('dashboard'))
                ->with('success', 'Welcome back!');
        }

        return back()
            ->withInput($request->only('temp_token'))
            ->withErrors(['code' => $result['error']]);
    }

    /**
     * Logout current session
     */
    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        $this->authService->logout($request);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Logged out successfully'
            ]);
        }

        return redirect()->route('login')
            ->with('success', 'You have been logged out.');
    }

    /**
     * Logout from all devices
     */
    public function logoutAllDevices(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $this->authService->logoutFromAllDevices($user);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Logged out from all devices'
            ]);
        }

        return redirect()->route('login')
            ->with('success', 'You have been logged out from all devices.');
    }

    /**
     * Show account locked page
     */
    public function showAccountLocked(): View
    {
        return view('auth.account-locked');
    }

    /**
     * Get current user info
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $session = $request->attributes->get('session');

        return response()->json([
            'user' => [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'role' => $user->role,
                'permissions' => $user->permissions,
                'avatar' => $user->avatar,
                'timezone' => $user->timezone,
                'locale' => $user->locale,
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'must_change_password' => $user->mustChangePassword(),
                'last_login_at' => $user->last_login_at?->toISOString(),
            ],
            'session' => [
                'id' => $session->session_id,
                'device' => $session->device_info,
                'ip_address' => $session->ip_address,
                'location' => $session->location,
                'created_at' => $session->created_at->toISOString(),
                'last_activity' => $session->last_activity->toISOString(),
                'expires_at' => $session->expires_at->toISOString(),
            ]
        ]);
    }

    /**
     * Get active sessions
     */
    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $sessions = $this->sessionService->getUserActiveSessions($user->id);

        return response()->json([
            'sessions' => $sessions->map(function ($session) {
                return [
                    'id' => $session->session_id,
                    'device' => $session->device_info,
                    'ip_address' => $session->ip_address,
                    'location' => $session->location,
                    'is_current' => $session->is_current,
                    'created_at' => $session->created_at->toISOString(),
                    'last_activity' => $session->last_activity->toISOString(),
                ];
            }),
            'max_sessions' => $user->max_concurrent_sessions,
        ]);
    }

    /**
     * Revoke specific session
     */
    public function revokeSession(Request $request, string $sessionId): JsonResponse
    {
        $user = $request->user();
        $currentSession = $request->attributes->get('session');

        // Prevent revoking current session
        if ($sessionId === $currentSession->session_id) {
            return response()->json([
                'error' => 'Cannot revoke current session. Use logout instead.'
            ], 400);
        }

        // Verify session belongs to user
        $session = $this->sessionService->getSession($sessionId);
        if (!$session || $session->user_id !== $user->id) {
            return response()->json([
                'error' => 'Session not found'
            ], 404);
        }

        $this->sessionService->invalidateSession($sessionId);

        return response()->json([
            'success' => true,
            'message' => 'Session revoked successfully'
        ]);
    }

    /**
     * Check authentication status
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'authenticated' => false
            ]);
        }

        $session = $request->attributes->get('session');

        return response()->json([
            'authenticated' => true,
            'user_id' => $user->id,
            'role' => $user->role,
            'session_expires_at' => $session?->expires_at?->toISOString(),
            'must_change_password' => $user->mustChangePassword(),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'account_locked' => $user->isAccountLocked(),
        ]);
    }

    /**
     * Extend current session
     */
    public function extendSession(Request $request): JsonResponse
    {
        $session = $request->attributes->get('session');

        if ($session) {
            $session->extend();
            return response()->json([
                'success' => true,
                'expires_at' => $session->expires_at->toISOString()
            ]);
        }

        return response()->json([
            'error' => 'No active session found'
        ], 400);
    }

    /**
     * Get authentication statistics (admin only)
     */
    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user->isAdmin()) {
            return response()->json([
                'error' => 'Insufficient permissions'
            ], 403);
        }

        $stats = $this->authService->getAuthStats();

        return response()->json($stats);
    }
}