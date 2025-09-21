<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use App\Services\Auth\SessionService;
use App\Services\Auth\PasswordService;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\UpdateSecuritySettingsRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class ProfileController extends Controller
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

        $this->middleware('auth');
    }

    /**
     * Show profile overview
     */
    public function show(): View
    {
        $user = auth()->user();

        return view('auth.profile.show', [
            'user' => $user,
            'recent_logins' => $this->getRecentLogins($user),
            'active_sessions_count' => $user->activeSessions()->count(),
        ]);
    }

    /**
     * Show security settings
     */
    public function showSecurity(): View
    {
        $user = auth()->user();

        return view('auth.profile.security', [
            'user' => $user,
            'two_factor_status' => $this->twoFactorService->getStatus($user),
            'active_sessions' => $this->sessionService->getUserActiveSessions($user->id),
            'password_info' => $this->passwordService->getPasswordExpirationInfo($user),
            'trusted_devices_count' => count($user->trusted_devices ?? []),
            'recent_security_events' => $this->getRecentSecurityEvents($user),
        ]);
    }

    /**
     * Update profile information
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $user->update([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'phone' => $request->phone,
            'timezone' => $request->timezone,
            'locale' => $request->locale,
            'notification_preferences' => $request->notification_preferences ?? $user->notification_preferences,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully',
                'user' => $user->fresh()
            ]);
        }

        return redirect()->route('profile.show')
            ->with('success', 'Profile updated successfully');
    }

    /**
     * Update security settings
     */
    public function updateSecuritySettings(UpdateSecuritySettingsRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $updates = [];

        // Update max concurrent sessions if provided
        if ($request->has('max_concurrent_sessions')) {
            $updates['max_concurrent_sessions'] = $request->max_concurrent_sessions;
        }

        // Update notification preferences
        if ($request->has('security_notifications')) {
            $preferences = $user->notification_preferences ?? [];
            $preferences['security'] = $request->security_notifications;
            $updates['notification_preferences'] = $preferences;
        }

        if (!empty($updates)) {
            $user->update($updates);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Security settings updated successfully'
            ]);
        }

        return redirect()->route('profile.security')
            ->with('success', 'Security settings updated successfully');
    }

    /**
     * Get profile data (API endpoint)
     */
    public function getProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'role' => $user->role,
                'timezone' => $user->timezone,
                'locale' => $user->locale,
                'notification_preferences' => $user->notification_preferences,
                'created_at' => $user->created_at->toISOString(),
                'last_login_at' => $user->last_login_at?->toISOString(),
            ],
            'security' => [
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'must_change_password' => $user->mustChangePassword(),
                'account_locked' => $user->isAccountLocked(),
                'password_expires_at' => $user->password_expires_at?->toISOString(),
                'max_concurrent_sessions' => $user->max_concurrent_sessions,
                'trusted_devices_count' => count($user->trusted_devices ?? []),
            ]
        ]);
    }

    /**
     * Get security overview
     */
    public function getSecurityOverview(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'two_factor' => $this->twoFactorService->getStatus($user),
            'password' => $this->passwordService->getPasswordExpirationInfo($user),
            'sessions' => [
                'active_count' => $user->activeSessions()->count(),
                'max_allowed' => $user->max_concurrent_sessions,
                'recent' => $this->sessionService->getUserActiveSessions($user->id, 5)
                    ->map(function ($session) {
                        return [
                            'id' => $session->session_id,
                            'device' => $session->device_info,
                            'location' => $session->location,
                            'is_current' => $session->is_current,
                            'last_activity' => $session->last_activity->toISOString(),
                        ];
                    })
            ],
            'security_events' => $this->getRecentSecurityEvents($user, 5),
            'trusted_devices' => [
                'count' => count($user->trusted_devices ?? []),
                'devices' => $this->getTrustedDevicesInfo($user),
            ]
        ]);
    }

    /**
     * Remove trusted device
     */
    public function removeTrustedDevice(Request $request): JsonResponse
    {
        $request->validate([
            'device_fingerprint' => 'required|string'
        ]);

        $user = $request->user();
        $user->removeTrustedDevice($request->device_fingerprint);

        return response()->json([
            'success' => true,
            'message' => 'Trusted device removed successfully'
        ]);
    }

    /**
     * Clear all trusted devices
     */
    public function clearTrustedDevices(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->update(['trusted_devices' => []]);

        return response()->json([
            'success' => true,
            'message' => 'All trusted devices cleared successfully'
        ]);
    }

    /**
     * Export account data (GDPR compliance)
     */
    public function exportData(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = [
            'user_data' => [
                'personal_information' => [
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'timezone' => $user->timezone,
                    'locale' => $user->locale,
                    'created_at' => $user->created_at->toISOString(),
                ],
                'employment_information' => [
                    'employee_id' => $user->employee_id,
                    'role' => $user->role,
                    'hire_date' => $user->hire_date?->toDateString(),
                    'is_active' => $user->is_active,
                ],
                'preferences' => [
                    'notification_preferences' => $user->notification_preferences,
                    'working_hours' => $user->working_hours,
                    'break_preferences' => $user->break_preferences,
                    'service_specialties' => $user->service_specialties,
                ]
            ],
            'security_data' => [
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'two_factor_confirmed_at' => $user->two_factor_confirmed_at?->toISOString(),
                'last_login_at' => $user->last_login_at?->toISOString(),
                'last_login_ip' => $user->last_login_ip,
                'password_changed_at' => $user->password_changed_at?->toISOString(),
                'trusted_devices_count' => count($user->trusted_devices ?? []),
            ],
            'session_data' => $user->sessions()->get()->map(function ($session) {
                return [
                    'device_name' => $session->device_name,
                    'ip_address' => $session->ip_address,
                    'location' => $session->location_data,
                    'created_at' => $session->created_at->toISOString(),
                    'last_activity' => $session->last_activity?->toISOString(),
                ];
            }),
            'export_metadata' => [
                'exported_at' => now()->toISOString(),
                'export_version' => '1.0',
                'tenant' => tenant('id'),
            ]
        ];

        return response()->json($data);
    }

    /**
     * Delete account (soft delete)
     */
    public function deleteAccount(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'password' => 'required|string',
            'confirmation' => 'required|string|in:DELETE MY ACCOUNT'
        ]);

        $user = $request->user();

        // Verify password
        if (!password_verify($request->password, $user->password)) {
            $error = 'Invalid password. Cannot delete account.';

            if ($request->expectsJson()) {
                return response()->json(['error' => $error], 422);
            }

            return back()->withErrors(['password' => $error]);
        }

        // Invalidate all sessions
        $this->sessionService->invalidateAllUserSessions($user->id);

        // Soft delete the user
        $user->delete();

        // Log the deletion
        \App\Models\Tenant\SecurityEvent::logSuspiciousActivity(
            $user->id,
            'Account deletion requested by user',
            [],
            \App\Models\Tenant\SecurityEvent::SEVERITY_HIGH
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Account has been deleted successfully'
            ]);
        }

        return redirect()->route('login')
            ->with('success', 'Your account has been deleted successfully');
    }

    /**
     * Get recent login activities
     */
    protected function getRecentLogins($user, int $limit = 10): array
    {
        return $user->loginAttempts()
            ->where('status', 'success')
            ->orderBy('attempted_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($attempt) {
                return [
                    'ip_address' => $attempt->ip_address,
                    'user_agent' => $attempt->user_agent,
                    'attempted_at' => $attempt->attempted_at->toISOString(),
                ];
            })
            ->toArray();
    }

    /**
     * Get recent security events
     */
    protected function getRecentSecurityEvents($user, int $limit = 10): array
    {
        return $user->securityEvents()
            ->orderBy('occurred_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($event) {
                return [
                    'event_type' => $event->event_type,
                    'severity' => $event->severity,
                    'description' => $event->description,
                    'occurred_at' => $event->occurred_at->toISOString(),
                ];
            })
            ->toArray();
    }

    /**
     * Get trusted devices information
     */
    protected function getTrustedDevicesInfo($user): array
    {
        // Since we only store fingerprints, we can't provide detailed device info
        // In a real implementation, you might store more device metadata
        $devices = $user->trusted_devices ?? [];

        return array_map(function ($fingerprint, $index) {
            return [
                'id' => $index,
                'fingerprint' => substr($fingerprint, 0, 8) . '...',
                'added_date' => null, // Would need separate tracking
                'last_used' => null,  // Would need separate tracking
            ];
        }, $devices, array_keys($devices));
    }
}