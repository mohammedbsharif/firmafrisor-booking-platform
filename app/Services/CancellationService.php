<?php

namespace App\Services;

use App\Models\Tenant\Booking;
use App\Models\Tenant\ActionToken;
use App\Mail\BookingCancellationMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CancellationService
{
    protected PolicyService $policyService;
    protected TokenService $tokenService;

    public function __construct(PolicyService $policyService, TokenService $tokenService)
    {
        $this->policyService = $policyService;
        $this->tokenService = $tokenService;
    }

    /**
     * Process cancellation request
     */
    public function cancelBooking(ActionToken $token, array $request): array
    {
        $booking = $token->booking;

        // Check if cancellation is allowed
        $cancellationCheck = $this->policyService->canCancelBooking($booking);
        if (!$cancellationCheck['allowed']) {
            return [
                'success' => false,
                'error' => $cancellationCheck['code'],
                'message' => $cancellationCheck['reason']
            ];
        }

        try {
            DB::beginTransaction();

            // Store original booking details for history
            $originalDetails = [
                'start_time' => $booking->start_time,
                'end_time' => $booking->end_time,
                'status' => $booking->status,
                'total_amount' => $booking->total_amount
            ];

            // Update the booking to cancelled status
            $booking->update([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => $request['reason'] ?? 'Aflyst af kunde via link',
                'staff_notes' => trim(($booking->staff_notes ?? '') . "\n\nAflyst af kunde: " .
                               now()->format('d/m/Y H:i') .
                               ($request['reason'] ? " - Årsag: " . $request['reason'] : ''))
            ]);

            // Use the token to mark it as used
            $tokenUsed = $this->tokenService->useToken($token, 'cancel', [
                'ip' => $request['ip'] ?? null,
                'user_agent' => $request['user_agent'] ?? null,
                'reason' => $request['reason'] ?? null,
                'original_status' => $originalDetails['status']
            ]);

            if (!$tokenUsed['success']) {
                DB::rollBack();
                return [
                    'success' => false,
                    'error' => 'token_error',
                    'message' => 'Kunne ikke behandle anmodningen'
                ];
            }

            // Invalidate all other active tokens for this booking
            $booking->actionTokens()
                ->where('is_active', true)
                ->where('id', '!=', $token->id)
                ->update(['is_active' => false]);

            // Handle refund if applicable
            $refundInfo = $this->processRefund($booking, $cancellationCheck);

            // Send cancellation confirmation email
            $this->sendCancellationConfirmation($booking, $originalDetails, $refundInfo);

            // Send ICS cancellation file
            $this->sendCalendarCancellation($booking);

            DB::commit();

            Log::info('Booking cancelled successfully', [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'customer_id' => $booking->customer_id,
                'original_time' => $originalDetails['start_time']->toISOString(),
                'reason' => $request['reason'] ?? 'Not specified',
                'refund_applicable' => $refundInfo['applicable'] ?? false
            ]);

            return [
                'success' => true,
                'message' => 'Booking er aflyst',
                'booking' => $booking->fresh(),
                'refund_info' => $refundInfo
            ];

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Cancel booking failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'error' => 'system_error',
                'message' => 'Der opstod en systemfejl. Prøv igen senere.'
            ];
        }
    }

    /**
     * Validate cancellation token and get booking details
     */
    public function validateCancellationToken(string $token, array $context = []): array
    {
        $validation = $this->tokenService->validateToken($token, $context);

        if (!$validation['valid']) {
            return $validation;
        }

        $actionToken = $validation['token'];
        $booking = $actionToken->booking;

        // Check if this token can be used for cancellation
        if (!in_array($actionToken->type, [
            ActionToken::TYPE_BOOKING_CANCELLATION,
            ActionToken::TYPE_COMBINED_ACTION
        ])) {
            return [
                'valid' => false,
                'error' => 'invalid_action',
                'message' => 'Dette link kan ikke bruges til at aflyse booking.',
                'token' => $actionToken
            ];
        }

        // Check if cancellation is allowed by policy
        $cancellationCheck = $this->policyService->canCancelBooking($booking);
        if (!$cancellationCheck['allowed']) {
            return [
                'valid' => false,
                'error' => $cancellationCheck['code'],
                'message' => $cancellationCheck['reason'],
                'token' => $actionToken
            ];
        }

        return [
            'valid' => true,
            'message' => 'Token er gyldigt til aflysning',
            'token' => $actionToken,
            'booking' => $booking,
            'policy' => $cancellationCheck['policy']
        ];
    }

    /**
     * Get cancellation information without cancelling
     */
    public function getCancellationInfo(Booking $booking): array
    {
        $cancellationCheck = $this->policyService->canCancelBooking($booking);

        $refundInfo = [
            'applicable' => false,
            'amount' => 0,
            'type' => 'none',
            'processing_time' => '5-7 arbejdsdage'
        ];

        // Calculate refund if cancellation is allowed
        if ($cancellationCheck['allowed']) {
            $refundInfo = $this->calculateRefund($booking, $cancellationCheck);
        }

        return [
            'can_cancel' => $cancellationCheck['allowed'],
            'reason' => $cancellationCheck['reason'],
            'code' => $cancellationCheck['code'],
            'policy' => $cancellationCheck['policy'] ?? null,
            'deadline' => $cancellationCheck['deadline'] ?? null,
            'refund' => $refundInfo,
            'booking_details' => [
                'booking_number' => $booking->booking_number,
                'service_name' => $booking->service->name,
                'start_time' => $booking->start_time,
                'total_amount' => $booking->total_amount,
                'payment_status' => $booking->payment_status
            ]
        ];
    }

    /**
     * Calculate potential refund
     */
    protected function calculateRefund(Booking $booking, array $cancellationCheck): array
    {
        // Only process refund if payment was made
        if ($booking->payment_status !== Booking::PAYMENT_STATUS_PAID) {
            return [
                'applicable' => false,
                'amount' => 0,
                'type' => 'none',
                'reason' => 'Ingen betaling er foretaget'
            ];
        }

        $policy = $cancellationCheck['policy'];
        $hoursBeforeAppointment = $booking->start_time->diffInHours(now());

        // Full refund if within grace period or far enough in advance
        if ($cancellationCheck['code'] === 'grace_period' ||
            $hoursBeforeAppointment >= ($policy['full_refund_hours'] ?? 24)) {

            return [
                'applicable' => true,
                'amount' => $booking->total_amount,
                'type' => 'full',
                'percentage' => 100,
                'processing_time' => '3-5 arbejdsdage'
            ];
        }

        // Partial refund based on notice period
        if ($hoursBeforeAppointment >= ($policy['partial_refund_hours'] ?? 12)) {
            $percentage = $policy['partial_refund_percentage'] ?? 50;
            $amount = $booking->total_amount * ($percentage / 100);

            return [
                'applicable' => true,
                'amount' => round($amount, 2),
                'type' => 'partial',
                'percentage' => $percentage,
                'processing_time' => '5-7 arbejdsdage'
            ];
        }

        // No refund for last-minute cancellations
        return [
            'applicable' => false,
            'amount' => 0,
            'type' => 'none',
            'reason' => 'Aflysning for tæt på tidspunktet'
        ];
    }

    /**
     * Process refund
     */
    protected function processRefund(Booking $booking, array $cancellationCheck): array
    {
        $refundInfo = $this->calculateRefund($booking, $cancellationCheck);

        if (!$refundInfo['applicable']) {
            return $refundInfo;
        }

        try {
            // Here you would integrate with your payment processor
            // For now, we'll just log the refund request
            Log::info('Refund requested', [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'amount' => $refundInfo['amount'],
                'type' => $refundInfo['type'],
                'payment_reference' => $booking->payment_reference
            ]);

            // Update booking with refund information
            $booking->update([
                'payment_status' => $refundInfo['type'] === 'full'
                    ? Booking::PAYMENT_STATUS_REFUNDED
                    : Booking::PAYMENT_STATUS_PARTIAL,
                'staff_notes' => trim(($booking->staff_notes ?? '') .
                               "\n\nRefusion: {$refundInfo['amount']} DKK ({$refundInfo['type']})")
            ]);

            $refundInfo['status'] = 'processed';
            $refundInfo['reference'] = 'REF-' . $booking->booking_number . '-' . now()->format('Ymd');

        } catch (\Exception $e) {
            Log::error('Refund processing failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage()
            ]);

            $refundInfo['status'] = 'failed';
            $refundInfo['error'] = 'Refusion kunne ikke behandles automatisk';
        }

        return $refundInfo;
    }

    /**
     * Send cancellation confirmation email
     */
    protected function sendCancellationConfirmation(Booking $booking, array $originalDetails, array $refundInfo): void
    {
        try {
            Mail::to($booking->customer->email)
                ->queue(new BookingCancellationMail($booking, $originalDetails, $refundInfo));

            Log::info('Cancellation confirmation email queued', [
                'booking_id' => $booking->id,
                'customer_email' => $booking->customer->email
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send cancellation confirmation email', [
                'booking_id' => $booking->id,
                'customer_email' => $booking->customer->email,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Send calendar cancellation ICS file
     */
    protected function sendCalendarCancellation(Booking $booking): void
    {
        try {
            // Create ICS cancellation content
            $icsContent = $this->generateCancellationICS($booking);

            // Here you would typically attach this to an email
            // For now, we'll just log it
            Log::info('Calendar cancellation ICS generated', [
                'booking_id' => $booking->id,
                'ics_size' => strlen($icsContent)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to generate calendar cancellation', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Generate ICS cancellation content
     */
    protected function generateCancellationICS(Booking $booking): string
    {
        $startTime = $booking->start_time->format('Ymd\THis\Z');
        $endTime = $booking->end_time->format('Ymd\THis\Z');
        $now = now()->format('Ymd\THis\Z');

        return "BEGIN:VCALENDAR\r\n" .
               "VERSION:2.0\r\n" .
               "PRODID:-//Firmafrisør//Booking System//DA\r\n" .
               "METHOD:CANCEL\r\n" .
               "BEGIN:VEVENT\r\n" .
               "UID:booking-{$booking->id}@firmafrisoer.dk\r\n" .
               "DTSTAMP:{$now}\r\n" .
               "DTSTART:{$startTime}\r\n" .
               "DTEND:{$endTime}\r\n" .
               "SUMMARY:AFLYST: {$booking->service->name}\r\n" .
               "DESCRIPTION:Booking {$booking->booking_number} er aflyst.\r\n" .
               "STATUS:CANCELLED\r\n" .
               "SEQUENCE:1\r\n" .
               "END:VEVENT\r\n" .
               "END:VCALENDAR\r\n";
    }

    /**
     * Get cancellation reasons for dropdown
     */
    public function getCancellationReasons(): array
    {
        return [
            '' => 'Vælg årsag (valgfrit)',
            'schedule_conflict' => 'Kan ikke nå det alligevel',
            'illness' => 'Sygdom',
            'travel' => 'Rejse',
            'work' => 'Arbejde',
            'family' => 'Familie',
            'financial' => 'Økonomi',
            'service_change' => 'Ønsker anden service',
            'location_change' => 'Ønsker anden lokation',
            'staff_change' => 'Ønsker anden medarbejder',
            'dissatisfied' => 'Utilfreds med tidligere service',
            'other' => 'Andet'
        ];
    }

    /**
     * Get cancellation statistics
     */
    public function getCancellationStats(int $days = 30): array
    {
        $since = now()->subDays($days);

        $totalBookings = Booking::where('created_at', '>=', $since)->count();
        $cancelledBookings = Booking::where('cancelled_at', '>=', $since)->count();

        $stats = [
            'total_bookings' => $totalBookings,
            'total_cancelled' => $cancelledBookings,
            'cancellation_rate' => $totalBookings > 0 ? round(($cancelledBookings / $totalBookings) * 100, 2) : 0,
        ];

        // Cancellation reasons breakdown
        $reasonStats = Booking::where('cancelled_at', '>=', $since)
            ->whereNotNull('cancellation_reason')
            ->selectRaw('cancellation_reason, count(*) as count')
            ->groupBy('cancellation_reason')
            ->pluck('count', 'cancellation_reason')
            ->toArray();

        $stats['by_reason'] = $reasonStats;

        // Cancellation timing (how far in advance)
        $timingStats = Booking::where('cancelled_at', '>=', $since)
            ->get()
            ->map(function ($booking) {
                if ($booking->cancelled_at && $booking->start_time) {
                    $hoursInAdvance = $booking->start_time->diffInHours($booking->cancelled_at);
                    if ($hoursInAdvance < 2) return '< 2 hours';
                    if ($hoursInAdvance < 24) return '2-24 hours';
                    if ($hoursInAdvance < 168) return '1-7 days';
                    return '> 7 days';
                }
                return 'unknown';
            })
            ->countBy()
            ->toArray();

        $stats['by_timing'] = $timingStats;

        return $stats;
    }
}