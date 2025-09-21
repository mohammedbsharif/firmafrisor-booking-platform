<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class NotificationTemplate extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'tenant_id',
        'name',
        'version',
        'channel',
        'language',
        'subject',
        'body_html',
        'body_text',
        'sms_content',
        'push_content',
        'variables',
        'styling',
        'is_active',
        'is_default',
        'parent_id',
        'change_notes',
        'published_at',
    ];

    protected $casts = [
        'push_content' => 'array',
        'variables' => 'array',
        'styling' => 'array',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'published_at' => 'datetime',
    ];

    // Template types
    const TYPE_BOOKING_CONFIRMATION = 'booking_confirmation';
    const TYPE_APPOINTMENT_REMINDER_24H = 'appointment_reminder_24h';
    const TYPE_APPOINTMENT_REMINDER_2H = 'appointment_reminder_2h';
    const TYPE_CHECK_IN_REMINDER = 'check_in_reminder';
    const TYPE_FOLLOW_UP_SURVEY = 'follow_up_survey';
    const TYPE_REBOOKING_SUGGESTION = 'rebooking_suggestion';
    const TYPE_BIRTHDAY_GREETING = 'birthday_greeting';
    const TYPE_PROMOTION_OFFER = 'promotion_offer';
    const TYPE_LOYALTY_REWARD = 'loyalty_reward';
    const TYPE_NO_SHOW_ALERT = 'no_show_alert';
    const TYPE_CANCELLATION_NOTIFICATION = 'cancellation_notification';
    const TYPE_SCHEDULE_CHANGE = 'schedule_change';
    const TYPE_NEW_BOOKING_STAFF = 'new_booking_staff';
    const TYPE_DAILY_SCHEDULE_STAFF = 'daily_schedule_staff';
    const TYPE_REVENUE_SUMMARY_STAFF = 'revenue_summary_staff';
    const TYPE_CAPACITY_WARNING = 'capacity_warning';
    const TYPE_SYSTEM_MAINTENANCE = 'system_maintenance';

    // Channels
    const CHANNEL_EMAIL = 'email';
    const CHANNEL_SMS = 'sms';
    const CHANNEL_PUSH = 'push';

    /**
     * Get all available template types
     */
    public static function getTemplateTypes(): array
    {
        return [
            // Customer notifications
            'customer' => [
                self::TYPE_BOOKING_CONFIRMATION => 'Booking Confirmation',
                self::TYPE_APPOINTMENT_REMINDER_24H => '24-Hour Reminder',
                self::TYPE_APPOINTMENT_REMINDER_2H => '2-Hour Reminder',
                self::TYPE_CHECK_IN_REMINDER => 'Check-in Reminder',
                self::TYPE_FOLLOW_UP_SURVEY => 'Follow-up Survey',
                self::TYPE_REBOOKING_SUGGESTION => 'Rebooking Suggestion',
                self::TYPE_BIRTHDAY_GREETING => 'Birthday Greeting',
                self::TYPE_PROMOTION_OFFER => 'Promotional Offer',
                self::TYPE_LOYALTY_REWARD => 'Loyalty Reward',
                self::TYPE_CANCELLATION_NOTIFICATION => 'Cancellation Notification',
                self::TYPE_SCHEDULE_CHANGE => 'Schedule Change',
            ],
            // Staff notifications
            'staff' => [
                self::TYPE_NEW_BOOKING_STAFF => 'New Booking Alert',
                self::TYPE_DAILY_SCHEDULE_STAFF => 'Daily Schedule',
                self::TYPE_REVENUE_SUMMARY_STAFF => 'Revenue Summary',
                self::TYPE_NO_SHOW_ALERT => 'No-show Alert',
                self::TYPE_CAPACITY_WARNING => 'Capacity Warning',
            ],
            // System notifications
            'system' => [
                self::TYPE_SYSTEM_MAINTENANCE => 'System Maintenance',
            ],
        ];
    }

    /**
     * Get available template variables for a type
     */
    public static function getTemplateVariables(string $type): array
    {
        $commonCustomerVars = [
            'customer_name' => 'Customer first name',
            'customer_full_name' => 'Customer full name',
            'business_name' => 'Business name',
            'business_email' => 'Business email',
            'business_phone' => 'Business phone',
            'business_address' => 'Business address',
        ];

        $bookingVars = array_merge($commonCustomerVars, [
            'booking_number' => 'Booking number',
            'service_name' => 'Service name',
            'service_duration' => 'Service duration',
            'appointment_date' => 'Appointment date',
            'appointment_time' => 'Appointment time',
            'appointment_datetime' => 'Full appointment date and time',
            'location_name' => 'Location name',
            'location_address' => 'Location address',
            'staff_name' => 'Staff member name',
            'total_price' => 'Total price',
            'booking_notes' => 'Booking notes',
            'reschedule_url' => 'Reschedule URL',
            'cancel_url' => 'Cancel URL',
            'view_booking_url' => 'View booking URL',
        ]);

        $staffVars = [
            'staff_name' => 'Staff member name',
            'business_name' => 'Business name',
            'today_date' => 'Today\'s date',
            'schedule_summary' => 'Schedule summary',
            'total_appointments' => 'Total appointments',
            'total_revenue' => 'Total revenue',
            'first_appointment' => 'First appointment time',
            'last_appointment' => 'Last appointment time',
        ];

        switch ($type) {
            case self::TYPE_BOOKING_CONFIRMATION:
            case self::TYPE_APPOINTMENT_REMINDER_24H:
            case self::TYPE_APPOINTMENT_REMINDER_2H:
            case self::TYPE_CHECK_IN_REMINDER:
            case self::TYPE_CANCELLATION_NOTIFICATION:
            case self::TYPE_SCHEDULE_CHANGE:
                return $bookingVars;

            case self::TYPE_FOLLOW_UP_SURVEY:
                return array_merge($bookingVars, [
                    'survey_url' => 'Survey URL',
                    'rating_url' => 'Quick rating URL',
                ]);

            case self::TYPE_REBOOKING_SUGGESTION:
                return array_merge($commonCustomerVars, [
                    'last_service' => 'Last service name',
                    'last_appointment_date' => 'Last appointment date',
                    'suggested_services' => 'Suggested services',
                    'book_again_url' => 'Book again URL',
                ]);

            case self::TYPE_BIRTHDAY_GREETING:
                return array_merge($commonCustomerVars, [
                    'birthday_offer' => 'Special birthday offer',
                    'offer_expiry' => 'Offer expiry date',
                    'book_now_url' => 'Book now URL',
                ]);

            case self::TYPE_PROMOTION_OFFER:
            case self::TYPE_LOYALTY_REWARD:
                return array_merge($commonCustomerVars, [
                    'offer_title' => 'Offer title',
                    'offer_description' => 'Offer description',
                    'discount_amount' => 'Discount amount',
                    'offer_code' => 'Offer code',
                    'expiry_date' => 'Expiry date',
                    'terms_conditions' => 'Terms and conditions',
                    'claim_url' => 'Claim offer URL',
                ]);

            case self::TYPE_NEW_BOOKING_STAFF:
                return array_merge($staffVars, $bookingVars);

            case self::TYPE_DAILY_SCHEDULE_STAFF:
            case self::TYPE_REVENUE_SUMMARY_STAFF:
                return array_merge($staffVars, [
                    'appointments_list' => 'Detailed appointments list',
                    'break_times' => 'Break times',
                    'notes' => 'Special notes for the day',
                ]);

            case self::TYPE_NO_SHOW_ALERT:
                return array_merge($staffVars, $bookingVars, [
                    'no_show_time' => 'Time customer was expected',
                    'waiting_time' => 'How long we waited',
                ]);

            case self::TYPE_CAPACITY_WARNING:
                return array_merge($staffVars, [
                    'capacity_percentage' => 'Capacity percentage',
                    'available_slots' => 'Remaining available slots',
                    'date_range' => 'Date range affected',
                ]);

            case self::TYPE_SYSTEM_MAINTENANCE:
                return [
                    'maintenance_date' => 'Maintenance date',
                    'maintenance_time' => 'Maintenance time',
                    'duration' => 'Expected duration',
                    'affected_services' => 'Affected services',
                    'alternative_contact' => 'Alternative contact method',
                ];

            default:
                return $commonCustomerVars;
        }
    }

    /**
     * Parent template relationship
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Child versions relationship
     */
    public function versions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Render template with variables
     */
    public function render(array $variables = []): array
    {
        $content = [];

        // Process subject
        if ($this->subject) {
            $content['subject'] = $this->processVariables($this->subject, $variables);
        }

        // Process body content based on channel
        switch ($this->channel) {
            case self::CHANNEL_EMAIL:
                if ($this->body_html) {
                    $content['body_html'] = $this->processVariables($this->body_html, $variables);
                }
                if ($this->body_text) {
                    $content['body_text'] = $this->processVariables($this->body_text, $variables);
                }
                break;

            case self::CHANNEL_SMS:
                if ($this->sms_content) {
                    $content['sms_content'] = $this->processVariables($this->sms_content, $variables);
                }
                break;

            case self::CHANNEL_PUSH:
                if ($this->push_content) {
                    $content['push_content'] = $this->processPushContent($this->push_content, $variables);
                }
                break;
        }

        return $content;
    }

    /**
     * Process template variables in content
     */
    protected function processVariables(string $content, array $variables): string
    {
        foreach ($variables as $key => $value) {
            // Handle both {{variable}} and {variable} formats
            $content = str_replace(['{{'.$key.'}}', '{'.$key.'}'], $value, $content);
        }

        return $content;
    }

    /**
     * Process push notification content with variables
     */
    protected function processPushContent(array $pushContent, array $variables): array
    {
        $processed = $pushContent;

        foreach (['title', 'body', 'action_text'] as $field) {
            if (isset($processed[$field])) {
                $processed[$field] = $this->processVariables($processed[$field], $variables);
            }
        }

        return $processed;
    }

    /**
     * Create default templates for a tenant
     */
    public static function createDefaultTemplatesForTenant(int $tenantId): void
    {
        $defaultTemplates = [
            // Booking Confirmation - Email
            [
                'name' => self::TYPE_BOOKING_CONFIRMATION,
                'channel' => self::CHANNEL_EMAIL,
                'subject' => 'Booking Confirmation - {{service_name}}',
                'body_html' => self::getDefaultEmailHtml(self::TYPE_BOOKING_CONFIRMATION),
                'body_text' => self::getDefaultEmailText(self::TYPE_BOOKING_CONFIRMATION),
                'is_default' => true,
            ],
            // 24-Hour Reminder - Email
            [
                'name' => self::TYPE_APPOINTMENT_REMINDER_24H,
                'channel' => self::CHANNEL_EMAIL,
                'subject' => 'Appointment Reminder - Tomorrow at {{appointment_time}}',
                'body_html' => self::getDefaultEmailHtml(self::TYPE_APPOINTMENT_REMINDER_24H),
                'body_text' => self::getDefaultEmailText(self::TYPE_APPOINTMENT_REMINDER_24H),
                'is_default' => true,
            ],
            // 2-Hour Reminder - SMS
            [
                'name' => self::TYPE_APPOINTMENT_REMINDER_2H,
                'channel' => self::CHANNEL_SMS,
                'sms_content' => 'Hi {{customer_name}}, your {{service_name}} appointment starts in 2 hours at {{appointment_time}}. See you soon! - {{business_name}}',
                'is_default' => true,
            ],
            // Follow-up Survey - Email
            [
                'name' => self::TYPE_FOLLOW_UP_SURVEY,
                'channel' => self::CHANNEL_EMAIL,
                'subject' => 'How was your experience at {{business_name}}?',
                'body_html' => self::getDefaultEmailHtml(self::TYPE_FOLLOW_UP_SURVEY),
                'body_text' => self::getDefaultEmailText(self::TYPE_FOLLOW_UP_SURVEY),
                'is_default' => true,
            ],
            // New Booking - Staff Email
            [
                'name' => self::TYPE_NEW_BOOKING_STAFF,
                'channel' => self::CHANNEL_EMAIL,
                'subject' => 'New Booking - {{service_name}} on {{appointment_date}}',
                'body_html' => self::getDefaultEmailHtml(self::TYPE_NEW_BOOKING_STAFF),
                'body_text' => self::getDefaultEmailText(self::TYPE_NEW_BOOKING_STAFF),
                'is_default' => true,
            ],
        ];

        foreach ($defaultTemplates as $template) {
            self::create(array_merge([
                'tenant_id' => $tenantId,
                'version' => '1.0',
                'language' => 'da',
                'is_active' => true,
                'variables' => self::getTemplateVariables($template['name']),
                'published_at' => now(),
            ], $template));
        }
    }

    /**
     * Get default email HTML templates
     */
    protected static function getDefaultEmailHtml(string $type): string
    {
        $templates = [
            self::TYPE_BOOKING_CONFIRMATION => '
                <h2>Booking Confirmed!</h2>
                <p>Dear {{customer_name}},</p>
                <p>Your booking has been confirmed. Here are the details:</p>
                <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0;">
                    <h3>{{service_name}}</h3>
                    <p><strong>Date & Time:</strong> {{appointment_datetime}}</p>
                    <p><strong>Location:</strong> {{location_name}}</p>
                    <p><strong>Staff Member:</strong> {{staff_name}}</p>
                    <p><strong>Duration:</strong> {{service_duration}} minutes</p>
                </div>
                <div style="margin: 30px 0;">
                    <a href="{{view_booking_url}}" style="background: #007bff; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block;">View Booking</a>
                    <a href="{{reschedule_url}}" style="background: #6c757d; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin-left: 10px;">Reschedule</a>
                </div>
                <p>If you need to cancel or reschedule, please use the links above or contact us directly.</p>
                <p>Best regards,<br>{{business_name}}</p>
            ',
            self::TYPE_APPOINTMENT_REMINDER_24H => '
                <h2>Appointment Reminder</h2>
                <p>Dear {{customer_name}},</p>
                <p>This is a friendly reminder that you have an appointment scheduled for tomorrow:</p>
                <div style="background: #e7f3ff; padding: 20px; border-radius: 8px; margin: 20px 0;">
                    <h3>{{service_name}}</h3>
                    <p><strong>Tomorrow:</strong> {{appointment_datetime}}</p>
                    <p><strong>Location:</strong> {{location_name}}</p>
                    <p><strong>With:</strong> {{staff_name}}</p>
                </div>
                <p>We look forward to seeing you tomorrow!</p>
                <div style="margin: 30px 0;">
                    <a href="{{view_booking_url}}" style="background: #007bff; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block;">View Details</a>
                </div>
                <p>Best regards,<br>{{business_name}}</p>
            ',
            self::TYPE_FOLLOW_UP_SURVEY => '
                <h2>How was your experience?</h2>
                <p>Dear {{customer_name}},</p>
                <p>Thank you for visiting {{business_name}} for your {{service_name}} appointment.</p>
                <p>We would love to hear about your experience! Your feedback helps us continue to provide excellent service.</p>
                <div style="margin: 30px 0; text-align: center;">
                    <a href="{{survey_url}}" style="background: #28a745; color: white; padding: 15px 30px; text-decoration: none; border-radius: 4px; display: inline-block; font-size: 16px;">Share Your Feedback</a>
                </div>
                <p>The survey takes less than 2 minutes to complete.</p>
                <p>Thank you for choosing {{business_name}}!</p>
                <p>Best regards,<br>The {{business_name}} Team</p>
            ',
            self::TYPE_NEW_BOOKING_STAFF => '
                <h2>New Booking Alert</h2>
                <p>Hello {{staff_name}},</p>
                <p>You have a new booking:</p>
                <div style="background: #fff3cd; padding: 20px; border-radius: 8px; margin: 20px 0;">
                    <h3>{{service_name}}</h3>
                    <p><strong>Customer:</strong> {{customer_full_name}}</p>
                    <p><strong>Date & Time:</strong> {{appointment_datetime}}</p>
                    <p><strong>Duration:</strong> {{service_duration}} minutes</p>
                    <p><strong>Notes:</strong> {{booking_notes}}</p>
                </div>
                <p>Please prepare accordingly.</p>
                <p>Best regards,<br>{{business_name}} System</p>
            ',
        ];

        return $templates[$type] ?? '<p>{{message}}</p>';
    }

    /**
     * Get default email text templates
     */
    protected static function getDefaultEmailText(string $type): string
    {
        $templates = [
            self::TYPE_BOOKING_CONFIRMATION => '
Dear {{customer_name}},

Your booking has been confirmed. Here are the details:

{{service_name}}
Date & Time: {{appointment_datetime}}
Location: {{location_name}}
Staff Member: {{staff_name}}
Duration: {{service_duration}} minutes

View your booking: {{view_booking_url}}
Reschedule if needed: {{reschedule_url}}

If you need to cancel or reschedule, please use the links above or contact us directly.

Best regards,
{{business_name}}
            ',
            self::TYPE_APPOINTMENT_REMINDER_24H => '
Dear {{customer_name}},

This is a friendly reminder that you have an appointment scheduled for tomorrow:

{{service_name}}
Tomorrow: {{appointment_datetime}}
Location: {{location_name}}
With: {{staff_name}}

We look forward to seeing you tomorrow!

View details: {{view_booking_url}}

Best regards,
{{business_name}}
            ',
            self::TYPE_FOLLOW_UP_SURVEY => '
Dear {{customer_name}},

Thank you for visiting {{business_name}} for your {{service_name}} appointment.

We would love to hear about your experience! Your feedback helps us continue to provide excellent service.

Share your feedback: {{survey_url}}

The survey takes less than 2 minutes to complete.

Thank you for choosing {{business_name}}!

Best regards,
The {{business_name}} Team
            ',
            self::TYPE_NEW_BOOKING_STAFF => '
Hello {{staff_name}},

You have a new booking:

{{service_name}}
Customer: {{customer_full_name}}
Date & Time: {{appointment_datetime}}
Duration: {{service_duration}} minutes
Notes: {{booking_notes}}

Please prepare accordingly.

Best regards,
{{business_name}} System
            ',
        ];

        return trim($templates[$type] ?? '{{message}}');
    }

    /**
     * Scope for active templates
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for default templates
     */
    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    /**
     * Scope by channel
     */
    public function scopeForChannel(Builder $query, string $channel): Builder
    {
        return $query->where('channel', $channel);
    }

    /**
     * Scope by type and channel
     */
    public function scopeForType(Builder $query, string $type, ?string $channel = null): Builder
    {
        $query->where('name', $type);

        if ($channel) {
            $query->where('channel', $channel);
        }

        return $query;
    }

    /**
     * Get the best template for a type and channel
     */
    public static function getBestTemplate(int $tenantId, string $type, string $channel): ?self
    {
        return self::where('tenant_id', $tenantId)
            ->forType($type, $channel)
            ->active()
            ->orderByDesc('is_default')
            ->orderByDesc('published_at')
            ->first();
    }
}