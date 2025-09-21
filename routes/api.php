<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| These routes are for the API endpoints that can be used by mobile apps,
| third-party integrations, and AJAX requests from the frontend.
|
| NOTE: API controllers are being developed - routes temporarily simplified
|
*/

// API version 1
Route::prefix('v1')->group(function () {
    // Health check
    Route::get('/health', function () {
        return response()->json([
            'status' => 'healthy',
            'timestamp' => now()->toISOString(),
            'message' => 'API endpoints coming soon',
        ]);
    });

    // Basic tenant info endpoint
    Route::get('/tenant/info', function (Request $request) {
        return response()->json([
            'name' => 'Demo Salon',
            'address' => 'Demo Address',
            'city' => 'Copenhagen',
            'phone' => '+45 12 34 56 78',
            'email' => 'info@demosalon.dk',
            'message' => 'Full API endpoints coming soon',
        ]);
    });
});

/*
TODO: Implement full API controllers
- BookingController
- ServiceController
- StaffController
- CustomerController
- AvailabilityController
- AuthController
*/