<?php

namespace Tests\Integration;

use Tests\TestCase;
use App\Services\GdprService;
use App\Services\DataExportService;
use App\Services\ErasureService;
use App\Services\ConsentService;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Booking;
use App\Models\Tenant\User;
use App\Models\Tenant\DataSubjectRequest;
use App\Models\Tenant\ConsentRecord;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\EmailLog;
use App\Models\Tenant\ActionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class GdprComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected GdprService $gdprService;
    protected DataExportService $dataExportService;
    protected ErasureService $erasureService;
    protected ConsentService $consentService;
    protected $tenant;
    protected $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTestTenant();

        $this->gdprService = app(GdprService::class);
        $this->dataExportService = app(DataExportService::class);
        $this->erasureService = app(ErasureService::class);
        $this->consentService = app(ConsentService::class);

        // Create test customer with personal data
        $this->customer = Customer::factory()->create([
            'name' => 'John Doe',
            'email' => 'john.doe@example.com',
            'phone' => '+45 12 34 56 78',
            'address' => 'Test Street 123, 1234 Test City',
            'notes' => 'VIP customer with allergies to certain products',
            'date_of_birth' => '1985-05-15',
        ]);

        Storage::fake('local');
    }

    /** @test */
    public function it_can_export_all_customer_data_in_structured_format()
    {
        // Create related data for the customer
        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'customer_notes' => 'Please use hypoallergenic products',
            'start_time' => now()->addDays(1),
        ]);

        $auditLog = AuditLog::create([
            'user_id' => null,
            'event' => 'customer_updated',
            'auditable_type' => 'App\Models\Tenant\Customer',
            'auditable_id' => $this->customer->id,
            'old_values' => ['name' => 'Old Name'],
            'new_values' => ['name' => 'John Doe'],
            'url' => '/customers/update',
            'ip_address' => '192.168.1.1',
            'user_agent' => 'Test Browser',
        ]);

        $emailLog = EmailLog::create([
            'email' => $this->customer->email,
            'type' => 'booking_confirmation',
            'subject' => 'Your booking is confirmed',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        // Request data export
        $exportData = $this->dataExportService->exportCustomerData($this->customer->id);

        // Verify all data categories are included
        $this->assertArrayHasKey('personal_information', $exportData);
        $this->assertArrayHasKey('bookings', $exportData);
        $this->assertArrayHasKey('communications', $exportData);
        $this->assertArrayHasKey('audit_trail', $exportData);
        $this->assertArrayHasKey('consents', $exportData);

        // Verify personal information
        $personalInfo = $exportData['personal_information'];
        $this->assertEquals('John Doe', $personalInfo['name']);
        $this->assertEquals('john.doe@example.com', $personalInfo['email']);
        $this->assertEquals('+45 12 34 56 78', $personalInfo['phone']);
        $this->assertEquals('Test Street 123, 1234 Test City', $personalInfo['address']);

        // Verify bookings are included
        $this->assertNotEmpty($exportData['bookings']);
        $this->assertArrayHasKey('customer_notes', $exportData['bookings'][0]);

        // Verify communications are included
        $this->assertNotEmpty($exportData['communications']);
        $this->assertEquals('booking_confirmation', $exportData['communications'][0]['type']);

        // Verify audit trail is included
        $this->assertNotEmpty($exportData['audit_trail']);
        $this->assertEquals('customer_updated', $exportData['audit_trail'][0]['event']);
    }

    /** @test */
    public function it_can_generate_downloadable_export_file()
    {
        // Create some data for export
        Booking::factory()->create(['customer_id' => $this->customer->id]);

        // Generate export file
        $filePath = $this->dataExportService->generateExportFile($this->customer->id);

        // Verify file was created
        $this->assertNotNull($filePath);
        Storage::disk('local')->assertExists($filePath);

        // Verify file content structure
        $fileContent = Storage::disk('local')->get($filePath);
        $exportData = json_decode($fileContent, true);

        $this->assertArrayHasKey('export_date', $exportData);
        $this->assertArrayHasKey('customer_id', $exportData);
        $this->assertArrayHasKey('data', $exportData);
        $this->assertEquals($this->customer->id, $exportData['customer_id']);
    }

    /** @test */
    public function it_can_handle_data_subject_access_requests()
    {
        // Create data subject request
        $request = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'access',
            'status' => 'pending',
            'requested_at' => now(),
            'customer_email' => $this->customer->email,
            'verification_token' => 'test-token-123',
        ]);

        // Process the request
        $result = $this->gdprService->processDataSubjectRequest($request->id);

        $this->assertTrue($result['success']);

        // Verify request was updated
        $request->refresh();
        $this->assertEquals('completed', $request->status);
        $this->assertNotNull($request->completed_at);
        $this->assertNotNull($request->export_file_path);

        // Verify export file exists
        Storage::disk('local')->assertExists($request->export_file_path);
    }

    /** @test */
    public function it_can_handle_data_erasure_requests()
    {
        // Create related data that should be erased
        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'customer_notes' => 'Contains personal notes',
        ]);

        $auditLog = AuditLog::create([
            'user_id' => null,
            'event' => 'customer_created',
            'auditable_type' => 'App\Models\Tenant\Customer',
            'auditable_id' => $this->customer->id,
            'old_values' => [],
            'new_values' => ['name' => 'John Doe'],
            'url' => '/customers/create',
            'ip_address' => '192.168.1.1',
            'user_agent' => 'Test Browser',
        ]);

        // Create erasure request
        $request = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'erasure',
            'status' => 'verified',
            'requested_at' => now(),
            'customer_email' => $this->customer->email,
            'verification_token' => 'test-token-456',
        ]);

        // Process erasure
        $result = $this->gdprService->processDataSubjectRequest($request->id);

        $this->assertTrue($result['success']);

        // Verify customer data was anonymized
        $this->customer->refresh();
        $this->assertStringStartsWith('DELETED_', $this->customer->name);
        $this->assertStringStartsWith('deleted_', $this->customer->email);
        $this->assertNull($this->customer->phone);
        $this->assertNull($this->customer->address);
        $this->assertEquals('[DELETED]', $this->customer->notes);

        // Verify related data was anonymized
        $booking->refresh();
        $this->assertEquals('[DELETED]', $booking->customer_notes);

        // Verify audit logs were created for erasure
        $erasureAudit = AuditLog::where('event', 'gdpr_erasure')
            ->where('auditable_id', $this->customer->id)
            ->first();
        $this->assertNotNull($erasureAudit);
    }

    /** @test */
    public function it_preserves_essential_data_during_erasure()
    {
        // Create booking that should preserve business-critical data
        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'total_amount' => 500,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        // Process erasure
        $request = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'erasure',
            'status' => 'verified',
        ]);

        $this->gdprService->processDataSubjectRequest($request->id);

        // Verify essential business data is preserved
        $booking->refresh();
        $this->assertEquals(500, $booking->total_amount);
        $this->assertEquals('paid', $booking->payment_status);
        $this->assertEquals('completed', $booking->status);
        $this->assertNotNull($booking->id); // Booking record exists
    }

    /** @test */
    public function it_handles_consent_management_correctly()
    {
        // Record initial consent
        $consent = $this->consentService->recordConsent(
            $this->customer->id,
            'marketing_emails',
            true,
            '192.168.1.1',
            'Test Browser'
        );

        $this->assertTrue($consent['success']);

        // Verify consent was recorded
        $consentRecord = ConsentRecord::where('customer_id', $this->customer->id)
            ->where('consent_type', 'marketing_emails')
            ->latest()
            ->first();

        $this->assertNotNull($consentRecord);
        $this->assertTrue($consentRecord->given);
        $this->assertEquals('192.168.1.1', $consentRecord->ip_address);

        // Withdraw consent
        $withdrawal = $this->consentService->recordConsent(
            $this->customer->id,
            'marketing_emails',
            false,
            '192.168.1.2',
            'Test Browser'
        );

        $this->assertTrue($withdrawal['success']);

        // Verify consent was withdrawn
        $latestConsent = ConsentRecord::where('customer_id', $this->customer->id)
            ->where('consent_type', 'marketing_emails')
            ->latest()
            ->first();

        $this->assertFalse($latestConsent->given);
        $this->assertEquals('192.168.1.2', $latestConsent->ip_address);
    }

    /** @test */
    public function it_validates_data_erasure_requests_properly()
    {
        // Create recent booking (should prevent erasure)
        $recentBooking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'start_time' => now()->addDays(5),
            'status' => 'confirmed',
        ]);

        // Try to process erasure request
        $request = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'erasure',
            'status' => 'verified',
        ]);

        $result = $this->gdprService->processDataSubjectRequest($request->id);

        $this->assertFalse($result['success']);
        $this->assertStringContains('upcoming bookings', $result['error']);

        // Verify customer data was not erased
        $this->customer->refresh();
        $this->assertEquals('John Doe', $this->customer->name);
        $this->assertEquals('john.doe@example.com', $this->customer->email);
    }

    /** @test */
    public function it_handles_data_portability_requests()
    {
        // Create comprehensive customer data
        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
            'customer_notes' => 'Special requirements',
        ]);

        $consentRecord = ConsentRecord::create([
            'customer_id' => $this->customer->id,
            'consent_type' => 'data_processing',
            'given' => true,
            'recorded_at' => now(),
            'ip_address' => '192.168.1.1',
            'user_agent' => 'Test Browser',
        ]);

        // Create portability request
        $request = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'portability',
            'status' => 'verified',
        ]);

        $result = $this->gdprService->processDataSubjectRequest($request->id);

        $this->assertTrue($result['success']);

        // Verify export file was created in machine-readable format
        $request->refresh();
        $this->assertNotNull($request->export_file_path);

        $exportContent = Storage::disk('local')->get($request->export_file_path);
        $exportData = json_decode($exportContent, true);

        // Verify it's structured for portability
        $this->assertArrayHasKey('format_version', $exportData);
        $this->assertArrayHasKey('export_type', $exportData);
        $this->assertEquals('portability', $exportData['export_type']);
    }

    /** @test */
    public function it_tracks_data_processing_activities()
    {
        // Simulate various data processing activities
        $this->customer->update(['name' => 'John Updated Doe']);

        $booking = Booking::factory()->create([
            'customer_id' => $this->customer->id,
        ]);

        $emailLog = EmailLog::create([
            'email' => $this->customer->email,
            'type' => 'booking_reminder',
            'subject' => 'Reminder: Your appointment tomorrow',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        // Get processing activities report
        $activities = $this->gdprService->getProcessingActivities($this->customer->id);

        $this->assertArrayHasKey('data_modifications', $activities);
        $this->assertArrayHasKey('communications', $activities);
        $this->assertArrayHasKey('bookings', $activities);

        // Verify activities are properly categorized
        $this->assertNotEmpty($activities['data_modifications']);
        $this->assertNotEmpty($activities['communications']);
        $this->assertNotEmpty($activities['bookings']);
    }

    /** @test */
    public function it_handles_consent_verification_for_processing()
    {
        // Record marketing consent
        $this->consentService->recordConsent(
            $this->customer->id,
            'marketing_emails',
            true,
            '192.168.1.1',
            'Test Browser'
        );

        // Check if marketing is allowed
        $canSendMarketing = $this->consentService->hasValidConsent(
            $this->customer->id,
            'marketing_emails'
        );

        $this->assertTrue($canSendMarketing);

        // Withdraw consent
        $this->consentService->recordConsent(
            $this->customer->id,
            'marketing_emails',
            false,
            '192.168.1.1',
            'Test Browser'
        );

        // Check again
        $canSendMarketing = $this->consentService->hasValidConsent(
            $this->customer->id,
            'marketing_emails'
        );

        $this->assertFalse($canSendMarketing);
    }

    /** @test */
    public function it_implements_data_retention_policies()
    {
        // Create old customer data that should be eligible for deletion
        $oldCustomer = Customer::factory()->create([
            'created_at' => now()->subYears(8), // Beyond retention period
            'last_activity_at' => now()->subYears(7),
        ]);

        // Create old booking for the customer
        $oldBooking = Booking::factory()->create([
            'customer_id' => $oldCustomer->id,
            'start_time' => now()->subYears(7),
            'status' => 'completed',
            'created_at' => now()->subYears(7),
        ]);

        // Run data retention cleanup
        $cleanupResult = $this->gdprService->applyDataRetentionPolicies();

        $this->assertTrue($cleanupResult['success']);
        $this->assertGreaterThan(0, $cleanupResult['customers_processed']);

        // Verify old data was anonymized/deleted according to policy
        $oldCustomer->refresh();
        $this->assertStringStartsWith('DELETED_', $oldCustomer->name);
    }

    /** @test */
    public function it_creates_audit_trail_for_all_gdpr_activities()
    {
        // Process various GDPR requests
        $accessRequest = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'access',
            'status' => 'pending',
        ]);

        $this->gdprService->processDataSubjectRequest($accessRequest->id);

        $erasureRequest = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'erasure',
            'status' => 'verified',
        ]);

        $this->gdprService->processDataSubjectRequest($erasureRequest->id);

        // Verify audit trail exists for all activities
        $gdprAudits = AuditLog::where('auditable_id', $this->customer->id)
            ->whereIn('event', ['gdpr_access_request', 'gdpr_erasure', 'gdpr_data_export'])
            ->get();

        $this->assertGreaterThan(0, $gdprAudits->count());

        // Verify audit details
        $accessAudit = $gdprAudits->where('event', 'gdpr_access_request')->first();
        $this->assertNotNull($accessAudit);
        $this->assertArrayHasKey('request_id', $accessAudit->new_values);

        $erasureAudit = $gdprAudits->where('event', 'gdpr_erasure')->first();
        $this->assertNotNull($erasureAudit);
        $this->assertArrayHasKey('fields_erased', $erasureAudit->new_values);
    }

    /** @test */
    public function it_handles_data_rectification_requests()
    {
        // Customer requests data rectification
        $rectificationData = [
            'name' => 'John Corrected Doe',
            'email' => 'john.corrected@example.com',
            'phone' => '+45 87 65 43 21',
        ];

        $request = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'rectification',
            'status' => 'verified',
            'rectification_data' => $rectificationData,
        ]);

        $result = $this->gdprService->processDataSubjectRequest($request->id);

        $this->assertTrue($result['success']);

        // Verify data was updated
        $this->customer->refresh();
        $this->assertEquals('John Corrected Doe', $this->customer->name);
        $this->assertEquals('john.corrected@example.com', $this->customer->email);
        $this->assertEquals('+45 87 65 43 21', $this->customer->phone);

        // Verify audit trail for rectification
        $rectificationAudit = AuditLog::where('event', 'gdpr_rectification')
            ->where('auditable_id', $this->customer->id)
            ->first();

        $this->assertNotNull($rectificationAudit);
        $this->assertArrayHasKey('old_values', $rectificationAudit->old_values);
        $this->assertArrayHasKey('new_values', $rectificationAudit->new_values);
    }

    /** @test */
    public function it_handles_data_processing_restriction_requests()
    {
        // Customer requests processing restriction
        $request = DataSubjectRequest::create([
            'customer_id' => $this->customer->id,
            'type' => 'restriction',
            'status' => 'verified',
            'restriction_reason' => 'Data accuracy disputed',
        ]);

        $result = $this->gdprService->processDataSubjectRequest($request->id);

        $this->assertTrue($result['success']);

        // Verify processing restriction was applied
        $this->customer->refresh();
        $this->assertTrue($this->customer->processing_restricted);
        $this->assertEquals('Data accuracy disputed', $this->customer->restriction_reason);

        // Verify future processing is blocked
        $canProcess = $this->gdprService->canProcessCustomerData($this->customer->id);
        $this->assertFalse($canProcess);
    }
}