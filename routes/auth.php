<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
|
| These routes handle all authentication-related functionality including
| login, logout, 2FA, password management, and user profile management.
| All routes are protected by appropriate middleware.
|
*/

/*
|--------------------------------------------------------------------------
| Guest Routes (Unauthenticated Users)
|--------------------------------------------------------------------------
*/

Route::middleware(['guest'])->group(function () {
    // Login
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');

    // Password Reset
    Route::get('/forgot-password', [PasswordController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'resetPassword'])->name('password.update');

    // Account Locked
    Route::get('/account-locked', [AuthController::class, 'showAccountLocked'])->name('account.locked');
});

/*
|--------------------------------------------------------------------------
| 2FA Verification Routes (Partially Authenticated)
|--------------------------------------------------------------------------
*/

Route::middleware(['throttle:2fa'])->group(function () {
    // 2FA Verification
    Route::get('/2fa/verify', [AuthController::class, 'show2FAForm'])->name('2fa.verify');
    Route::post('/2fa/verify', [AuthController::class, 'verify2FA'])->name('2fa.verify.submit');
});

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum'])->group(function () {
    /*
    |--------------------------------------------------------------------------
    | Basic Authentication
    |--------------------------------------------------------------------------
    */
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/logout-all-devices', [AuthController::class, 'logoutAllDevices'])->name('logout.all');

    // Authentication Status & Session Management
    Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::get('/auth/status', [AuthController::class, 'status'])->name('auth.status');
    Route::get('/auth/sessions', [AuthController::class, 'sessions'])->name('auth.sessions');
    Route::post('/auth/extend-session', [AuthController::class, 'extendSession'])->name('auth.extend');
    Route::delete('/auth/sessions/{sessionId}', [AuthController::class, 'revokeSession'])->name('auth.revoke-session');

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Authentication
    |--------------------------------------------------------------------------
    */
    Route::prefix('2fa')->name('2fa.')->group(function () {
        // Setup & Management
        Route::get('/setup', [TwoFactorController::class, 'showSetupForm'])->name('setup');
        Route::post('/setup', [TwoFactorController::class, 'setup'])->name('setup.generate');
        Route::post('/confirm', [TwoFactorController::class, 'confirm'])->name('confirm');
        Route::get('/backup-codes', [TwoFactorController::class, 'showBackupCodes'])->name('backup-codes');
        Route::post('/backup-codes/regenerate', [TwoFactorController::class, 'regenerateBackupCodes'])->name('backup-codes.regenerate');
        Route::get('/backup-codes/download', [TwoFactorController::class, 'downloadBackupCodes'])->name('backup-codes.download');

        // Status & Control
        Route::get('/status', [TwoFactorController::class, 'status'])->name('status');
        Route::get('/qr-code', [TwoFactorController::class, 'showQRCode'])->name('qr-code');
        Route::post('/disable', [TwoFactorController::class, 'disable'])->name('disable');
    });

    /*
    |--------------------------------------------------------------------------
    | Password Management
    |--------------------------------------------------------------------------
    */
    Route::prefix('password')->name('password.')->group(function () {
        // Change Password
        Route::get('/change', [PasswordController::class, 'showChangeForm'])->name('change');
        Route::post('/change', [PasswordController::class, 'changePassword'])->name('change.submit');

        // Password Utilities
        Route::get('/policy', [PasswordController::class, 'getPolicy'])->name('policy');
        Route::post('/validate-strength', [PasswordController::class, 'validateStrength'])->name('validate-strength');
        Route::post('/check-history', [PasswordController::class, 'checkPasswordHistory'])->name('check-history');
        Route::get('/expiration-info', [PasswordController::class, 'getExpirationInfo'])->name('expiration-info');
        Route::post('/generate', [PasswordController::class, 'generatePassword'])->name('generate');
    });

    /*
    |--------------------------------------------------------------------------
    | Profile Management
    |--------------------------------------------------------------------------
    */
    Route::prefix('profile')->name('profile.')->group(function () {
        // Profile Views
        Route::get('/', [ProfileController::class, 'show'])->name('show');
        Route::get('/security', [ProfileController::class, 'showSecurity'])->name('security');

        // Profile Updates
        Route::put('/update', [ProfileController::class, 'updateProfile'])->name('update');
        Route::put('/security-settings', [ProfileController::class, 'updateSecuritySettings'])->name('security.update');

        // API Endpoints
        Route::get('/api/data', [ProfileController::class, 'getProfile'])->name('api.data');
        Route::get('/api/security-overview', [ProfileController::class, 'getSecurityOverview'])->name('api.security');

        // Trusted Devices
        Route::delete('/trusted-devices', [ProfileController::class, 'removeTrustedDevice'])->name('trusted-devices.remove');
        Route::delete('/trusted-devices/all', [ProfileController::class, 'clearTrustedDevices'])->name('trusted-devices.clear');

        // Data Management (GDPR)
        Route::get('/export-data', [ProfileController::class, 'exportData'])->name('export-data');
        Route::delete('/delete-account', [ProfileController::class, 'deleteAccount'])->name('delete-account');
    });

    /*
    |--------------------------------------------------------------------------
    | Admin Only Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware(['role:admin'])->prefix('admin/auth')->name('admin.auth.')->group(function () {
        // Authentication Statistics
        Route::get('/stats', [AuthController::class, 'stats'])->name('stats');
        Route::get('/password-metrics', [PasswordController::class, 'getSecurityMetrics'])->name('password-metrics');

        // User Management
        Route::post('/users/{userId}/force-password-change', [PasswordController::class, 'forcePasswordChange'])->name('force-password-change');
        Route::post('/users/{userId}/unlock-account', [PasswordController::class, 'unlockAccount'])->name('unlock-account');
        Route::post('/users/{userId}/reset-failed-attempts', [PasswordController::class, 'resetFailedAttempts'])->name('reset-failed-attempts');

        // 2FA Administration
        Route::post('/users/{userId}/emergency-disable-2fa', [TwoFactorController::class, 'emergencyDisable'])->name('emergency-disable-2fa');
        Route::get('/2fa/validate-configuration', [TwoFactorController::class, 'validateConfiguration'])->name('validate-2fa-config');
    });
});

/*
|--------------------------------------------------------------------------
| API Routes (For SPA/Mobile Apps)
|--------------------------------------------------------------------------
*/

Route::prefix('api/auth')->name('api.auth.')->group(function () {
    // Public endpoints
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/forgot-password', [PasswordController::class, 'sendResetLink'])->name('forgot-password');
    Route::post('/reset-password', [PasswordController::class, 'resetPassword'])->name('reset-password');

    // 2FA endpoints
    Route::post('/2fa/verify', [AuthController::class, 'verify2FA'])->name('2fa.verify');

    // Authenticated endpoints
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::get('/sessions', [AuthController::class, 'sessions'])->name('sessions');

        // 2FA Management
        Route::post('/2fa/setup', [TwoFactorController::class, 'setup'])->name('2fa.setup');
        Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])->name('2fa.confirm');
        Route::get('/2fa/status', [TwoFactorController::class, 'status'])->name('2fa.status');
        Route::post('/2fa/disable', [TwoFactorController::class, 'disable'])->name('2fa.disable');
        Route::post('/2fa/backup-codes/regenerate', [TwoFactorController::class, 'regenerateBackupCodes'])->name('2fa.backup-codes');

        // Password Management
        Route::post('/password/change', [PasswordController::class, 'changePassword'])->name('password.change');
        Route::post('/password/validate-strength', [PasswordController::class, 'validateStrength'])->name('password.validate');

        // Profile Management
        Route::get('/profile', [ProfileController::class, 'getProfile'])->name('profile');
        Route::put('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
        Route::get('/profile/security', [ProfileController::class, 'getSecurityOverview'])->name('profile.security');
    });
});