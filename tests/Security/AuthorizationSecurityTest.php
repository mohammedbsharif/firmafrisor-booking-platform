<?php

namespace Tests\Security;

use Tests\TestCase;
use App\Models\Tenant\User;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class AuthorizationSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected $tenant;
    protected $adminUser;
    protected $staffUser;
    protected $readOnlyUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTestTenant();

        // Create roles and permissions
        $this->createRolesAndPermissions();

        // Create users with different roles
        $this->adminUser = User::factory()->create(['role' => 'admin']);
        $this->adminUser->assignRole('admin');

        $this->staffUser = User::factory()->create(['role' => 'staff']);
        $this->staffUser->assignRole('staff');

        $this->readOnlyUser = User::factory()->create(['role' => 'viewer']);
        $this->readOnlyUser->assignRole('viewer');
    }

    /** @test */
    public function admin_users_have_full_access_to_all_resources()
    {
        $customer = Customer::factory()->create();
        $booking = Booking::factory()->create();
        $service = Service::factory()->create();

        // Admin should be able to perform all CRUD operations
        $this->actingAs($this->adminUser);

        // View resources
        $response = $this->getJson('/api/customers');
        $response->assertStatus(200);

        $response = $this->getJson('/api/bookings');
        $response->assertStatus(200);

        $response = $this->getJson('/api/services');
        $response->assertStatus(200);

        // Create resources
        $response = $this->postJson('/api/customers', [
            'name' => 'New Customer',
            'email' => 'new@example.com',
            'phone' => '+45 12 34 56 78',
        ]);
        $response->assertStatus(201);

        // Update resources
        $response = $this->putJson("/api/customers/{$customer->id}", [
            'name' => 'Updated Customer',
            'email' => $customer->email,
            'phone' => $customer->phone,
        ]);
        $response->assertStatus(200);

        // Delete resources
        $response = $this->deleteJson("/api/customers/{$customer->id}");
        $response->assertStatus(204);
    }

    /** @test */
    public function staff_users_have_limited_access_to_resources()
    {
        $customer = Customer::factory()->create();
        $booking = Booking::factory()->create();
        $service = Service::factory()->create();

        $this->actingAs($this->staffUser);

        // Staff can view customers and bookings
        $response = $this->getJson('/api/customers');
        $response->assertStatus(200);

        $response = $this->getJson('/api/bookings');
        $response->assertStatus(200);

        // Staff can create customers and bookings
        $response = $this->postJson('/api/customers', [
            'name' => 'New Customer',
            'email' => 'new@example.com',
            'phone' => '+45 12 34 56 78',
        ]);
        $response->assertStatus(201);

        // Staff can update bookings
        $response = $this->putJson("/api/bookings/{$booking->id}", [
            'status' => 'confirmed',
        ]);
        $response->assertStatus(200);

        // Staff cannot delete customers
        $response = $this->deleteJson("/api/customers/{$customer->id}");
        $response->assertStatus(403);

        // Staff cannot manage services
        $response = $this->postJson('/api/services', [
            'name' => 'New Service',
            'duration_minutes' => 60,
            'price' => 500,
        ]);
        $response->assertStatus(403);

        $response = $this->deleteJson("/api/services/{$service->id}");
        $response->assertStatus(403);
    }

    /** @test */
    public function viewer_users_have_read_only_access()
    {
        $customer = Customer::factory()->create();
        $booking = Booking::factory()->create();
        $service = Service::factory()->create();

        $this->actingAs($this->readOnlyUser);

        // Viewer can read resources
        $response = $this->getJson('/api/customers');
        $response->assertStatus(200);

        $response = $this->getJson('/api/bookings');
        $response->assertStatus(200);

        $response = $this->getJson('/api/services');
        $response->assertStatus(200);

        // Viewer cannot create resources
        $response = $this->postJson('/api/customers', [
            'name' => 'New Customer',
            'email' => 'new@example.com',
            'phone' => '+45 12 34 56 78',
        ]);
        $response->assertStatus(403);

        // Viewer cannot update resources
        $response = $this->putJson("/api/customers/{$customer->id}", [
            'name' => 'Updated Customer',
        ]);
        $response->assertStatus(403);

        // Viewer cannot delete resources
        $response = $this->deleteJson("/api/customers/{$customer->id}");
        $response->assertStatus(403);
    }

    /** @test */
    public function users_can_only_access_their_own_profile()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        // User 1 can access their own profile
        $this->actingAs($user1);
        $response = $this->getJson("/api/users/{$user1->id}");
        $response->assertStatus(200);

        // User 1 cannot access User 2's profile
        $response = $this->getJson("/api/users/{$user2->id}");
        $response->assertStatus(403);

        // User 1 can update their own profile
        $response = $this->putJson("/api/users/{$user1->id}", [
            'name' => 'Updated Name',
        ]);
        $response->assertStatus(200);

        // User 1 cannot update User 2's profile
        $response = $this->putJson("/api/users/{$user2->id}", [
            'name' => 'Hacked Name',
        ]);
        $response->assertStatus(403);
    }

    /** @test */
    public function staff_can_only_access_their_assigned_bookings()
    {
        $staff1 = User::factory()->staff()->create();
        $staff2 = User::factory()->staff()->create();

        $booking1 = Booking::factory()->create(['assigned_staff_id' => $staff1->id]);
        $booking2 = Booking::factory()->create(['assigned_staff_id' => $staff2->id]);
        $unassignedBooking = Booking::factory()->create(['assigned_staff_id' => null]);

        // Staff 1 can access their assigned booking
        $this->actingAs($staff1);
        $response = $this->getJson("/api/bookings/{$booking1->id}");
        $response->assertStatus(200);

        // Staff 1 cannot access Staff 2's booking
        $response = $this->getJson("/api/bookings/{$booking2->id}");
        $response->assertStatus(403);

        // Staff 1 can access unassigned bookings (to potentially take them)
        $response = $this->getJson("/api/bookings/{$unassignedBooking->id}");
        $response->assertStatus(200);
    }

    /** @test */
    public function unauthorized_access_attempts_are_logged()
    {
        $customer = Customer::factory()->create();

        // Attempt unauthorized access
        $this->actingAs($this->readOnlyUser);
        $response = $this->deleteJson("/api/customers/{$customer->id}");
        $response->assertStatus(403);

        // Verify security event was logged
        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->readOnlyUser->id,
            'event_type' => 'unauthorized_access_attempt',
            'severity' => 'medium',
        ]);
    }

    /** @test */
    public function api_endpoints_require_authentication()
    {
        $protectedEndpoints = [
            'GET /api/customers',
            'POST /api/customers',
            'GET /api/bookings',
            'POST /api/bookings',
            'GET /api/services',
            'POST /api/services',
            'GET /api/users',
            'POST /api/users',
        ];

        foreach ($protectedEndpoints as $endpoint) {
            [$method, $url] = explode(' ', $endpoint);

            $response = $this->json($method, $url);
            $response->assertStatus(401);
        }
    }

    /** @test */
    public function sensitive_endpoints_require_elevated_permissions()
    {
        $service = Service::factory()->create();

        // Regular staff cannot access admin endpoints
        $this->actingAs($this->staffUser);

        $response = $this->getJson('/api/admin/settings');
        $response->assertStatus(403);

        $response = $this->getJson('/api/admin/users');
        $response->assertStatus(403);

        $response = $this->postJson('/api/admin/users', [
            'name' => 'New Admin',
            'email' => 'admin@example.com',
            'role' => 'admin',
        ]);
        $response->assertStatus(403);

        // Only admin can access these endpoints
        $this->actingAs($this->adminUser);

        $response = $this->getJson('/api/admin/settings');
        $response->assertStatus(200);

        $response = $this->getJson('/api/admin/users');
        $response->assertStatus(200);
    }

    /** @test */
    public function role_escalation_attempts_are_prevented()
    {
        // Staff user tries to give themselves admin role
        $this->actingAs($this->staffUser);

        $response = $this->putJson("/api/users/{$this->staffUser->id}", [
            'role' => 'admin',
        ]);

        $response->assertStatus(403);

        // Verify role didn't change
        $this->staffUser->refresh();
        $this->assertNotEquals('admin', $this->staffUser->role);
        $this->assertFalse($this->staffUser->hasRole('admin'));
    }

    /** @test */
    public function direct_object_reference_attacks_are_prevented()
    {
        $customer1 = Customer::factory()->create();
        $customer2 = Customer::factory()->create();

        // Create booking for customer 1
        $booking = Booking::factory()->create(['customer_id' => $customer1->id]);

        $this->actingAs($this->staffUser);

        // Try to access booking with wrong customer ID in URL
        $response = $this->getJson("/api/customers/{$customer2->id}/bookings/{$booking->id}");
        $response->assertStatus(403);

        // Correct access should work
        $response = $this->getJson("/api/customers/{$customer1->id}/bookings/{$booking->id}");
        $response->assertStatus(200);
    }

    /** @test */
    public function mass_assignment_vulnerabilities_are_prevented()
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->staffUser);

        // Try to mass assign protected fields
        $response = $this->putJson("/api/customers/{$customer->id}", [
            'name' => 'Updated Name',
            'id' => 999999, // Try to change ID
            'created_at' => '2020-01-01', // Try to change timestamp
            'total_spent' => 50000, // Try to change calculated field
        ]);

        $response->assertStatus(200);

        // Verify only allowed fields were updated
        $customer->refresh();
        $this->assertEquals('Updated Name', $customer->name);
        $this->assertNotEquals(999999, $customer->id);
        $this->assertNotEquals('2020-01-01', $customer->created_at->format('Y-m-d'));
    }

    /** @test */
    public function file_upload_security_is_enforced()
    {
        $this->actingAs($this->adminUser);

        // Try to upload malicious file
        $maliciousFile = \Illuminate\Http\UploadedFile::fake()->create(
            'malicious.php',
            100,
            'application/x-php'
        );

        $response = $this->postJson('/api/uploads', [
            'file' => $maliciousFile,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('file');

        // Valid image upload should work
        $validImage = \Illuminate\Http\UploadedFile::fake()->image('profile.jpg');

        $response = $this->postJson('/api/uploads', [
            'file' => $validImage,
        ]);

        $response->assertStatus(200);
    }

    /** @test */
    public function sql_injection_protection_is_active()
    {
        $this->actingAs($this->adminUser);

        // Try SQL injection in search parameter
        $maliciousQuery = "'; DROP TABLE customers; --";

        $response = $this->getJson("/api/customers?search=" . urlencode($maliciousQuery));

        // Should not return 500 error (which would indicate SQL error)
        $response->assertStatus(200);

        // Verify customers table still exists
        $this->assertDatabaseHas('customers', []);
    }

    /** @test */
    public function xss_protection_is_implemented()
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->staffUser);

        // Try to inject XSS payload
        $xssPayload = '<script>alert("XSS")</script>';

        $response = $this->putJson("/api/customers/{$customer->id}", [
            'name' => $xssPayload,
            'notes' => $xssPayload,
        ]);

        $response->assertStatus(200);

        // Verify data was escaped/sanitized
        $customer->refresh();
        $this->assertStringNotContainsString('<script>', $customer->name);
        $this->assertStringNotContainsString('<script>', $customer->notes);
    }

    /** @test */
    public function csrf_protection_is_enforced_on_state_changing_operations()
    {
        $customer = Customer::factory()->create();

        // POST without CSRF token should fail
        $response = $this->postJson('/api/customers', [
            'name' => 'Test Customer',
            'email' => 'test@example.com',
        ]);

        $response->assertStatus(419); // CSRF token mismatch

        // PUT without CSRF token should fail
        $response = $this->putJson("/api/customers/{$customer->id}", [
            'name' => 'Updated Name',
        ]);

        $response->assertStatus(419);

        // DELETE without CSRF token should fail
        $response = $this->deleteJson("/api/customers/{$customer->id}");
        $response->assertStatus(419);
    }

    /** @test */
    public function rate_limiting_is_enforced_on_api_endpoints()
    {
        $this->actingAs($this->staffUser);

        // Make many requests rapidly
        for ($i = 0; $i < 61; $i++) {
            $response = $this->getJson('/api/customers');
            if ($i < 60) {
                $response->assertStatus(200);
            } else {
                $response->assertStatus(429); // Too many requests
            }
        }
    }

    /** @test */
    public function session_security_headers_are_present()
    {
        $this->actingAs($this->adminUser);

        $response = $this->getJson('/api/customers');

        // Verify security headers
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    protected function createRolesAndPermissions()
    {
        // Create permissions
        $permissions = [
            'view_customers',
            'create_customers',
            'update_customers',
            'delete_customers',
            'view_bookings',
            'create_bookings',
            'update_bookings',
            'delete_bookings',
            'view_services',
            'create_services',
            'update_services',
            'delete_services',
            'view_users',
            'create_users',
            'update_users',
            'delete_users',
            'access_admin_panel',
            'manage_settings',
        ];

        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission, 'guard_name' => 'tenant']);
        }

        // Create admin role with all permissions
        $adminRole = Role::create(['name' => 'admin', 'guard_name' => 'tenant']);
        $adminRole->givePermissionTo(Permission::all());

        // Create staff role with limited permissions
        $staffRole = Role::create(['name' => 'staff', 'guard_name' => 'tenant']);
        $staffRole->givePermissionTo([
            'view_customers',
            'create_customers',
            'update_customers',
            'view_bookings',
            'create_bookings',
            'update_bookings',
            'view_services',
        ]);

        // Create viewer role with read-only permissions
        $viewerRole = Role::create(['name' => 'viewer', 'guard_name' => 'tenant']);
        $viewerRole->givePermissionTo([
            'view_customers',
            'view_bookings',
            'view_services',
        ]);
    }
}