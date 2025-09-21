<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\PasswordService;
use App\Services\Auth\AccountRecoveryService;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class PasswordController extends Controller
{
    protected PasswordService $passwordService;
    protected AccountRecoveryService $recoveryService;

    public function __construct(
        PasswordService $passwordService,
        AccountRecoveryService $recoveryService
    ) {
        $this->passwordService = $passwordService;
        $this->recoveryService = $recoveryService;

        $this->middleware('auth')->except([
            'showForgotForm',
            'sendResetLink',
            'showResetForm',
            'resetPassword'
        ]);
        $this->middleware('throttle:password')->only([
            'changePassword',
            'sendResetLink',
            'resetPassword'
        ]);
    }

    /**
     * Show change password form
     */
    public function showChangeForm(): View
    {
        return view('auth.passwords.change');
    }

    /**
     * Change user password
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $result = $this->passwordService->changePassword(
            $user,
            $request->current_password,
            $request->new_password
        );

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->route('profile.security')
                ->with('success', $result['message']);
        }

        return back()->withErrors(['current_password' => $result['error']]);
    }

    /**
     * Show forgot password form
     */
    public function showForgotForm(): View
    {
        return view('auth.passwords.forgot');
    }

    /**
     * Send password reset link
     */
    public function sendResetLink(ForgotPasswordRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->recoveryService->sendPasswordResetLink($request->email);

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return back()->with('success', $result['message']);
        }

        return back()->withErrors(['email' => $result['error']]);
    }

    /**
     * Show reset password form
     */
    public function showResetForm(string $token): View
    {
        return view('auth.passwords.reset', ['token' => $token]);
    }

    /**
     * Reset password with token
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->recoveryService->resetPasswordWithToken(
            $request->token,
            $request->email,
            $request->password
        );

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->route('login')
                ->with('success', $result['message']);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => $result['error']]);
    }

    /**
     * Force password change for user (admin only)
     */
    public function forcePasswordChange(Request $request, int $userId): JsonResponse
    {
        $adminUser = $request->user();

        if (!$adminUser->isAdmin()) {
            return response()->json([
                'error' => 'Insufficient permissions'
            ], 403);
        }

        $user = \App\Models\Tenant\User::findOrFail($userId);
        $result = $this->passwordService->forcePasswordChange($user);

        return response()->json($result);
    }

    /**
     * Get password policy
     */
    public function getPolicy(Request $request): JsonResponse
    {
        $policy = $this->passwordService->getPasswordPolicy();

        return response()->json([
            'policy' => $policy,
            'requirements' => $this->passwordService->getPasswordRequirements()
        ]);
    }

    /**
     * Validate password strength
     */
    public function validateStrength(Request $request): JsonResponse
    {
        $request->validate([
            'password' => 'required|string'
        ]);

        $validation = $this->passwordService->validatePasswordStrength(
            $request->password,
            $request->user()
        );

        return response()->json($validation);
    }

    /**
     * Check if password was used recently
     */
    public function checkPasswordHistory(Request $request): JsonResponse
    {
        $request->validate([
            'password' => 'required|string'
        ]);

        $user = $request->user();
        $wasUsed = $this->passwordService->wasPasswordUsedRecently(
            $user,
            $request->password
        );

        return response()->json([
            'was_used_recently' => $wasUsed,
            'message' => $wasUsed
                ? 'This password was used recently. Please choose a different password.'
                : 'Password is acceptable.'
        ]);
    }

    /**
     * Get password expiration info
     */
    public function getExpirationInfo(Request $request): JsonResponse
    {
        $user = $request->user();
        $info = $this->passwordService->getPasswordExpirationInfo($user);

        return response()->json($info);
    }

    /**
     * Unlock user account (admin only)
     */
    public function unlockAccount(Request $request, int $userId): JsonResponse
    {
        $adminUser = $request->user();

        if (!$adminUser->isAdmin()) {
            return response()->json([
                'error' => 'Insufficient permissions'
            ], 403);
        }

        $user = \App\Models\Tenant\User::findOrFail($userId);
        $result = $this->recoveryService->unlockAccount($user, $adminUser);

        return response()->json($result);
    }

    /**
     * Reset failed login attempts (admin only)
     */
    public function resetFailedAttempts(Request $request, int $userId): JsonResponse
    {
        $adminUser = $request->user();

        if (!$adminUser->isAdmin()) {
            return response()->json([
                'error' => 'Insufficient permissions'
            ], 403);
        }

        $user = \App\Models\Tenant\User::findOrFail($userId);
        $user->resetFailedLoginAttempts();

        return response()->json([
            'success' => true,
            'message' => 'Failed login attempts have been reset.'
        ]);
    }

    /**
     * Get password security metrics (admin only)
     */
    public function getSecurityMetrics(Request $request): JsonResponse
    {
        $adminUser = $request->user();

        if (!$adminUser->isAdmin()) {
            return response()->json([
                'error' => 'Insufficient permissions'
            ], 403);
        }

        $metrics = $this->passwordService->getSecurityMetrics();

        return response()->json($metrics);
    }

    /**
     * Generate secure password suggestion
     */
    public function generatePassword(Request $request): JsonResponse
    {
        $length = $request->integer('length', 12);
        $includeSymbols = $request->boolean('include_symbols', true);

        if ($length < 8 || $length > 128) {
            return response()->json([
                'error' => 'Password length must be between 8 and 128 characters.'
            ], 422);
        }

        $password = $this->passwordService->generateSecurePassword($length, $includeSymbols);

        return response()->json([
            'password' => $password,
            'strength' => $this->passwordService->calculatePasswordStrength($password)
        ]);
    }
}