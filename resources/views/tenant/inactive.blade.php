<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Service ikke tilgængelig - {{ $tenant->name ?? 'Firmafrisør' }}</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .gradient-bg {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
    </style>
</head>
<body class="font-sans antialiased">
    <div class="min-h-screen gradient-bg flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-md w-full space-y-8">
            <div class="text-center">
                <div class="mx-auto h-24 w-24 bg-white rounded-full flex items-center justify-center mb-8">
                    <svg class="h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 15.5c-.77.833.192 2.5 1.732 2.5z" />
                    </svg>
                </div>

                <h1 class="text-3xl font-bold text-white mb-4">
                    Service ikke tilgængelig
                </h1>

                @if($tenant)
                    <h2 class="text-xl font-semibold text-white/90 mb-6">
                        {{ $tenant->name }}
                    </h2>
                @endif

                <div class="bg-white/10 backdrop-blur-sm rounded-lg p-6 mb-8">
                    <p class="text-white/90 text-lg leading-relaxed">
                        {{ $message }}
                    </p>
                </div>

                @if($tenant && $tenant->status === 'trial' && $tenant->isTrialExpired())
                    <div class="bg-blue-500/20 border border-blue-400/30 rounded-lg p-4 mb-6">
                        <h3 class="text-white font-semibold mb-2">Opgrader din konto</h3>
                        <p class="text-white/80 text-sm mb-4">
                            Din gratis prøveperiode er udløbet. Opgrader til en betalt plan for at fortsætte med at bruge tjenesten.
                        </p>
                        <a href="{{ central_url('/pricing') }}"
                           class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-md transition duration-150 ease-in-out">
                            Se priser
                        </a>
                    </div>
                @endif

                @if($tenant && $tenant->isSubscriptionExpired())
                    <div class="bg-yellow-500/20 border border-yellow-400/30 rounded-lg p-4 mb-6">
                        <h3 class="text-white font-semibold mb-2">Forny dit abonnement</h3>
                        <p class="text-white/80 text-sm mb-4">
                            Dit abonnement er udløbet. Forny dit abonnement for at fortsætte med at bruge tjenesten.
                        </p>
                        <a href="{{ central_url('/billing') }}"
                           class="inline-block bg-yellow-600 hover:bg-yellow-700 text-white font-medium py-2 px-4 rounded-md transition duration-150 ease-in-out">
                            Forny abonnement
                        </a>
                    </div>
                @endif

                <div class="space-y-4">
                    <a href="{{ central_url('/') }}"
                       class="w-full bg-white text-gray-900 font-medium py-3 px-6 rounded-md hover:bg-gray-100 transition duration-150 ease-in-out inline-block">
                        Gå til hovedsiden
                    </a>

                    <a href="{{ central_url('/contact') }}"
                       class="w-full bg-transparent border-2 border-white text-white font-medium py-3 px-6 rounded-md hover:bg-white hover:text-gray-900 transition duration-150 ease-in-out inline-block">
                        Kontakt support
                    </a>
                </div>

                <div class="mt-8 pt-6 border-t border-white/20">
                    <p class="text-white/60 text-sm">
                        Fejlkode: TENANT_{{ strtoupper($tenant->status ?? 'INACTIVE') }}
                    </p>
                    <p class="text-white/60 text-xs mt-1">
                        Tidspunkt: {{ now()->format('d/m/Y H:i') }}
                    </p>
                </div>
            </div>
        </div>
    </div>

    @if($tenant && $tenant->getBranding('custom_css'))
        <style>
            {{ $tenant->getBranding('custom_css') }}
        </style>
    @endif
</body>
</html>