<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>{{ $branding['business_name'] ?? 'Firmafrisør' }}</title>

    {!! app(\App\Services\BrandingService::class)->generateEmailStyles($branding ?? []) !!}
</head>
<body>
    <div class="email-container">
        <!-- Header -->
        <div class="header">
            @if(isset($branding['logo_url']) && $branding['logo_url'])
                <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['business_name'] ?? 'Firmafrisør' }}" class="logo">
            @else
                <h1 style="color: white; margin: 0; font-size: 28px;">{{ $branding['business_name'] ?? 'Firmafrisør' }}</h1>
            @endif
        </div>

        <!-- Content -->
        <div class="content">
            @yield('content')
        </div>

        <!-- Footer -->
        <div class="footer">
            <div style="margin-bottom: 20px;">
                <h3 style="color: white; margin: 0 0 10px 0;">{{ $branding['business_name'] ?? 'Firmafrisør' }}</h3>
                @if(isset($branding['email_footer']) && $branding['email_footer'])
                    <p style="margin: 0; font-size: 14px; color: #9ca3af;">{{ $branding['email_footer'] }}</p>
                @endif
            </div>

            @if(isset($branding['social_media']) && !empty($branding['social_media']))
                <div class="social-links">
                    @foreach($branding['social_media'] as $platform => $social)
                        <a href="{{ $social['url'] }}" style="color: {{ $branding['accent_color'] ?? '#f59e0b' }}; text-decoration: none; margin: 0 10px;">
                            {{ $social['name'] }}
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="contact-info">
                <p style="margin: 5px 0;">
                    @if(isset($branding['address']) && $branding['address'])
                        {{ $branding['address'] }}
                    @endif
                </p>
                <p style="margin: 5px 0;">
                    @if(isset($branding['contact_phone']) && $branding['contact_phone'])
                        <a href="tel:{{ $branding['contact_phone'] }}" style="color: {{ $branding['accent_color'] ?? '#f59e0b' }}; text-decoration: none;">{{ $branding['contact_phone'] }}</a>
                    @endif
                    @if(isset($branding['contact_email']) && $branding['contact_email'])
                        •
                        <a href="mailto:{{ $branding['contact_email'] }}" style="color: {{ $branding['accent_color'] ?? '#f59e0b' }}; text-decoration: none;">{{ $branding['contact_email'] }}</a>
                    @endif
                </p>
                @if(isset($branding['website']) && $branding['website'])
                    <p style="margin: 5px 0;">
                        <a href="{{ $branding['website'] }}" style="color: {{ $branding['accent_color'] ?? '#f59e0b' }}; text-decoration: none;">{{ $branding['website'] }}</a>
                    </p>
                @endif
            </div>

            <hr class="divider">

            <div style="font-size: 12px; color: #6b7280; margin-top: 20px;">
                @if(isset($unsubscribeUrl))
                    <p style="margin: 5px 0;">
                        <a href="{{ $unsubscribeUrl }}" style="color: #6b7280; text-decoration: underline;">Afmeld fra marketing emails</a>
                    </p>
                @endif
                @if(isset($branding['privacy_policy_url']) && $branding['privacy_policy_url'])
                    <p style="margin: 5px 0;">
                        <a href="{{ $branding['privacy_policy_url'] }}" style="color: #6b7280; text-decoration: underline;">Privatlivspolitik</a>
                    </p>
                @endif
                <p style="margin: 5px 0;">
                    Du modtager denne email, fordi du har en booking hos os eller har givet samtykke til at modtage information.
                </p>
            </div>
        </div>
    </div>

    <!-- Email tracking pixel (if needed) -->
    @if(isset($trackingPixelUrl))
        <img src="{{ $trackingPixelUrl }}" width="1" height="1" style="display: none;" alt="">
    @endif
</body>
</html>