<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TenantController extends Controller
{
    /**
     * Show the tenant creation form
     */
    public function showCreate()
    {
        return view('central.tenant.create');
    }

    /**
     * Store a new tenant
     */
    public function store(Request $request)
    {
        $request->validate([
            'salon_name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:tenants,slug|regex:/^[a-z0-9-]+$/',
            'owner_name' => 'required|string|max:255',
            'email' => 'required|email|unique:tenants,email',
            'phone' => 'required|string|max:20',
            'city' => 'required|string|max:100',
            'address' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:1000',
            'password' => 'required|string|min:8|confirmed',
            'accept_terms' => 'required|accepted',
        ]);

        DB::beginTransaction();

        try {
            // Create the tenant record
            $tenant = Tenant::create([
                'id' => Str::uuid(),
                'slug' => $request->slug,
                'name' => $request->salon_name,
                'email' => $request->email,
                'phone' => $request->phone,
                'city' => $request->city,
                'address' => $request->address,
                'description' => $request->description,
                'owner_name' => $request->owner_name,
                'password' => Hash::make($request->password),
                'status' => 'trial',
                'trial_ends_at' => now()->addDays(30),
                'data' => [
                    'settings' => [
                        'timezone' => 'Europe/Copenhagen',
                        'currency' => 'DKK',
                        'language' => 'da',
                        'booking_window_days' => 60,
                        'cancellation_hours' => 24,
                    ],
                    'branding' => [
                        'primary_color' => '#667eea',
                        'secondary_color' => '#764ba2',
                        'logo_url' => null,
                    ],
                    'notifications' => [
                        'booking_confirmations' => true,
                        'booking_reminders' => true,
                        'cancellation_notifications' => true,
                    ],
                ],
            ]);

            // TODO: Create tenant database and setup initial data
            // This would typically involve:
            // 1. Creating tenant-specific database tables
            // 2. Setting up default services
            // 3. Creating admin user
            // 4. Sending welcome email

            DB::commit();

            return redirect()->route('tenant.setup', $tenant->id)
                ->with('success', 'Salon registered successfully! Complete your setup below.');

        } catch (\Exception $e) {
            DB::rollback();

            return back()
                ->withInput()
                ->withErrors(['error' => 'Registration failed. Please try again.']);
        }
    }

    /**
     * Show tenant setup page
     */
    public function showSetup(Tenant $tenant)
    {
        return view('central.tenant.setup', compact('tenant'));
    }

    /**
     * Complete tenant setup
     */
    public function completeSetup(Request $request, Tenant $tenant)
    {
        $request->validate([
            'services' => 'required|array|min:1',
            'services.*.name' => 'required|string|max:255',
            'services.*.price' => 'required|numeric|min:0',
            'services.*.duration' => 'required|integer|min:15',
            'working_hours' => 'required|array',
        ]);

        // TODO: Setup tenant-specific data
        // This would involve creating services, working hours, etc.

        $tenant->update([
            'status' => 'active',
            'setup_completed_at' => now(),
        ]);

        return redirect()->route('home')
            ->with('success', 'Setup completed! Your salon is now live at: ' . $tenant->slug . '.firmafrisor.dk');
    }
}