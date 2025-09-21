<?php

namespace App\Services\Auth;

use App\Models\Tenant\User;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\ActionToken;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AccountRecoveryService
{
    protected TwoFactorService $twoFactorService;
    protected PasswordService $passwordService;

    public function __construct(
        TwoFactorService $twoFactorService,
        PasswordService $passwordService
    ) {
        $this->twoFactorService = $twoFactorService;
        $this->passwordService = $passwordService;
    }

    /**
     * Initiate account recovery process
     */
    public function initiateRecovery(string $email, string $recoveryType = 'password'): array
    {
        $user = User::where('email', $email)->first();

        if (!$user) {
            // Don't reveal that user doesn't exist
            return [
                'success' => true,
                'message' => 'If an account with that email exists, recovery instructions have been sent.'
            ];
        }

        // Check rate limiting
        $rateLimitKey = "account_recovery:{$email}:{$recoveryType}";
        if (Cache::has($rateLimitKey)) {
            return [
                'success' => false,
                'error' => 'Recovery request already in progress. Please check your email or try again later.'
            ];
        }

        // Generate recovery token
        $token = ActionToken::create([
            'user_id' => $user->id,
            'type' => $recoveryType,
            'token' => Str::random(64),
            'expires_at' => now()->addHours(24),
            'metadata' => [
                'email' => $email,
                'ip_address' => request()->ip(),
                'user_agent' => request()->header('User-Agent'),
            ]
        ]);

        // Rate limit for 5 minutes
        Cache::put($rateLimitKey, true, 300);

        // Send recovery email based on type
        $emailSent = $this->sendRecoveryEmail($user, $token, $recoveryType);

        if ($emailSent) {
            SecurityEvent::log(
                'account_recovery_initiated',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: [
                    'recovery_type' => $recoveryType,
                    'email_sent' => true
                ]
            );

            return [
                'success' => true,
                'message' => 'Recovery instructions have been sent to your email.',
                'recovery_type' => $recoveryType
            ];
        }

        return [
            'success' => false,
            'error' => 'Failed to send recovery email. Please try again later.'
        ];
    }

    /**
     * Verify recovery token
     */
    public function verifyRecoveryToken(string $token): array
    {
        $actionToken = ActionToken::where('token', $token)
            ->where('used_at', null)
            ->where('expires_at', '>', now())
            ->first();

        if (!$actionToken) {
            return [
                'valid' => false,
                'error' => 'Invalid or expired recovery token.'
            ];
        }

        return [
            'valid' => true,
            'token' => $actionToken,
            'user' => $actionToken->user,
            'recovery_type' => $actionToken->type
        ];
    }

    /**
     * Complete password recovery
     */
    public function completePasswordRecovery(string $token, string $newPassword): array
    {
        $verification = $this->verifyRecoveryToken($token);

        if (!$verification['valid']) {
            return $verification;
        }

        $actionToken = $verification['token'];
        $user = $verification['user'];

        if ($actionToken->type !== 'password') {
            return [
                'success' => false,
                'error' => 'Invalid recovery token type.'
            ];
        }

        // Reset password using password service
        $result = $this->passwordService->resetPasswordWithToken($token, $newPassword);

        if ($result['success']) {
            // Mark token as used
            $actionToken->markAsUsed();

            // Unlock account if it was locked
            if ($user->isAccountLocked()) {
                $user->unlockAccount();
            }

            // Force logout from all devices for security
            app(SessionService::class)->forceLogoutUser(
                $user->id,
                'Password reset completed'
            );

            SecurityEvent::log(
                'password_recovery_completed',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: ['token_used' => $token]
            );
        }

        return $result;
    }

    /**
     * Complete 2FA recovery
     */
    public function complete2FARecovery(string $token, string $backupCode): array
    {
        $verification = $this->verifyRecoveryToken($token);

        if (!$verification['valid']) {
            return $verification;
        }

        $actionToken = $verification['token'];
        $user = $verification['user'];

        if ($actionToken->type !== '2fa_recovery') {
            return [
                'success' => false,
                'error' => 'Invalid recovery token type.'
            ];
        }

        // Verify backup code
        $codeVerification = $this->twoFactorService->verifyCode($user, $backupCode);

        if (!$codeVerification['valid'] || $codeVerification['method'] !== 'backup_code') {
            SecurityEvent::log(
                '2fa_recovery_failed',
                $user->id,
                SecurityEvent::SEVERITY_HIGH,
                eventData: ['invalid_backup_code' => true]
            );

            return [
                'success' => false,
                'error' => 'Invalid backup code.'
            ];
        }

        // Mark token as used
        $actionToken->markAsUsed();

        SecurityEvent::log(
            '2fa_recovery_completed',
            $user->id,
            SecurityEvent::SEVERITY_MEDIUM,
            eventData: [
                'token_used' => $token,
                'remaining_backup_codes' => $codeVerification['remaining_codes'] ?? 0
            ]
        );

        return [
            'success' => true,
            'message' => '2FA recovery completed successfully.',
            'remaining_backup_codes' => $codeVerification['remaining_codes'] ?? 0
        ];
    }

    /**
     * Emergency disable 2FA (admin assistance)
     */
    public function emergencyDisable2FA(string $token, User $adminUser): array
    {
        $verification = $this->verifyRecoveryToken($token);

        if (!$verification['valid']) {
            return $verification;
        }

        $actionToken = $verification['token'];
        $user = $verification['user'];

        if ($actionToken->type !== '2fa_emergency') {
            return [
                'success' => false,
                'error' => 'Invalid recovery token type.'
            ];
        }

        // Disable 2FA
        $result = $this->twoFactorService->emergencyDisable($user, $adminUser);

        if ($result['success']) {
            // Mark token as used
            $actionToken->markAsUsed();

            // Force password change for security
            $user->forcePasswordChange();

            SecurityEvent::log(
                '2fa_emergency_disabled',
                $user->id,
                SecurityEvent::SEVERITY_CRITICAL,
                eventData: [
                    'token_used' => $token,
                    'admin_user_id' => $adminUser->id,
                    'admin_email' => $adminUser->email
                ]
            );
        }

        return $result;
    }

    /**
     * Account unlock recovery
     */
    public function unlockAccount(string $token): array
    {
        $verification = $this->verifyRecoveryToken($token);

        if (!$verification['valid']) {
            return $verification;
        }

        $actionToken = $verification['token'];
        $user = $verification['user'];

        if ($actionToken->type !== 'unlock') {
            return [
                'success' => false,
                'error' => 'Invalid recovery token type.'
            ];
        }

        if (!$user->isAccountLocked()) {
            return [
                'success' => false,
                'error' => 'Account is not currently locked.'
            ];
        }

        // Unlock account
        $user->unlockAccount();

        // Mark token as used
        $actionToken->markAsUsed();

        SecurityEvent::logAccountLock($user->id, false, [
            'unlock_method' => 'email_token',
            'token_used' => $token
        ]);

        return [
            'success' => true,
            'message' => 'Account has been unlocked successfully.'
        ];
    }

    /**
     * Send recovery email
     */
    protected function sendRecoveryEmail(User $user, ActionToken $token, string $type): bool
    {
        try {
            $emailData = [
                'user' => $user,
                'token' => $token->token,
                'type' => $type,
                'expires_at' => $token->expires_at,
                'recovery_url' => $this->generateRecoveryUrl($token->token, $type)
            ];

            switch ($type) {
                case 'password':
                    // Mail::to($user)->send(new PasswordRecoveryMail($emailData));
                    break;
                case '2fa_recovery':
                    // Mail::to($user)->send(new TwoFactorRecoveryMail($emailData));
                    break;
                case 'unlock':
                    // Mail::to($user)->send(new AccountUnlockMail($emailData));
                    break;
                case '2fa_emergency':
                    // Mail::to($user)->send(new EmergencyRecoveryMail($emailData));
                    break;
                default:
                    return false;
            }

            return true;
        } catch (\Exception $e) {
            \Log::error('Failed to send recovery email', [
                'user_id' => $user->id,
                'type' => $type,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Generate recovery URL
     */
    protected function generateRecoveryUrl(string $token, string $type): string
    {
        $baseUrl = config('app.url');

        switch ($type) {
            case 'password':
                return "{$baseUrl}/reset-password?token={$token}";
            case '2fa_recovery':
                return "{$baseUrl}/recover-2fa?token={$token}";
            case 'unlock':
                return "{$baseUrl}/unlock-account?token={$token}";
            case '2fa_emergency':
                return "{$baseUrl}/emergency-recovery?token={$token}";
            default:
                return "{$baseUrl}/recovery?token={$token}";
        }
    }

    /**
     * Get recovery statistics
     */
    public function getRecoveryStatistics(int $days = 7): array
    {
        $startDate = now()->subDays($days);

        $totalRequests = ActionToken::where('created_at', '>=', $startDate)->count();
        $successfulRecoveries = ActionToken::where('created_at', '>=', $startDate)
            ->whereNotNull('used_at')
            ->count();

        $byType = ActionToken::where('created_at', '>=', $startDate)
            ->selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->pluck('count', 'type')
            ->toArray();

        return [
            'total_requests' => $totalRequests,
            'successful_recoveries' => $successfulRecoveries,
            'success_rate' => $totalRequests > 0 ? round(($successfulRecoveries / $totalRequests) * 100, 2) : 0,
            'by_type' => $byType,
            'period_days' => $days
        ];
    }

    /**
     * Clean up expired recovery tokens
     */
    public function cleanupExpiredTokens(): int
    {
        return ActionToken::where('expires_at', '<', now())->delete();
    }

    /**
     * Validate recovery request
     */
    public function validateRecoveryRequest(string $email, string $type): array
    {
        $user = User::where('email', $email)->first();

        if (!$user) {
            return [
                'valid' => false,
                'error' => 'User not found.'
            ];
        }

        // Check if user can request this type of recovery
        switch ($type) {
            case 'password':
                // Anyone can request password recovery
                break;
            case '2fa_recovery':
                if (!$user->hasTwoFactorEnabled()) {
                    return [
                        'valid' => false,
                        'error' => '2FA is not enabled for this account.'
                    ];
                }
                break;
            case 'unlock':
                if (!$user->isAccountLocked()) {
                    return [
                        'valid' => false,
                        'error' => 'Account is not locked.'
                    ];
                }
                break;
            default:
                return [
                    'valid' => false,
                    'error' => 'Invalid recovery type.'
                ];
        }

        return [
            'valid' => true,
            'user' => $user
        ];
    }

    /**
     * Cancel recovery request
     */
    public function cancelRecoveryRequest(string $token): array
    {
        $actionToken = ActionToken::where('token', $token)
            ->where('used_at', null)
            ->first();

        if (!$actionToken) {
            return [
                'success' => false,
                'error' => 'Recovery request not found or already used.'
            ];
        }

        $actionToken->delete();

        SecurityEvent::log(
            'account_recovery_cancelled',
            $actionToken->user_id,
            SecurityEvent::SEVERITY_LOW,
            eventData: [
                'recovery_type' => $actionToken->type,
                'token_cancelled' => $token
            ]
        );

        return [
            'success' => true,
            'message' => 'Recovery request has been cancelled.'
        ];
    }
}