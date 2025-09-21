<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use App\Http\Requests\Auth\Setup2FARequest;
use App\Http\Requests\Auth\Verify2FASetupRequest;
use App\Http\Requests\Auth\Disable2FARequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class TwoFactorController extends Controller
{
    protected TwoFactorService $twoFactorService;

    public function __construct(TwoFactorService $twoFactorService)
    {
        $this->twoFactorService = $twoFactorService;
        $this->middleware('auth');
        $this->middleware('throttle:2fa')->only(['setup', 'confirm', 'disable']);
    }

    /**
     * Show 2FA setup form
     */
    public function showSetupForm(): View
    {
        $user = auth()->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.security')
                ->with('info', '2FA is already enabled for your account.');
        }

        $setup = $this->twoFactorService->setupTwoFactor($user);

        return view('auth.2fa.setup', [
            'qr_code_url' => $setup['qr_code_url'],
            'manual_entry_key' => $setup['manual_entry_key'],
            'app_name' => config('app.name'),
        ]);
    }

    /**
     * Generate 2FA setup data
     */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'error' => '2FA is already enabled for this account.'
            ], 400);
        }

        $setup = $this->twoFactorService->setupTwoFactor($user);

        return response()->json([
            'qr_code_url' => $setup['qr_code_url'],
            'qr_code_data_url' => $this->twoFactorService->getQRCodeDataUrl($user),
            'manual_entry_key' => $setup['manual_entry_key'],
            'backup_codes' => $setup['backup_codes'],
        ]);
    }

    /**
     * Confirm 2FA setup with verification code
     */
    public function confirm(Verify2FASetupRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $result = $this->twoFactorService->confirmSetup($user, $request->code);

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->route('profile.security')
                ->with('success', $result['message'])
                ->with('backup_codes', $result['backup_codes']);
        }

        return back()
            ->withErrors(['code' => $result['error']]);
    }

    /**
     * Show backup codes after setup
     */
    public function showBackupCodes(): View
    {
        $user = auth()->user();

        if (!$user->hasTwoFactorEnabled()) {
            return redirect()->route('2fa.setup')
                ->with('error', 'Please enable 2FA first.');
        }

        return view('auth.2fa.backup-codes');
    }

    /**
     * Regenerate backup codes
     */
    public function regenerateBackupCodes(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $result = $this->twoFactorService->regenerateBackupCodes($user);

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->route('profile.security')
                ->with('success', $result['message'])
                ->with('backup_codes', $result['backup_codes']);
        }

        return back()->withErrors(['error' => $result['error']]);
    }

    /**
     * Disable 2FA
     */
    public function disable(Disable2FARequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        // Verify password before disabling 2FA
        if (!password_verify($request->password, $user->password)) {
            $error = 'Invalid password. Cannot disable 2FA.';

            if ($request->expectsJson()) {
                return response()->json(['error' => $error], 422);
            }

            return back()->withErrors(['password' => $error]);
        }

        $result = $this->twoFactorService->disable($user);

        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        if ($result['success']) {
            return redirect()->route('profile.security')
                ->with('success', $result['message']);
        }

        return back()->withErrors(['error' => $result['error']]);
    }

    /**
     * Get 2FA status
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $status = $this->twoFactorService->getStatus($user);

        return response()->json($status);
    }

    /**
     * Show QR code for setup
     */
    public function showQRCode(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'error' => '2FA is already enabled for this account.'
            ], 400);
        }

        $dataUrl = $this->twoFactorService->getQRCodeDataUrl($user);

        if (!$dataUrl) {
            return response()->json([
                'error' => 'No 2FA secret found. Please start setup process.'
            ], 400);
        }

        return response()->json([
            'qr_code_data_url' => $dataUrl,
            'manual_entry_key' => $user->two_factor_secret,
        ]);
    }

    /**
     * Emergency disable 2FA (admin only)
     */
    public function emergencyDisable(Request $request, int $userId): JsonResponse
    {
        $adminUser = $request->user();

        if (!$adminUser->isAdmin()) {
            return response()->json([
                'error' => 'Insufficient permissions'
            ], 403);
        }

        $user = \App\Models\Tenant\User::findOrFail($userId);
        $result = $this->twoFactorService->emergencyDisable($user, $adminUser);

        return response()->json($result);
    }

    /**
     * Download backup codes as text file
     */
    public function downloadBackupCodes(Request $request)
    {
        $user = $request->user();

        if (!$user->hasTwoFactorEnabled()) {
            abort(403, '2FA is not enabled.');
        }

        $remainingCodes = $this->twoFactorService->getRemainingBackupCodesCount($user);

        if ($remainingCodes === 0) {
            return redirect()->route('profile.security')
                ->with('error', 'No backup codes available. Please regenerate them.');
        }

        $content = "Two-Factor Authentication Backup Codes\n";
        $content .= "Account: {$user->email}\n";
        $content .= "Generated: " . now()->format('Y-m-d H:i:s') . "\n";
        $content .= "Remaining codes: {$remainingCodes}\n\n";
        $content .= "IMPORTANT: Keep these codes safe and secure.\n";
        $content .= "Each code can only be used once.\n\n";

        // Note: We can't show the actual codes here since they're hashed
        // This would be shown during the generation process
        $content .= "Codes were displayed during generation.\n";
        $content .= "If you've lost them, please regenerate new codes.\n";

        return response($content)
            ->header('Content-Type', 'text/plain')
            ->header('Content-Disposition', 'attachment; filename="2fa-backup-codes.txt"');
    }

    /**
     * Validate 2FA configuration (admin endpoint)
     */
    public function validateConfiguration(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user->isAdmin()) {
            return response()->json([
                'error' => 'Insufficient permissions'
            ], 403);
        }

        $validation = $this->twoFactorService->validateConfiguration();

        return response()->json($validation);
    }
}