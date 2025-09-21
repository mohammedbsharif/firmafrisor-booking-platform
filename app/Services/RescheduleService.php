<?php

namespace App\Services;

use App\Models\Tenant\Booking;
use App\Models\Tenant\ActionToken;
use App\Mail\BookingRescheduledMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class RescheduleService
{
    protected PolicyService $policyService;
    protected TokenService $tokenService;

    public function __construct(PolicyService $policyService, TokenService $tokenService)
    {
        $this->policyService = $policyService;
        $this->tokenService = $tokenService;
    }

    /**
     * Process reschedule request
     */
    public function rescheduleBooking(ActionToken $token, array $request): array
    {
        $booking = $token->booking;

        // Validate the reschedule request
        $validation = $this->policyService->validateRescheduleRequest($booking, $request);
        if (!$validation['allowed']) {
            return [
                'success' => false,
                'error' => $validation['code'],
                'message' => $validation['reason']
            ];
        }

        try {
            DB::beginTransaction();

            // Get the original booking details for history
            $originalDetails = [
                'start_time' => $booking->start_time,
                'end_time' => $booking->end_time,
                'reschedule_count' => $booking->reschedule_count
            ];

            // Update the booking
            $booking->update([
                'start_time' => $validation['new_start_time'],
                'end_time' => $validation['new_end_time'],
                'reschedule_count' => $booking->reschedule_count + 1,
                'staff_notes' => trim(($booking->staff_notes ?? '') . "\n\nFlyttet fra: " .
                               $originalDetails['start_time']->format('d/m/Y H:i') .
                               " til: " . $validation['new_start_time']->format('d/m/Y H:i') .
                               " (" . now()->format('d/m/Y H:i') . ")")
            ]);

            // Use the token to mark it as used
            $tokenUsed = $this->tokenService->useToken($token, 'reschedule', [
                'ip' => $request['ip'] ?? null,
                'user_agent' => $request['user_agent'] ?? null,
                'original_time' => $originalDetails['start_time']->toISOString(),
                'new_time' => $validation['new_start_time']->toISOString()
            ]);

            if (!$tokenUsed['success']) {
                DB::rollBack();
                return [
                    'success' => false,
                    'error' => 'token_error',
                    'message' => 'Kunne ikke behandle anmodningen'
                ];
            }

            // Generate new tokens for the rescheduled booking
            $newTokens = $this->tokenService->generateBookingTokens($booking, ['combined']);

            // Send confirmation email
            $this->sendRescheduleConfirmation($booking, $originalDetails, $newTokens['combined']);

            DB::commit();

            Log::info('Booking rescheduled successfully', [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'customer_id' => $booking->customer_id,
                'original_time' => $originalDetails['start_time']->toISOString(),
                'new_time' => $validation['new_start_time']->toISOString(),
                'reschedule_count' => $booking->reschedule_count
            ]);

            return [
                'success' => true,
                'message' => 'Booking er flyttet til ' . $validation['new_start_time']->format('d/m/Y H:i'),
                'booking' => $booking->fresh(),
                'new_tokens' => $newTokens
            ];

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Reschedule booking failed', [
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
     * Get available dates for reschedule
     */
    public function getAvailableDates(Booking $booking, int $daysAhead = 60): array
    {
        $dates = [];
        $current = now()->addDay(); // Start from tomorrow
        $endDate = now()->addDays($daysAhead);

        while ($current->lte($endDate)) {
            // Skip past dates and sundays (assuming closed)
            if ($current->isPast() || $current->dayOfWeek === 0) {
                $current->addDay();
                continue;
            }

            $timeSlots = $this->policyService->getAvailableTimeSlots($booking, $current);

            if (!empty($timeSlots)) {
                $dates[] = [
                    'date' => $current->format('Y-m-d'),
                    'formatted_date' => $current->format('d/m/Y'),
                    'day_name' => $current->format('l'),
                    'slots' => $timeSlots,
                    'available_count' => count($timeSlots)
                ];
            }

            $current->addDay();
        }

        return $dates;
    }

    /**
     * Get available time slots for a specific date
     */
    public function getTimeSlotsForDate(Booking $booking, string $date): array
    {
        try {
            $requestedDate = Carbon::createFromFormat('Y-m-d', $date);

            // Don't allow booking in the past
            if ($requestedDate->isPast()) {
                return [];
            }

            return $this->policyService->getAvailableTimeSlots($booking, $requestedDate);
        } catch (\Exception $e) {
            Log::error('Failed to get time slots for date', [
                'booking_id' => $booking->id,
                'date' => $date,
                'error' => $e->getMessage()
            ]);

            return [];
        }
    }

    /**
     * Validate reschedule token and get booking details
     */
    public function validateRescheduleToken(string $token, array $context = []): array
    {
        $validation = $this->tokenService->validateToken($token, $context);

        if (!$validation['valid']) {
            return $validation;
        }

        $actionToken = $validation['token'];
        $booking = $actionToken->booking;

        // Check if this token can be used for reschedule
        if (!in_array($actionToken->type, [
            ActionToken::TYPE_BOOKING_RESCHEDULE,
            ActionToken::TYPE_COMBINED_ACTION
        ])) {
            return [
                'valid' => false,
                'error' => 'invalid_action',
                'message' => 'Dette link kan ikke bruges til at flytte booking.',
                'token' => $actionToken
            ];
        }

        // Check if reschedule is allowed by policy
        $rescheduleCheck = $this->policyService->canRescheduleBooking($booking);
        if (!$rescheduleCheck['allowed']) {
            return [
                'valid' => false,
                'error' => $rescheduleCheck['code'],
                'message' => $rescheduleCheck['reason'],
                'token' => $actionToken
            ];
        }

        return [
            'valid' => true,
            'message' => 'Token er gyldigt til flytning',
            'token' => $actionToken,
            'booking' => $booking,
            'policy' => $rescheduleCheck['policy']
        ];
    }

    /**
     * Send reschedule confirmation email
     */
    protected function sendRescheduleConfirmation(Booking $booking, array $originalDetails, ActionToken $newToken): void
    {
        try {
            Mail::to($booking->customer->email)
                ->queue(new BookingRescheduledMail($booking, $originalDetails, $newToken));

            Log::info('Reschedule confirmation email queued', [
                'booking_id' => $booking->id,
                'customer_email' => $booking->customer->email
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send reschedule confirmation email', [
                'booking_id' => $booking->id,
                'customer_email' => $booking->customer->email,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get reschedule restrictions for display
     */
    public function getRescheduleRestrictions(Booking $booking): array
    {
        $policy = $this->policyService->getReschedulePolicy($booking);

        return [
            'max_reschedules' => $policy['max_reschedules'],
            'current_reschedules' => $booking->reschedule_count,
            'remaining_reschedules' => max(0, $policy['max_reschedules'] - $booking->reschedule_count),
            'hours_before_deadline' => $policy['hours_before'],
            'deadline' => $booking->start_time->subHours($policy['hours_before']),
            'window_days' => $policy['window_days'],
            'latest_reschedule_date' => now()->addDays($policy['window_days'])
        ];
    }

    /**
     * Preview reschedule (without saving)
     */
    public function previewReschedule(Booking $booking, string $newDateTime): array
    {
        try {
            $newStartTime = Carbon::parse($newDateTime);
            $newEndTime = $newStartTime->copy()->addMinutes($booking->duration_minutes);

            $validation = $this->policyService->validateRescheduleRequest($booking, [
                'new_start_time' => $newStartTime->toISOString()
            ]);

            if (!$validation['allowed']) {
                return $validation;
            }

            return [
                'allowed' => true,
                'original' => [
                    'start_time' => $booking->start_time,
                    'end_time' => $booking->end_time,
                    'formatted_start' => $booking->start_time->format('d/m/Y H:i'),
                    'formatted_end' => $booking->end_time->format('H:i')
                ],
                'new' => [
                    'start_time' => $newStartTime,
                    'end_time' => $newEndTime,
                    'formatted_start' => $newStartTime->format('d/m/Y H:i'),
                    'formatted_end' => $newEndTime->format('H:i')
                ],
                'time_difference' => $booking->start_time->diffForHumans($newStartTime, true),
                'same_day' => $booking->start_time->isSameDay($newStartTime)
            ];
        } catch (\Exception $e) {
            return [
                'allowed' => false,
                'reason' => 'Ugyldigt dato/tid format',
                'code' => 'invalid_datetime'
            ];
        }
    }
}