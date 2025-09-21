<?php

namespace App\Services\Notifications\Channels;

use App\Models\Tenant\NotificationQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

/**
 * SMS notification channel
 * Ready for integration with SMS providers (Twilio, Vonage, etc.)
 */
class SmsChannel
{
    protected array $config;

    public function __construct()
    {
        $this->config = config('services.sms', []);
    }

    /**
     * Deliver SMS notification
     */
    public function deliver(NotificationQueue $notification, array $content): array
    {
        $recipient = $content['recipient'];
        $phone = $this->formatPhoneNumber($recipient['customer_phone'] ?? '');

        if (!$phone) {
            throw new \InvalidArgumentException('Valid phone number is required for SMS delivery');
        }

        // For now, log the SMS instead of actually sending
        // This can be easily replaced with actual SMS provider integration
        $message = $this->prepareSmsMessage($content);

        Log::info('SMS notification (simulated)', [
            'notification_id' => $notification->id,
            'phone' => $phone,
            'message' => $message,
            'type' => $notification->notification_type,
        ]);

        // Simulate successful delivery
        return [
            'success' => true,
            'message_id' => 'sms_' . $notification->id . '_' . time(),
            'recipient' => $phone,
            'provider' => $this->config['provider'] ?? 'simulation',
            'timestamp' => now()->toISOString(),
        ];

        // Example integration with Twilio (commented out):
        /*
        try {
            $response = $this->sendViaTwilio($phone, $message);

            return [
                'success' => true,
                'message_id' => $response['sid'],
                'recipient' => $phone,
                'provider' => 'twilio',
                'timestamp' => now()->toISOString(),
            ];
        } catch (\Exception $e) {
            throw new \Exception("SMS delivery failed: {$e->getMessage()}");
        }
        */
    }

    /**
     * Prepare SMS message from content
     */
    protected function prepareSmsMessage(array $content): string
    {
        $message = $content['sms_content'] ?? $content['body_text'] ?? '';

        // SMS character limit (160 for standard SMS)
        $maxLength = $this->config['max_length'] ?? 160;

        if (strlen($message) > $maxLength) {
            $message = substr($message, 0, $maxLength - 3) . '...';
        }

        return $message;
    }

    /**
     * Format and validate phone number
     */
    protected function formatPhoneNumber(string $phone): ?string
    {
        // Remove all non-digit characters
        $phone = preg_replace('/\D/', '', $phone);

        // Basic validation
        if (strlen($phone) < 8 || strlen($phone) > 15) {
            return null;
        }

        // Add country code if missing (assuming Danish numbers)
        if (strlen($phone) === 8 && substr($phone, 0, 1) !== '0') {
            $phone = '45' . $phone; // +45 for Denmark
        }

        return '+' . $phone;
    }

    /**
     * Send via Twilio (example implementation)
     */
    protected function sendViaTwilio(string $phone, string $message): array
    {
        $accountSid = $this->config['twilio']['account_sid'] ?? '';
        $authToken = $this->config['twilio']['auth_token'] ?? '';
        $fromNumber = $this->config['twilio']['from_number'] ?? '';

        if (!$accountSid || !$authToken || !$fromNumber) {
            throw new \Exception('Twilio configuration is incomplete');
        }

        $response = Http::withBasicAuth($accountSid, $authToken)
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json", [
                'From' => $fromNumber,
                'To' => $phone,
                'Body' => $message,
            ]);

        if ($response->failed()) {
            throw new \Exception('Twilio API request failed: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Send via Vonage (example implementation)
     */
    protected function sendViaVonage(string $phone, string $message): array
    {
        $apiKey = $this->config['vonage']['api_key'] ?? '';
        $apiSecret = $this->config['vonage']['api_secret'] ?? '';
        $fromNumber = $this->config['vonage']['from_number'] ?? '';

        if (!$apiKey || !$apiSecret) {
            throw new \Exception('Vonage configuration is incomplete');
        }

        $response = Http::post('https://rest.nexmo.com/sms/json', [
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
            'from' => $fromNumber,
            'to' => $phone,
            'text' => $message,
        ]);

        if ($response->failed()) {
            throw new \Exception('Vonage API request failed: ' . $response->body());
        }

        $result = $response->json();

        if (isset($result['messages'][0]['status']) && $result['messages'][0]['status'] !== '0') {
            throw new \Exception('Vonage SMS failed: ' . ($result['messages'][0]['error-text'] ?? 'Unknown error'));
        }

        return $result['messages'][0];
    }

    /**
     * Health check for SMS channel
     */
    public function healthCheck(): array
    {
        $provider = $this->config['provider'] ?? 'simulation';

        try {
            switch ($provider) {
                case 'twilio':
                    return $this->checkTwilioHealth();
                case 'vonage':
                    return $this->checkVonageHealth();
                default:
                    return [
                        'status' => 'healthy',
                        'message' => 'SMS simulation mode active',
                        'provider' => 'simulation',
                        'timestamp' => now()->toISOString(),
                    ];
            }
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'message' => "SMS provider check failed: {$e->getMessage()}",
                'provider' => $provider,
                'timestamp' => now()->toISOString(),
            ];
        }
    }

    /**
     * Check Twilio service health
     */
    protected function checkTwilioHealth(): array
    {
        $accountSid = $this->config['twilio']['account_sid'] ?? '';
        $authToken = $this->config['twilio']['auth_token'] ?? '';

        if (!$accountSid || !$authToken) {
            throw new \Exception('Twilio credentials not configured');
        }

        $response = Http::withBasicAuth($accountSid, $authToken)
            ->get("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}.json");

        if ($response->successful()) {
            return [
                'status' => 'healthy',
                'message' => 'Twilio API accessible',
                'provider' => 'twilio',
                'account_status' => $response->json()['status'] ?? 'unknown',
                'timestamp' => now()->toISOString(),
            ];
        }

        throw new \Exception('Twilio API not accessible');
    }

    /**
     * Check Vonage service health
     */
    protected function checkVonageHealth(): array
    {
        $apiKey = $this->config['vonage']['api_key'] ?? '';
        $apiSecret = $this->config['vonage']['api_secret'] ?? '';

        if (!$apiKey || !$apiSecret) {
            throw new \Exception('Vonage credentials not configured');
        }

        $response = Http::get('https://rest.nexmo.com/account/get-balance', [
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
        ]);

        if ($response->successful()) {
            $balance = $response->json()['value'] ?? 0;
            return [
                'status' => 'healthy',
                'message' => 'Vonage API accessible',
                'provider' => 'vonage',
                'balance' => $balance,
                'timestamp' => now()->toISOString(),
            ];
        }

        throw new \Exception('Vonage API not accessible');
    }

    /**
     * Get SMS delivery statistics
     */
    public function getStats(int $tenantId, string $period = '24h'): array
    {
        // This would query delivery logs for SMS-specific stats
        return [
            'sent' => 0,
            'delivered' => 0,
            'failed' => 0,
            'cost' => 0.0,
            'delivery_rate' => 0.0,
        ];
    }

    /**
     * Estimate SMS cost for message
     */
    public function estimateCost(string $message, string $destination): float
    {
        $provider = $this->config['provider'] ?? 'simulation';
        $messageCount = ceil(strlen($message) / 160);

        $rates = [
            'twilio' => ['dk' => 0.05, 'international' => 0.08],
            'vonage' => ['dk' => 0.04, 'international' => 0.07],
            'simulation' => ['dk' => 0.00, 'international' => 0.00],
        ];

        $rate = $rates[$provider]['dk'] ?? 0.05; // Default rate

        return $messageCount * $rate;
    }
}