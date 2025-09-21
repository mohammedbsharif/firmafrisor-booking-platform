<!DOCTYPE html>
<html lang="da" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- SEO Meta Tags -->
    <title>{{ $tenant->name ?? 'Firmafrisør' }} - Book din tid online</title>
    <meta name="description" content="Book nemt og hurtigt din frisørtime hos {{ $tenant->name ?? 'Firmafrisør' }}. Vælg tid, service og bekræft din booking online.">
    <meta name="keywords" content="frisør, booking, online booking, {{ $tenant->name ?? 'firmafrisør' }}, hårklipning, behandling">
    <meta name="author" content="Firmafrisør">

    <!-- Open Graph Meta Tags -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $tenant->name ?? 'Firmafrisør' }} - Book din tid online">
    <meta property="og:description" content="Book nemt og hurtigt din frisørtime online. Vælg tid, service og bekræft din booking.">
    <meta property="og:url" content="{{ url()->current() }}">
    @if($tenant->branding['logo_url'] ?? false)
    <meta property="og:image" content="{{ $tenant->branding['logo_url'] }}">
    @endif
    <meta property="og:locale" content="da_DK">

    <!-- Twitter Card Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $tenant->name ?? 'Firmafrisør' }} - Book din tid online">
    <meta name="twitter:description" content="Book nemt og hurtigt din frisørtime online.">
    @if($tenant->branding['logo_url'] ?? false)
    <meta name="twitter:image" content="{{ $tenant->branding['logo_url'] }}">
    @endif

    <!-- Favicon -->
    @if($tenant->branding['favicon_url'] ?? false)
    <link rel="icon" type="image/x-icon" href="{{ $tenant->branding['favicon_url'] }}">
    @else
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    @endif

    <!-- Apple Touch Icon -->
    @if($tenant->branding['logo_url'] ?? false)
    <link rel="apple-touch-icon" href="{{ $tenant->branding['logo_url'] }}">
    @endif

    <!-- Web App Manifest -->
    <link rel="manifest" href="{{ route('booking.manifest') }}">

    <!-- Theme Color -->
    <meta name="theme-color" content="{{ $tenant->branding['primary_color'] ?? '#2563eb' }}">
    <meta name="msapplication-TileColor" content="{{ $tenant->branding['primary_color'] ?? '#2563eb' }}">

    <!-- DNS Prefetch for Performance -->
    <link rel="dns-prefetch" href="//fonts.googleapis.com">
    <link rel="dns-prefetch" href="//api.{{ config('app.domain', 'firmafrisor.dk') }}">

    <!-- Preconnect for Critical Resources -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <!-- Critical CSS (inlined for performance) -->
    <style>
        /* Critical CSS for initial render */
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #fafafa;
            color: #171717;
        }

        #app {
            min-height: 100vh;
        }

        .loading-fallback {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            flex-direction: column;
            gap: 1rem;
        }

        .loading-spinner {
            width: 2rem;
            height: 2rem;
            border: 2px solid #e5e7eb;
            border-top: 2px solid #2563eb;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .loading-text {
            color: #6b7280;
            font-size: 0.875rem;
        }

        .error-fallback {
            text-align: center;
            padding: 2rem;
            max-width: 28rem;
            margin: 0 auto;
        }

        .error-title {
            color: #dc2626;
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .error-message {
            color: #6b7280;
            margin-bottom: 2rem;
            line-height: 1.5;
        }

        .error-button {
            background: #2563eb;
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 0.5rem;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            transition: background-color 0.2s;
        }

        .error-button:hover {
            background: #1d4ed8;
        }

        /* Screen reader only class */
        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }
    </style>

    <!-- Custom Tenant Branding -->
    @if($tenant->branding['custom_css'] ?? false)
    <style>
        {!! $tenant->branding['custom_css'] !!}
    </style>
    @endif

    <!-- Dynamic CSS Variables for Branding -->
    <style>
        :root {
            --primary-color: {{ $tenant->branding['primary_color'] ?? '#2563eb' }};
            --secondary-color: {{ $tenant->branding['secondary_color'] ?? '#ec4899' }};
            @if($tenant->branding['font_family'] ?? false)
            --font-family: '{{ $tenant->branding['font_family'] }}', sans-serif;
            @endif
        }

        @if($tenant->branding['font_family'] ?? false)
        body {
            font-family: var(--font-family);
        }
        @endif
    </style>

    <!-- Google Analytics -->
    @if(config('services.google_analytics.tracking_id'))
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('services.google_analytics.tracking_id') }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', '{{ config('services.google_analytics.tracking_id') }}', {
            page_title: '{{ $tenant->name ?? 'Firmafrisør' }} - Online Booking',
            custom_map: {
                custom_parameter_1: 'tenant_name'
            },
            tenant_name: '{{ $tenant->name ?? 'Unknown' }}'
        });

        // Set default consent state
        gtag('consent', 'default', {
            'analytics_storage': 'denied',
            'ad_storage': 'denied'
        });
    </script>
    @endif

    <!-- Structured Data for SEO -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "LocalBusiness",
        "name": "{{ $tenant->name ?? 'Firmafrisør' }}",
        "description": "Professionel frisør og skønhedsbehandlinger",
        @if($tenant->contact_email ?? false)
        "email": "{{ $tenant->contact_email }}",
        @endif
        @if($tenant->contact_phone ?? false)
        "telephone": "{{ $tenant->contact_phone }}",
        @endif
        @if($tenant->address ?? false)
        "address": {
            "@type": "PostalAddress",
            "streetAddress": "{{ $tenant->address }}"
        },
        @endif
        "url": "{{ url()->current() }}",
        @if($tenant->branding['logo_url'] ?? false)
        "logo": "{{ $tenant->branding['logo_url'] }}",
        @endif
        "sameAs": [
            "{{ url('/') }}"
        ],
        "hasOfferCatalog": {
            "@type": "OfferCatalog",
            "name": "Frisør services",
            "itemListElement": [
                @foreach($services ?? [] as $index => $service)
                {
                    "@type": "Offer",
                    "itemOffered": {
                        "@type": "Service",
                        "name": "{{ $service->name }}",
                        "description": "{{ $service->description ?? $service->name }}"
                    },
                    "price": "{{ $service->price / 100 }}",
                    "priceCurrency": "DKK"
                }@if(!$loop->last),@endif
                @endforeach
            ]
        }
    }
    </script>
</head>
<body>
    <!-- Skip to main content link for accessibility -->
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-50 focus:bg-blue-600 focus:text-white focus:px-4 focus:py-2 focus:rounded">
        Spring til hovedindhold
    </a>

    <!-- Main App Container -->
    <div id="app">
        <!-- Loading Fallback (shown while JavaScript loads) -->
        <div class="loading-fallback">
            <div class="loading-spinner" aria-hidden="true"></div>
            <div class="loading-text">Indlæser booking system...</div>
            <div class="sr-only" aria-live="polite">
                Booking systemet indlæses. Vent venligst.
            </div>
        </div>

        <!-- Fallback for when JavaScript fails to load -->
        <noscript>
            <div class="error-fallback">
                <h1 class="error-title">JavaScript påkrævet</h1>
                <p class="error-message">
                    For at bruge vores booking system skal JavaScript være aktiveret i din browser.
                    Aktiver venligst JavaScript og genindlæs siden.
                </p>
                <button class="error-button" onclick="window.location.reload()">
                    Genindlæs siden
                </button>
            </div>
        </noscript>
    </div>

    <!-- Global Error Handler -->
    <script>
        // Global error handler for uncaught JavaScript errors
        window.addEventListener('error', function(event) {
            console.error('Global JavaScript error:', event.error);

            // Show user-friendly error message
            const app = document.getElementById('app');
            if (app && !app.querySelector('.vue-app')) {
                app.innerHTML = `
                    <div class="error-fallback">
                        <h1 class="error-title">Der opstod en fejl</h1>
                        <p class="error-message">
                            Vi beklager, men der skete en uventet fejl.
                            Prøv venligst at genindlæse siden.
                        </p>
                        <button class="error-button" onclick="window.location.reload()">
                            Genindlæs siden
                        </button>
                    </div>
                `;
            }
        });

        // Handle unhandled promise rejections
        window.addEventListener('unhandledrejection', function(event) {
            console.error('Unhandled promise rejection:', event.reason);
        });
    </script>

    <!-- App Configuration -->
    <script>
        // Global app configuration
        window.APP_CONFIG = {
            name: '{{ $tenant->name ?? 'Firmafrisør' }}',
            tenant: '{{ $tenant->domain ?? 'demo' }}',
            api_base_url: '{{ config('app.api_url', '/api') }}',
            csrf_token: '{{ csrf_token() }}',
            locale: 'da',
            timezone: 'Europe/Copenhagen',
            branding: @json($tenant->branding ?? []),
            booking_settings: @json($tenant->booking_settings ?? []),
            contact: {
                email: '{{ $tenant->contact_email ?? 'kontakt@firmafrisor.dk' }}',
                phone: '{{ $tenant->contact_phone ?? '' }}'
            }
        };
    </script>

    <!-- Vite Development Server -->
    @if(app()->environment('local'))
        @vite(['resources/js/booking.ts'])
    @else
        <!-- Production Assets -->
        <link rel="stylesheet" href="{{ asset('assets/booking.css') }}">
        <script type="module" src="{{ asset('assets/booking.js') }}"></script>
    @endif

    <!-- Service Worker Registration -->
    <script>
        if ('serviceWorker' in navigator && '{{ app()->environment('production') }}') {
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('/sw.js')
                    .then(function(registration) {
                        console.log('ServiceWorker registration successful');
                    })
                    .catch(function(err) {
                        console.log('ServiceWorker registration failed: ', err);
                    });
            });
        }
    </script>

    <!-- Browser Compatibility Checks -->
    <script>
        // Check for basic browser compatibility
        if (!window.Promise || !window.fetch || !window.URLSearchParams) {
            document.getElementById('app').innerHTML = `
                <div class="error-fallback">
                    <h1 class="error-title">Browser ikke understøttet</h1>
                    <p class="error-message">
                        Din browser er for gammel til at køre vores booking system.
                        Opdater venligst din browser til en nyere version.
                    </p>
                    <a href="https://browsehappy.com/" class="error-button" style="display: inline-block; text-decoration: none;">
                        Opdater browser
                    </a>
                </div>
            `;
        }
    </script>
</body>
</html>