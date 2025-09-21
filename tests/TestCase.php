<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Database\TenantDatabaseManager;
use Stancl\Tenancy\Features\TenantConfig;
use Stancl\Tenancy\Tenancy;
use App\Models\Central\Tenant;
use App\Models\Central\Domain;
use App\Models\Central\User as CentralUser;
use App\Services\TenantService;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication, RefreshDatabase;

    protected static bool $setUpHasRunOnce = false;
    protected ?Tenant $testTenant = null;
    protected ?CentralUser $centralUser = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!static::$setUpHasRunOnce) {
            $this->setUpOnce();
            static::$setUpHasRunOnce = true;
        }

        $this->setUpDatabase();
    }

    protected function setUpOnce(): void
    {
        // Migrate central database
        $this->artisan('migrate:fresh', [
            '--database' => 'central',
            '--seed' => false,
            '--force' => true,
        ]);

        // Clear any existing tenant data
        if (Schema::connection('central')->hasTable('tenants')) {
            Tenant::query()->delete();
        }
    }

    protected function setUpDatabase(): void
    {
        // Clear tenant context for clean state
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        // Refresh the database for each test
        $this->refreshDatabase();
    }

    protected function createTestTenant(array $attributes = []): Tenant
    {
        $defaultAttributes = [
            'id' => 'test-tenant-' . uniqid(),
            'name' => 'Test Tenant',
            'email' => 'admin@test-tenant.com',
            'plan' => 'premium',
            'data' => [
                'business_name' => 'Test Hair Salon',
                'phone' => '+1234567890',
                'timezone' => 'Europe/Copenhagen',
                'currency' => 'DKK',
                'business_hours' => [
                    'monday' => ['09:00', '17:00'],
                    'tuesday' => ['09:00', '17:00'],
                    'wednesday' => ['09:00', '17:00'],
                    'thursday' => ['09:00', '17:00'],
                    'friday' => ['09:00', '17:00'],
                    'saturday' => ['10:00', '16:00'],
                    'sunday' => ['closed', 'closed'],
                ],
                'features' => [
                    'online_booking' => true,
                    'notifications' => true,
                    'analytics' => true,
                    'multi_location' => false,
                ],
            ],
        ];

        $tenant = Tenant::create(array_merge($defaultAttributes, $attributes));

        // Create domain for tenant
        $domain = Domain::create([
            'domain' => $tenant->id . '.localhost',
            'tenant_id' => $tenant->id,
        ]);

        // Initialize tenant
        tenancy()->initialize($tenant);

        // Run tenant migrations
        $this->artisan('tenants:migrate', [
            '--tenants' => [$tenant->id],
            '--force' => true,
        ]);

        $this->testTenant = $tenant;

        return $tenant;
    }

    protected function switchToTenant(Tenant $tenant): void
    {
        tenancy()->initialize($tenant);
        $this->testTenant = $tenant;
    }

    protected function switchToCentral(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        $this->testTenant = null;
    }

    protected function createCentralUser(array $attributes = []): CentralUser
    {
        $this->switchToCentral();

        $defaultAttributes = [
            'name' => 'Central Admin',
            'email' => 'admin@firmafrisor.dk',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ];

        $this->centralUser = CentralUser::create(array_merge($defaultAttributes, $attributes));

        return $this->centralUser;
    }

    protected function actingAsCentralUser(?CentralUser $user = null): static
    {
        $this->switchToCentral();

        $user = $user ?? $this->centralUser ?? $this->createCentralUser();

        return $this->actingAs($user, 'central');
    }

    protected function actingAsTenantUser($user = null, ?Tenant $tenant = null): static
    {
        $tenant = $tenant ?? $this->testTenant ?? $this->createTestTenant();
        $this->switchToTenant($tenant);

        if (!$user) {
            $user = \App\Models\Tenant\User::factory()->create();
        }

        return $this->actingAs($user, 'tenant');
    }

    protected function seedTenantData(): void
    {
        if (!$this->testTenant) {
            $this->createTestTenant();
        }

        $this->switchToTenant($this->testTenant);

        $this->artisan('db:seed', [
            '--class' => 'TenantSeeder',
            '--force' => true,
        ]);
    }

    protected function assertDatabaseHasInTenant(string $table, array $data, ?Tenant $tenant = null): void
    {
        $originalTenant = $this->testTenant;

        if ($tenant) {
            $this->switchToTenant($tenant);
        }

        $this->assertDatabaseHas($table, $data);

        if ($originalTenant && $originalTenant->id !== ($tenant->id ?? null)) {
            $this->switchToTenant($originalTenant);
        }
    }

    protected function assertDatabaseMissingInTenant(string $table, array $data, ?Tenant $tenant = null): void
    {
        $originalTenant = $this->testTenant;

        if ($tenant) {
            $this->switchToTenant($tenant);
        }

        $this->assertDatabaseMissing($table, $data);

        if ($originalTenant && $originalTenant->id !== ($tenant->id ?? null)) {
            $this->switchToTenant($originalTenant);
        }
    }

    protected function tearDown(): void
    {
        // Clean up tenant context
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->testTenant = null;
        $this->centralUser = null;

        parent::tearDown();
    }

    /**
     * Helper method to mock external services
     */
    protected function mockExternalServices(): void
    {
        // Mock email service
        $this->app->bind(\App\Services\EmailService::class, function () {
            return \Mockery::mock(\App\Services\EmailService::class);
        });

        // Mock SMS service (when implemented)
        // $this->app->bind(\App\Services\SmsService::class, function () {
        //     return \Mockery::mock(\App\Services\SmsService::class);
        // });

        // Mock file storage for testing
        \Storage::fake('local');
        \Storage::fake('public');
    }

    /**
     * Helper method to assert audit log entries
     */
    protected function assertAuditLogExists(string $event, array $properties = []): void
    {
        $this->assertDatabaseHas('audit_logs', array_merge([
            'event' => $event,
        ], $properties));
    }

    /**
     * Helper method to assert notification was queued
     */
    protected function assertNotificationQueued(string $notificationType): void
    {
        $this->assertDatabaseHas('notification_queue', [
            'type' => $notificationType,
            'status' => 'pending',
        ]);
    }

    /**
     * Helper method to create time-based test data
     */
    protected function createTimeSlot(string $date, string $time): \Carbon\Carbon
    {
        return \Carbon\Carbon::createFromFormat('Y-m-d H:i', $date . ' ' . $time, $this->testTenant->timezone ?? 'Europe/Copenhagen');
    }
}