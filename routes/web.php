<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Central\HomeController;
use App\Http\Controllers\Central\AuthController;
use App\Http\Controllers\Central\TenantController;

/*
|--------------------------------------------------------------------------
| Central Application Routes
|--------------------------------------------------------------------------
|
| These routes are for the central application (main domain)
| and include tenant management, user authentication, and general pages.
|
*/

// Public pages
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/pricing', [HomeController::class, 'pricing'])->name('pricing');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact');

// Test tenant booking interface (for local testing)
Route::get('/test-salon', function() {
    return app(\App\Http\Controllers\Tenant\HomeController::class)->index();
})->name('test-salon');

// Authentication routes for central application
Route::prefix('auth')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Password reset routes
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

// Tenant registration and setup
Route::prefix('tenant')->group(function () {
    Route::get('/create', [TenantController::class, 'showCreate'])->name('tenant.create');
    Route::post('/create', [TenantController::class, 'store'])->name('tenant.store');
    Route::get('/setup/{tenant}', [TenantController::class, 'showSetup'])->name('tenant.setup');
    Route::post('/setup/{tenant}', [TenantController::class, 'completeSetup'])->name('tenant.setup.complete');
});

// GDPR compliance routes
Route::prefix('gdpr')->group(function () {
    Route::get('/privacy-policy', function () {
        return view('gdpr.privacy-policy');
    })->name('gdpr.privacy-policy');

    Route::get('/terms-of-service', function () {
        return view('gdpr.terms-of-service');
    })->name('gdpr.terms-of-service');

    Route::get('/cookie-policy', function () {
        return view('gdpr.cookie-policy');
    })->name('gdpr.cookie-policy');
});

// Health check endpoint
Route::get('/health', function () {
    return response()->json([
        'status' => 'healthy',
        'timestamp' => now()->toISOString(),
        'version' => config('app.version', '1.0.0'),
    ]);
})->name('health');

// Maintenance mode
Route::get('/maintenance', function () {
    return view('maintenance');
})->name('maintenance');