<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;

class BrandingService
{
    /**
     * Get tenant branding configuration
     */
    public function getTenantBranding(): array
    {
        $tenant = tenant();

        if (!$tenant) {
            return $this->getDefaultBranding();
        }

        return Cache::remember(
            'tenant_branding_' . $tenant->id,
            3600, // 1 hour
            function () use ($tenant) {
                return [
                    'business_name' => $tenant->name ?? 'Firmafrisør',
                    'logo_url' => $this->getLogoUrl($tenant),
                    'primary_color' => $tenant->primary_color ?? '#2563eb',
                    'secondary_color' => $tenant->secondary_color ?? '#1e40af',
                    'accent_color' => $tenant->accent_color ?? '#f59e0b',
                    'text_color' => $tenant->text_color ?? '#1f2937',
                    'background_color' => $tenant->background_color ?? '#ffffff',
                    'contact_email' => $tenant->email ?? 'kontakt@firmafrisor.dk',
                    'contact_phone' => $tenant->phone ?? '+45 12 34 56 78',
                    'address' => $this->formatAddress($tenant),
                    'website' => $tenant->website ?? 'https://firmafrisor.dk',
                    'social_media' => $this->getSocialMedia($tenant),
                    'email_footer' => $tenant->email_footer ?? $this->getDefaultEmailFooter(),
                    'cancellation_policy' => $tenant->cancellation_policy ?? $this->getDefaultCancellationPolicy(),
                    'privacy_policy_url' => $tenant->privacy_policy_url ?? 'https://firmafrisor.dk/privacy',
                    'unsubscribe_url' => $this->getUnsubscribeUrl($tenant),
                ];
            }
        );
    }

    /**
     * Get default branding for system emails
     */
    protected function getDefaultBranding(): array
    {
        return [
            'business_name' => 'Firmafrisør',
            'logo_url' => asset('images/logo.png'),
            'primary_color' => '#2563eb',
            'secondary_color' => '#1e40af',
            'accent_color' => '#f59e0b',
            'text_color' => '#1f2937',
            'background_color' => '#ffffff',
            'contact_email' => 'kontakt@firmafrisor.dk',
            'contact_phone' => '+45 12 34 56 78',
            'address' => 'København, Danmark',
            'website' => 'https://firmafrisor.dk',
            'social_media' => [],
            'email_footer' => $this->getDefaultEmailFooter(),
            'cancellation_policy' => $this->getDefaultCancellationPolicy(),
            'privacy_policy_url' => 'https://firmafrisor.dk/privacy',
            'unsubscribe_url' => 'https://firmafrisor.dk/unsubscribe',
        ];
    }

    /**
     * Get logo URL for tenant
     */
    protected function getLogoUrl($tenant): string
    {
        if ($tenant->logo_path && Storage::disk('public')->exists($tenant->logo_path)) {
            return Storage::disk('public')->url($tenant->logo_path);
        }

        return asset('images/logo.png');
    }

    /**
     * Format tenant address
     */
    protected function formatAddress($tenant): string
    {
        $parts = array_filter([
            $tenant->address,
            $tenant->postal_code && $tenant->city ? $tenant->postal_code . ' ' . $tenant->city : $tenant->city,
            $tenant->country ?? 'Danmark'
        ]);

        return implode(', ', $parts) ?: 'København, Danmark';
    }

    /**
     * Get social media links
     */
    protected function getSocialMedia($tenant): array
    {
        $social = [];

        if ($tenant->facebook_url) {
            $social['facebook'] = [
                'url' => $tenant->facebook_url,
                'icon' => 'facebook',
                'name' => 'Facebook'
            ];
        }

        if ($tenant->instagram_url) {
            $social['instagram'] = [
                'url' => $tenant->instagram_url,
                'icon' => 'instagram',
                'name' => 'Instagram'
            ];
        }

        if ($tenant->linkedin_url) {
            $social['linkedin'] = [
                'url' => $tenant->linkedin_url,
                'icon' => 'linkedin',
                'name' => 'LinkedIn'
            ];
        }

        if ($tenant->tiktok_url) {
            $social['tiktok'] = [
                'url' => $tenant->tiktok_url,
                'icon' => 'tiktok',
                'name' => 'TikTok'
            ];
        }

        return $social;
    }

    /**
     * Get unsubscribe URL
     */
    protected function getUnsubscribeUrl($tenant): string
    {
        if ($tenant->domain) {
            return 'https://' . $tenant->domain . '/unsubscribe';
        }

        return route('tenant.email.unsubscribe');
    }

    /**
     * Get default email footer text
     */
    protected function getDefaultEmailFooter(): string
    {
        return "Tak fordi du valgte os til din skønhedspleje. Vi ser frem til at se dig igen snart!";
    }

    /**
     * Get default cancellation policy
     */
    protected function getDefaultCancellationPolicy(): string
    {
        return "Du kan afbestille eller ændre din tid indtil 24 timer før dit besøg. Ved sen afbestilling kan der opkræves et gebyr.";
    }

    /**
     * Generate email CSS styles based on branding
     */
    public function generateEmailStyles(array $branding = null): string
    {
        $branding = $branding ?? $this->getTenantBranding();

        return "
        <style>
            /* Reset styles */
            body, table, td, p, a, li, blockquote {
                -webkit-text-size-adjust: 100%;
                -ms-text-size-adjust: 100%;
            }

            table, td {
                mso-table-lspace: 0pt;
                mso-table-rspace: 0pt;
            }

            img {
                -ms-interpolation-mode: bicubic;
                border: 0;
                height: auto;
                line-height: 100%;
                outline: none;
                text-decoration: none;
            }

            /* Main styles */
            body {
                margin: 0 !important;
                padding: 0 !important;
                background-color: #f8fafc;
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                color: {$branding['text_color']};
                line-height: 1.6;
            }

            .email-container {
                max-width: 600px;
                margin: 0 auto;
                background-color: {$branding['background_color']};
            }

            .header {
                background: linear-gradient(135deg, {$branding['primary_color']}, {$branding['secondary_color']});
                padding: 30px 20px;
                text-align: center;
            }

            .logo {
                max-width: 180px;
                height: auto;
            }

            .content {
                padding: 40px 30px;
            }

            .booking-card {
                background-color: #f8fafc;
                border: 2px solid {$branding['primary_color']};
                border-radius: 12px;
                padding: 25px;
                margin: 25px 0;
            }

            .booking-header {
                color: {$branding['primary_color']};
                font-size: 20px;
                font-weight: bold;
                margin-bottom: 15px;
                text-align: center;
            }

            .booking-detail {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 8px 0;
                border-bottom: 1px solid #e5e7eb;
            }

            .booking-detail:last-child {
                border-bottom: none;
            }

            .detail-label {
                font-weight: 600;
                color: {$branding['text_color']};
                flex: 1;
            }

            .detail-value {
                color: {$branding['text_color']};
                flex: 2;
                text-align: right;
            }

            .highlight-time {
                background-color: {$branding['accent_color']};
                color: white;
                padding: 4px 8px;
                border-radius: 6px;
                font-weight: bold;
            }

            .btn {
                display: inline-block;
                padding: 14px 28px;
                margin: 10px 5px;
                border-radius: 8px;
                text-decoration: none;
                font-weight: 600;
                font-size: 16px;
                text-align: center;
                min-width: 140px;
                border: none;
                cursor: pointer;
            }

            .btn-primary {
                background-color: {$branding['primary_color']};
                color: white;
            }

            .btn-secondary {
                background-color: {$branding['secondary_color']};
                color: white;
            }

            .btn-outline {
                background-color: transparent;
                border: 2px solid {$branding['primary_color']};
                color: {$branding['primary_color']};
            }

            .btn:hover {
                opacity: 0.9;
                transform: translateY(-1px);
            }

            .action-buttons {
                text-align: center;
                margin: 30px 0;
            }

            .footer {
                background-color: #1f2937;
                color: #ffffff;
                padding: 30px 20px;
                text-align: center;
            }

            .footer a {
                color: {$branding['accent_color']};
                text-decoration: none;
            }

            .social-links {
                margin: 20px 0;
            }

            .social-links a {
                display: inline-block;
                margin: 0 10px;
                padding: 8px;
                background-color: {$branding['primary_color']};
                border-radius: 6px;
                color: white;
                text-decoration: none;
                font-size: 18px;
            }

            .contact-info {
                margin: 20px 0;
                font-size: 14px;
                color: #9ca3af;
            }

            .divider {
                height: 2px;
                background: linear-gradient(to right, {$branding['primary_color']}, {$branding['accent_color']});
                margin: 30px 0;
                border: none;
            }

            .warning {
                background-color: #fef3c7;
                border: 1px solid #f59e0b;
                color: #92400e;
                padding: 15px;
                border-radius: 8px;
                margin: 20px 0;
            }

            .success {
                background-color: #d1fae5;
                border: 1px solid #10b981;
                color: #065f46;
                padding: 15px;
                border-radius: 8px;
                margin: 20px 0;
            }

            .error {
                background-color: #fee2e2;
                border: 1px solid #ef4444;
                color: #991b1b;
                padding: 15px;
                border-radius: 8px;
                margin: 20px 0;
            }

            /* Mobile responsive */
            @media only screen and (max-width: 600px) {
                .email-container {
                    max-width: 100% !important;
                }

                .content {
                    padding: 20px 15px !important;
                }

                .booking-card {
                    padding: 20px 15px !important;
                }

                .btn {
                    display: block !important;
                    width: 100% !important;
                    margin: 10px 0 !important;
                    box-sizing: border-box;
                }

                .booking-detail {
                    flex-direction: column !important;
                    align-items: flex-start !important;
                    text-align: left !important;
                }

                .detail-value {
                    text-align: left !important;
                    margin-top: 5px;
                }
            }
        </style>
        ";
    }

    /**
     * Get email signature HTML
     */
    public function getEmailSignature(array $branding = null): string
    {
        $branding = $branding ?? $this->getTenantBranding();

        $socialLinks = '';
        foreach ($branding['social_media'] as $platform => $social) {
            $socialLinks .= sprintf(
                '<a href="%s" style="margin: 0 5px; color: %s;">%s</a>',
                $social['url'],
                $branding['accent_color'],
                $social['name']
            );
        }

        return "
        <div style='margin-top: 30px; padding-top: 20px; border-top: 2px solid {$branding['primary_color']};'>
            <p style='margin: 0; font-weight: 600; color: {$branding['primary_color']};'>{$branding['business_name']}</p>
            <p style='margin: 5px 0; font-size: 14px; color: {$branding['text_color']};'>{$branding['address']}</p>
            <p style='margin: 5px 0; font-size: 14px;'>
                <a href='tel:{$branding['contact_phone']}' style='color: {$branding['primary_color']}; text-decoration: none;'>{$branding['contact_phone']}</a>
                •
                <a href='mailto:{$branding['contact_email']}' style='color: {$branding['primary_color']}; text-decoration: none;'>{$branding['contact_email']}</a>
            </p>
            " . ($socialLinks ? "<p style='margin: 10px 0;'>{$socialLinks}</p>" : "") . "
        </div>
        ";
    }

    /**
     * Clear branding cache for tenant
     */
    public function clearBrandingCache(?string $tenantId = null): void
    {
        $tenantId = $tenantId ?? tenant('id');

        if ($tenantId) {
            Cache::forget('tenant_branding_' . $tenantId);
        }
    }

    /**
     * Validate branding colors
     */
    public function validateBrandingColors(array $colors): array
    {
        $validatedColors = [];
        $colorKeys = ['primary_color', 'secondary_color', 'accent_color', 'text_color', 'background_color'];

        foreach ($colorKeys as $key) {
            if (isset($colors[$key])) {
                $color = $colors[$key];

                // Validate hex color format
                if (preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color)) {
                    $validatedColors[$key] = $color;
                }
            }
        }

        return $validatedColors;
    }
}