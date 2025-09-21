<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Tenant\HomeController;
use App\Http\Controllers\Tenant\BookingController;
use App\Http\Controllers\Tenant\ServiceController;
use App\Http\Controllers\Tenant\StaffController;
use App\Http\Controllers\Tenant\CustomerController;
use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\ProfileController;
use App\Http\Controllers\Tenant\CalendarController;

/*
|--------------------------------------------------------------------------
| Tenant Application Routes
|--------------------------------------------------------------------------
|
| These routes are for tenant-specific applications (subdomains)
| and include booking functionality, user management, and business operations.
|
*/

// Public tenant pages
Route::get('/', [HomeController::class, 'index'])->name('tenant.home');
Route::get('/services', [ServiceController::class, 'index'])->name('tenant.services');
Route::get('/services/{service}', [ServiceController::class, 'show'])->name('tenant.services.show');
Route::get('/staff', [StaffController::class, 'index'])->name('tenant.staff');
Route::get('/staff/{staff}', [StaffController::class, 'show'])->name('tenant.staff.show');

// Booking system (public)
Route::prefix('book')->group(function () {
    Route::get('/', [BookingController::class, 'index'])->name('tenant.booking.index');
    Route::get('/service/{service}', [BookingController::class, 'selectTime'])->name('tenant.booking.select-time');
    Route::post('/check-availability', [BookingController::class, 'checkAvailability'])->name('tenant.booking.check-availability');
    Route::get('/confirm', [BookingController::class, 'confirm'])->name('tenant.booking.confirm');
    Route::post('/store', [BookingController::class, 'store'])->name('tenant.booking.store');
    Route::get('/success/{booking}', [BookingController::class, 'success'])->name('tenant.booking.success');
});

// Authentication routes for tenant users
Route::prefix('auth')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('tenant.login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('tenant.register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/logout', [AuthController::class, 'logout'])->name('tenant.logout');

    // Password reset
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('tenant.password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('tenant.password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('tenant.password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('tenant.password.update');
});

// Protected routes (require authentication)
Route::middleware(['auth'])->group(function () {
    // Customer dashboard
    Route::prefix('dashboard')->group(function () {
        Route::get('/', [CustomerController::class, 'dashboard'])->name('tenant.dashboard');
        Route::get('/bookings', [CustomerController::class, 'bookings'])->name('tenant.customer.bookings');
        Route::get('/bookings/{booking}', [CustomerController::class, 'showBooking'])->name('tenant.customer.bookings.show');
        Route::post('/bookings/{booking}/cancel', [CustomerController::class, 'cancelBooking'])->name('tenant.customer.bookings.cancel');
        Route::get('/profile', [ProfileController::class, 'show'])->name('tenant.profile.show');
        Route::put('/profile', [ProfileController::class, 'update'])->name('tenant.profile.update');
    });

    // Staff routes (require staff role)
    Route::middleware(['role:staff|manager|admin'])->prefix('staff')->group(function () {
        Route::get('/dashboard', [StaffController::class, 'dashboard'])->name('tenant.staff.dashboard');
        Route::get('/calendar', [CalendarController::class, 'staff'])->name('tenant.staff.calendar');
        Route::get('/bookings', [StaffController::class, 'bookings'])->name('tenant.staff.bookings');
        Route::post('/bookings/{booking}/confirm', [StaffController::class, 'confirmBooking'])->name('tenant.staff.bookings.confirm');
        Route::post('/bookings/{booking}/cancel', [StaffController::class, 'cancelBooking'])->name('tenant.staff.bookings.cancel');
        Route::post('/bookings/{booking}/complete', [StaffController::class, 'completeBooking'])->name('tenant.staff.bookings.complete');

        // Availability management
        Route::get('/availability', [StaffController::class, 'availability'])->name('tenant.staff.availability');
        Route::post('/availability', [StaffController::class, 'updateAvailability'])->name('tenant.staff.availability.update');
        Route::post('/time-off', [StaffController::class, 'addTimeOff'])->name('tenant.staff.time-off.add');
    });

    // Manager routes (require manager or admin role)
    Route::middleware(['role:manager|admin'])->prefix('manage')->group(function () {
        Route::get('/dashboard', [StaffController::class, 'managerDashboard'])->name('tenant.manager.dashboard');
        Route::get('/calendar', [CalendarController::class, 'manager'])->name('tenant.manager.calendar');
        Route::get('/bookings', [BookingController::class, 'manage'])->name('tenant.manager.bookings');
        Route::get('/customers', [CustomerController::class, 'index'])->name('tenant.manager.customers');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('tenant.manager.customers.show');
        Route::get('/staff-management', [StaffController::class, 'manage'])->name('tenant.manager.staff');
        Route::get('/services', [ServiceController::class, 'manage'])->name('tenant.manager.services');
        Route::get('/reports', [StaffController::class, 'reports'])->name('tenant.manager.reports');
    });
});

// Token-based customer actions (no authentication required)
Route::prefix('')->group(function () {
    // Combined action selector
    Route::get('/action/{token}', [\App\Http\Controllers\TokenActionController::class, 'showActions'])->name('tenant.token.actions');

    // Reschedule routes
    Route::get('/r/{token}', [\App\Http\Controllers\TokenActionController::class, 'showReschedule'])->name('tenant.token.reschedule');
    Route::post('/r/{token}', [\App\Http\Controllers\TokenActionController::class, 'processReschedule'])->name('tenant.token.reschedule.process');
    Route::get('/r/{token}/slots', [\App\Http\Controllers\TokenActionController::class, 'getTimeSlots'])->name('tenant.token.reschedule.slots');
    Route::post('/r/{token}/preview', [\App\Http\Controllers\TokenActionController::class, 'previewReschedule'])->name('tenant.token.reschedule.preview');

    // Cancellation routes
    Route::get('/c/{token}', [\App\Http\Controllers\TokenActionController::class, 'showCancellation'])->name('tenant.token.cancel');
    Route::post('/c/{token}', [\App\Http\Controllers\TokenActionController::class, 'processCancellation'])->name('tenant.token.cancel.process');

    // Token system health check
    Route::get('/token/health', [\App\Http\Controllers\TokenActionController::class, 'healthCheck'])->name('tenant.token.health');
});

// AJAX/API endpoints for tenant functionality
Route::prefix('api')->group(function () {
    Route::post('/availability', [BookingController::class, 'getAvailability'])->name('tenant.api.availability');
    Route::get('/calendar/events', [CalendarController::class, 'events'])->name('tenant.api.calendar.events');
    Route::post('/bookings/{booking}/reschedule', [BookingController::class, 'reschedule'])->name('tenant.api.bookings.reschedule');
});

// GDPR compliance for tenant
Route::prefix('gdpr')->group(function () {
    Route::get('/data-export', [ProfileController::class, 'exportData'])->name('tenant.gdpr.export');
    Route::post('/data-deletion', [ProfileController::class, 'requestDeletion'])->name('tenant.gdpr.delete');
    Route::post('/consent', [ProfileController::class, 'updateConsent'])->name('tenant.gdpr.consent');
});