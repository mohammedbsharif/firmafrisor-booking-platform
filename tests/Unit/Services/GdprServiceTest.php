<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\GdprService;
use App\Services\DataExportService;
use App\Services\ErasureService;
use App\Services\ConsentService;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Booking;
use App\Models\Tenant\DataSubjectRequest;
use App\Models\Tenant\ConsentRecord;
use App\Models\Tenant\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use Mockery;

class GdprServiceTest extends TestCase
{
    use RefreshDatabase;

    private GdprService $gdprService;
    private $dataExportService;
    private $erasureService;
    private $consentService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestTenant();

        $this->dataExportService = Mockery::mock(DataExportService::class);
        $this->erasureService = Mockery::mock(ErasureService::class);
        $this->consentService = Mockery::mock(ConsentService::class);

        $this->gdprService = new GdprService(
            $this->dataExportService,
            $this->erasureService,
            $this->consentService
        );

        Storage::fake('local');
    }

    /** @test */
    public function it_can_process_data_subject_access_request()
    {
        $customer = Customer::factory()->create();
        $bookings = Booking::factory()->count(3)->create(['customer_id' => $customer->id]);

        $mockExportData = [
            'customer' => $customer->toArray(),
            'bookings' => $bookings->toArray(),
            'consent_records' => [],
        ];

        $this->dataExportService
            ->shouldReceive('exportCustomerData')
            ->with($customer->id, ['json'])
            ->once()
            ->andReturn([
                'data' => $mockExportData,
                'file_path' => 'exports/customer-data.json',
                'file_size' => 1024,
            ]);

        $request = $this->gdprService->processDataSubjectAccessRequest(
            $customer->id,
            'data_access',
            ['json']
        );

        $this->assertInstanceOf(DataSubjectRequest::class, $request);
        $this->assertEquals('data_access', $request->request_type);
        $this->assertEquals('completed', $request->status);
        $this->assertNotNull($request->completed_at);

        $this->assertDatabaseHas('data_subject_requests', [
            'customer_id' => $customer->id,
            'request_type' => 'data_access',
            'status' => 'completed',
        ]);

        $this->assertAuditLogExists('gdpr.data_access_request', [
            'customer_id' => $customer->id,
        ]);
    }

    /** @test */
    public function it_can_process_data_erasure_request()
    {
        $customer = Customer::factory()->create();
        $bookings = Booking::factory()->count(2)->create(['customer_id' => $customer->id]);

        $this->erasureService
            ->shouldReceive('eraseCustomerData')
            ->with($customer->id, false) // Not force delete
            ->once()
            ->andReturn([
                'erased_tables' => ['customers', 'bookings', 'consent_records'],
                'anonymized_records' => 5,
                'deleted_records' => 0,
            ]);

        $request = $this->gdprService->processDataSubjectErasureRequest(
            $customer->id,
            'Customer requested data deletion'
        );

        $this->assertInstanceOf(DataSubjectRequest::class, $request);
        $this->assertEquals('data_erasure', $request->request_type);
        $this->assertEquals('completed', $request->status);

        $this->assertDatabaseHas('data_subject_requests', [
            'customer_id' => $customer->id,
            'request_type' => 'data_erasure',
            'status' => 'completed',
        ]);

        $this->assertAuditLogExists('gdpr.data_erasure_request', [
            'customer_id' => $customer->id,
        ]);
    }

    /** @test */
    public function it_can_process_data_portability_request()
    {
        $customer = Customer::factory()->create();

        $mockExportData = [
            'personal_data' => ['name', 'email', 'phone'],
            'booking_history' => [],
            'preferences' => [],
        ];

        $this->dataExportService
            ->shouldReceive('exportPortableData')
            ->with($customer->id, ['json', 'csv'])
            ->once()
            ->andReturn([
                'data' => $mockExportData,
                'files' => [
                    'json' => 'exports/portable-data.json',
                    'csv' => 'exports/portable-data.csv',
                ],
                'total_size' => 2048,
            ]);

        $request = $this->gdprService->processDataPortabilityRequest(
            $customer->id,
            ['json', 'csv']
        );

        $this->assertEquals('data_portability', $request->request_type);
        $this->assertEquals('completed', $request->status);

        $this->assertDatabaseHas('data_subject_requests', [
            'customer_id' => $customer->id,
            'request_type' => 'data_portability',
            'status' => 'completed',
        ]);
    }

    /** @test */
    public function it_validates_data_subject_requests()
    {
        $customer = Customer::factory()->create();

        // Create a pending request
        DataSubjectRequest::factory()->create([
            'customer_id' => $customer->id,
            'request_type' => 'data_access',
            'status' => 'pending',
        ]);

        $this->expectException(\App\Exceptions\GdprException::class);
        $this->expectExceptionMessage('Customer already has a pending request');

        $this->gdprService->processDataSubjectAccessRequest(
            $customer->id,
            'data_access',
            ['json']
        );
    }

    /** @test */
    public function it_can_record_consent_given()
    {
        $customer = Customer::factory()->create();

        $this->consentService
            ->shouldReceive('recordConsent')
            ->with($customer->id, 'marketing', 'given', 'Website form')
            ->once()
            ->andReturn(true);

        $result = $this->gdprService->recordConsent(
            $customer->id,
            'marketing',
            'given',
            'Website form'
        );

        $this->assertTrue($result);

        $this->assertAuditLogExists('gdpr.consent_given', [
            'customer_id' => $customer->id,
            'consent_type' => 'marketing',
        ]);
    }

    /** @test */
    public function it_can_record_consent_withdrawn()
    {
        $customer = Customer::factory()->create();

        $this->consentService
            ->shouldReceive('recordConsent')
            ->with($customer->id, 'marketing', 'withdrawn', 'Customer request')
            ->once()
            ->andReturn(true);

        $result = $this->gdprService->recordConsent(
            $customer->id,
            'marketing',
            'withdrawn',
            'Customer request'
        );

        $this->assertTrue($result);

        $this->assertAuditLogExists('gdpr.consent_withdrawn', [
            'customer_id' => $customer->id,
            'consent_type' => 'marketing',
        ]);
    }

    /** @test */
    public function it_can_check_data_retention_compliance()
    {
        // Create old customer with completed bookings (should be flagged for review)
        $oldCustomer = Customer::factory()->create([
            'created_at' => Carbon::now()->subYears(8),
            'last_visit' => Carbon::now()->subYears(5),
        ]);

        Booking::factory()->completed()->create([
            'customer_id' => $oldCustomer->id,
            'created_at' => Carbon::now()->subYears(5),
        ]);

        // Create recent customer (should be fine)
        $recentCustomer = Customer::factory()->create([
            'created_at' => Carbon::now()->subYear(),
            'last_visit' => Carbon::now()->subMonths(3),
        ]);

        $complianceReport = $this->gdprService->checkDataRetentionCompliance();

        $this->assertArrayHasKey('customers_for_review', $complianceReport);
        $this->assertArrayHasKey('customers_for_deletion', $complianceReport);
        $this->assertArrayHasKey('total_customers_checked', $complianceReport);

        $this->assertContains($oldCustomer->id, $complianceReport['customers_for_review']);
        $this->assertNotContains($recentCustomer->id, $complianceReport['customers_for_review']);
    }

    /** @test */
    public function it_can_anonymize_old_data()
    {
        $oldCustomer = Customer::factory()->create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john.doe@example.com',
            'phone' => '+45 12 34 56 78',
            'created_at' => Carbon::now()->subYears(8),
            'last_visit' => Carbon::now()->subYears(6),
        ]);

        $this->erasureService
            ->shouldReceive('anonymizeCustomer')
            ->with($oldCustomer->id)
            ->once()
            ->andReturn(true);

        $result = $this->gdprService->anonymizeOldCustomerData([$oldCustomer->id]);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['anonymized_count']);

        $this->assertAuditLogExists('gdpr.data_anonymized', [
            'customer_id' => $oldCustomer->id,
        ]);
    }

    /** @test */
    public function it_can_generate_privacy_report()
    {
        $customer = Customer::factory()->create();

        // Create consent records
        ConsentRecord::factory()->count(3)->create(['customer_id' => $customer->id]);

        // Create data subject requests
        DataSubjectRequest::factory()->count(2)->create(['customer_id' => $customer->id]);

        $privacyReport = $this->gdprService->generatePrivacyReport($customer->id);

        $this->assertArrayHasKey('customer_info', $privacyReport);
        $this->assertArrayHasKey('consent_history', $privacyReport);
        $this->assertArrayHasKey('data_requests', $privacyReport);
        $this->assertArrayHasKey('data_retention_status', $privacyReport);
        $this->assertArrayHasKey('marketing_preferences', $privacyReport);

        $this->assertEquals($customer->id, $privacyReport['customer_info']['id']);
        $this->assertCount(3, $privacyReport['consent_history']);
        $this->assertCount(2, $privacyReport['data_requests']);
    }

    /** @test */
    public function it_can_schedule_automatic_data_cleanup()
    {
        $this->gdprService->scheduleAutomaticDataCleanup();

        // Verify cleanup job was queued
        $this->assertDatabaseHas('jobs', [
            'queue' => 'gdpr-cleanup',
        ]);
    }

    /** @test */
    public function it_can_export_gdpr_compliance_report()
    {
        // Create test data
        Customer::factory()->count(10)->create();
        DataSubjectRequest::factory()->count(5)->create();
        ConsentRecord::factory()->count(15)->create();

        $complianceReport = $this->gdprService->exportComplianceReport();

        $this->assertArrayHasKey('report_date', $complianceReport);
        $this->assertArrayHasKey('total_customers', $complianceReport);
        $this->assertArrayHasKey('total_data_requests', $complianceReport);
        $this->assertArrayHasKey('consent_statistics', $complianceReport);
        $this->assertArrayHasKey('retention_compliance', $complianceReport);

        $this->assertEquals(10, $complianceReport['total_customers']);
        $this->assertEquals(5, $complianceReport['total_data_requests']);
    }

    /** @test */
    public function it_handles_gdpr_request_failures_gracefully()
    {
        $customer = Customer::factory()->create();

        $this->dataExportService
            ->shouldReceive('exportCustomerData')
            ->with($customer->id, ['json'])
            ->once()
            ->andThrow(new \Exception('Export failed'));

        $request = $this->gdprService->processDataSubjectAccessRequest(
            $customer->id,
            'data_access',
            ['json']
        );

        $this->assertEquals('failed', $request->status);
        $this->assertStringContainsString('Export failed', $request->failure_reason);

        $this->assertDatabaseHas('data_subject_requests', [
            'customer_id' => $customer->id,
            'status' => 'failed',
        ]);

        $this->assertAuditLogExists('gdpr.request_failed', [
            'customer_id' => $customer->id,
        ]);
    }

    /** @test */
    public function it_validates_legal_basis_for_processing()
    {
        $customer = Customer::factory()->create();

        $legalBasisCheck = $this->gdprService->validateLegalBasisForProcessing($customer->id);

        $this->assertArrayHasKey('has_valid_consent', $legalBasisCheck);
        $this->assertArrayHasKey('has_legitimate_interest', $legalBasisCheck);
        $this->assertArrayHasKey('has_contractual_necessity', $legalBasisCheck);
        $this->assertArrayHasKey('processing_allowed', $legalBasisCheck);

        // Customer with bookings should have contractual necessity
        Booking::factory()->create(['customer_id' => $customer->id]);

        $legalBasisCheck = $this->gdprService->validateLegalBasisForProcessing($customer->id);
        $this->assertTrue($legalBasisCheck['has_contractual_necessity']);
        $this->assertTrue($legalBasisCheck['processing_allowed']);
    }

    /** @test */
    public function it_can_handle_breach_notification_requirements()
    {
        $breachData = [
            'type' => 'data_breach',
            'description' => 'Unauthorized access to customer database',
            'affected_records' => 150,
            'data_categories' => ['names', 'emails', 'phone_numbers'],
            'severity' => 'high',
            'discovered_at' => now(),
        ];

        $notification = $this->gdprService->processDataBreachNotification($breachData);

        $this->assertArrayHasKey('notification_required', $notification);
        $this->assertArrayHasKey('notification_deadline', $notification);
        $this->assertArrayHasKey('authorities_to_notify', $notification);
        $this->assertArrayHasKey('customers_to_notify', $notification);

        // High severity breach should require notification
        $this->assertTrue($notification['notification_required']);
        $this->assertNotNull($notification['notification_deadline']);

        $this->assertAuditLogExists('gdpr.breach_reported', [
            'severity' => 'high',
            'affected_records' => 150,
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}