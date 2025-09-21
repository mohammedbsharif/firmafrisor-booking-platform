<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\TenantService;
use App\Models\Central\Tenant;
use App\Models\Central\Domain;
use App\Models\Central\User as CentralUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Tenancy;

class TenantServiceTest extends TestCase
{
    use RefreshDatabase;

    private TenantService $tenantService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantService = new TenantService();
    }

    /** @test */
    public function it_can_create_a_new_tenant_with_domain()
    {
        $this->switchToCentral();

        $tenantData = [
            'name' => 'Test Salon',
            'email' => 'admin@testsalon.com',
            'plan' => 'premium',
            'domain' => 'testsalon',
            'data' => [
                'business_name' => 'Test Hair Salon',
                'phone' => '+45 12 34 56 78',
                'timezone' => 'Europe/Copenhagen',
                'currency' => 'DKK',
            ],
        ];

        $tenant = $this->tenantService->createTenant($tenantData);

        $this->assertInstanceOf(Tenant::class, $tenant);
        $this->assertEquals('Test Salon', $tenant->name);
        $this->assertEquals('premium', $tenant->plan);
        $this->assertNotNull($tenant->id);

        // Check domain was created
        $this->assertDatabaseHas('domains', [
            'domain' => 'testsalon.firmafrisor.dk',
            'tenant_id' => $tenant->id,
        ]);

        // Verify tenant database was created and migrated
        $this->switchToTenant($tenant);
        $this->assertTrue(\Schema::hasTable('users'));
        $this->assertTrue(\Schema::hasTable('bookings'));
        $this->assertTrue(\Schema::hasTable('customers'));
    }

    /** @test */
    public function it_prevents_duplicate_domain_creation()
    {
        $this->switchToCentral();

        $existingTenant = Tenant::factory()->create(['id' => 'existing-salon']);
        Domain::factory()->create([
            'domain' => 'existing.firmafrisor.dk',
            'tenant_id' => $existingTenant->id,
        ]);

        $tenantData = [
            'name' => 'Another Salon',
            'email' => 'admin@anothersalon.com',
            'plan' => 'basic',
            'domain' => 'existing', // Duplicate domain
        ];

        $this->expectException(\App\Exceptions\DomainAlreadyExistsException::class);

        $this->tenantService->createTenant($tenantData);
    }

    /** @test */
    public function it_can_switch_tenant_context()
    {
        $tenant1 = $this->createTestTenant(['id' => 'tenant-1']);
        $tenant2 = $this->createTestTenant(['id' => 'tenant-2']);

        // Initially no tenant
        $this->assertFalse(tenancy()->initialized);

        // Switch to tenant 1
        $this->tenantService->switchTenant($tenant1->id);
        $this->assertTrue(tenancy()->initialized);
        $this->assertEquals($tenant1->id, tenant()->id);

        // Switch to tenant 2
        $this->tenantService->switchTenant($tenant2->id);
        $this->assertEquals($tenant2->id, tenant()->id);

        // Switch back to central
        $this->tenantService->switchToCentral();
        $this->assertFalse(tenancy()->initialized);
    }

    /** @test */
    public function it_can_resolve_tenant_by_domain()
    {
        $tenant = $this->createTestTenant();
        $domain = Domain::factory()->create([
            'domain' => 'test-salon.firmafrisor.dk',
            'tenant_id' => $tenant->id,
        ]);

        $resolvedTenant = $this->tenantService->resolveTenantByDomain('test-salon.firmafrisor.dk');

        $this->assertInstanceOf(Tenant::class, $resolvedTenant);
        $this->assertEquals($tenant->id, $resolvedTenant->id);
    }

    /** @test */
    public function it_returns_null_for_invalid_domain()
    {
        $resolvedTenant = $this->tenantService->resolveTenantByDomain('non-existent.firmafrisor.dk');

        $this->assertNull($resolvedTenant);
    }

    /** @test */
    public function it_can_update_tenant_configuration()
    {
        $tenant = $this->createTestTenant();

        $updateData = [
            'name' => 'Updated Salon Name',
            'plan' => 'enterprise',
            'data' => [
                'business_name' => 'Updated Business Name',
                'phone' => '+45 87 65 43 21',
                'features' => [
                    'online_booking' => true,
                    'analytics' => true,
                    'multi_location' => true,
                ],
            ],
        ];

        $updatedTenant = $this->tenantService->updateTenant($tenant->id, $updateData);

        $this->assertEquals('Updated Salon Name', $updatedTenant->name);
        $this->assertEquals('enterprise', $updatedTenant->plan);
        $this->assertEquals('Updated Business Name', $updatedTenant->data['business_name']);
        $this->assertTrue($updatedTenant->data['features']['multi_location']);
    }

    /** @test */
    public function it_can_pause_and_resume_tenant()
    {
        $tenant = $this->createTestTenant();

        // Pause tenant
        $pausedTenant = $this->tenantService->pauseTenant($tenant->id);
        $this->assertNotNull($pausedTenant->paused_at);

        // Resume tenant
        $resumedTenant = $this->tenantService->resumeTenant($tenant->id);
        $this->assertNull($resumedTenant->paused_at);
    }

    /** @test */
    public function it_prevents_access_to_paused_tenant()
    {
        $tenant = $this->createTestTenant();
        $this->tenantService->pauseTenant($tenant->id);

        $this->expectException(\App\Exceptions\TenantPausedException::class);

        $this->tenantService->switchTenant($tenant->id);
    }

    /** @test */
    public function it_can_delete_tenant_safely()
    {
        $tenant = $this->createTestTenant();
        $domain = Domain::factory()->create([
            'domain' => 'to-delete.firmafrisor.dk',
            'tenant_id' => $tenant->id,
        ]);

        // Switch to tenant and create some data
        $this->switchToTenant($tenant);
        \App\Models\Tenant\User::factory()->create(['email' => 'test@tenant.com']);

        // Switch back to central and delete
        $this->switchToCentral();
        $result = $this->tenantService->deleteTenant($tenant->id);

        $this->assertTrue($result);

        // Verify tenant and domain are deleted
        $this->assertDatabaseMissing('tenants', ['id' => $tenant->id]);
        $this->assertDatabaseMissing('domains', ['tenant_id' => $tenant->id]);

        // Verify tenant database is dropped
        $this->assertFalse($this->tenantDatabaseExists($tenant->id));
    }

    /** @test */
    public function it_caches_tenant_resolution()
    {
        $tenant = $this->createTestTenant();
        $domain = Domain::factory()->create([
            'domain' => 'cached.firmafrisor.dk',
            'tenant_id' => $tenant->id,
        ]);

        // Clear cache
        Cache::forget('tenant.domain.cached.firmafrisor.dk');

        // First call should hit database
        $firstCall = $this->tenantService->resolveTenantByDomain('cached.firmafrisor.dk');

        // Verify cache was set
        $cachedTenant = Cache::get('tenant.domain.cached.firmafrisor.dk');
        $this->assertNotNull($cachedTenant);
        $this->assertEquals($tenant->id, $cachedTenant['id']);

        // Second call should use cache
        $secondCall = $this->tenantService->resolveTenantByDomain('cached.firmafrisor.dk');

        $this->assertEquals($firstCall->id, $secondCall->id);
    }

    /** @test */
    public function it_validates_tenant_limits()
    {
        $tenant = $this->createTestTenant([
            'plan' => 'basic',
            'data' => [
                'limits' => [
                    'max_bookings_per_month' => 100,
                    'max_staff_members' => 5,
                    'max_locations' => 1,
                ],
            ],
        ]);

        $this->switchToTenant($tenant);

        // Test booking limit
        $bookingLimitResult = $this->tenantService->checkBookingLimit($tenant, 50);
        $this->assertTrue($bookingLimitResult['allowed']);

        $bookingLimitResult = $this->tenantService->checkBookingLimit($tenant, 150);
        $this->assertFalse($bookingLimitResult['allowed']);

        // Test staff limit
        $staffLimitResult = $this->tenantService->checkStaffLimit($tenant, 3);
        $this->assertTrue($staffLimitResult['allowed']);

        $staffLimitResult = $this->tenantService->checkStaffLimit($tenant, 10);
        $this->assertFalse($staffLimitResult['allowed']);
    }

    /** @test */
    public function it_can_get_tenant_usage_statistics()
    {
        $tenant = $this->createTestTenant();
        $this->switchToTenant($tenant);

        // Create test data
        \App\Models\Tenant\User::factory()->count(3)->create();
        \App\Models\Tenant\Customer::factory()->count(25)->create();
        \App\Models\Tenant\Booking::factory()->count(15)->create();

        $this->switchToCentral();

        $stats = $this->tenantService->getTenantUsageStats($tenant->id);

        $this->assertEquals(3, $stats['staff_count']);
        $this->assertEquals(25, $stats['customer_count']);
        $this->assertEquals(15, $stats['booking_count']);
        $this->assertArrayHasKey('storage_used', $stats);
        $this->assertArrayHasKey('last_activity', $stats);
    }

    /** @test */
    public function it_can_migrate_tenant_database()
    {
        $tenant = $this->createTestTenant();

        $result = $this->tenantService->migrateTenantDatabase($tenant->id);

        $this->assertTrue($result);

        $this->switchToTenant($tenant);

        // Verify core tables exist
        $expectedTables = [
            'users', 'customers', 'bookings', 'services',
            'locations', 'audit_logs', 'action_tokens'
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(\Schema::hasTable($table), "Table {$table} should exist");
        }
    }

    /** @test */
    public function it_handles_tenant_database_connection_errors()
    {
        $tenant = $this->createTestTenant();

        // Mock a database connection error
        DB::shouldReceive('connection')
            ->with('tenant')
            ->andThrow(new \Exception('Connection failed'));

        $this->expectException(\App\Exceptions\TenantDatabaseException::class);

        $this->tenantService->switchTenant($tenant->id);
    }

    /** @test */
    public function it_can_backup_tenant_data()
    {
        $tenant = $this->createTestTenant();
        $this->switchToTenant($tenant);

        // Create test data
        \App\Models\Tenant\Customer::factory()->count(5)->create();
        \App\Models\Tenant\Booking::factory()->count(10)->create();

        $this->switchToCentral();

        $backupPath = $this->tenantService->backupTenantData($tenant->id);

        $this->assertNotNull($backupPath);
        $this->assertFileExists($backupPath);

        // Verify backup contains expected data
        $backupContent = file_get_contents($backupPath);
        $this->assertStringContainsString('customers', $backupContent);
        $this->assertStringContainsString('bookings', $backupContent);

        // Cleanup
        unlink($backupPath);
    }

    /** @test */
    public function it_enforces_plan_restrictions()
    {
        $basicTenant = $this->createTestTenant([
            'plan' => 'basic',
            'data' => [
                'features' => [
                    'analytics' => false,
                    'multi_location' => false,
                    'custom_branding' => false,
                ],
            ],
        ]);

        $premiumTenant = $this->createTestTenant([
            'plan' => 'premium',
            'data' => [
                'features' => [
                    'analytics' => true,
                    'multi_location' => true,
                    'custom_branding' => true,
                ],
            ],
        ]);

        // Test basic plan restrictions
        $this->assertFalse($this->tenantService->hasFeature($basicTenant, 'analytics'));
        $this->assertFalse($this->tenantService->hasFeature($basicTenant, 'multi_location'));

        // Test premium plan features
        $this->assertTrue($this->tenantService->hasFeature($premiumTenant, 'analytics'));
        $this->assertTrue($this->tenantService->hasFeature($premiumTenant, 'multi_location'));
    }

    private function tenantDatabaseExists(string $tenantId): bool
    {
        try {
            DB::connection('tenant')->select('SELECT 1');
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}