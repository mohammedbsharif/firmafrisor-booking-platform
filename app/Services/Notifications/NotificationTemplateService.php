<?php

namespace App\Services\Notifications;

use App\Models\Tenant\NotificationQueue;
use App\Models\Tenant\NotificationTemplate;
use App\Models\Tenant\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Notification Template Service
 *
 * Handles template management, rendering, and customization
 * with multi-language support and tenant branding.
 */
class NotificationTemplateService
{
    /**
     * Render notification content for all channels
     */
    public function renderNotification(NotificationQueue $notification): array
    {
        try {
            $template = $this->getTemplate($notification);
            $variables = $this->prepareVariables($notification);

            $content = [
                'subject' => $this->renderSubject($template, $variables),
            ];

            // Render for each channel
            foreach ($notification->channels as $channel) {
                switch ($channel) {
                    case 'email':
                        $content['email'] = $this->renderEmailContent($template, $variables, $notification);
                        break;
                    case 'sms':
                        $content['sms'] = $this->renderSmsContent($template, $variables, $notification);
                        break;
                    case 'push':
                        $content['push'] = $this->renderPushContent($template, $variables, $notification);
                        break;
                }
            }

            return $content;

        } catch (\Exception $e) {
            Log::error('Failed to render notification content', [
                'notification_id' => $notification->id,
                'template_name' => $notification->template_name,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    /**
     * Get template for notification
     */
    protected function getTemplate(NotificationQueue $notification): NotificationTemplate
    {
        $cacheKey = "notification_template:{$notification->tenant_id}:{$notification->template_name}:{$notification->locale}:{$notification->template_version}";

        return Cache::remember($cacheKey, 3600, function () use ($notification) {
            // Try to find tenant-specific template first
            $template = NotificationTemplate::where('tenant_id', $notification->tenant_id)
                ->where('name', $notification->template_name)
                ->where('locale', $notification->locale)
                ->where('version', $notification->template_version ?? 'v1')
                ->where('status', 'active')
                ->first();

            // Fall back to system template
            if (!$template) {
                $template = NotificationTemplate::whereNull('tenant_id')
                    ->where('name', $notification->template_name)
                    ->where('locale', $notification->locale)
                    ->where('version', $notification->template_version ?? 'v1')
                    ->where('status', 'active')
                    ->first();
            }

            // Fall back to default locale if specific locale not found
            if (!$template && $notification->locale !== 'da') {
                $template = NotificationTemplate::where('tenant_id', $notification->tenant_id)
                    ->orWhereNull('tenant_id')
                    ->where('name', $notification->template_name)
                    ->where('locale', 'da')
                    ->where('version', $notification->template_version ?? 'v1')
                    ->where('status', 'active')
                    ->first();
            }

            if (!$template) {
                throw new \Exception("Template not found: {$notification->template_name} for locale {$notification->locale}");
            }

            return $template;
        });
    }

    /**
     * Prepare variables for template rendering
     */
    protected function prepareVariables(NotificationQueue $notification): array
    {
        $variables = $notification->variables ?? [];

        // Add system variables
        $systemVariables = [
            'tenant_name' => $this->getTenantName($notification->tenant_id),
            'current_year' => date('Y'),
            'current_date' => now()->format('d/m/Y'),
            'notification_id' => $notification->uuid,
            'unsubscribe_url' => $this->generateUnsubscribeUrl($notification),
            'manage_preferences_url' => $this->generateManagePreferencesUrl($notification),
        ];

        // Add branding variables
        $brandingVariables = $this->getBrandingVariables($notification->tenant_id);

        return array_merge($variables, $systemVariables, $brandingVariables);
    }

    /**
     * Render email subject
     */
    protected function renderSubject(NotificationTemplate $template, array $variables): string
    {
        $subject = $template->subject ?: 'Notification from {{tenant_name}}';
        return $this->replaceVariables($subject, $variables);
    }

    /**
     * Render email content
     */
    protected function renderEmailContent(
        NotificationTemplate $template,
        array $variables,
        NotificationQueue $notification
    ): array {
        $htmlContent = $template->html_content ?: $this->getDefaultEmailTemplate($notification->type);
        $textContent = $template->text_content ?: $this->generateTextFromHtml($htmlContent);

        // Apply tenant branding
        $htmlContent = $this->applyEmailBranding($htmlContent, $notification->tenant_id);

        // Replace variables
        $htmlContent = $this->replaceVariables($htmlContent, $variables);
        $textContent = $this->replaceVariables($textContent, $variables);

        // Add tracking pixels if enabled
        if (config('notifications.channels.email.track_opens', true)) {
            $htmlContent = $this->addTrackingPixel($htmlContent, $notification);
        }

        // Add click tracking if enabled
        if (config('notifications.channels.email.track_clicks', true)) {
            $htmlContent = $this->addClickTracking($htmlContent, $notification);
        }

        $result = [
            'html' => $htmlContent,
            'text' => $textContent,
        ];

        // Add ICS attachment for appointment notifications
        if ($this->shouldIncludeIcs($notification)) {
            $result['ics'] = $this->generateIcsAttachment($notification);
        }

        return $result;
    }

    /**
     * Render SMS content
     */
    protected function renderSmsContent(
        NotificationTemplate $template,
        array $variables,
        NotificationQueue $notification
    ): array {
        $content = $template->sms_content ?: $this->getDefaultSmsTemplate($notification->type);
        $content = $this->replaceVariables($content, $variables);

        // Ensure SMS length limits
        $maxLength = config('notifications.channels.sms.max_length', 160);
        if (strlen($content) > $maxLength) {
            $content = $this->truncateSmsContent($content, $maxLength);
        }

        return [
            'content' => $content,
            'length' => strlen($content),
        ];
    }

    /**
     * Render push notification content
     */
    protected function renderPushContent(
        NotificationTemplate $template,
        array $variables,
        NotificationQueue $notification
    ): array {
        $title = $template->push_title ?: $this->getDefaultPushTitle($notification->type);
        $content = $template->push_content ?: $this->getDefaultPushContent($notification->type);

        $title = $this->replaceVariables($title, $variables);
        $content = $this->replaceVariables($content, $variables);

        return [
            'title' => $title,
            'body' => $content,
            'data' => [
                'notification_id' => $notification->uuid,
                'booking_id' => $notification->booking_id,
                'type' => $notification->type,
            ],
        ];
    }

    /**
     * Replace variables in content
     */
    protected function replaceVariables(string $content, array $variables): string
    {
        foreach ($variables as $key => $value) {
            $placeholder = '{{' . $key . '}}';
            $content = str_replace($placeholder, (string) $value, $content);
        }

        // Remove any unreplaced variables
        $content = preg_replace('/\{\{[^}]+\}\}/', '', $content);

        return $content;
    }

    /**
     * Apply email branding
     */
    protected function applyEmailBranding(string $htmlContent, int $tenantId): string
    {
        $branding = $this->getBrandingVariables($tenantId);

        // Apply header color
        if (!empty($branding['header_color'])) {
            $htmlContent = str_replace('{{header_color}}', $branding['header_color'], $htmlContent);
        }

        // Add logo if available
        if (!empty($branding['logo_url'])) {
            $logoHtml = '<img src="' . $branding['logo_url'] . '" alt="' . $branding['tenant_name'] . '" style="max-height: 60px; margin-bottom: 20px;">';
            $htmlContent = str_replace('{{logo}}', $logoHtml, $htmlContent);
        } else {
            $htmlContent = str_replace('{{logo}}', '', $htmlContent);
        }

        // Add footer text
        if (!empty($branding['footer_text'])) {
            $htmlContent = str_replace('{{footer_text}}', $branding['footer_text'], $htmlContent);
        }

        return $htmlContent;
    }

    /**
     * Add tracking pixel to email
     */
    protected function addTrackingPixel(string $htmlContent, NotificationQueue $notification): string
    {
        $trackingUrl = route('notifications.track.open', ['id' => $notification->uuid]);
        $pixel = '<img src="' . $trackingUrl . '" width="1" height="1" style="display:none;" alt="">';

        // Add before closing body tag
        if (strpos($htmlContent, '</body>') !== false) {
            $htmlContent = str_replace('</body>', $pixel . '</body>', $htmlContent);
        } else {
            $htmlContent .= $pixel;
        }

        return $htmlContent;
    }

    /**
     * Add click tracking to links
     */
    protected function addClickTracking(string $htmlContent, NotificationQueue $notification): string
    {
        // Find all links and wrap them with tracking
        $pattern = '/<a\s+(?:[^>]*?\s+)?href="([^"]*)"([^>]*)>/i';

        return preg_replace_callback($pattern, function ($matches) use ($notification) {
            $originalUrl = $matches[1];
            $attributes = $matches[2];

            // Don't track certain URLs (unsubscribe, tracking, etc.)
            $skipPatterns = ['/unsubscribe', '/track', 'mailto:', 'tel:'];
            foreach ($skipPatterns as $pattern) {
                if (strpos($originalUrl, $pattern) !== false) {
                    return $matches[0]; // Return original link
                }
            }

            $trackingUrl = route('notifications.track.click', [
                'id' => $notification->uuid,
                'url' => base64_encode($originalUrl)
            ]);

            return '<a href="' . $trackingUrl . '"' . $attributes . '>';
        }, $htmlContent);
    }

    /**
     * Generate ICS attachment for calendar events
     */
    protected function generateIcsAttachment(NotificationQueue $notification): ?array
    {
        if (!$notification->booking) {
            return null;
        }

        $booking = $notification->booking;

        $icsContent = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Firmafrisør//Booking System//EN',
            'BEGIN:VEVENT',
            'UID:' . $booking->uuid . '@firmafrisor.dk',
            'DTSTAMP:' . now()->format('Ymd\THis\Z'),
            'DTSTART:' . $booking->start_time->format('Ymd\THis\Z'),
            'DTEND:' . $booking->end_time->format('Ymd\THis\Z'),
            'SUMMARY:' . $booking->service->name . ' - ' . $booking->location->name,
            'DESCRIPTION:' . $this->buildIcsDescription($booking),
            'LOCATION:' . ($booking->location->address ?? $booking->location->name),
            'STATUS:CONFIRMED',
            'SEQUENCE:0',
            'BEGIN:VALARM',
            'TRIGGER:-PT15M',
            'ACTION:DISPLAY',
            'DESCRIPTION:Appointment in 15 minutes',
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return [
            'filename' => 'appointment-' . $booking->booking_number . '.ics',
            'content' => implode("\r\n", $icsContent),
            'mime_type' => 'text/calendar',
        ];
    }

    /**
     * Build ICS description
     */
    protected function buildIcsDescription($booking): string
    {
        $description = [
            'Booking Number: ' . $booking->booking_number,
            'Service: ' . $booking->service->name,
            'Duration: ' . $booking->duration_minutes . ' minutes',
            'Location: ' . $booking->location->name,
        ];

        if ($booking->assignedStaff) {
            $description[] = 'Staff: ' . $booking->assignedStaff->name;
        }

        if ($booking->customer_notes) {
            $description[] = 'Notes: ' . $booking->customer_notes;
        }

        return implode('\\n', $description);
    }

    /**
     * Get tenant branding variables
     */
    protected function getBrandingVariables(int $tenantId): array
    {
        $cacheKey = "tenant_branding:{$tenantId}";

        return Cache::remember($cacheKey, 1800, function () use ($tenantId) {
            $tenant = Tenant::find($tenantId);
            $settings = $tenant->notificationSettings;

            return [
                'tenant_name' => $tenant->name ?? 'Firmafrisør',
                'logo_url' => $settings->email_logo_url ?? '',
                'header_color' => $settings->email_header_color ?? '#2563eb',
                'footer_text' => $settings->email_footer_text ?? '',
            ];
        });
    }

    /**
     * Get tenant name
     */
    protected function getTenantName(int $tenantId): string
    {
        $cacheKey = "tenant_name:{$tenantId}";

        return Cache::remember($cacheKey, 3600, function () use ($tenantId) {
            $tenant = Tenant::find($tenantId);
            return $tenant->name ?? 'Firmafrisør';
        });
    }

    /**
     * Generate unsubscribe URL
     */
    protected function generateUnsubscribeUrl(NotificationQueue $notification): string
    {
        if (!$notification->customer_id) {
            return '#';
        }

        return route('notifications.unsubscribe', [
            'token' => $this->generateUnsubscribeToken($notification->customer_id, $notification->tenant_id)
        ]);
    }

    /**
     * Generate manage preferences URL
     */
    protected function generateManagePreferencesUrl(NotificationQueue $notification): string
    {
        if (!$notification->customer_id) {
            return '#';
        }

        return route('notifications.preferences', [
            'token' => $this->generatePreferencesToken($notification->customer_id, $notification->tenant_id)
        ]);
    }

    /**
     * Generate secure unsubscribe token
     */
    protected function generateUnsubscribeToken(int $customerId, int $tenantId): string
    {
        $payload = base64_encode(json_encode([
            'customer_id' => $customerId,
            'tenant_id' => $tenantId,
            'action' => 'unsubscribe',
            'expires' => now()->addDays(30)->timestamp,
        ]));

        $signature = hash_hmac('sha256', $payload, config('app.key'));

        return $payload . '.' . $signature;
    }

    /**
     * Generate secure preferences token
     */
    protected function generatePreferencesToken(int $customerId, int $tenantId): string
    {
        $payload = base64_encode(json_encode([
            'customer_id' => $customerId,
            'tenant_id' => $tenantId,
            'action' => 'preferences',
            'expires' => now()->addDays(7)->timestamp,
        ]));

        $signature = hash_hmac('sha256', $payload, config('app.key'));

        return $payload . '.' . $signature;
    }

    /**
     * Check if ICS should be included
     */
    protected function shouldIncludeIcs(NotificationQueue $notification): bool
    {
        $icsTypes = ['booking_confirmation', 'appointment_reminder_24h', 'booking_rescheduled'];
        return in_array($notification->type, $icsTypes) &&
               config('notifications.channels.email.include_ics', true) &&
               $notification->booking;
    }

    /**
     * Get default email template
     */
    protected function getDefaultEmailTemplate(string $type): string
    {
        $templates = [
            'booking_confirmation' => '
                <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
                    {{logo}}
                    <h2 style="color: {{header_color}};">Booking Confirmed</h2>
                    <p>Dear {{customer_name}},</p>
                    <p>Your booking has been confirmed. Here are the details:</p>
                    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0;">
                        <strong>Service:</strong> {{service_name}}<br>
                        <strong>Date & Time:</strong> {{appointment_datetime}}<br>
                        <strong>Location:</strong> {{location_name}}<br>
                        <strong>Staff:</strong> {{staff_name}}<br>
                        <strong>Booking Number:</strong> {{booking_number}}
                    </div>
                    <p>We look forward to seeing you!</p>
                    <p>Best regards,<br>{{tenant_name}}</p>
                    <div style="margin-top: 40px; padding: 20px; background: #f1f3f4; font-size: 12px; color: #666;">
                        {{footer_text}}
                        <p><a href="{{manage_preferences_url}}">Manage email preferences</a> | <a href="{{unsubscribe_url}}">Unsubscribe</a></p>
                    </div>
                </div>',
            'appointment_reminder_24h' => '
                <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
                    {{logo}}
                    <h2 style="color: {{header_color}};">Appointment Reminder</h2>
                    <p>Dear {{customer_name}},</p>
                    <p>This is a friendly reminder of your upcoming appointment:</p>
                    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0;">
                        <strong>Service:</strong> {{service_name}}<br>
                        <strong>Date & Time:</strong> {{appointment_datetime}}<br>
                        <strong>Location:</strong> {{location_name}}<br>
                        <strong>Staff:</strong> {{staff_name}}
                    </div>
                    <p>Please arrive 10 minutes early for check-in.</p>
                    <p><a href="{{reschedule_url}}" style="color: {{header_color}};">Reschedule</a> | <a href="{{cancel_url}}" style="color: #dc3545;">Cancel</a></p>
                    <p>Best regards,<br>{{tenant_name}}</p>
                    <div style="margin-top: 40px; padding: 20px; background: #f1f3f4; font-size: 12px; color: #666;">
                        {{footer_text}}
                        <p><a href="{{unsubscribe_url}}">Unsubscribe from reminders</a></p>
                    </div>
                </div>',
        ];

        return $templates[$type] ?? $templates['booking_confirmation'];
    }

    /**
     * Get default SMS template
     */
    protected function getDefaultSmsTemplate(string $type): string
    {
        $templates = [
            'booking_confirmation' => 'Hi {{customer_name}}, your {{service_name}} appointment is confirmed for {{appointment_datetime}} at {{location_name}}. Booking: {{booking_number}}',
            'appointment_reminder_24h' => 'Reminder: {{service_name}} appointment tomorrow at {{appointment_time}} at {{location_name}}. Arrive 10 min early.',
            'appointment_reminder_2h' => 'Your {{service_name}} appointment starts in 2 hours at {{appointment_time}}. Location: {{location_name}}',
        ];

        return $templates[$type] ?? 'Notification from {{tenant_name}}';
    }

    /**
     * Get default push title
     */
    protected function getDefaultPushTitle(string $type): string
    {
        $titles = [
            'booking_confirmation' => 'Booking Confirmed',
            'appointment_reminder_24h' => 'Appointment Tomorrow',
            'appointment_reminder_2h' => 'Appointment Soon',
        ];

        return $titles[$type] ?? 'Notification';
    }

    /**
     * Get default push content
     */
    protected function getDefaultPushContent(string $type): string
    {
        $content = [
            'booking_confirmation' => '{{service_name}} on {{appointment_date}} at {{appointment_time}}',
            'appointment_reminder_24h' => '{{service_name}} tomorrow at {{appointment_time}}',
            'appointment_reminder_2h' => '{{service_name}} in 2 hours at {{appointment_time}}',
        ];

        return $content[$type] ?? 'You have a notification from {{tenant_name}}';
    }

    /**
     * Generate text version from HTML
     */
    protected function generateTextFromHtml(string $html): string
    {
        // Simple HTML to text conversion
        $text = strip_tags($html);
        $text = html_entity_decode($text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    /**
     * Truncate SMS content intelligently
     */
    protected function truncateSmsContent(string $content, int $maxLength): string
    {
        if (strlen($content) <= $maxLength) {
            return $content;
        }

        // Try to truncate at word boundary
        $truncated = substr($content, 0, $maxLength - 3);
        $lastSpace = strrpos($truncated, ' ');

        if ($lastSpace !== false && $lastSpace > $maxLength * 0.8) {
            return substr($truncated, 0, $lastSpace) . '...';
        }

        return substr($content, 0, $maxLength - 3) . '...';
    }
}