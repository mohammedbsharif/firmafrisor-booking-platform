<?php

namespace App\Services\Auth;

use App\Models\Tenant\User;
use App\Models\Tenant\PasswordHistory;
use App\Models\Tenant\SecurityEvent;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Carbon\Carbon;

class PasswordService
{
    /**
     * Password policy configuration
     */
    protected array $policy;

    public function __construct()
    {
        $this->policy = config('auth.password_policy', [
            'min_length' => 8,
            'max_length' => 128,
            'require_uppercase' => true,
            'require_lowercase' => true,
            'require_numbers' => true,
            'require_symbols' => true,
            'history_check' => 5,
            'expiry_days' => 90,
            'warning_days' => 7,
            'complexity_score' => 60,
        ]);
    }

    /**
     * Validate password against policy
     */
    public function validatePassword(string $password, ?User $user = null): array
    {
        $errors = [];
        $score = 0;

        // Length check
        if (strlen($password) < $this->policy['min_length']) {
            $errors[] = "Password must be at least {$this->policy['min_length']} characters long.";
        } elseif (strlen($password) > $this->policy['max_length']) {
            $errors[] = "Password must not exceed {$this->policy['max_length']} characters.";
        } else {
            $score += min(25, strlen($password) * 2);
        }

        // Character requirements
        if ($this->policy['require_uppercase'] && !preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter.';
        } else {
            $score += 15;
        }

        if ($this->policy['require_lowercase'] && !preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter.';
        } else {
            $score += 15;
        }

        if ($this->policy['require_numbers'] && !preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number.';
        } else {
            $score += 15;
        }

        if ($this->policy['require_symbols'] && !preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = 'Password must contain at least one special character.';
        } else {
            $score += 15;
        }

        // Common password patterns
        $commonPatterns = [
            '/^password/i' => 'Password cannot start with "password"',
            '/^123456/' => 'Password cannot start with sequential numbers',
            '/^qwerty/i' => 'Password cannot use common keyboard patterns',
        ];

        foreach ($commonPatterns as $pattern => $message) {
            if (preg_match($pattern, $password)) {
                $errors[] = $message;
                $score -= 20;
            }
        }

        // Repetitive characters
        if (preg_match('/(.)\1{2,}/', $password)) {
            $errors[] = 'Password cannot contain three or more repeating characters.';
            $score -= 10;
        }

        // Personal information check (if user provided)
        if ($user) {
            $personalInfo = [
                strtolower($user->first_name),
                strtolower($user->last_name),
                strtolower($user->email),
                strtolower(explode('@', $user->email)[0]),
            ];

            foreach ($personalInfo as $info) {
                if ($info && strlen($info) > 2 && stripos($password, $info) !== false) {
                    $errors[] = 'Password cannot contain personal information.';
                    $score -= 15;
                    break;
                }
            }
        }

        // History check
        if ($user && $this->policy['history_check'] > 0) {
            if (PasswordHistory::wasPasswordUsedRecently($user->id, $password, $this->policy['history_check'])) {
                $errors[] = "Password cannot be one of your last {$this->policy['history_check']} passwords.";
            }
        }

        // Calculate complexity bonus
        $uniqueChars = count(array_unique(str_split($password)));
        $score += $uniqueChars;

        $complexity = min(100, max(0, $score));
        $isStrong = $complexity >= $this->policy['complexity_score'];

        return [
            'valid' => empty($errors) && $isStrong,
            'errors' => $errors,
            'score' => $complexity,
            'strength' => $this->getPasswordStrength($complexity),
            'is_strong' => $isStrong,
        ];
    }

    /**
     * Get password strength description
     */
    protected function getPasswordStrength(int $score): string
    {
        if ($score >= 80) return 'Very Strong';
        if ($score >= 60) return 'Strong';
        if ($score >= 40) return 'Medium';
        if ($score >= 20) return 'Weak';
        return 'Very Weak';
    }

    /**
     * Change user password
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword): array
    {
        // Verify current password
        if (!Hash::check($currentPassword, $user->password)) {
            SecurityEvent::log(
                SecurityEvent::EVENT_PASSWORD_CHANGED,
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: ['success' => false, 'reason' => 'Invalid current password']
            );

            return [
                'success' => false,
                'error' => 'Current password is incorrect.'
            ];
        }

        // Validate new password
        $validation = $this->validatePassword($newPassword, $user);
        if (!$validation['valid']) {
            return [
                'success' => false,
                'error' => 'Password does not meet requirements.',
                'validation' => $validation
            ];
        }

        // Add current password to history
        PasswordHistory::addPassword($user->id, $currentPassword);

        // Update password
        $user->update([
            'password' => Hash::make($newPassword),
            'password_changed_at' => now(),
            'password_expired' => false,
            'must_change_password' => false,
            'password_expires_at' => $this->policy['expiry_days'] > 0
                ? now()->addDays($this->policy['expiry_days'])
                : null,
        ]);

        // Log security event
        SecurityEvent::logPasswordChange($user->id, [
            'forced' => false,
            'password_strength' => $validation['strength']
        ]);

        return [
            'success' => true,
            'message' => 'Password has been changed successfully.',
            'expires_at' => $user->password_expires_at?->toDateTimeString(),
        ];
    }

    /**
     * Force password change (admin function)
     */
    public function forcePasswordChange(User $user, string $newPassword, ?User $adminUser = null): array
    {
        // Validate new password
        $validation = $this->validatePassword($newPassword, $user);
        if (!$validation['valid']) {
            return [
                'success' => false,
                'error' => 'Password does not meet requirements.',
                'validation' => $validation
            ];
        }

        // Add current password to history if it exists
        if ($user->password) {
            PasswordHistory::addPassword($user->id, $user->password);
        }

        // Update password
        $user->update([
            'password' => Hash::make($newPassword),
            'password_changed_at' => now(),
            'password_expired' => false,
            'must_change_password' => true, // User must change it on next login
            'password_expires_at' => $this->policy['expiry_days'] > 0
                ? now()->addDays($this->policy['expiry_days'])
                : null,
        ]);

        // Log security event
        SecurityEvent::logPasswordChange($user->id, [
            'forced' => true,
            'changed_by_admin' => $adminUser?->id,
            'admin_email' => $adminUser?->email,
            'password_strength' => $validation['strength']
        ]);

        return [
            'success' => true,
            'message' => 'Password has been reset. User must change it on next login.',
        ];
    }

    /**
     * Generate secure password
     */
    public function generateSecurePassword(int $length = 12): string
    {
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $numbers = '0123456789';
        $symbols = '!@#$%^&*()_+-=[]{}|;:,.<>?';

        // Ensure we have at least one of each required type
        $password = '';
        $password .= $uppercase[random_int(0, strlen($uppercase) - 1)];
        $password .= $lowercase[random_int(0, strlen($lowercase) - 1)];
        $password .= $numbers[random_int(0, strlen($numbers) - 1)];
        $password .= $symbols[random_int(0, strlen($symbols) - 1)];

        // Fill the rest with random characters
        $allChars = $uppercase . $lowercase . $numbers . $symbols;
        for ($i = strlen($password); $i < $length; $i++) {
            $password .= $allChars[random_int(0, strlen($allChars) - 1)];
        }

        // Shuffle the password
        return str_shuffle($password);
    }

    /**
     * Check if password is expired
     */
    public function checkPasswordExpiry(User $user): array
    {
        $expiresAt = $user->password_expires_at;

        if (!$expiresAt) {
            return [
                'expired' => false,
                'expires_soon' => false,
                'days_until_expiry' => null,
            ];
        }

        $now = now();
        $daysUntilExpiry = $now->diffInDays($expiresAt, false);

        return [
            'expired' => $expiresAt->isPast(),
            'expires_soon' => $daysUntilExpiry <= $this->policy['warning_days'] && $daysUntilExpiry > 0,
            'days_until_expiry' => $daysUntilExpiry > 0 ? $daysUntilExpiry : 0,
            'expires_at' => $expiresAt->toDateTimeString(),
        ];
    }

    /**
     * Send password reset email
     */
    public function sendPasswordResetEmail(string $email): array
    {
        $user = User::where('email', $email)->first();

        if (!$user) {
            // Don't reveal that user doesn't exist
            return [
                'success' => true,
                'message' => 'If an account with that email exists, a password reset link has been sent.'
            ];
        }

        // Check rate limiting
        $rateLimitKey = "password_reset_request:{$email}";
        if (Cache::has($rateLimitKey)) {
            return [
                'success' => false,
                'error' => 'Password reset already requested. Please check your email or try again later.'
            ];
        }

        // Generate reset token
        $token = Str::random(64);
        $resetKey = "password_reset_token:{$token}";

        // Store token for 1 hour
        Cache::put($resetKey, [
            'user_id' => $user->id,
            'email' => $email,
            'created_at' => now()->timestamp,
            'ip_address' => request()->ip(),
        ], 3600);

        // Rate limit for 5 minutes
        Cache::put($rateLimitKey, true, 300);

        // Send email (implement with your email service)
        try {
            // Mail::to($user)->send(new PasswordResetMail($token));

            // Log security event
            SecurityEvent::log(
                'password_reset_requested',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: ['email_sent' => true]
            );

            return [
                'success' => true,
                'message' => 'Password reset instructions have been sent to your email.',
                'token' => $token // Remove this in production, only for testing
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Failed to send reset email. Please try again later.'
            ];
        }
    }

    /**
     * Reset password with token
     */
    public function resetPasswordWithToken(string $token, string $newPassword): array
    {
        $resetKey = "password_reset_token:{$token}";
        $resetData = Cache::get($resetKey);

        if (!$resetData) {
            return [
                'success' => false,
                'error' => 'Invalid or expired reset token.'
            ];
        }

        $user = User::find($resetData['user_id']);
        if (!$user) {
            return [
                'success' => false,
                'error' => 'User not found.'
            ];
        }

        // Validate new password
        $validation = $this->validatePassword($newPassword, $user);
        if (!$validation['valid']) {
            return [
                'success' => false,
                'error' => 'Password does not meet requirements.',
                'validation' => $validation
            ];
        }

        // Add current password to history if it exists
        if ($user->password) {
            PasswordHistory::addPassword($user->id, $user->password);
        }

        // Update password
        $user->update([
            'password' => Hash::make($newPassword),
            'password_changed_at' => now(),
            'password_expired' => false,
            'must_change_password' => false,
            'password_expires_at' => $this->policy['expiry_days'] > 0
                ? now()->addDays($this->policy['expiry_days'])
                : null,
            'failed_login_attempts' => 0,
            'last_failed_login_at' => null,
            'account_locked' => false,
            'account_locked_at' => null,
            'account_locked_reason' => null,
        ]);

        // Clear reset token
        Cache::forget($resetKey);

        // Log security event
        SecurityEvent::logPasswordChange($user->id, [
            'reset_token_used' => true,
            'password_strength' => $validation['strength']
        ]);

        return [
            'success' => true,
            'message' => 'Password has been reset successfully.',
            'user' => $user
        ];
    }

    /**
     * Get password policy
     */
    public function getPasswordPolicy(): array
    {
        return [
            'min_length' => $this->policy['min_length'],
            'max_length' => $this->policy['max_length'],
            'require_uppercase' => $this->policy['require_uppercase'],
            'require_lowercase' => $this->policy['require_lowercase'],
            'require_numbers' => $this->policy['require_numbers'],
            'require_symbols' => $this->policy['require_symbols'],
            'history_check' => $this->policy['history_check'],
            'expiry_days' => $this->policy['expiry_days'],
            'complexity_score' => $this->policy['complexity_score'],
        ];
    }

    /**
     * Check for users with expiring passwords
     */
    public function getUsersWithExpiringPasswords(int $days = null): \Illuminate\Database\Eloquent\Collection
    {
        $days = $days ?? $this->policy['warning_days'];
        $warningDate = now()->addDays($days);

        return User::where('password_expires_at', '<=', $warningDate)
            ->where('password_expires_at', '>', now())
            ->where('is_active', true)
            ->get();
    }

    /**
     * Check for users with expired passwords
     */
    public function getUsersWithExpiredPasswords(): \Illuminate\Database\Eloquent\Collection
    {
        return User::where('password_expires_at', '<=', now())
            ->where('is_active', true)
            ->get();
    }

    /**
     * Bulk expire passwords (admin function)
     */
    public function bulkExpirePasswords(array $userIds, ?User $adminUser = null): array
    {
        $users = User::whereIn('id', $userIds)->get();
        $updated = 0;

        foreach ($users as $user) {
            $user->update([
                'password_expired' => true,
                'must_change_password' => true,
            ]);

            SecurityEvent::log(
                'password_expired',
                $user->id,
                SecurityEvent::SEVERITY_MEDIUM,
                eventData: [
                    'bulk_operation' => true,
                    'expired_by_admin' => $adminUser?->id,
                    'admin_email' => $adminUser?->email
                ]
            );

            $updated++;
        }

        return [
            'success' => true,
            'updated_count' => $updated,
            'message' => "Expired passwords for {$updated} users."
        ];
    }
}