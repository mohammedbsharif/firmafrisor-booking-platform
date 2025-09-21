<?php

namespace App\Services\Auth;

use App\Models\Tenant\User;
use App\Models\Tenant\SecurityEvent;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;

class TwoFactorService
{
    // Two-factor authentication temporarily disabled for development

    public function __construct()
    {
        // Disabled for now
    }

    public function generateSecret(): string
    {
        return 'DISABLED_' . Str::random(16);
    }

    public function setupTwoFactor(User $user): array
    {
        return [
            'secret' => 'DISABLED',
            'qr_code' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
            'recovery_codes' => ['DISABLED'],
        ];
    }

    public function verifyCode(User $user, string $code): bool
    {
        return true; // Always return true for development
    }

    public function verifyRecoveryCode(User $user, string $code): bool
    {
        return true; // Always return true for development
    }

    public function isEnabled(User $user): bool
    {
        return false; // Always disabled
    }

    public function disable(User $user): bool
    {
        return true;
    }

    public function generateRecoveryCodes(): array
    {
        return ['DISABLED'];
    }

    public function validateConfiguration(): array
    {
        return ['2FA temporarily disabled for development'];
    }

    public function getQRCodeInline(string $companyName, string $companyEmail, string $secret): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    }
}