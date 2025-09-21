@extends('layouts.app')

@section('title', 'Set Up Two-Factor Authentication')

@section('content')
<div class="container mx-auto px-4 py-8">
    <div class="max-w-2xl mx-auto">
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-16 h-16 bg-blue-100 rounded-full mb-4">
                    <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                    </svg>
                </div>
                <h1 class="text-2xl font-bold text-gray-900 mb-2">Set Up Two-Factor Authentication</h1>
                <p class="text-gray-600">Add an extra layer of security to your account</p>
            </div>

            @if (session('error'))
                <div class="bg-red-50 border border-red-200 rounded-md p-4 mb-6">
                    <div class="flex">
                        <svg class="w-5 h-5 text-red-400 mr-3 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <div class="text-red-800">{{ session('error') }}</div>
                    </div>
                </div>
            @endif

            <div class="space-y-8">
                <!-- Step 1: Install App -->
                <div class="setup-step">
                    <div class="flex items-start">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 bg-blue-600 rounded-full flex items-center justify-center text-white font-semibold text-sm">1</div>
                        </div>
                        <div class="ml-4 flex-1">
                            <h3 class="text-lg font-semibold text-gray-900 mb-2">Install an Authenticator App</h3>
                            <p class="text-gray-600 mb-4">Download and install one of these apps on your mobile device:</p>
                            <div class="grid grid-cols-2 gap-4 mb-4">
                                <div class="border border-gray-200 rounded-lg p-4 text-center">
                                    <div class="font-medium text-gray-900">Google Authenticator</div>
                                    <div class="text-sm text-gray-500">Free • iOS/Android</div>
                                </div>
                                <div class="border border-gray-200 rounded-lg p-4 text-center">
                                    <div class="font-medium text-gray-900">Authy</div>
                                    <div class="text-sm text-gray-500">Free • iOS/Android</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Scan QR Code -->
                <div class="setup-step">
                    <div class="flex items-start">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 bg-blue-600 rounded-full flex items-center justify-center text-white font-semibold text-sm">2</div>
                        </div>
                        <div class="ml-4 flex-1">
                            <h3 class="text-lg font-semibold text-gray-900 mb-2">Scan the QR Code</h3>
                            <p class="text-gray-600 mb-4">Open your authenticator app and scan this QR code:</p>

                            <div class="bg-white border-2 border-gray-200 rounded-lg p-6 text-center mb-4">
                                @if (isset($qr_code_url))
                                    <img src="{{ $qr_code_url }}" alt="QR Code" class="mx-auto mb-4" style="max-width: 200px;">
                                @else
                                    <div class="text-gray-500">QR Code will appear here</div>
                                @endif
                            </div>

                            <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                                <div class="text-sm font-medium text-gray-900 mb-2">Can't scan the QR code?</div>
                                <div class="text-sm text-gray-600 mb-2">Enter this code manually in your app:</div>
                                <div class="font-mono text-sm bg-white border border-gray-200 rounded px-3 py-2 break-all">
                                    {{ $manual_entry_key ?? 'Loading...' }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Verify -->
                <div class="setup-step">
                    <div class="flex items-start">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 bg-blue-600 rounded-full flex items-center justify-center text-white font-semibold text-sm">3</div>
                        </div>
                        <div class="ml-4 flex-1">
                            <h3 class="text-lg font-semibold text-gray-900 mb-2">Verify Setup</h3>
                            <p class="text-gray-600 mb-4">Enter the 6-digit code from your authenticator app to complete setup:</p>

                            <form method="POST" action="{{ route('2fa.confirm') }}" id="verifyForm">
                                @csrf
                                <div class="flex space-x-4 items-start">
                                    <div class="flex-1">
                                        <input
                                            type="text"
                                            name="code"
                                            id="verification_code"
                                            class="w-full px-4 py-3 border border-gray-300 rounded-lg text-center text-lg font-mono @error('code') border-red-300 @enderror"
                                            placeholder="000000"
                                            maxlength="6"
                                            pattern="[0-9]{6}"
                                            required
                                            autofocus
                                        >
                                        @error('code')
                                            <div class="mt-2 text-sm text-red-600">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <button
                                        type="submit"
                                        class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-lg font-medium transition-colors"
                                        id="verifyButton"
                                    >
                                        <span class="verify-text">Verify</span>
                                        <span class="verify-loading hidden">
                                            <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                            Verifying...
                                        </span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Important Notes -->
            <div class="mt-8 bg-amber-50 border border-amber-200 rounded-lg p-4">
                <div class="flex">
                    <svg class="w-5 h-5 text-amber-400 mr-3 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16c-.77.833.192 2.5 1.732 2.5z"></path>
                    </svg>
                    <div>
                        <h4 class="font-medium text-amber-800 mb-1">Important Security Notes</h4>
                        <ul class="text-sm text-amber-700 space-y-1">
                            <li>• Keep your authenticator app secure and backed up</li>
                            <li>• You'll receive backup codes after verification for account recovery</li>
                            <li>• Never share your authentication codes with anyone</li>
                            <li>• Contact support if you lose access to your authenticator</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Footer Actions -->
            <div class="mt-8 flex justify-between items-center pt-6 border-t border-gray-200">
                <a href="{{ route('profile.security') }}" class="text-gray-600 hover:text-gray-800 font-medium">
                    ← Back to Security Settings
                </a>
                <div class="text-sm text-gray-500">
                    Setup should take less than 2 minutes
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Auto-format verification code input
document.getElementById('verification_code').addEventListener('input', function(e) {
    e.target.value = e.target.value.replace(/[^0-9]/g, '').substring(0, 6);
});

// Auto-submit when 6 digits entered
document.getElementById('verification_code').addEventListener('input', function(e) {
    if (e.target.value.length === 6) {
        setTimeout(() => {
            document.getElementById('verifyForm').submit();
        }, 500);
    }
});

// Form submission with loading state
document.getElementById('verifyForm').addEventListener('submit', function() {
    const button = document.getElementById('verifyButton');
    const text = button.querySelector('.verify-text');
    const loading = button.querySelector('.verify-loading');

    text.classList.add('hidden');
    loading.classList.remove('hidden');
    button.disabled = true;
});
</script>
@endsection