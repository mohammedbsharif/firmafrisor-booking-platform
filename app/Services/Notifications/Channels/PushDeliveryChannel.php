<?php

namespace App\Services\Notifications\Channels;

use App\Models\Tenant\NotificationQueue;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerDevice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Collection;

/**
 * Push Notification Delivery Channel
 *
 * Handles push notification delivery through Firebase Cloud Messaging (FCM)
 * and Apple Push Notification Service (APNS) with device management.
 */
class PushDeliveryChannel
{
    protected string $provider;
    protected array $config;

    public function __construct()
    {
        $this->provider = config('notifications.channels.push.provider', 'fcm');
        $this->config = config('notifications.providers.fcm', []);
    }

    /**
     * Send push notification
     */
    public function send(NotificationQueue $notification, array $content): array
    {
        try {
            if (!config('notifications.channels.push.enabled', false)) {
                return [
                    'success' => false,
                    'error' => 'Push notification channel disabled',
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

            // Get active devices for customer
            $devices = $this->getCustomerDevices($customer->id, $notification->tenant_id);
            if ($devices->isEmpty()) {
                return [
                    'success' => false,
                    'error' => 'No active devices found for customer',
                    'error_code' => 'no_devices',
                ];
            }

            $pushContent = $content['push'] ?? [];
            if (empty($pushContent['title']) || empty($pushContent['body'])) {
                return [
                    'success' => false,
                    'error' => 'Push notification content is incomplete',
                    'error_code' => 'incomplete_content',
                ];
            }

            // Send to all devices
            $results = [];
            $successCount = 0;
            $totalDevices = $devices->count();

            foreach ($devices as $device) {
                $result = $this->sendToDevice($device, $pushContent, $notification);
                $results[] = $result;

                if ($result['success']) {
                    $successCount++;
                } else {
                    // Handle device-specific failures
                    $this->handleDeviceFailure($device, $result);
                }
            }

            $overallSuccess = $successCount > 0;

            return [
                'success' => $overallSuccess,
                'provider' => $this->provider,
                'devices_targeted' => $totalDevices,
                'devices_successful' => $successCount,
                'devices_failed' => $totalDevices - $successCount,
                'device_results' => $results,
                'message_id' => $overallSuccess ? $this->generateMessageId($notification) : null,
            ];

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
     * Send push notification to specific device
     */
    protected function sendToDevice(CustomerDevice $device, array $content, NotificationQueue $notification): array
    {
        switch ($this->provider) {
            case 'fcm':
                return $this->sendThroughFCM($device, $content, $notification);
            case 'apns':
                return $this->sendThroughAPNS($device, $content, $notification);
            case 'log':
                return $this->sendThroughLog($device, $content, $notification);
            default:
                return [
                    'success' => false,
                    'error' => 'Unsupported push provider: ' . $this->provider,
                    'device_token' => $device->device_token,
                ];
        }
    }

    /**
     * Send through Firebase Cloud Messaging
     */
    protected function sendThroughFCM(CustomerDevice $device, array $content, NotificationQueue $notification): array
    {
        $serverKey = $this->config['server_key'] ?? env('FCM_SERVER_KEY');
        $projectId = $this->config['project_id'] ?? env('FCM_PROJECT_ID');

        if (!$serverKey) {
            return [
                'success' => false,
                'error' => 'FCM server key not configured',
                'device_token' => $device->device_token,
            ];
        }

        $payload = [
            'message' => [
                'token' => $device->device_token,
                'notification' => [
                    'title' => $content['title'],
                    'body' => $content['body'],
                ],
                'data' => array_merge($content['data'] ?? [], [
                    'notification_id' => $notification->uuid,
                    'click_action' => $this->getClickAction($notification),
                ]),
                'android' => [
                    'notification' => [
                        'icon' => 'ic_notification',
                        'color' => '#2563eb',
                        'sound' => 'default',
                        'priority' => 'high',
                    ],
                ],
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'alert' => [
                                'title' => $content['title'],
                                'body' => $content['body'],
                            ],
                            'badge' => 1,
                            'sound' => 'default',
                        ],
                    ],
                ],
                'webpush' => [
                    'notification' => [
                        'title' => $content['title'],
                        'body' => $content['body'],
                        'icon' => '/images/notification-icon.png',
                        'badge' => '/images/notification-badge.png',
                    ],
                ],
            ],
        ];

        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->getFCMAccessToken(),
            'Content-Type' => 'application/json',
        ])->post($url, $payload);

        if ($response->successful()) {
            $data = $response->json();
            return [
                'success' => true,
                'message_id' => $data['name'] ?? uniqid(),
                'device_token' => $device->device_token,
                'response_data' => $data,
            ];
        } else {
            $errorData = $response->json();
            $errorCode = $errorData['error']['code'] ?? 'unknown';

            return [
                'success' => false,
                'error' => $errorData['error']['message'] ?? 'FCM delivery failed',
                'error_code' => $errorCode,
                'device_token' => $device->device_token,
                'response_code' => $response->status(),
                'response_data' => $errorData,
            ];
        }
    }

    /**
     * Send through Apple Push Notification Service
     */
    protected function sendThroughAPNS(CustomerDevice $device, array $content, NotificationQueue $notification): array
    {
        // APNS implementation would go here
        // For now, return a placeholder
        return [
            'success' => false,
            'error' => 'APNS not implemented yet',
            'device_token' => $device->device_token,
        ];
    }

    /**
     * Log push notification for testing
     */
    protected function sendThroughLog(CustomerDevice $device, array $content, NotificationQueue $notification): array
    {
        Log::info('Push notification sent (via log driver)', [
            'device_token' => substr($device->device_token, 0, 20) . '...',
            'device_type' => $device->device_type,
            'title' => $content['title'],
            'body' => $content['body'],
            'data' => $content['data'] ?? [],
            'notification_id' => $notification->uuid,
        ]);

        return [
            'success' => true,
            'message_id' => 'log_' . uniqid(),
            'device_token' => $device->device_token,
            'response_data' => ['logged' => true],
        ];
    }

    /**
     * Get FCM access token
     */
    protected function getFCMAccessToken(): string
    {
        // In a production environment, you would use Google's service account
        // credentials to generate an OAuth2 access token
        // For now, return the server key (legacy method)
        return $this->config['server_key'] ?? env('FCM_SERVER_KEY');
    }

    /**
     * Get customer for notification
     */
    protected function getCustomer(NotificationQueue $notification): ?Customer
    {
        if ($notification->customer_id) {
            return Customer::find($notification->customer_id);
        }

        return null;
    }

    /**
     * Get active devices for customer
     */
    protected function getCustomerDevices(int $customerId, int $tenantId): Collection
    {
        // This assumes a CustomerDevice model exists
        // For now, return empty collection as placeholder
        return collect();

        // Real implementation would be:
        // return CustomerDevice::where('customer_id', $customerId)
        //     ->where('tenant_id', $tenantId)
        //     ->where('is_active', true)
        //     ->whereNotNull('device_token')
        //     ->where('updated_at', '>', now()->subDays(30)) // Only recent devices
        //     ->get();
    }

    /**
     * Handle device-specific failures
     */
    protected function handleDeviceFailure(CustomerDevice $device, array $result): void
    {
        $errorCode = $result['error_code'] ?? '';

        // Handle invalid device tokens
        if (in_array($errorCode, ['invalid_token', 'unregistered', 'not_found'])) {
            $device->update(['is_active' => false]);
            Log::info('Deactivated invalid device token', [
                'device_id' => $device->id,
                'device_token' => substr($device->device_token, 0, 20) . '...',
                'error_code' => $errorCode,
            ]);
        }

        // Handle other specific error codes as needed
    }

    /**
     * Generate click action URL for notification
     */
    protected function getClickAction(NotificationQueue $notification): string
    {
        switch ($notification->type) {
            case 'booking_confirmation':
            case 'appointment_reminder_24h':
            case 'appointment_reminder_2h':
                return '/booking/' . $notification->booking_id;
            case 'follow_up_survey':
                return '/feedback/' . $notification->booking_id;
            default:
                return '/notifications';
        }
    }

    /**
     * Generate message ID for tracking
     */
    protected function generateMessageId(NotificationQueue $notification): string
    {
        return 'push_' . $notification->uuid . '_' . time();
    }

    /**
     * Categorize error for retry logic
     */
    protected function categorizeError(\Exception $e): string
    {
        $message = strtolower($e->getMessage());

        // Permanent failures
        if (str_contains($message, 'invalid token') ||
            str_contains($message, 'unregistered') ||
            str_contains($message, 'not found')) {
            return 'invalid_token';
        }

        // Rate limiting
        if (str_contains($message, 'rate limit') ||
            str_contains($message, 'quota exceeded')) {
            return 'rate_limited';
        }

        // Authentication issues
        if (str_contains($message, 'unauthorized') ||
            str_contains($message, 'authentication')) {
            return 'auth_failed';
        }

        // Temporary failures
        if (str_contains($message, 'timeout') ||
            str_contains($message, 'connection') ||
            str_contains($message, 'temporary')) {
            return 'temporary_failure';
        }

        return 'unknown_error';
    }

    /**
     * Register device token for customer
     */
    public function registerDevice(
        int $customerId,
        int $tenantId,
        string $deviceToken,
        string $deviceType,
        array $metadata = []
    ): bool {
        try {
            // This would create or update a CustomerDevice record
            // For now, just log the registration
            Log::info('Device registered for push notifications', [
                'customer_id' => $customerId,
                'tenant_id' => $tenantId,
                'device_type' => $deviceType,
                'device_token' => substr($deviceToken, 0, 20) . '...',
                'metadata' => $metadata,
            ]);

            return true;

            // Real implementation would be:
            // CustomerDevice::updateOrCreate(
            //     [
            //         'customer_id' => $customerId,
            //         'tenant_id' => $tenantId,
            //         'device_token' => $deviceToken,
            //     ],
            //     [
            //         'device_type' => $deviceType,
            //         'is_active' => true,
            //         'metadata' => $metadata,
            //         'last_seen_at' => now(),
            //     ]
            // );

        } catch (\Exception $e) {
            Log::error('Failed to register device for push notifications', [
                'customer_id' => $customerId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Unregister device token
     */
    public function unregisterDevice(string $deviceToken): bool
    {
        try {
            // This would deactivate the device
            Log::info('Device unregistered from push notifications', [
                'device_token' => substr($deviceToken, 0, 20) . '...',
            ]);

            return true;

            // Real implementation would be:
            // CustomerDevice::where('device_token', $deviceToken)
            //     ->update(['is_active' => false]);

        } catch (\Exception $e) {
            Log::error('Failed to unregister device', [
                'device_token' => substr($deviceToken, 0, 20) . '...',
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Send test push notification
     */
    public function sendTestNotification(string $deviceToken, string $deviceType = 'android'): array
    {
        $testContent = [
            'title' => 'Test Notification',
            'body' => 'This is a test push notification from Firmafrisør',
            'data' => [
                'test' => true,
                'timestamp' => now()->toISOString(),
            ],
        ];

        // Create a mock device object
        $mockDevice = (object) [
            'device_token' => $deviceToken,
            'device_type' => $deviceType,
            'id' => 'test',
        ];

        // Create a mock notification object
        $mockNotification = (object) [
            'uuid' => 'test-' . uniqid(),
            'type' => 'test_notification',
        ];

        return $this->sendToDevice($mockDevice, $testContent, $mockNotification);
    }
}