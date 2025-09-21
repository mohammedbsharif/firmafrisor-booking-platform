<?php

namespace App\Http\Controllers;

use App\Models\Tenant\Booking;
use App\Services\EmailService;
use App\Services\IcsGenerator;
use App\Services\BrandingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;

class EmailTestController extends Controller
{
    protected EmailService $emailService;
    protected IcsGenerator $icsGenerator;
    protected BrandingService $brandingService;

    public function __construct(
        EmailService $emailService,
        IcsGenerator $icsGenerator,
        BrandingService $brandingService
    ) {
        $this->emailService = $emailService;
        $this->icsGenerator = $icsGenerator;
        $this->brandingService = $brandingService;
    }

    /**
     * Test email configuration
     */
    public function testConfiguration()
    {
        $result = $this->emailService->testEmailConfiguration();

        return response()->json($result);
    }

    /**
     * Preview email template in browser
     */
    public function previewTemplate(Request $request, string $type)
    {
        $booking = $this->getTestBooking();
        $branding = $this->brandingService->getTenantBranding();

        // Generate test data based on email type
        $data = $this->getTemplateData($type, $booking, $branding);

        if (!$data) {
            abort(404, "Email template '{$type}' not found");
        }

        return view($data['view'], $data['variables']);
    }

    /**
     * Download test ICS file
     */
    public function downloadTestIcs(Request $request)
    {
        $booking = $this->getTestBooking();
        $method = $request->get('method', 'REQUEST');

        $icsContent = $this->icsGenerator->generateBookingInvite($booking, $method);

        $filename = 'test-booking-' . $booking->booking_number . '.ics';

        return response($icsContent)
            ->header('Content-Type', 'text/calendar')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    /**
     * Send test email
     */
    public function sendTestEmail(Request $request)
    {
        $request->validate([
            'type' => 'required|in:confirmation,reminder,rescheduled,cancelled,follow_up',
            'email' => 'required|email',
        ]);

        $booking = $this->getTestBooking();
        $emailType = $request->input('type');
        $testEmail = $request->input('email');

        try {
            switch ($emailType) {
                case 'confirmation':
                    $this->emailService->sendBookingConfirmation($booking, false);
                    break;
                case 'reminder':
                    $this->emailService->sendBookingReminder($booking, 24, false);
                    break;
                case 'rescheduled':
                    $oldStart = now()->addDays(2);
                    $oldEnd = now()->addDays(2)->addHours(2);
                    $this->emailService->sendBookingRescheduled($booking, $oldStart, $oldEnd, false);
                    break;
                case 'cancelled':
                    $this->emailService->sendBookingCancelled($booking, 'Test cancellation', false);
                    break;
                case 'follow_up':
                    $this->emailService->sendBookingFollowUp($booking, false);
                    break;
            }

            return response()->json([
                'success' => true,
                'message' => "Test {$emailType} email sent to {$testEmail}"
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send email: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get email delivery statistics
     */
    public function getEmailStats(Request $request)
    {
        $days = (int) $request->get('days', 30);

        $stats = $this->emailService->getEmailStats(
            now()->subDays($days),
            now()
        );

        return response()->json($stats);
    }

    /**
     * Validate email templates
     */
    public function validateTemplates()
    {
        $templates = [
            'confirmation' => 'emails.booking.confirmation',
            'reminder' => 'emails.booking.reminder',
            'rescheduled' => 'emails.booking.rescheduled',
            'cancelled' => 'emails.booking.cancelled',
            'follow_up' => 'emails.booking.follow-up',
        ];

        $results = [];
        $booking = $this->getTestBooking();
        $branding = $this->brandingService->getTenantBranding();

        foreach ($templates as $type => $view) {
            try {
                $data = $this->getTemplateData($type, $booking, $branding);

                if ($data) {
                    // Test HTML template
                    $htmlContent = View::make($data['view'], $data['variables'])->render();

                    // Test plain text template
                    $textView = $data['view'] . '-text';
                    $textContent = View::exists($textView)
                        ? View::make($textView, $data['variables'])->render()
                        : null;

                    $results[$type] = [
                        'status' => 'valid',
                        'html_length' => strlen($htmlContent),
                        'text_length' => $textContent ? strlen($textContent) : 0,
                        'has_text_version' => $textContent !== null,
                    ];
                } else {
                    $results[$type] = [
                        'status' => 'error',
                        'message' => 'Template data not found',
                    ];
                }
            } catch (\Exception $e) {
                $results[$type] = [
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ];
            }
        }

        return response()->json($results);
    }

    /**
     * Get test booking data
     */
    protected function getTestBooking(): Booking
    {
        // Create a test booking with relationships
        $booking = new Booking([
            'id' => 999,
            'booking_number' => 'BK' . date('Y') . '99999',
            'start_time' => now()->addDays(1)->setTime(10, 0),
            'end_time' => now()->addDays(1)->setTime(12, 0),
            'duration_minutes' => 120,
            'total_amount' => 750.00,
            'status' => 'confirmed',
            'customer_notes' => 'Første besøg, gerne en konsultation først',
        ]);

        // Mock relationships
        $booking->setRelation('customer', (object) [
            'id' => 1,
            'first_name' => 'Anna',
            'last_name' => 'Hansen',
            'email' => 'anna.hansen@example.com',
            'phone' => '+45 12 34 56 78',
        ]);

        $booking->setRelation('service', (object) [
            'id' => 1,
            'name' => 'Klipning og Styling',
            'description' => 'Professionel klipning med styling og finish',
            'duration_minutes' => 120,
            'preparation_instructions' => 'Kom med rent hår',
        ]);

        $booking->setRelation('location', (object) [
            'id' => 1,
            'name' => 'Salon Copenhagen',
            'address' => 'Store Kongensgade 1',
            'postal_code' => '1264',
            'city' => 'København K',
            'phone' => '+45 33 11 22 33',
            'email' => 'kontakt@salon-copenhagen.dk',
        ]);

        $booking->setRelation('assignedStaff', (object) [
            'id' => 1,
            'first_name' => 'Maria',
            'last_name' => 'Nielsen',
            'email' => 'maria@salon-copenhagen.dk',
        ]);

        return $booking;
    }

    /**
     * Get template data for specific email type
     */
    protected function getTemplateData(string $type, Booking $booking, array $branding): ?array
    {
        $baseData = [
            'booking' => $booking,
            'customer' => $booking->customer,
            'service' => $booking->service,
            'location' => $booking->location,
            'staff' => $booking->assignedStaff,
            'business' => tenant(),
            'branding' => $branding,
        ];

        switch ($type) {
            case 'confirmation':
                return [
                    'view' => 'emails.booking.confirmation',
                    'variables' => array_merge($baseData, [
                        'cancellationUrl' => 'https://example.com/cancel/token123',
                        'rescheduleUrl' => 'https://example.com/reschedule/token123',
                    ]),
                ];

            case 'reminder':
                return [
                    'view' => 'emails.booking.reminder',
                    'variables' => array_merge($baseData, [
                        'hoursUntil' => 24,
                        'cancellationUrl' => 'https://example.com/cancel/token123',
                        'rescheduleUrl' => 'https://example.com/reschedule/token123',
                        'directionsUrl' => 'https://google.com/maps/dir/?api=1&destination=test',
                    ]),
                ];

            case 'rescheduled':
                return [
                    'view' => 'emails.booking.rescheduled',
                    'variables' => array_merge($baseData, [
                        'originalStartTime' => now()->addDays(2),
                        'originalEndTime' => now()->addDays(2)->addHours(2),
                        'newStartTime' => $booking->start_time,
                        'newEndTime' => $booking->end_time,
                        'cancellationUrl' => 'https://example.com/cancel/token123',
                        'rescheduleUrl' => 'https://example.com/reschedule/token123',
                    ]),
                ];

            case 'cancelled':
                return [
                    'view' => 'emails.booking.cancelled',
                    'variables' => array_merge($baseData, [
                        'reason' => 'Kunde ønskede afbestilling',
                        'rebookUrl' => 'https://example.com/book',
                    ]),
                ];

            case 'follow_up':
                return [
                    'view' => 'emails.booking.follow-up',
                    'variables' => array_merge($baseData, [
                        'feedbackUrl' => 'https://example.com/feedback/token123',
                        'rebookUrl' => 'https://example.com/book',
                        'unsubscribeUrl' => 'https://example.com/unsubscribe/token123',
                        'aftercareInstructions' => 'Undgå at vaske håret de første 24 timer',
                    ]),
                ];

            default:
                return null;
        }
    }
}