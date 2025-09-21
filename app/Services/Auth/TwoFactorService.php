<?php

namespace App\Services\Auth;

use App\Models\Tenant\User;
use App\Models\Tenant\SecurityEvent;
use PragmaRX\Google2FAQRCode\Google2FA;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;

class TwoFactorService
{
    protected Google2FA $google2FA;

    public function __construct()
    {
        $this->google2FA = new Google2FA();
    }

    /**
     * Generate a new 2FA secret for user
     */
    public function generateSecret(): string
    {
        return $this->google2FA->generateSecretKey();
    }

    /**
     * Setup 2FA for user
     */
    public function setupTwoFactor(User $user): array
    {
        // Generate secret if not already set
        if (!$user->two_factor_secret) {
            $secret = $this->generateSecret();
            $user->update(['two_factor_secret' => $secret]);
        } else {
            $secret = $user->two_factor_secret;
        }

        // Generate QR code
        $qrCodeUrl = $this->google2FA->getQRCodeUrl(
            config('app.name'),
            $user->email,
            $secret
        );

        // Generate backup codes
        $backupCodes = $this->generateBackupCodes();

        return [
            'secret' => $secret,
            'qr_code_url' => $qrCodeUrl,
            'backup_codes' => $backupCodes,
            'manual_entry_key' => $secret
        ];
    }

    /**
     * Confirm 2FA setup with verification code
     */
    public function confirmSetup(User $user, string $code): array
    {
        if (!$user->two_factor_secret) {
            return [
                'success' => false,
                'error' => '2FA secret not found. Please restart setup.'
            ];
        }

        // Verify the code
        $isValid = $this->google2FA->verifyKey($user->two_factor_secret, $code);

        if (!$isValid) {
            return [
                'success' => false,
                'error' => 'Invalid verification code. Please try again.'
            ];
        }

        // Generate and save backup codes
        $backupCodes = $this->generateBackupCodes();
        $hashedBackupCodes = array_map(fn($code) => Hash::make($code), $backupCodes);

        $user->update([
            'two_factor_enabled' => true,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $hashedBackupCodes,
            'backup_codes_generated_at' => now(),
            'backup_codes_used' => [],
        ]);

        // Log security event
        SecurityEvent::log2FA($user->id, true, ['setup_completed' => true]);

        return [
            'success' => true,
            'backup_codes' => $backupCodes,
            'message' => '2FA has been successfully enabled.'
        ];
    }

    /**
     * Verify 2FA code
     */
    public function verifyCode(User $user, string $code): array
    {
        if (!$user->hasTwoFactorEnabled()) {
            return [
                'valid' => false,
                'error' => '2FA is not enabled for this user.'
            ];
        }

        // Check if it's a backup code
        if ($this->isBackupCode($code)) {
            return $this->verifyBackupCode($user, $code);
        }

        // Verify TOTP code
        $isValid = $this->google2FA->verifyKey(
            $user->two_factor_secret,
            $code,
            config('auth.2fa.window', 1) // Allow 1 window of tolerance (30 seconds)
        );

        if ($isValid) {
            return [
                'valid' => true,
                'method' => 'totp'
            ];
        }

        return [
            'valid' => false,
            'error' => 'Invalid 2FA code.',
            'method' => 'totp'
        ];
    }

    /**
     * Verify backup code
     */
    protected function verifyBackupCode(User $user, string $code): array
    {
        $backupCodes = $user->two_factor_recovery_codes ?? [];
        $usedCodes = $user->backup_codes_used ?? [];

        foreach ($backupCodes as $index => $hashedCode) {
            if (Hash::check($code, $hashedCode) && !in_array($index, $usedCodes)) {
                // Mark this backup code as used
                $usedCodes[] = $index;
                $user->update(['backup_codes_used' => $usedCodes]);

                // Log usage
                SecurityEvent::log(
                    SecurityEvent::EVENT_LOGIN,
                    $user->id,
                    SecurityEvent::SEVERITY_MEDIUM,
                    eventData: [
                        'two_factor_method' => 'backup_code',
                        'remaining_backup_codes' => count($backupCodes) - count($usedCodes)
                    ]
                );

                // Warn if running low on backup codes
                $remainingCodes = count($backupCodes) - count($usedCodes);
                if ($remainingCodes <= 2) {
                    // You might want to send a notification here
                }

                return [
                    'valid' => true,
                    'method' => 'backup_code',
                    'remaining_codes' => $remainingCodes
                ];
            }
        }

        return [
            'valid' => false,
            'error' => 'Invalid backup code.',
            'method' => 'backup_code'
        ];
    }

    /**
     * Disable 2FA for user
     */
    public function disable(User $user): array
    {
        if (!$user->hasTwoFactorEnabled()) {
            return [
                'success' => false,
                'error' => '2FA is not currently enabled.'
            ];
        }

        $user->disableTwoFactor();

        // Log security event
        SecurityEvent::log2FA($user->id, false, ['disabled_by_user' => true]);

        return [
            'success' => true,
            'message' => '2FA has been disabled.'
        ];
    }

    /**
     * Generate new backup codes
     */
    public function regenerateBackupCodes(User $user): array
    {
        if (!$user->hasTwoFactorEnabled()) {
            return [
                'success' => false,
                'error' => '2FA must be enabled to generate backup codes.'
            ];
        }

        $backupCodes = $this->generateBackupCodes();
        $hashedBackupCodes = array_map(fn($code) => Hash::make($code), $backupCodes);

        $user->update([
            'two_factor_recovery_codes' => $hashedBackupCodes,
            'backup_codes_generated_at' => now(),
            'backup_codes_used' => [],
        ]);

        // Log security event
        SecurityEvent::log(
            SecurityEvent::EVENT_2FA_ENABLED,
            $user->id,
            SecurityEvent::SEVERITY_MEDIUM,
            eventData: ['backup_codes_regenerated' => true]
        );

        return [
            'success' => true,
            'backup_codes' => $backupCodes,
            'message' => 'New backup codes have been generated.'
        ];
    }

    /**
     * Generate backup codes
     */
    protected function generateBackupCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(Str::random(8));
        }
        return $codes;
    }

    /**
     * Check if code looks like a backup code
     */
    protected function isBackupCode(string $code): bool
    {
        // Backup codes are typically 8 characters, alphanumeric
        return strlen(preg_replace('/[^A-Za-z0-9]/', '', $code)) === 8;
    }

    /**
     * Check if user has backup codes available
     */
    public function hasBackupCodes(User $user): bool
    {
        if (!$user->hasTwoFactorEnabled()) {
            return false;
        }

        $backupCodes = $user->two_factor_recovery_codes ?? [];
        $usedCodes = $user->backup_codes_used ?? [];

        return count($backupCodes) > count($usedCodes);
    }

    /**
     * Get remaining backup codes count
     */
    public function getRemainingBackupCodesCount(User $user): int
    {
        if (!$user->hasTwoFactorEnabled()) {
            return 0;
        }

        $backupCodes = $user->two_factor_recovery_codes ?? [];
        $usedCodes = $user->backup_codes_used ?? [];

        return count($backupCodes) - count($usedCodes);
    }

    /**
     * Get 2FA status for user
     */
    public function getStatus(User $user): array
    {
        return [
            'enabled' => $user->hasTwoFactorEnabled(),
            'confirmed' => $user->two_factor_confirmed_at !== null,
            'required' => $user->requiresTwoFactor(),
            'backup_codes_available' => $this->hasBackupCodes($user),
            'remaining_backup_codes' => $this->getRemainingBackupCodesCount($user),
            'setup_date' => $user->two_factor_confirmed_at?->toDateTimeString(),
            'last_used' => $this->getLastUsedDate($user),
        ];
    }

    /**
     * Get last 2FA usage date
     */
    protected function getLastUsedDate(User $user): ?string
    {
        $lastEvent = SecurityEvent::where('user_id', $user->id)
            ->where('event_type', SecurityEvent::EVENT_LOGIN)
            ->whereJsonContains('event_data->two_factor_method', ['totp', 'backup_code'])
            ->orderBy('occurred_at', 'desc')
            ->first();

        return $lastEvent?->occurred_at->toDateTimeString();
    }

    /**
     * Validate 2FA configuration
     */
    public function validateConfiguration(): array
    {
        $issues = [];

        // Check if Google2FA is properly configured
        try {
            $this->google2FA->generateSecretKey();
        } catch (\Exception $e) {
            $issues[] = 'Google2FA library not properly configured: ' . $e->getMessage();
        }

        // Check window configuration
        $window = config('auth.2fa.window', 1);
        if ($window < 0 || $window > 10) {
            $issues[] = 'Invalid 2FA window configuration. Should be between 0 and 10.';
        }

        return [
            'valid' => empty($issues),
            'issues' => $issues
        ];
    }

    /**
     * Get QR code data URL for user
     */
    public function getQRCodeDataUrl(User $user): ?string
    {
        if (!$user->two_factor_secret) {
            return null;
        }

        return $this->google2FA->getQRCodeInline(
            config('app.name'),
            $user->email,
            $user->two_factor_secret
        );
    }

    /**
     * Emergency disable 2FA (admin function)
     */
    public function emergencyDisable(User $user, ?User $adminUser = null): array
    {
        $user->disableTwoFactor();

        // Log security event with admin context
        SecurityEvent::log(
            SecurityEvent::EVENT_2FA_DISABLED,
            $user->id,
            SecurityEvent::SEVERITY_HIGH,
            eventData: [
                'emergency_disable' => true,
                'disabled_by_admin' => $adminUser?->id,
                'admin_email' => $adminUser?->email
            ]
        );

        return [
            'success' => true,
            'message' => '2FA has been emergency disabled.',
            'warning' => 'This action has been logged for security audit.'
        ];
    }
}