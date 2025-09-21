<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\AvailabilityController;
use App\Http\Controllers\Api\V1\AuthController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| These routes are for the API endpoints that can be used by mobile apps,
| third-party integrations, and AJAX requests from the frontend.
|
*/

// API version 1
Route::prefix('v1')->group(function () {
    // Public API endpoints (no authentication required)
    Route::prefix('public')->group(function () {
        // Get tenant information
        Route::get('/tenant/info', function (Request $request) {
            $tenant = $request->attributes->get('tenant');
            return response()->json([
                'name' => $tenant->name,
                'address' => $tenant->address,
                'city' => $tenant->city,
                'postal_code' => $tenant->postal_code,
                'phone' => $tenant->phone,
                'email' => $tenant->email,
                'business_type' => $tenant->business_type,
                'branding' => $tenant->branding,
            ]);
        });

        // Get services
        Route::get('/services', [ServiceController::class, 'index']);
        Route::get('/services/{service}', [ServiceController::class, 'show']);

        // Get staff
        Route::get('/staff', [StaffController::class, 'index']);
        Route::get('/staff/{staff}', [StaffController::class, 'show']);

        // Check availability
        Route::post('/availability', [AvailabilityController::class, 'check']);
        Route::get('/availability/{staff}/{date}', [AvailabilityController::class, 'getSlots']);
    });

    // Authentication endpoints
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/reset-password', [AuthController::class, 'resetPassword']);

        // Protected auth routes
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/user', [AuthController::class, 'user']);
            Route::put('/user', [AuthController::class, 'updateUser']);
            Route::post('/change-password', [AuthController::class, 'changePassword']);
        });
    });

    // Protected API routes (require authentication)
    Route::middleware('auth:sanctum')->group(function () {
        // Customer endpoints
        Route::prefix('customer')->group(function () {
            Route::get('/bookings', [CustomerController::class, 'bookings']);
            Route::get('/bookings/{booking}', [CustomerController::class, 'showBooking']);
            Route::post('/bookings', [BookingController::class, 'store']);
            Route::put('/bookings/{booking}', [BookingController::class, 'update']);
            Route::delete('/bookings/{booking}', [BookingController::class, 'cancel']);

            Route::get('/profile', [CustomerController::class, 'profile']);
            Route::put('/profile', [CustomerController::class, 'updateProfile']);

            // GDPR endpoints
            Route::get('/data-export', [CustomerController::class, 'exportData']);
            Route::post('/data-deletion-request', [CustomerController::class, 'requestDataDeletion']);
            Route::post('/consent', [CustomerController::class, 'updateConsent']);
        });

        // Staff endpoints (require staff role)
        Route::middleware('role:staff|manager|admin')->prefix('staff')->group(function () {
            Route::get('/dashboard', [StaffController::class, 'dashboard']);
            Route::get('/bookings', [StaffController::class, 'bookings']);
            Route::get('/bookings/today', [StaffController::class, 'todayBookings']);
            Route::post('/bookings/{booking}/confirm', [StaffController::class, 'confirmBooking']);
            Route::post('/bookings/{booking}/cancel', [StaffController::class, 'cancelBooking']);
            Route::post('/bookings/{booking}/complete', [StaffController::class, 'completeBooking']);
            Route::post('/bookings/{booking}/no-show', [StaffController::class, 'markNoShow']);

            // Availability management
            Route::get('/availability', [StaffController::class, 'getAvailability']);
            Route::post('/availability', [StaffController::class, 'updateAvailability']);
            Route::post('/time-off', [StaffController::class, 'addTimeOff']);
            Route::delete('/time-off/{timeOff}', [StaffController::class, 'removeTimeOff']);

            // Calendar
            Route::get('/calendar', [StaffController::class, 'calendar']);
            Route::get('/calendar/events', [StaffController::class, 'calendarEvents']);
        });

        // Manager endpoints (require manager or admin role)
        Route::middleware('role:manager|admin')->prefix('manager')->group(function () {
            Route::get('/dashboard', [StaffController::class, 'managerDashboard']);
            Route::get('/bookings', [BookingController::class, 'managerBookings']);
            Route::get('/customers', [CustomerController::class, 'index']);
            Route::get('/customers/{customer}', [CustomerController::class, 'show']);

            // Staff management
            Route::get('/staff', [StaffController::class, 'manageStaff']);
            Route::post('/staff', [StaffController::class, 'createStaff']);
            Route::put('/staff/{staff}', [StaffController::class, 'updateStaff']);
            Route::delete('/staff/{staff}', [StaffController::class, 'deleteStaff']);

            // Service management
            Route::get('/services', [ServiceController::class, 'manage']);
            Route::post('/services', [ServiceController::class, 'store']);
            Route::put('/services/{service}', [ServiceController::class, 'update']);
            Route::delete('/services/{service}', [ServiceController::class, 'destroy']);

            // Reports
            Route::get('/reports/bookings', [BookingController::class, 'bookingReports']);
            Route::get('/reports/revenue', [BookingController::class, 'revenueReports']);
            Route::get('/reports/customers', [CustomerController::class, 'customerReports']);
        });

        // Admin endpoints (require admin role)
        Route::middleware('role:admin')->prefix('admin')->group(function () {
            Route::get('/settings', [StaffController::class, 'getSettings']);
            Route::put('/settings', [StaffController::class, 'updateSettings']);
            Route::get('/users', [CustomerController::class, 'allUsers']);
            Route::post('/users/{user}/role', [CustomerController::class, 'changeUserRole']);
        });
    });

    // Webhook endpoints (for payment providers, etc.)
    Route::prefix('webhooks')->group(function () {
        Route::post('/payment/stripe', function (Request $request) {
            // Handle Stripe webhooks (future implementation)
            return response()->json(['status' => 'received']);
        });

        Route::post('/sms/callback', function (Request $request) {
            // Handle SMS delivery callbacks (future implementation)
            return response()->json(['status' => 'received']);
        });
    });

    // Calendar feed endpoints
    Route::get('/calendar/{staff}/ics', [StaffController::class, 'icsCalendar'])->name('api.calendar.ics');

    // Health check
    Route::get('/health', function () {
        return response()->json([
            'status' => 'healthy',
            'timestamp' => now()->toISOString(),
            'tenant' => request()->attributes->get('tenant')?->name,
        ]);
    });
});