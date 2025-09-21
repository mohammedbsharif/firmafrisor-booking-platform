@extends('layouts.auth')

@section('title', 'Two-Factor Authentication')

@section('content')
<div class="auth-container">
    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                </svg>
            </div>
            <h1 class="auth-title">Two-Factor Authentication</h1>
            <p class="auth-subtitle">Enter the 6-digit code from your authenticator app</p>
        </div>

        @if (session('error'))
            <div class="alert alert-error">
                {{ session('error') }}
            </div>
        @endif

        <form method="POST" action="{{ route('2fa.verify.submit') }}" class="auth-form" id="twoFactorForm">
            @csrf

            <input type="hidden" name="temp_token" value="{{ session('temp_token') ?? old('temp_token') }}">
            <input type="hidden" name="remember" value="{{ session('remember') ?? old('remember') }}">

            <div class="form-group">
                <label for="code" class="form-label">Authentication Code</label>
                <input
                    type="text"
                    id="code"
                    name="code"
                    value="{{ old('code') }}"
                    class="form-input code-input @error('code') form-input-error @enderror"
                    placeholder="000000"
                    maxlength="8"
                    pattern="[0-9A-Z]{6,8}"
                    required
                    autofocus
                    autocomplete="one-time-code"
                >
                @error('code')
                    <span class="form-error">{{ $message }}</span>
                @enderror
                <div class="form-help">
                    Enter the 6-digit code from your authenticator app (Google Authenticator, Authy, etc.)
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-full" id="verifyButton">
                <span class="btn-text">Verify & Continue</span>
                <span class="btn-loading" style="display: none;">
                    <svg class="animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    Verifying...
                </span>
            </button>
        </form>

        @if (session('backup_codes_available'))
        <div class="auth-divider">
            <span>or</span>
        </div>

        <div class="backup-codes-section">
            <button type="button" class="btn btn-secondary btn-full" onclick="showBackupCodeForm()">
                Use Backup Code
            </button>

            <div id="backupCodeForm" class="backup-code-form" style="display: none;">
                <form method="POST" action="{{ route('2fa.verify.submit') }}">
                    @csrf
                    <input type="hidden" name="temp_token" value="{{ session('temp_token') ?? old('temp_token') }}">
                    <input type="hidden" name="remember" value="{{ session('remember') ?? old('remember') }}">

                    <div class="form-group">
                        <label for="backup_code" class="form-label">Backup Code</label>
                        <input
                            type="text"
                            id="backup_code"
                            name="code"
                            class="form-input"
                            placeholder="Enter backup code"
                            maxlength="8"
                            pattern="[0-9A-Z]{8}"
                        >
                        <div class="form-help">
                            Enter one of your 8-character backup codes
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-full">
                        Verify Backup Code
                    </button>
                </form>

                <button type="button" class="btn btn-text" onclick="hideBackupCodeForm()">
                    Use authenticator app instead
                </button>
            </div>
        </div>
        @endif

        <div class="auth-footer">
            <div class="help-links">
                <a href="{{ route('login') }}" class="auth-link">
                    ← Back to Login
                </a>
                <a href="#" class="auth-link" onclick="showHelpModal()">
                    Need Help?
                </a>
            </div>

            <div class="security-notice">
                <svg class="security-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                </svg>
                <span>Two-factor authentication protects your account</span>
            </div>
        </div>
    </div>
</div>

<!-- Help Modal -->
<div id="helpModal" class="modal" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Two-Factor Authentication Help</h3>
            <button type="button" class="modal-close" onclick="hideHelpModal()">×</button>
        </div>
        <div class="modal-body">
            <h4>Can't access your authenticator app?</h4>
            <ul>
                <li>Make sure your device's time is correctly set</li>
                <li>Try refreshing the code in your app</li>
                <li>Use a backup code if you have one available</li>
                <li>Contact your system administrator for assistance</li>
            </ul>

            <h4>Common Authenticator Apps:</h4>
            <ul>
                <li>Google Authenticator</li>
                <li>Authy</li>
                <li>Microsoft Authenticator</li>
                <li>1Password</li>
            </ul>
        </div>
    </div>
</div>

<script>
// Auto-format code input
document.getElementById('code').addEventListener('input', function(e) {
    let value = e.target.value.replace(/[^0-9A-Z]/g, '');
    if (value.length > 6 && value.length <= 8) {
        // Backup code format
        e.target.value = value.toUpperCase();
    } else {
        // TOTP code format
        e.target.value = value.substring(0, 6);
    }
});

// Auto-submit when 6 digits entered
document.getElementById('code').addEventListener('input', function(e) {
    if (e.target.value.length === 6 && /^\d{6}$/.test(e.target.value)) {
        setTimeout(() => {
            document.getElementById('twoFactorForm').submit();
        }, 500);
    }
});

// Enhanced form submission
document.getElementById('twoFactorForm').addEventListener('submit', function() {
    const button = document.getElementById('verifyButton');
    const btnText = button.querySelector('.btn-text');
    const btnLoading = button.querySelector('.btn-loading');

    btnText.style.display = 'none';
    btnLoading.style.display = 'inline-flex';
    button.disabled = true;
});

function showBackupCodeForm() {
    document.getElementById('backupCodeForm').style.display = 'block';
    document.getElementById('backup_code').focus();
}

function hideBackupCodeForm() {
    document.getElementById('backupCodeForm').style.display = 'none';
    document.getElementById('code').focus();
}

function showHelpModal() {
    document.getElementById('helpModal').style.display = 'flex';
}

function hideHelpModal() {
    document.getElementById('helpModal').style.display = 'none';
}

// Close modal on outside click
document.getElementById('helpModal').addEventListener('click', function(e) {
    if (e.target === this) {
        hideHelpModal();
    }
});
</script>
@endsection