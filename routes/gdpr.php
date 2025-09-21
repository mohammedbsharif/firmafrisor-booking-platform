<?php

use App\Http\Controllers\Customer\PrivacyController;
use App\Http\Controllers\Admin\GdprController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| GDPR Routes
|--------------------------------------------------------------------------
|
| These routes handle GDPR compliance features including customer privacy
| management, data subject requests, and administrative compliance tools.
|
*/

// Customer Privacy Routes
Route::prefix('privacy')->name('privacy.')->group(function () {
    
    // Public privacy routes (accessible with token)
    Route::get('/dashboard', [PrivacyController::class, 'dashboard'])->name('dashboard');
    Route::get('/settings', [PrivacyController::class, 'getPrivacySettings'])->name('settings.get');
    Route::put('/settings', [PrivacyController::class, 'updatePrivacySettings'])->name('settings.update');
    Route::put('/consent', [PrivacyController::class, 'updateMarketingConsent'])->name('consent.update');
    
    // Data subject requests
    Route::post('/request/export', [PrivacyController::class, 'requestDataExport'])->name('request.export');
    Route::post('/request/correction', [PrivacyController::class, 'requestDataCorrection'])->name('request.correction');
    Route::post('/request/deletion', [PrivacyController::class, 'requestAccountDeletion'])->name('request.deletion');
    
    // Request management
    Route::get('/requests', [PrivacyController::class, 'getDataRequests'])->name('requests');
    Route::get('/requests/{requestId}/download', [PrivacyController::class, 'downloadExport'])->name('requests.download');
    Route::get('/consent/history', [PrivacyController::class, 'getConsentHistory'])->name('consent.history');
});

// Administrative GDPR Routes
Route::prefix('admin/gdpr')->name('admin.gdpr.')->middleware(['auth', 'can:manage-gdpr'])->group(function () {
    
    // Dashboard and overview
    Route::get('/dashboard', [GdprController::class, 'dashboard'])->name('dashboard');
    Route::get('/compliance-report', [GdprController::class, 'getComplianceReport'])->name('compliance.report');
    Route::get('/consent-statistics', [GdprController::class, 'getConsentStatistics'])->name('consent.statistics');
    Route::post('/export-compliance-data', [GdprController::class, 'exportComplianceData'])->name('export.compliance');
    
    // Data Subject Request Management
    Route::get('/requests', [GdprController::class, 'getDataSubjectRequests'])->name('requests.index');
    Route::get('/requests/{requestUuid}', [GdprController::class, 'getDataSubjectRequest'])->name('requests.show');
    Route::put('/requests/{requestUuid}/assign', [GdprController::class, 'assignRequest'])->name('requests.assign');
    Route::post('/requests/{requestUuid}/notes', [GdprController::class, 'addRequestNote'])->name('requests.notes');
    Route::put('/requests/{requestUuid}/complete', [GdprController::class, 'completeRequest'])->name('requests.complete');
    Route::put('/requests/{requestUuid}/reject', [GdprController::class, 'rejectRequest'])->name('requests.reject');
    
    // Customer Management
    Route::post('/customers/search', [GdprController::class, 'searchCustomers'])->name('customers.search');
    Route::get('/customers/{customerId}/gdpr-status', [GdprController::class, 'getCustomerGdprStatus'])->name('customers.gdpr-status');
    Route::get('/customers/{customerId}/erasure-preview', [GdprController::class, 'previewErasure'])->name('customers.erasure.preview');
    Route::post('/customers/{customerId}/erasure', [GdprController::class, 'executeErasure'])->name('customers.erasure.execute');
    
    // Data Retention
    Route::post('/data-retention/run', [GdprController::class, 'runDataRetention'])->name('retention.run');
});

// Cookie Consent Routes (public)
Route::prefix('cookies')->name('cookies.')->group(function () {
    Route::post('/consent', function (\Illuminate\Http\Request $request) {
        // Handle cookie consent
        $customerId = $request->input('customer_id');
        $preferences = $request->input('preferences', []);
        
        if ($customerId) {
            app(\App\Services\ConsentService::class)->processCookieConsent(
                $customerId,
                $preferences,
                $request->ip(),
                $request->userAgent()
            );
        }
        
        return response()->json(['success' => true]);
    })->name('consent');
    
    Route::get('/policy', function () {
        return response()->json([
            'policy' => [
                'essential' => [
                    'name' => 'Essential Cookies',
                    'description' => 'Necessary for the website to function properly',
                    'required' => true,
                    'cookies' => ['session_id', 'csrf_token', 'tenant_id'],
                ],
                'analytics' => [
                    'name' => 'Analytics Cookies',
                    'description' => 'Help us understand how visitors use our website',
                    'required' => false,
                    'cookies' => ['_ga', '_gid'],
                ],
                'marketing' => [
                    'name' => 'Marketing Cookies',
                    'description' => 'Used to track visitors across websites for marketing purposes',
                    'required' => false,
                    'cookies' => ['_fbp', 'marketing_id'],
                ],
                'functional' => [
                    'name' => 'Functional Cookies',
                    'description' => 'Enable enhanced functionality and personalization',
                    'required' => false,
                    'cookies' => ['language_preference', 'theme_preference'],
                ],
            ],
        ]);
    })->name('policy');
});

// File Download Routes (secure)
Route::prefix('gdpr')->name('gdpr.')->group(function () {
    Route::get('/download/{file}', function (string $file) {
        // Secure file download with validation
        $filePath = storage_path('app/exports/' . basename($file));
        
        if (!file_exists($filePath)) {
            abort(404, 'File not found');
        }
        
        // Add additional security checks here:
        // - Verify user has permission to download this file
        // - Check if file is not expired
        // - Rate limiting
        
        return response()->download($filePath)->deleteFileAfterSend(false);
    })->name('download-file');
    
    Route::get('/export/{requestId}', [PrivacyController::class, 'downloadExport'])->name('download-export');
});

// Privacy Policy and Legal Pages
Route::prefix('legal')->name('legal.')->group(function () {
    Route::get('/privacy-policy', function () {
        return response()->json([
            'policy' => [
                'version' => config('gdpr.privacy_policy_version', '1.0'),
                'effective_date' => config('gdpr.privacy_policy_effective_date', now()->toDateString()),
                'sections' => [
                    'data_controller' => [
                        'title' => 'Data Controller',
                        'content' => 'Information about who controls your personal data.',
                    ],
                    'data_collection' => [
                        'title' => 'Data We Collect',
                        'content' => 'Types of personal data we collect and how we collect it.',
                    ],
                    'legal_basis' => [
                        'title' => 'Legal Basis for Processing',
                        'content' => 'The legal grounds for processing your personal data.',
                    ],
                    'data_use' => [
                        'title' => 'How We Use Your Data',
                        'content' => 'Purposes for which we process your personal data.',
                    ],
                    'data_sharing' => [
                        'title' => 'Data Sharing',
                        'content' => 'When and with whom we share your personal data.',
                    ],
                    'data_retention' => [
                        'title' => 'Data Retention',
                        'content' => 'How long we keep your personal data.',
                    ],
                    'your_rights' => [
                        'title' => 'Your Rights',
                        'content' => 'Your rights under GDPR and how to exercise them.',
                    ],
                    'security' => [
                        'title' => 'Data Security',
                        'content' => 'Measures we take to protect your personal data.',
                    ],
                    'contact' => [
                        'title' => 'Contact Information',
                        'content' => 'How to contact us about privacy matters.',
                    ],
                ],
            ],
        ]);
    })->name('privacy-policy');
    
    Route::get('/terms-of-service', function () {
        return response()->json([
            'terms' => [
                'version' => config('gdpr.terms_version', '1.0'),
                'effective_date' => config('gdpr.terms_effective_date', now()->toDateString()),
                'sections' => [
                    'acceptance' => [
                        'title' => 'Acceptance of Terms',
                        'content' => 'By using our service, you agree to these terms.',
                    ],
                    'service_description' => [
                        'title' => 'Service Description',
                        'content' => 'Description of the booking platform service.',
                    ],
                    'user_responsibilities' => [
                        'title' => 'User Responsibilities',
                        'content' => 'Your responsibilities when using our service.',
                    ],
                    'prohibited_uses' => [
                        'title' => 'Prohibited Uses',
                        'content' => 'Activities that are not allowed on our platform.',
                    ],
                    'termination' => [
                        'title' => 'Termination',
                        'content' => 'Conditions under which we may terminate your account.',
                    ],
                ],
            ],
        ]);
    })->name('terms-of-service');
    
    Route::get('/data-processing-info', function () {
        return response()->json([
            'processing_info' => [
                'data_controller' => [
                    'name' => config('app.name'),
                    'address' => config('gdpr.controller_address'),
                    'email' => config('gdpr.dpo_email'),
                    'phone' => config('gdpr.controller_phone'),
                ],
                'dpo' => [
                    'name' => config('gdpr.dpo_name'),
                    'email' => config('gdpr.dpo_email'),
                ],
                'supervisory_authority' => [
                    'name' => 'Datatilsynet (Danish Data Protection Agency)',
                    'website' => 'https://www.datatilsynet.dk',
                    'email' => 'dt@datatilsynet.dk',
                ],
                'processing_activities' => [
                    'booking_management' => [
                        'purpose' => 'Managing customer bookings and appointments',
                        'legal_basis' => 'Contract performance',
                        'data_categories' => ['Contact information', 'Booking preferences'],
                        'retention_period' => '7 years after last booking',
                    ],
                    'customer_communication' => [
                        'purpose' => 'Sending booking confirmations and reminders',
                        'legal_basis' => 'Contract performance',
                        'data_categories' => ['Contact information'],
                        'retention_period' => '3 years after last communication',
                    ],
                    'marketing' => [
                        'purpose' => 'Sending marketing communications',
                        'legal_basis' => 'Consent',
                        'data_categories' => ['Contact information', 'Preferences'],
                        'retention_period' => 'Until consent is withdrawn',
                    ],
                ],
            ],
        ]);
    })->name('data-processing-info');
});