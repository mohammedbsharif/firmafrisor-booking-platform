<?php

namespace App\Http\Controllers;

use App\Services\TokenService;
use App\Services\RescheduleService;
use App\Services\CancellationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class TokenActionController extends Controller
{
    protected TokenService $tokenService;
    protected RescheduleService $rescheduleService;
    protected CancellationService $cancellationService;

    public function __construct(
        TokenService $tokenService,
        RescheduleService $rescheduleService,
        CancellationService $cancellationService
    ) {
        $this->tokenService = $tokenService;
        $this->rescheduleService = $rescheduleService;
        $this->cancellationService = $cancellationService;

        // Apply rate limiting to all token actions
        $this->middleware('throttle:token-actions')->except(['show']);
    }

    /**
     * Show reschedule interface
     */
    public function showReschedule(Request $request, string $token)
    {
        $context = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ];

        $validation = $this->rescheduleService->validateRescheduleToken($token, $context);

        if (!$validation['valid']) {
            return view('booking.token-error', [
                'error' => $validation['error'],
                'message' => $validation['message'],
                'token' => $validation['token'] ?? null
            ]);
        }

        $booking = $validation['booking'];
        $availableDates = $this->rescheduleService->getAvailableDates($booking);
        $restrictions = $this->rescheduleService->getRescheduleRestrictions($booking);

        return view('booking.reschedule', [
            'token' => $validation['token'],
            'booking' => $booking,
            'available_dates' => $availableDates,
            'restrictions' => $restrictions,
            'policy' => $validation['policy']
        ]);
    }

    /**
     * Process reschedule request
     */
    public function processReschedule(Request $request, string $token)
    {
        $request->validate([
            'new_start_time' => 'required|date|after:now',
            'honeypot' => 'nullable|max:0', // Honeypot field for bot protection
        ]);

        // Check honeypot
        if ($request->filled('honeypot')) {
            Log::warning('Honeypot triggered on reschedule', [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent()
            ]);
            abort(403, 'Request blocked');
        }

        $context = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ];

        $validation = $this->rescheduleService->validateRescheduleToken($token, $context);

        if (!$validation['valid']) {
            return response()->json([
                'success' => false,
                'error' => $validation['error'],
                'message' => $validation['message']
            ], 400);
        }

        $result = $this->rescheduleService->rescheduleBooking($validation['token'], array_merge(
            $request->only(['new_start_time']),
            $context
        ));

        if ($result['success']) {
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'booking' => [
                    'booking_number' => $result['booking']->booking_number,
                    'start_time' => $result['booking']->start_time->format('d/m/Y H:i'),
                    'service_name' => $result['booking']->service->name
                ]
            ]);
        }

        return response()->json([
            'success' => false,
            'error' => $result['error'],
            'message' => $result['message']
        ], 400);
    }

    /**
     * Show cancellation interface
     */
    public function showCancellation(Request $request, string $token)
    {
        $context = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ];

        $validation = $this->cancellationService->validateCancellationToken($token, $context);

        if (!$validation['valid']) {
            return view('booking.token-error', [
                'error' => $validation['error'],
                'message' => $validation['message'],
                'token' => $validation['token'] ?? null
            ]);
        }

        $booking = $validation['booking'];
        $cancellationInfo = $this->cancellationService->getCancellationInfo($booking);
        $cancellationReasons = $this->cancellationService->getCancellationReasons();

        return view('booking.cancellation', [
            'token' => $validation['token'],
            'booking' => $booking,
            'cancellation_info' => $cancellationInfo,
            'cancellation_reasons' => $cancellationReasons,
            'policy' => $validation['policy']
        ]);
    }

    /**
     * Process cancellation request
     */
    public function processCancellation(Request $request, string $token)
    {
        $request->validate([
            'reason' => 'nullable|string|max:255',
            'honeypot' => 'nullable|max:0', // Honeypot field for bot protection
        ]);

        // Check honeypot
        if ($request->filled('honeypot')) {
            Log::warning('Honeypot triggered on cancellation', [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent()
            ]);
            abort(403, 'Request blocked');
        }

        $context = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ];

        $validation = $this->cancellationService->validateCancellationToken($token, $context);

        if (!$validation['valid']) {
            return response()->json([
                'success' => false,
                'error' => $validation['error'],
                'message' => $validation['message']
            ], 400);
        }

        $result = $this->cancellationService->cancelBooking($validation['token'], array_merge(
            $request->only(['reason']),
            $context
        ));

        if ($result['success']) {
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'booking' => [
                    'booking_number' => $result['booking']->booking_number,
                    'status' => $result['booking']->status
                ],
                'refund_info' => $result['refund_info']
            ]);
        }

        return response()->json([
            'success' => false,
            'error' => $result['error'],
            'message' => $result['message']
        ], 400);
    }

    /**
     * Show combined action selector
     */
    public function showActions(Request $request, string $token)
    {
        $context = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ];

        $validation = $this->tokenService->validateToken($token, $context);

        if (!$validation['valid']) {
            return view('booking.token-error', [
                'error' => $validation['error'],
                'message' => $validation['message'],
                'token' => $validation['token'] ?? null
            ]);
        }

        $actionToken = $validation['token'];
        $booking = $actionToken->booking;

        // Check what actions are available
        $canReschedule = $actionToken->canReschedule();
        $canCancel = $actionToken->canCancel();

        return view('booking.action-selector', [
            'token' => $actionToken,
            'booking' => $booking,
            'can_reschedule' => $canReschedule,
            'can_cancel' => $canCancel
        ]);
    }

    /**
     * Get available time slots for a date (AJAX)
     */
    public function getTimeSlots(Request $request, string $token)
    {
        $request->validate([
            'date' => 'required|date|after:today'
        ]);

        $context = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ];

        $validation = $this->rescheduleService->validateRescheduleToken($token, $context);

        if (!$validation['valid']) {
            return response()->json([
                'success' => false,
                'error' => $validation['error'],
                'message' => $validation['message']
            ], 400);
        }

        $booking = $validation['booking'];
        $timeSlots = $this->rescheduleService->getTimeSlotsForDate($booking, $request->date);

        return response()->json([
            'success' => true,
            'date' => $request->date,
            'slots' => $timeSlots
        ]);
    }

    /**
     * Preview reschedule (AJAX)
     */
    public function previewReschedule(Request $request, string $token)
    {
        $request->validate([
            'new_start_time' => 'required|date|after:now'
        ]);

        $context = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ];

        $validation = $this->rescheduleService->validateRescheduleToken($token, $context);

        if (!$validation['valid']) {
            return response()->json([
                'success' => false,
                'error' => $validation['error'],
                'message' => $validation['message']
            ], 400);
        }

        $booking = $validation['booking'];
        $preview = $this->rescheduleService->previewReschedule($booking, $request->new_start_time);

        return response()->json([
            'success' => $preview['allowed'],
            'preview' => $preview
        ]);
    }

    /**
     * Health check for token system
     */
    public function healthCheck()
    {
        $health = $this->tokenService->checkTokenSecurity();

        return response()->json([
            'status' => $health['healthy'] ? 'healthy' : 'issues',
            'details' => $health
        ], $health['healthy'] ? 200 : 500);
    }
}