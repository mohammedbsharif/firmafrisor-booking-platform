<?php

namespace App\Services\Notifications\Channels;

use App\Models\Tenant\NotificationQueue;
use App\Models\Tenant\Customer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

/**
 * SMS Delivery Channel
 *
 * Handles SMS delivery through various providers (Twilio, etc.)
 * with proper error handling and delivery tracking.
 */
class SmsDeliveryChannel
{
    protected string $provider;
    protected array $config;

    public function __construct()
    {
        $this->provider = config('notifications.channels.sms.provider', 'twilio');
        $this->config = config('notifications.providers.' . $this->provider, []);
    }

    /**
     * Send SMS notification
     */
    public function send(NotificationQueue $notification, array $content): array
    {
        try {
            if (!config('notifications.channels.sms.enabled', false)) {
                return [
                    'success' => false,
                    'error' => 'SMS channel disabled',
                    'error_code' => 'channel_disabled',
                ];
            }

            $customer = $this->getCustomer($notification);
            if (!$customer) {
                return [
                    'success' => false,
                    'error' => 'Customer not found',
                    'error_code' => 'customer_not_found',
                ];
            }

            $phoneNumber = $this->getCustomerPhone($customer);
            if (!$phoneNumber) {
                return [
                    'success' => false,
                    'error' => 'Customer phone number not available',
                    'error_code' => 'phone_not_available',
                ];
            }

            // Validate and format phone number
            $formattedNumber = $this->formatPhoneNumber($phoneNumber);
            if (!$formattedNumber) {
                return [
                    'success' => false,
                    'error' => 'Invalid phone number format',
                    'error_code' => 'invalid_phone',
                ];
            }

            $smsContent = $content['sms'] ?? [];
            $message = $smsContent['content'] ?? '';

            if (empty($message)) {
                return [
                    'success' => false,
                    'error' => 'SMS content is empty',
                    'error_code' => 'empty_content',
                ];
            }

            // Send through provider
            $result = $this->sendThroughProvider($formattedNumber, $message, $notification);

            return array_merge($result, [
                'provider' => $this->provider,
                'recipient' => $formattedNumber,
                'message_length' => strlen($message),
                'payload_size' => strlen($message),
            ]);

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $this->categorizeError($e),
                'provider' => $this->provider,
                'error_details' => [
                    'exception_class' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ],
            ];
        }
    }

    /**
     * Send SMS through configured provider
     */
    protected function sendThroughProvider(string $phoneNumber, string $message, NotificationQueue $notification): array
    {
        switch ($this->provider) {
            case 'twilio':
                return $this->sendThroughTwilio($phoneNumber, $message, $notification);
            case 'nexmo':
                return $this->sendThroughNexmo($phoneNumber, $message, $notification);
            case 'log':
                return $this->sendThroughLog($phoneNumber, $message, $notification);
            default:
                throw new \Exception('Unsupported SMS provider: ' . $this->provider);
        }
    }

    /**
     * Send SMS through Twilio
     */
    protected function sendThroughTwilio(string $phoneNumber, string $message, NotificationQueue $notification): array
    {
        $accountSid = $this->config['account_sid'] ?? env('TWILIO_SID');
        $authToken = $this->config['auth_token'] ?? env('TWILIO_TOKEN');
        $fromNumber = $this->config['from_number'] ?? env('TWILIO_FROM');

        if (!$accountSid || !$authToken || !$fromNumber) {
            throw new \Exception('Twilio configuration missing');
        }

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json";

        $response = Http::withBasicAuth($accountSid, $authToken)
            ->asForm()
            ->post($url, [
                'From' => $fromNumber,
                'To' => $phoneNumber,
                'Body' => $message,
                'StatusCallback' => route('webhooks.twilio.status'),
                'ApplicationSid' => $notification->uuid, // For tracking
            ]);

        if ($response->successful()) {
            $data = $response->json();
            return [
                'success' => true,
                'message_id' => $data['sid'],
                'response_data' => $data,
            ];
        } else {
            $errorData = $response->json();
            return [
                'success' => false,
                'error' => $errorData['message'] ?? 'Twilio API error',
                'error_code' => $errorData['code'] ?? 'api_error',
                'response_code' => $response->status(),
                'response_data' => $errorData,
            ];
        }
    }

    /**
     * Send SMS through Nexmo/Vonage
     */
    protected function sendThroughNexmo(string $phoneNumber, string $message, NotificationQueue $notification): array
    {
        $apiKey = $this->config['api_key'] ?? env('NEXMO_KEY');
        $apiSecret = $this->config['api_secret'] ?? env('NEXMO_SECRET');
        $fromNumber = $this->config['from_number'] ?? env('NEXMO_FROM', 'Firmafrisør');

        if (!$apiKey || !$apiSecret) {
            throw new \Exception('Nexmo configuration missing');
        }

        $response = Http::post('https://rest.nexmo.com/sms/json', [
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
            'from' => $fromNumber,
            'to' => $phoneNumber,
            'text' => $message,
            'status-report-req' => 1,
            'client-ref' => $notification->uuid,
        ]);

        if ($response->successful()) {
            $data = $response->json();
            $messages = $data['messages'] ?? [];

            if (!empty($messages) && $messages[0]['status'] === '0') {
                return [
                    'success' => true,
                    'message_id' => $messages[0]['message-id'],
                    'response_data' => $data,
                ];
            } else {
                return [
                    'success' => false,
                    'error' => $messages[0]['error-text'] ?? 'Nexmo API error',
                    'error_code' => $messages[0]['status'] ?? 'api_error',
                    'response_data' => $data,
                ];
            }
        } else {
            return [
                'success' => false,
                'error' => 'Nexmo API request failed',
                'error_code' => 'api_request_failed',
                'response_code' => $response->status(),
            ];
        }
    }

    /**
     * Log SMS for testing/development
     */
    protected function sendThroughLog(string $phoneNumber, string $message, NotificationQueue $notification): array
    {
        Log::info('SMS sent (via log driver)', [
            'to' => $phoneNumber,
            'message' => $message,
            'notification_id' => $notification->uuid,
            'type' => $notification->type,
        ]);

        return [
            'success' => true,
            'message_id' => 'log_' . uniqid(),
            'response_data' => ['logged' => true],
        ];
    }

    /**
     * Get customer for notification
     */
    protected function getCustomer(NotificationQueue $notification): ?Customer
    {
        if ($notification->customer_id) {
            return Customer::find($notification->customer_id);
        }

        // For staff notifications, use staff phone if available
        if ($notification->staff_id && $notification->staff) {
            return (object) [
                'id' => $notification->staff_id,
                'phone' => $notification->staff->phone ?? null,
                'name' => $notification->staff->name,
            ];
        }

        return null;
    }

    /**
     * Get customer phone number (decrypted)
     */
    protected function getCustomerPhone($customer): ?string
    {
        if (is_object($customer) && isset($customer->phone)) {
            return $customer->phone;
        }

        // Handle encrypted phone for customers
        if (method_exists($customer, 'getDecryptedPhone')) {
            return $customer->getDecryptedPhone();
        }

        return null;
    }

    /**
     * Format phone number for international SMS
     */
    protected function formatPhoneNumber(string $phoneNumber): ?string
    {
        // Remove all non-numeric characters
        $cleaned = preg_replace('/[^\d]/', '', $phoneNumber);

        if (empty($cleaned)) {
            return null;
        }

        // Handle Danish numbers
        if (strlen($cleaned) === 8 && !str_starts_with($cleaned, '45')) {
            return '+45' . $cleaned;
        }

        // Handle international numbers
        if (str_starts_with($cleaned, '45') && strlen($cleaned) === 10) {
            return '+' . $cleaned;
        }

        // Handle numbers that already start with country code
        if (strlen($cleaned) >= 10) {
            return '+' . $cleaned;
        }

        // Validate minimum length
        if (strlen($cleaned) < 8) {
            return null;
        }

        // Default: assume Danish number
        return '+45' . $cleaned;
    }

    /**
     * Categorize error for retry logic
     */
    protected function categorizeError(\Exception $e): string
    {
        $message = strtolower($e->getMessage());

        // Permanent failures
        if (str_contains($message, 'invalid number') ||
            str_contains($message, 'undeliverable') ||
            str_contains($message, 'blocked') ||
            str_contains($message, 'blacklisted')) {
            return 'permanent_failure';
        }

        // Rate limiting
        if (str_contains($message, 'rate limit') ||
            str_contains($message, 'too many requests') ||
            str_contains($message, 'throttle')) {
            return 'rate_limited';
        }

        // Insufficient funds
        if (str_contains($message, 'insufficient') ||
            str_contains($message, 'balance') ||
            str_contains($message, 'quota')) {
            return 'insufficient_funds';
        }

        // Temporary failures
        if (str_contains($message, 'timeout') ||
            str_contains($message, 'connection') ||
            str_contains($message, 'temporary') ||
            str_contains($message, 'retry')) {
            return 'temporary_failure';
        }

        return 'unknown_error';
    }

    /**
     * Calculate SMS cost
     */
    public function calculateCost(string $message, string $destination = 'DK'): int
    {
        $costPerSms = config('notifications.channels.sms.cost_per_sms_cents', 7); // 0.07 DKK
        $maxLength = config('notifications.channels.sms.max_length', 160);

        // Calculate number of SMS parts needed
        $parts = ceil(strlen($message) / $maxLength);

        // International SMS might cost more
        if ($destination !== 'DK') {
            $costPerSms *= 2; // Double cost for international
        }

        return $parts * $costPerSms;
    }

    /**
     * Check if SMS is allowed for destination
     */
    public function isDestinationAllowed(string $phoneNumber): bool
    {
        $formattedNumber = $this->formatPhoneNumber($phoneNumber);

        if (!$formattedNumber) {
            return false;
        }

        // Check if international SMS is enabled
        if (!config('notifications.channels.sms.international_enabled', false)) {
            // Only allow Danish numbers
            return str_starts_with($formattedNumber, '+45');
        }

        return true;
    }
}