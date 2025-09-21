<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * GDPR-compliant encryption service for multi-tenant PII data
 */
class EncryptionService
{
    private const ALGORITHM = 'aes-256-gcm';
    private const HASH_ALGORITHM = 'sha256';

    /**
     * Generate tenant-specific encryption key
     */
    private function getTenantKey(int $tenantId): string
    {
        $baseKey = config('app.tenant_encryption_key');
        return hash_pbkdf2(
            self::HASH_ALGORITHM,
            $baseKey,
            "tenant_salt_{$tenantId}",
            10000,
            32,
            true
        );
    }

    /**
     * Encrypt PII data with tenant-specific key
     */
    public function encrypt(string $value, int $tenantId): string
    {
        $key = $this->getTenantKey($tenantId);
        $iv = random_bytes(16);
        $tag = '';

        $encrypted = openssl_encrypt(
            $value,
            self::ALGORITHM,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        return base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Decrypt PII data with tenant-specific key
     */
    public function decrypt(string $encrypted, int $tenantId): string
    {
        $key = $this->getTenantKey($tenantId);
        $data = base64_decode($encrypted);

        $iv = substr($data, 0, 16);
        $tag = substr($data, 16, 16);
        $encryptedData = substr($data, 32);

        $decrypted = openssl_decrypt(
            $encryptedData,
            self::ALGORITHM,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($decrypted === false) {
            throw new \Exception('Decryption failed');
        }

        return $decrypted;
    }

    /**
     * Create searchable hash for encrypted fields
     */
    public function hash(string $value): string
    {
        return hash(self::HASH_ALGORITHM, strtolower(trim($value)));
    }

    /**
     * Generate secure token for customer actions
     */
    public function generateSecureToken(): array
    {
        $token = Str::random(64);
        $hash = $this->hash($token);

        return [
            'token' => $token,
            'hash' => $hash
        ];
    }
}

/**
 * GDPR compliance service for data management
 */
class GdprComplianceService
{
    private EncryptionService $encryption;

    public function __construct(EncryptionService $encryption)
    {
        $this->encryption = $encryption;
    }

    /**
     * Process customer data erasure request
     */
    public function processErasureRequest(int $customerId): bool
    {
        return \DB::transaction(function () use ($customerId) {
            $customer = \App\Domain\Customer\Models\Customer::findOrFail($customerId);

            // 1. Archive completed bookings (anonymized)
            $this->anonymizeCompletedBookings($customer);

            // 2. Cancel future bookings
            $this->cancelFutureBookings($customer);

            // 3. Delete personal data
            $this->deletePersonalData($customer);

            // 4. Log erasure action
            $this->logErasureAction($customer);

            // 5. Mark erasure request as processed
            $this->markErasureProcessed($customerId);

            return true;
        });
    }

    /**
     * Anonymize completed bookings for historical records
     */
    private function anonymizeCompletedBookings($customer): void
    {
        $customer->bookings()
            ->where('status', 'completed')
            ->where('scheduled_at', '<', now()->subDays(90))
            ->update([
                'notes' => 'ANONYMIZED',
                'updated_at' => now()
            ]);
    }

    /**
     * Cancel future bookings and notify staff
     */
    private function cancelFutureBookings($customer): void
    {
        $futureBookings = $customer->bookings()
            ->where('status', 'confirmed')
            ->where('scheduled_at', '>', now())
            ->get();

        foreach ($futureBookings as $booking) {
            $booking->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'internal_notes' => 'Cancelled due to GDPR erasure request'
            ]);

            // Notify staff about cancellation
            \App\Jobs\NotifyStaffOfCancellation::dispatch($booking);
        }
    }

    /**
     * Delete all personal data
     */
    private function deletePersonalData($customer): void
    {
        // Delete customer record (cascades to related data)
        $customer->delete();
    }

    /**
     * Log erasure action for audit trail
     */
    private function logErasureAction($customer): void
    {
        \App\Domain\Audit\Models\AuditLog::create([
            'tenant_id' => $customer->tenant_id,
            'staff_id' => null, // System action
            'action' => 'gdpr_erasure',
            'entity_type' => 'customer',
            'entity_id' => $customer->uuid,
            'old_values' => ['status' => 'active'],
            'new_values' => ['status' => 'erased'],
            'ip_address' => null,
            'user_agent' => 'System'
        ]);
    }

    /**
     * Mark erasure request as processed
     */
    private function markErasureProcessed(int $customerId): void
    {
        \App\Domain\Audit\Models\ErasureRequest::where('customer_id', $customerId)
            ->update([
                'status' => 'processed',
                'processed_at' => now()
            ]);
    }

    /**
     * Automatic data cleanup based on retention policy
     */
    public function performAutomaticCleanup(): void
    {
        $retentionDays = config('gdpr.data_retention_days', 1095); // 3 years default

        // Find customers with no recent activity
        $inactiveCustomers = \App\Domain\Customer\Models\Customer::whereDoesntHave('bookings', function ($query) use ($retentionDays) {
            $query->where('created_at', '>', now()->subDays($retentionDays));
        })->get();

        foreach ($inactiveCustomers as $customer) {
            $this->processErasureRequest($customer->id);
        }
    }
}

/**
 * Two-Factor Authentication service for staff security
 */
class TotpService
{
    /**
     * Generate TOTP secret for staff member
     */
    public function generateSecret(): string
    {
        return \Base32\Base32::encode(random_bytes(20));
    }

    /**
     * Generate QR code URL for TOTP setup
     */
    public function getQrCodeUrl(string $secret, string $email, string $issuer = 'Firmafrisør'): string
    {
        $label = urlencode($issuer . ':' . $email);
        $params = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => 6,
            'period' => 30
        ]);

        return "otpauth://totp/{$label}?{$params}";
    }

    /**
     * Verify TOTP code
     */
    public function verifyCode(string $secret, string $code): bool
    {
        $timeSlice = floor(time() / 30);

        // Check current time slice and ±1 for clock drift
        for ($i = -1; $i <= 1; $i++) {
            if ($this->generateCode($secret, $timeSlice + $i) === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate TOTP code for given time slice
     */
    private function generateCode(string $secret, int $timeSlice): string
    {
        $secretKey = \Base32\Base32::decode($secret);
        $time = pack('N*', 0, $timeSlice);
        $hash = hash_hmac('sha1', $time, $secretKey, true);
        $offset = ord($hash[19]) & 0xf;
        $code = (
            ((ord($hash[$offset]) & 0x7f) << 24) |
            ((ord($hash[$offset + 1]) & 0xff) << 16) |
            ((ord($hash[$offset + 2]) & 0xff) << 8) |
            (ord($hash[$offset + 3]) & 0xff)
        ) % 1000000;

        return str_pad($code, 6, '0', STR_PAD_LEFT);
    }
}

/**
 * Secure token service for customer actions
 */
class ActionTokenService
{
    private EncryptionService $encryption;

    public function __construct(EncryptionService $encryption)
    {
        $this->encryption = $encryption;
    }

    /**
     * Generate secure token for booking actions
     */
    public function generateToken(int $bookingId, string $action, int $expiresInHours = 48): string
    {
        $tokenData = $this->encryption->generateSecureToken();

        \App\Domain\Booking\Models\ActionToken::create([
            'tenant_id' => \App\Domain\Booking\Models\Booking::find($bookingId)->tenant_id,
            'booking_id' => $bookingId,
            'token_hash' => $tokenData['hash'],
            'action_type' => $action,
            'expires_at' => now()->addHours($expiresInHours)
        ]);

        return $tokenData['token'];
    }

    /**
     * Verify and consume token
     */
    public function verifyToken(string $token, int $bookingId, string $action): bool
    {
        $tokenHash = $this->encryption->hash($token);

        $actionToken = \App\Domain\Booking\Models\ActionToken::where([
            'booking_id' => $bookingId,
            'token_hash' => $tokenHash,
            'action_type' => $action
        ])
        ->where('expires_at', '>', now())
        ->whereNull('used_at')
        ->first();

        if (!$actionToken) {
            return false;
        }

        // Mark token as used
        $actionToken->update(['used_at' => now()]);

        return true;
    }

    /**
     * Cleanup expired tokens
     */
    public function cleanupExpiredTokens(): int
    {
        return \App\Domain\Booking\Models\ActionToken::where('expires_at', '<', now())
            ->delete();
    }
}

/**
 * Audit logging service for compliance
 */
class AuditService
{
    /**
     * Log staff action for audit trail
     */
    public function logAction(
        int $tenantId,
        ?int $staffId,
        string $action,
        string $entityType,
        string $entityId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        \App\Domain\Audit\Models\AuditLog::create([
            'tenant_id' => $tenantId,
            'staff_id' => $staffId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues ? json_encode($oldValues) : null,
            'new_values' => $newValues ? json_encode($newValues) : null,
            'ip_address' => $ipAddress ? inet_pton($ipAddress) : null,
            'user_agent' => $userAgent,
        ]);
    }

    /**
     * Generate audit report for tenant
     */
    public function generateReport(int $tenantId, \Carbon\Carbon $from, \Carbon\Carbon $to): array
    {
        $logs = \App\Domain\Audit\Models\AuditLog::where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at', 'desc')
            ->get();

        return [
            'total_actions' => $logs->count(),
            'actions_by_type' => $logs->groupBy('action')->map->count(),
            'actions_by_staff' => $logs->whereNotNull('staff_id')->groupBy('staff_id')->map->count(),
            'logs' => $logs->toArray()
        ];
    }
}