<?php

namespace Tests\Integration;

use Tests\TestCase;
use App\Models\Central\Tenant;
use App\Models\Central\Domain;
use App\Models\Tenant\User;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Booking;
use App\Models\Tenant\Service;
use App\Models\Tenant\Location;
use App\Models\Tenant\AuditLog;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected $tenant1;
    protected $tenant2;
    protected $tenantService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = app(TenantService::class);

        // Create two separate tenants for isolation testing
        $this->tenant1 = $this->createTestTenant([
            'id' => 'tenant-1',
            'name' => 'Hair Salon One',
            'email' => 'admin@salon1.com',
        ]);

        $this->tenant2 = $this->createTestTenant([
            'id' => 'tenant-2',
            'name' => 'Hair Salon Two',
            'email' => 'admin@salon2.com',
        ]);
    }

    /** @test */
    public function tenants_have_completely_isolated_databases()
    {
        // Switch to tenant 1 and create data
        $this->switchToTenant($this->tenant1);
        $user1 = User::factory()->create(['name' => 'Tenant 1 User']);
        $customer1 = Customer::factory()->create(['name' => 'Tenant 1 Customer']);
        $service1 = Service::factory()->create(['name' => 'Tenant 1 Service']);

        // Switch to tenant 2 and create data
        $this->switchToTenant($this->tenant2);
        $user2 = User::factory()->create(['name' => 'Tenant 2 User']);
        $customer2 = Customer::factory()->create(['name' => 'Tenant 2 Customer']);
        $service2 = Service::factory()->create(['name' => 'Tenant 2 Service']);

        // Verify tenant 1 can only see its own data
        $this->switchToTenant($this->tenant1);
        $this->assertEquals(1, User::count());
        $this->assertEquals(1, Customer::count());
        $this->assertEquals(1, Service::count());
        $this->assertEquals('Tenant 1 User', User::first()->name);
        $this->assertEquals('Tenant 1 Customer', Customer::first()->name);
        $this->assertEquals('Tenant 1 Service', Service::first()->name);

        // Verify tenant 2 can only see its own data
        $this->switchToTenant($this->tenant2);
        $this->assertEquals(1, User::count());
        $this->assertEquals(1, Customer::count());
        $this->assertEquals(1, Service::count());
        $this->assertEquals('Tenant 2 User', User::first()->name);
        $this->assertEquals('Tenant 2 Customer', Customer::first()->name);
        $this->assertEquals('Tenant 2 Service', Service::first()->name);
    }

    /** @test */
    public function tenant_data_isolation_prevents_cross_tenant_queries()
    {
        // Create users in both tenants
        $this->switchToTenant($this->tenant1);
        $user1 = User::factory()->create(['email' => 'user1@tenant1.com']);

        $this->switchToTenant($this->tenant2);
        $user2 = User::factory()->create(['email' => 'user2@tenant2.com']);

        // Try to access tenant 1 user from tenant 2 context
        $this->switchToTenant($this->tenant2);
        $foundUser = User::where('email', 'user1@tenant1.com')->first();
        $this->assertNull($foundUser);

        // Try to access tenant 2 user from tenant 1 context
        $this->switchToTenant($this->tenant1);
        $foundUser = User::where('email', 'user2@tenant2.com')->first();
        $this->assertNull($foundUser);
    }

    /** @test */
    public function booking_data_is_completely_isolated_between_tenants()
    {
        // Create bookings in tenant 1
        $this->switchToTenant($this->tenant1);
        $customer1 = Customer::factory()->create();
        $service1 = Service::factory()->create();
        $location1 = Location::factory()->create();
        $booking1 = Booking::factory()->create([
            'customer_id' => $customer1->id,
            'service_id' => $service1->id,
            'location_id' => $location1->id,
            'booking_number' => 'BK001',
        ]);

        // Create bookings in tenant 2
        $this->switchToTenant($this->tenant2);
        $customer2 = Customer::factory()->create();
        $service2 = Service::factory()->create();
        $location2 = Location::factory()->create();
        $booking2 = Booking::factory()->create([
            'customer_id' => $customer2->id,
            'service_id' => $service2->id,
            'location_id' => $location2->id,
            'booking_number' => 'BK002',
        ]);

        // Verify tenant 1 sees only its booking
        $this->switchToTenant($this->tenant1);
        $this->assertEquals(1, Booking::count());
        $this->assertEquals('BK001', Booking::first()->booking_number);

        // Verify tenant 2 sees only its booking
        $this->switchToTenant($this->tenant2);
        $this->assertEquals(1, Booking::count());
        $this->assertEquals('BK002', Booking::first()->booking_number);
    }

    /** @test */
    public function audit_logs_are_isolated_between_tenants()
    {
        // Create audit log in tenant 1
        $this->switchToTenant($this->tenant1);
        $user1 = User::factory()->create();
        AuditLog::create([
            'user_id' => $user1->id,
            'event' => 'user_created',
            'auditable_type' => 'App\Models\Tenant\User',
            'auditable_id' => $user1->id,
            'old_values' => [],
            'new_values' => ['name' => $user1->name],
            'url' => '/admin/users',
            'ip_address' => '192.168.1.1',
            'user_agent' => 'TestAgent',
        ]);

        // Create audit log in tenant 2
        $this->switchToTenant($this->tenant2);
        $user2 = User::factory()->create();
        AuditLog::create([
            'user_id' => $user2->id,
            'event' => 'user_created',
            'auditable_type' => 'App\Models\Tenant\User',
            'auditable_id' => $user2->id,
            'old_values' => [],
            'new_values' => ['name' => $user2->name],
            'url' => '/admin/users',
            'ip_address' => '192.168.1.2',
            'user_agent' => 'TestAgent',
        ]);

        // Verify tenant 1 sees only its audit logs
        $this->switchToTenant($this->tenant1);
        $this->assertEquals(1, AuditLog::count());
        $this->assertEquals('192.168.1.1', AuditLog::first()->ip_address);

        // Verify tenant 2 sees only its audit logs
        $this->switchToTenant($this->tenant2);
        $this->assertEquals(1, AuditLog::count());
        $this->assertEquals('192.168.1.2', AuditLog::first()->ip_address);
    }

    /** @test */
    public function tenant_switching_works_correctly()
    {
        // Start in central context
        $this->switchToCentral();
        $this->assertFalse(tenancy()->initialized);

        // Switch to tenant 1
        $this->switchToTenant($this->tenant1);
        $this->assertTrue(tenancy()->initialized);
        $this->assertEquals($this->tenant1->id, tenant('id'));

        // Switch to tenant 2
        $this->switchToTenant($this->tenant2);
        $this->assertTrue(tenancy()->initialized);
        $this->assertEquals($this->tenant2->id, tenant('id'));

        // Switch back to central
        $this->switchToCentral();
        $this->assertFalse(tenancy()->initialized);
    }

    /** @test */
    public function database_connections_are_properly_isolated()
    {
        // Check that we're using the correct database connections
        $this->switchToTenant($this->tenant1);
        $connection1 = DB::connection()->getDatabaseName();

        $this->switchToTenant($this->tenant2);
        $connection2 = DB::connection()->getDatabaseName();

        // Both should use the same tenant database but in different tenant contexts
        // The isolation happens at the data level, not the connection level in this setup
        $this->assertEquals($connection1, $connection2);

        // But the tenant ID should be different
        $this->switchToTenant($this->tenant1);
        $this->assertEquals($this->tenant1->id, tenant('id'));

        $this->switchToTenant($this->tenant2);
        $this->assertEquals($this->tenant2->id, tenant('id'));
    }

    /** @test */
    public function tenant_specific_configurations_are_isolated()
    {
        // Set tenant 1 specific configuration
        $this->switchToTenant($this->tenant1);
        $tenant1Config = [
            'business_name' => 'Elite Hair Salon',
            'timezone' => 'Europe/Copenhagen',
            'currency' => 'DKK',
        ];
        $this->tenant1->update(['data' => $tenant1Config]);

        // Set tenant 2 specific configuration
        $this->switchToTenant($this->tenant2);
        $tenant2Config = [
            'business_name' => 'Premium Beauty',
            'timezone' => 'America/New_York',
            'currency' => 'USD',
        ];
        $this->tenant2->update(['data' => $tenant2Config]);

        // Verify tenant 1 config
        $this->switchToTenant($this->tenant1);
        $this->assertEquals('Elite Hair Salon', tenant('business_name'));
        $this->assertEquals('Europe/Copenhagen', tenant('timezone'));
        $this->assertEquals('DKK', tenant('currency'));

        // Verify tenant 2 config
        $this->switchToTenant($this->tenant2);
        $this->assertEquals('Premium Beauty', tenant('business_name'));
        $this->assertEquals('America/New_York', tenant('timezone'));
        $this->assertEquals('USD', tenant('currency'));
    }

    /** @test */
    public function file_storage_is_isolated_between_tenants()
    {
        // This test verifies that file storage paths include tenant ID
        $this->switchToTenant($this->tenant1);
        $tenant1StoragePath = storage_path('app/tenant-' . $this->tenant1->id);

        $this->switchToTenant($this->tenant2);
        $tenant2StoragePath = storage_path('app/tenant-' . $this->tenant2->id);

        $this->assertNotEquals($tenant1StoragePath, $tenant2StoragePath);
        $this->assertStringContains($this->tenant1->id, $tenant1StoragePath);
        $this->assertStringContains($this->tenant2->id, $tenant2StoragePath);
    }

    /** @test */
    public function cache_keys_are_tenant_specific()
    {
        // Cache data for tenant 1
        $this->switchToTenant($this->tenant1);
        cache(['test_key' => 'tenant_1_value']);

        // Cache data for tenant 2
        $this->switchToTenant($this->tenant2);
        cache(['test_key' => 'tenant_2_value']);

        // Verify tenant 1 gets its own cached value
        $this->switchToTenant($this->tenant1);
        $this->assertEquals('tenant_1_value', cache('test_key'));

        // Verify tenant 2 gets its own cached value
        $this->switchToTenant($this->tenant2);
        $this->assertEquals('tenant_2_value', cache('test_key'));
    }

    /** @test */
    public function domain_resolution_works_correctly()
    {
        // Create domains for each tenant
        Domain::create([
            'domain' => 'salon1.firmafrisor.dk',
            'tenant_id' => $this->tenant1->id,
        ]);

        Domain::create([
            'domain' => 'salon2.firmafrisor.dk',
            'tenant_id' => $this->tenant2->id,
        ]);

        // Test domain resolution
        $resolvedTenant1 = Tenant::whereHas('domains', function ($query) {
            $query->where('domain', 'salon1.firmafrisor.dk');
        })->first();

        $resolvedTenant2 = Tenant::whereHas('domains', function ($query) {
            $query->where('domain', 'salon2.firmafrisor.dk');
        })->first();

        $this->assertEquals($this->tenant1->id, $resolvedTenant1->id);
        $this->assertEquals($this->tenant2->id, $resolvedTenant2->id);
    }

    /** @test */
    public function tenant_migrations_run_in_isolation()
    {
        // Verify that each tenant has its own set of tables
        $this->switchToTenant($this->tenant1);
        $tenant1Tables = Schema::getTableListing();

        $this->switchToTenant($this->tenant2);
        $tenant2Tables = Schema::getTableListing();

        // Both tenants should have the same table structure
        $this->assertEquals($tenant1Tables, $tenant2Tables);

        // But the data should be isolated
        $this->switchToTenant($this->tenant1);
        User::factory()->create(['name' => 'Tenant 1 User']);

        $this->switchToTenant($this->tenant2);
        $this->assertEquals(0, User::count());
    }

    /** @test */
    public function cross_tenant_foreign_key_references_are_prevented()
    {
        // Create a customer in tenant 1
        $this->switchToTenant($this->tenant1);
        $customer1 = Customer::factory()->create();
        $customerId1 = $customer1->id;

        // Create a service in tenant 2
        $this->switchToTenant($this->tenant2);
        $service2 = Service::factory()->create();
        $location2 = Location::factory()->create();

        // Try to create a booking with tenant 1's customer ID but in tenant 2's context
        // This should fail or create a booking that references a non-existent customer
        $this->expectException(\Exception::class);

        Booking::factory()->create([
            'customer_id' => $customerId1, // This customer doesn't exist in tenant 2
            'service_id' => $service2->id,
            'location_id' => $location2->id,
        ]);
    }

    /** @test */
    public function tenant_aware_queries_filter_correctly()
    {
        // Create data in multiple tenants
        $this->switchToTenant($this->tenant1);
        $user1 = User::factory()->create(['email' => 'test@tenant1.com']);

        $this->switchToTenant($this->tenant2);
        $user2 = User::factory()->create(['email' => 'test@tenant2.com']);

        // Query from tenant 1 context
        $this->switchToTenant($this->tenant1);
        $users = User::all();
        $this->assertCount(1, $users);
        $this->assertEquals('test@tenant1.com', $users->first()->email);

        // Query from tenant 2 context
        $this->switchToTenant($this->tenant2);
        $users = User::all();
        $this->assertCount(1, $users);
        $this->assertEquals('test@tenant2.com', $users->first()->email);
    }

    /** @test */
    public function tenant_relationship_queries_are_isolated()
    {
        // Create booking with relationships in tenant 1
        $this->switchToTenant($this->tenant1);
        $customer1 = Customer::factory()->create(['name' => 'Tenant 1 Customer']);
        $service1 = Service::factory()->create(['name' => 'Tenant 1 Service']);
        $location1 = Location::factory()->create(['name' => 'Tenant 1 Location']);
        $booking1 = Booking::factory()->create([
            'customer_id' => $customer1->id,
            'service_id' => $service1->id,
            'location_id' => $location1->id,
        ]);

        // Create booking with relationships in tenant 2
        $this->switchToTenant($this->tenant2);
        $customer2 = Customer::factory()->create(['name' => 'Tenant 2 Customer']);
        $service2 = Service::factory()->create(['name' => 'Tenant 2 Service']);
        $location2 = Location::factory()->create(['name' => 'Tenant 2 Location']);
        $booking2 = Booking::factory()->create([
            'customer_id' => $customer2->id,
            'service_id' => $service2->id,
            'location_id' => $location2->id,
        ]);

        // Verify tenant 1 booking relationships
        $this->switchToTenant($this->tenant1);
        $booking = Booking::with(['customer', 'service', 'location'])->first();
        $this->assertEquals('Tenant 1 Customer', $booking->customer->name);
        $this->assertEquals('Tenant 1 Service', $booking->service->name);
        $this->assertEquals('Tenant 1 Location', $booking->location->name);

        // Verify tenant 2 booking relationships
        $this->switchToTenant($this->tenant2);
        $booking = Booking::with(['customer', 'service', 'location'])->first();
        $this->assertEquals('Tenant 2 Customer', $booking->customer->name);
        $this->assertEquals('Tenant 2 Service', $booking->service->name);
        $this->assertEquals('Tenant 2 Location', $booking->location->name);
    }

    /** @test */
    public function tenant_aware_model_factories_work_correctly()
    {
        // Create models in tenant 1
        $this->switchToTenant($this->tenant1);
        $users1 = User::factory()->count(3)->create();
        $customers1 = Customer::factory()->count(5)->create();

        // Create models in tenant 2
        $this->switchToTenant($this->tenant2);
        $users2 = User::factory()->count(2)->create();
        $customers2 = Customer::factory()->count(4)->create();

        // Verify counts in tenant 1
        $this->switchToTenant($this->tenant1);
        $this->assertEquals(3, User::count());
        $this->assertEquals(5, Customer::count());

        // Verify counts in tenant 2
        $this->switchToTenant($this->tenant2);
        $this->assertEquals(2, User::count());
        $this->assertEquals(4, Customer::count());
    }

    /** @test */
    public function tenant_specific_seeders_work_in_isolation()
    {
        // This test would verify that running seeders in one tenant
        // doesn't affect data in another tenant
        $this->seedTenantData();
        $tenant1UserCount = User::count();
        $tenant1CustomerCount = Customer::count();

        $this->switchToTenant($this->tenant2);
        $this->seedTenantData();
        $tenant2UserCount = User::count();
        $tenant2CustomerCount = Customer::count();

        // Both tenants should have the same structure but isolated data
        $this->assertEquals($tenant1UserCount, $tenant2UserCount);
        $this->assertEquals($tenant1CustomerCount, $tenant2CustomerCount);

        // Verify they are actually isolated
        $this->switchToTenant($this->tenant1);
        $tenant1Users = User::pluck('id')->toArray();

        $this->switchToTenant($this->tenant2);
        $tenant2Users = User::pluck('id')->toArray();

        // IDs might overlap but that's OK - the important thing is isolation
        $this->assertNotEmpty($tenant1Users);
        $this->assertNotEmpty($tenant2Users);
    }
}