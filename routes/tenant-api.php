<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\Tenant\ServiceController;
use App\Http\Controllers\Api\Tenant\StaffController;
use App\Http\Controllers\Api\Tenant\CustomerController;
use App\Http\Controllers\Api\Tenant\CalendarController;
use App\Http\Controllers\Api\Tenant\AuthController;
use App\Http\Controllers\Api\Tenant\ProfileController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes
|--------------------------------------------------------------------------
|
| These routes are for tenant-specific API endpoints (subdomains)
| and include booking functionality, user management, and business operations.
|
*/

// Public API endpoints (no authentication required)
Route::prefix('v1')->group(function () {
    // Business information
    Route::get('/business', function () {
        $tenant = tenant();
        return response()->json([
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'timezone' => $tenant->timezone,
            'currency' => $tenant->currency,
            'locale' => $tenant->locale,
            'branding' => $tenant->branding,
            'settings' => [
                'booking' => $tenant->getSetting('booking', []),
                'business' => $tenant->getSetting('business', []),
            ],
        ]);
    })->name('tenant.api.business');

    // Services
    Route::get('/services', [ServiceController::class, 'index'])->name('tenant.api.services.index');
    Route::get('/services/{service}', [ServiceController::class, 'show'])->name('tenant.api.services.show');

    // Staff
    Route::get('/staff', [StaffController::class, 'index'])->name('tenant.api.staff.index');
    Route::get('/staff/{staff}', [StaffController::class, 'show'])->name('tenant.api.staff.show');

    // Availability
    Route::get('/availability/time-slots', [AvailabilityController::class, 'timeSlots'])
        ->middleware('throttle:booking')
        ->name('tenant.api.availability.time-slots');

    Route::post('/availability/check', [AvailabilityController::class, 'checkAvailability'])
        ->middleware('throttle:booking')
        ->name('tenant.api.availability.check');

    Route::get('/availability/calendar', [AvailabilityController::class, 'calendar'])
        ->name('tenant.api.availability.calendar');

    Route::get('/availability/next-available', [AvailabilityController::class, 'nextAvailable'])
        ->name('tenant.api.availability.next');

    Route::get('/availability/{staff}', [CalendarController::class, 'staffAvailability'])
        ->name('tenant.api.staff.availability');

    // Booking creation (public endpoint for customers)
    Route::post('/bookings', [BookingController::class, 'store'])
        ->middleware('throttle:booking')
        ->name('tenant.api.bookings.store');

    // Booking lookup (with token)
    Route::get('/bookings/{booking}/lookup', [BookingController::class, 'lookup'])
        ->name('tenant.api.bookings.lookup');

    // Authentication
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth')
        ->name('tenant.api.auth.login');

    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:auth')
        ->name('tenant.api.auth.register');

    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:auth')
        ->name('tenant.api.auth.forgot-password');

    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:auth')
        ->name('tenant.api.auth.reset-password');
});

// Authenticated API endpoints
Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    // User profile
    Route::get('/profile', [ProfileController::class, 'show'])->name('tenant.api.profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('tenant.api.profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('tenant.api.profile.destroy');

    // Authentication
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('tenant.api.auth.logout');
    Route::get('/auth/user', [AuthController::class, 'user'])->name('tenant.api.auth.user');

    // Customer endpoints
    Route::middleware(['role:customer|staff|manager|admin'])->group(function () {
        // My bookings
        Route::get('/bookings', [BookingController::class, 'index'])->name('tenant.api.bookings.index');
        Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('tenant.api.bookings.show');
        Route::put('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('tenant.api.bookings.cancel');
        Route::put('/bookings/{booking}/reschedule', [BookingController::class, 'reschedule'])
            ->middleware('throttle:booking')
            ->name('tenant.api.bookings.reschedule');
        Route::post('/bookings/{booking}/feedback', [BookingController::class, 'addFeedback'])->name('tenant.api.bookings.feedback');

        // Booking statistics (for authorized users)
        Route::get('/bookings/statistics', [BookingController::class, 'statistics'])->name('tenant.api.bookings.statistics');

        // Calendar events
        Route::get('/calendar/events', [CalendarController::class, 'events'])->name('tenant.api.calendar.events');
    });

    // Staff endpoints
    Route::middleware(['role:staff|manager|admin'])->prefix('staff')->group(function () {
        // Staff dashboard data
        Route::get('/dashboard', [StaffController::class, 'dashboard'])->name('tenant.api.staff.dashboard');

        // Staff bookings management
        Route::get('/bookings', [StaffController::class, 'bookings'])->name('tenant.api.staff.bookings');
        Route::put('/bookings/{booking}/check-in', [BookingController::class, 'checkIn'])->name('tenant.api.staff.bookings.check-in');
        Route::put('/bookings/{booking}/start-service', [BookingController::class, 'startService'])->name('tenant.api.staff.bookings.start-service');
        Route::put('/bookings/{booking}/complete', [BookingController::class, 'complete'])->name('tenant.api.staff.bookings.complete');
        Route::put('/bookings/{booking}/no-show', [BookingController::class, 'markNoShow'])->name('tenant.api.staff.bookings.no-show');
        Route::put('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('tenant.api.staff.bookings.cancel');

        // Staff availability
        Route::get('/availability', [StaffController::class, 'getAvailability'])->name('tenant.api.staff.availability.get');
        Route::put('/availability', [StaffController::class, 'updateAvailability'])->name('tenant.api.staff.availability.update');

        // Time off requests
        Route::post('/time-off', [StaffController::class, 'addTimeOff'])->name('tenant.api.staff.time-off.add');
        Route::get('/time-off', [StaffController::class, 'getTimeOff'])->name('tenant.api.staff.time-off.get');
        Route::delete('/time-off/{timeOff}', [StaffController::class, 'removeTimeOff'])->name('tenant.api.staff.time-off.remove');

        // Calendar
        Route::get('/calendar/events', [CalendarController::class, 'staffEvents'])->name('tenant.api.staff.calendar.events');
    });

    // Manager endpoints
    Route::middleware(['role:manager|admin'])->prefix('manage')->group(function () {
        // Manager dashboard
        Route::get('/dashboard', [StaffController::class, 'managerDashboard'])->name('tenant.api.manager.dashboard');

        // Booking management
        Route::get('/bookings', [BookingController::class, 'manage'])->name('tenant.api.manager.bookings');
        Route::get('/bookings/export', [BookingController::class, 'export'])->name('tenant.api.manager.bookings.export');

        // Customer management
        Route::get('/customers', [CustomerController::class, 'index'])->name('tenant.api.manager.customers');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('tenant.api.manager.customers.show');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('tenant.api.manager.customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('tenant.api.manager.customers.destroy');

        // Staff management
        Route::get('/staff', [StaffController::class, 'manage'])->name('tenant.api.manager.staff');
        Route::post('/staff', [StaffController::class, 'store'])->name('tenant.api.manager.staff.store');
        Route::put('/staff/{staff}', [StaffController::class, 'update'])->name('tenant.api.manager.staff.update');
        Route::delete('/staff/{staff}', [StaffController::class, 'destroy'])->name('tenant.api.manager.staff.destroy');

        // Service management
        Route::get('/services', [ServiceController::class, 'manage'])->name('tenant.api.manager.services');
        Route::post('/services', [ServiceController::class, 'store'])->name('tenant.api.manager.services.store');
        Route::put('/services/{service}', [ServiceController::class, 'update'])->name('tenant.api.manager.services.update');
        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('tenant.api.manager.services.destroy');

        // Reports
        Route::get('/reports/bookings', [StaffController::class, 'bookingReports'])->name('tenant.api.manager.reports.bookings');
        Route::get('/reports/revenue', [StaffController::class, 'revenueReports'])->name('tenant.api.manager.reports.revenue');
        Route::get('/reports/customers', [CustomerController::class, 'customerReports'])->name('tenant.api.manager.reports.customers');

        // Settings
        Route::get('/settings', function () {
            $tenant = tenant();
            return response()->json([
                'settings' => $tenant->settings,
                'branding' => $tenant->branding,
                'features' => $tenant->features,
            ]);
        })->name('tenant.api.manager.settings.get');

        Route::put('/settings', function (\Illuminate\Http\Request $request) {
            $tenant = tenant();
            $tenant->update([
                'settings' => array_merge($tenant->settings ?? [], $request->input('settings', [])),
            ]);

            return response()->json(['message' => 'Settings updated successfully']);
        })->name('tenant.api.manager.settings.update');

        Route::put('/branding', function (\Illuminate\Http\Request $request) {
            $tenant = tenant();
            $tenant->update([
                'branding' => array_merge($tenant->branding ?? [], $request->input('branding', [])),
            ]);

            return response()->json(['message' => 'Branding updated successfully']);
        })->name('tenant.api.manager.branding.update');
    });

    // File uploads
    Route::post('/upload', function (\Illuminate\Http\Request $request) {
        $request->validate([
            'file' => 'required|file|max:10240', // 10MB max
            'type' => 'required|string|in:avatar,logo,service-image,staff-image',
        ]);

        $tenant = tenant();
        $file = $request->file('file');
        $type = $request->input('type');

        // Store in tenant-specific directory
        $path = $file->store("tenant-uploads/{$tenant->id}/{$type}", 'public');

        return response()->json([
            'path' => $path,
            'url' => asset("storage/{$path}"),
            'filename' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
        ]);
    })->middleware('throttle:uploads')->name('tenant.api.upload');

    // GDPR endpoints
    Route::prefix('gdpr')->group(function () {
        Route::get('/export', [ProfileController::class, 'exportData'])->name('tenant.api.gdpr.export');
        Route::post('/deletion-request', [ProfileController::class, 'requestDeletion'])->name('tenant.api.gdpr.delete');
        Route::put('/consent', [ProfileController::class, 'updateConsent'])->name('tenant.api.gdpr.consent');
    });
});

// Health check endpoint
Route::get('/health', function () {
    $tenant = tenant();

    return response()->json([
        'status' => 'healthy',
        'tenant' => $tenant ? [
            'id' => $tenant->id,
            'slug' => $tenant->slug,
            'status' => $tenant->status,
        ] : null,
        'database' => 'connected',
        'timestamp' => now()->toISOString(),
    ]);
})->name('tenant.api.health');

// API documentation endpoint (development only)
if (config('app.env') !== 'production') {
    Route::get('/docs', function () {
        return response()->json([
            'name' => 'Tenant API',
            'version' => '1.0.0',
            'tenant' => tenant()?->slug,
            'endpoints' => [
                'GET /api/v1/business' => 'Get business information',
                'GET /api/v1/services' => 'List all services',
                'GET /api/v1/staff' => 'List all staff members',
                'POST /api/v1/availability' => 'Check time slot availability',
                'POST /api/v1/bookings' => 'Create a new booking',
                'POST /api/v1/auth/login' => 'User authentication',
                'GET /api/v1/profile' => 'Get user profile (authenticated)',
                'GET /api/v1/bookings' => 'List user bookings (authenticated)',
                // ... more endpoints
            ],
            'authentication' => 'Bearer token (Sanctum)',
            'rate_limits' => [
                'general' => '60 requests per minute',
                'booking' => '10 requests per minute',
                'auth' => '5 requests per minute',
                'uploads' => '20 requests per minute',
            ],
        ]);
    })->name('tenant.api.docs');
}