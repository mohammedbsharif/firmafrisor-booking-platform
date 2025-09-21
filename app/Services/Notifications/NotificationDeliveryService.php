<?php

namespace App\Services\Notifications;

use App\Models\Tenant\NotificationQueue;
use App\Models\Tenant\NotificationTemplate;
use App\Models\Tenant\NotificationDeliveryLog;
use App\Services\Notifications\Channels\EmailChannel;
use App\Services\Notifications\Channels\SmsChannel;
use App\Services\Notifications\Channels\PushChannel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Multi-channel notification delivery service
 * Handles delivery across email, SMS, and push notification channels
 */
class NotificationDeliveryService
{
    protected EmailChannel $emailChannel;
    protected SmsChannel $smsChannel;
    protected PushChannel $pushChannel;
    protected array $config;

    public function __construct(
        EmailChannel $emailChannel,
        SmsChannel $smsChannel,
        PushChannel $pushChannel
    ) {
        $this->emailChannel = $emailChannel;
        $this->smsChannel = $smsChannel;
        $this->pushChannel = $pushChannel;
        $this->config = $this->loadDeliveryConfig();
    }

    /**
     * Deliver a notification across all configured channels
     */
    public function deliverNotification(NotificationQueue $notification): bool
    {
        $success = true;
        $deliveryResults = [];

        Log::info('Starting notification delivery', [
            'notification_id' => $notification->id,
            'type' => $notification->notification_type,
            'channels' => $notification->channels,
            'tenant_id' => $notification->tenant_id,
        ]);

        // Get the template for this notification
        $template = $this->getTemplate($notification);

        foreach ($notification->channels as $channel) {
            try {
                $channelSuccess = $this->deliverToChannel(
                    $notification,
                    $channel,
                    $template
                );

                $deliveryResults[$channel] = $channelSuccess;

                if (!$channelSuccess) {
                    $success = false;
                }

            } catch (\Exception $e) {
                $success = false;
                $deliveryResults[$channel] = false;

                Log::error('Channel delivery failed', [
                    'notification_id' => $notification->id,
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);

                // Log the delivery failure
                $this->logDeliveryAttempt($notification, $channel, false, $e->getMessage());
            }
        }

        // Update notification with delivery status
        $this->updateNotificationStatus($notification, $deliveryResults);

        Log::info('Notification delivery completed', [
            'notification_id' => $notification->id,
            'overall_success' => $success,
            'channel_results' => $deliveryResults,
        ]);

        return $success;
    }

    /**
     * Deliver notification to a specific channel
     */
    protected function deliverToChannel(
        NotificationQueue $notification,
        string $channel,
        ?NotificationTemplate $template
    ): bool {
        $startTime = microtime(true);

        try {
            // Apply rate limiting
            if (!$this->checkRateLimit($notification->tenant_id, $channel)) {
                throw new \Exception("Rate limit exceeded for channel: {$channel}");
            }

            // Verify delivery preconditions
            $this->verifyDeliveryPreconditions($notification, $channel);

            // Get channel-specific content
            $content = $this->prepareChannelContent($notification, $channel, $template);

            // Deliver via the appropriate channel
            $result = $this->getChannelService($channel)->deliver($notification, $content);

            $deliveryTime = (microtime(true) - $startTime) * 1000; // Convert to milliseconds

            // Log successful delivery
            $this->logDeliveryAttempt($notification, $channel, true, null, $result, $deliveryTime);

            return true;

        } catch (\Exception $e) {
            $deliveryTime = (microtime(true) - $startTime) * 1000;

            // Log failed delivery
            $this->logDeliveryAttempt($notification, $channel, false, $e->getMessage(), null, $deliveryTime);

            throw $e;
        }
    }

    /**
     * Get the appropriate channel service
     */
    protected function getChannelService(string $channel)
    {
        switch ($channel) {
            case 'email':
                return $this->emailChannel;
            case 'sms':
                return $this->smsChannel;
            case 'push':
                return $this->pushChannel;
            default:
                throw new \InvalidArgumentException("Unsupported channel: {$channel}");
        }
    }

    /**
     * Get template for notification
     */
    protected function getTemplate(NotificationQueue $notification): ?NotificationTemplate
    {
        if (!$notification->payload['template_name'] ?? null) {
            return null;
        }

        // Try to get tenant-specific template first
        $template = NotificationTemplate::getBestTemplate(
            $notification->tenant_id,
            $notification->payload['template_name'],
            $notification->channels[0] ?? 'email' // Use first channel for template selection
        );

        return $template;
    }

    /**
     * Prepare content for specific channel
     */
    protected function prepareChannelContent(
        NotificationQueue $notification,
        string $channel,
        ?NotificationTemplate $template
    ): array {
        $variables = $notification->payload['template_variables'] ?? [];

        // Add recipient information to variables
        $variables = array_merge($variables, $notification->recipient);

        // Add notification-specific variables
        $variables['notification_id'] = $notification->id;
        $variables['unsubscribe_url'] = $this->generateUnsubscribeUrl($notification);

        if ($template) {
            // Render template with variables
            $content = $template->render($variables);
        } else {
            // Fallback to basic content from notification payload
            $content = [
                'subject' => $notification->payload['subject'] ?? '',
                'body_text' => $notification->payload['message'] ?? '',
            ];

            // Process variables in fallback content
            foreach ($content as $key => $value) {
                $content[$key] = $this->processVariables($value, $variables);
            }
        }

        // Add channel-specific metadata
        $content['channel'] = $channel;
        $content['notification_type'] = $notification->notification_type;
        $content['tenant_id'] = $notification->tenant_id;
        $content['recipient'] = $notification->recipient;

        return $content;
    }

    /**
     * Process variables in content
     */
    protected function processVariables(string $content, array $variables): string
    {
        foreach ($variables as $key => $value) {
            $content = str_replace(['{{'.$key.'}}', '{'.$key.'}'], $value, $content);
        }

        return $content;
    }

    /**
     * Verify delivery preconditions
     */
    protected function verifyDeliveryPreconditions(NotificationQueue $notification, string $channel): void
    {
        $recipient = $notification->recipient;

        switch ($channel) {
            case 'email':
                if (empty($recipient['customer_email'])) {
                    throw new \Exception('Email address is required for email delivery');
                }
                if (!filter_var($recipient['customer_email'], FILTER_VALIDATE_EMAIL)) {
                    throw new \Exception('Invalid email address');
                }
                break;

            case 'sms':
                if (empty($recipient['customer_phone'])) {
                    throw new \Exception('Phone number is required for SMS delivery');
                }
                break;

            case 'push':
                if (empty($recipient['customer_id'])) {
                    throw new \Exception('Customer ID is required for push notifications');
                }
                break;
        }

        // Check if customer has unsubscribed from this channel
        if ($this->isUnsubscribed($notification, $channel)) {
            throw new \Exception("Customer has unsubscribed from {$channel} notifications");
        }

        // Check GDPR consent for promotional notifications
        if ($notification->payload['is_promotional'] ?? false) {
            if (!$this->hasMarketingConsent($notification, $channel)) {
                throw new \Exception("Customer has not consented to promotional {$channel} notifications");
            }
        }
    }

    /**
     * Check rate limits for tenant and channel
     */
    protected function checkRateLimit(int $tenantId, string $channel): bool
    {
        $limits = $this->config['rate_limits'][$channel] ?? [];

        if (empty($limits)) {
            return true;
        }

        $cacheKey = "rate_limit:{$tenantId}:{$channel}:" . now()->format('Y-m-d-H');
        $currentCount = cache()->get($cacheKey, 0);

        $hourlyLimit = $limits['per_hour'] ?? 1000;

        if ($currentCount >= $hourlyLimit) {
            Log::warning('Rate limit exceeded', [
                'tenant_id' => $tenantId,
                'channel' => $channel,
                'current_count' => $currentCount,
                'limit' => $hourlyLimit,
            ]);
            return false;
        }

        // Increment counter
        cache()->put($cacheKey, $currentCount + 1, now()->addHour());

        return true;
    }

    /**
     * Check if customer is unsubscribed
     */
    protected function isUnsubscribed(NotificationQueue $notification, string $channel): bool
    {
        // This would check the notification preferences table
        return false; // For now, assume no one is unsubscribed
    }

    /**
     * Check if customer has marketing consent
     */
    protected function hasMarketingConsent(NotificationQueue $notification, string $channel): bool
    {
        // This would check the GDPR consent records
        return true; // For now, assume consent is granted
    }

    /**
     * Generate unsubscribe URL
     */
    protected function generateUnsubscribeUrl(NotificationQueue $notification): string
    {
        $baseUrl = config('app.url');
        $token = base64_encode($notification->id . ':' . $notification->tenant_id . ':' . time());

        return "{$baseUrl}/unsubscribe/{$token}";
    }

    /**
     * Log delivery attempt
     */
    protected function logDeliveryAttempt(
        NotificationQueue $notification,
        string $channel,
        bool $success,
        ?string $error = null,
        ?array $providerResponse = null,
        ?float $deliveryTimeMs = null
    ): void {
        try {
            // This would create a record in notification_delivery_logs table
            // For now, just log to application logs
            Log::info('Notification delivery attempt', [
                'notification_id' => $notification->id,
                'channel' => $channel,
                'success' => $success,
                'error' => $error,
                'delivery_time_ms' => $deliveryTimeMs,
                'provider_response' => $providerResponse,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to log delivery attempt', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Update notification status based on delivery results
     */
    protected function updateNotificationStatus(NotificationQueue $notification, array $deliveryResults): void
    {
        $allSuccessful = !in_array(false, $deliveryResults, true);
        $anySuccessful = in_array(true, $deliveryResults, true);

        $updateData = [
            'delivery_status' => $deliveryResults,
        ];

        if ($allSuccessful) {
            $updateData['status'] = NotificationQueue::STATUS_COMPLETED;
            $updateData['processed_at'] = now();
        } elseif ($anySuccessful) {
            // Partial success - mark as completed but log the failures
            $updateData['status'] = NotificationQueue::STATUS_COMPLETED;
            $updateData['processed_at'] = now();
            $updateData['error_message'] = 'Partial delivery failure: ' . json_encode($deliveryResults);
        } else {
            // Complete failure - will be handled by retry logic
            $updateData['error_message'] = 'All channels failed: ' . json_encode($deliveryResults);
        }

        $notification->update($updateData);
    }

    /**
     * Batch delivery for multiple notifications
     */
    public function batchDeliver(array $notifications): array
    {
        $results = [];

        foreach ($notifications as $notification) {
            try {
                $success = $this->deliverNotification($notification);
                $results[$notification->id] = $success;
            } catch (\Exception $e) {
                $results[$notification->id] = false;
                Log::error('Batch delivery failed for notification', [
                    'notification_id' => $notification->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $results;
    }

    /**
     * Get delivery statistics
     */
    public function getDeliveryStats(int $tenantId, string $period = '24h'): array
    {
        $startTime = match($period) {
            '1h' => now()->subHour(),
            '24h' => now()->subDay(),
            '7d' => now()->subWeek(),
            '30d' => now()->subMonth(),
            default => now()->subDay(),
        };

        // This would query delivery logs and return statistics
        // For now, return mock data
        return [
            'total_sent' => 0,
            'total_delivered' => 0,
            'total_failed' => 0,
            'delivery_rate' => 0.0,
            'average_delivery_time_ms' => 0.0,
            'channel_breakdown' => [
                'email' => ['sent' => 0, 'delivered' => 0, 'failed' => 0],
                'sms' => ['sent' => 0, 'delivered' => 0, 'failed' => 0],
                'push' => ['sent' => 0, 'delivered' => 0, 'failed' => 0],
            ],
        ];
    }

    /**
     * Load delivery configuration
     */
    protected function loadDeliveryConfig(): array
    {
        return [
            'rate_limits' => [
                'email' => [
                    'per_hour' => 1000,
                    'per_day' => 10000,
                ],
                'sms' => [
                    'per_hour' => 100,
                    'per_day' => 1000,
                ],
                'push' => [
                    'per_hour' => 5000,
                    'per_day' => 50000,
                ],
            ],
            'retry_delays' => [
                1 => 15, // 15 minutes
                2 => 60, // 1 hour
                3 => 240, // 4 hours
            ],
            'max_retries' => 3,
            'timeout_seconds' => 30,
        ];
    }

    /**
     * Health check for delivery service
     */
    public function healthCheck(): array
    {
        $status = [
            'overall' => 'healthy',
            'channels' => [],
            'timestamp' => now()->toISOString(),
        ];

        // Check each channel
        foreach (['email', 'sms', 'push'] as $channel) {
            try {
                $channelService = $this->getChannelService($channel);
                $channelStatus = method_exists($channelService, 'healthCheck')
                    ? $channelService->healthCheck()
                    : ['status' => 'unknown'];

                $status['channels'][$channel] = $channelStatus;

                if (($channelStatus['status'] ?? 'unknown') !== 'healthy') {
                    $status['overall'] = 'degraded';
                }

            } catch (\Exception $e) {
                $status['channels'][$channel] = [
                    'status' => 'error',
                    'error' => $e->getMessage(),
                ];
                $status['overall'] = 'degraded';
            }
        }

        return $status;
    }
}