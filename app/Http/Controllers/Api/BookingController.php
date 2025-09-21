<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\CreateBookingRequest;
use App\Http\Requests\Booking\RescheduleBookingRequest;
use App\Http\Requests\Booking\CancelBookingRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\BookingCollection;
use App\Models\Tenant\Booking;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class BookingController extends Controller
{
    protected $bookingService;

    public function __construct(BookingService $bookingService)
    {
        $this->bookingService = $bookingService;
    }

    /**
     * Display a listing of bookings
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Booking::class);

        $query = Booking::with(['customer', 'service', 'location', 'assignedStaff'])
            ->orderBy('start_time', 'desc');

        // Apply filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date_from')) {
            $query->where('start_time', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('start_time', '<=', $request->date_to);
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->filled('service_id')) {
            $query->where('service_id', $request->service_id);
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', $request->location_id);
        }

        if ($request->filled('staff_id')) {
            $query->where('assigned_staff_id', $request->staff_id);
        }

        $bookings = $query->paginate($request->per_page ?? 20);

        return response()->json([
            'data' => BookingResource::collection($bookings->items()),
            'meta' => [
                'current_page' => $bookings->currentPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
                'last_page' => $bookings->lastPage(),
            ],
        ]);
    }

    /**
     * Store a newly created booking
     */
    public function store(CreateBookingRequest $request): JsonResponse
    {
        $this->authorize('create', Booking::class);

        try {
            $bookingData = $request->validated();
            $bookingData['created_by_user_id'] = auth()->id();

            $booking = $this->bookingService->createBooking($bookingData);

            return response()->json([
                'message' => 'Booking created successfully',
                'data' => new BookingResource($booking),
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create booking',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Display the specified booking
     */
    public function show(Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        $booking->load(['customer', 'service', 'location', 'assignedStaff', 'reminders']);

        return response()->json([
            'data' => new BookingResource($booking),
        ]);
    }

    /**
     * Reschedule the specified booking
     */
    public function reschedule(RescheduleBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        try {
            $rescheduleData = $request->validated();
            $rescheduleData['customer_id'] = $booking->customer_id;
            $rescheduleData['service_id'] = $rescheduleData['service_id'] ?? $booking->service_id;
            $rescheduleData['location_id'] = $rescheduleData['location_id'] ?? $booking->location_id;

            $updatedBooking = $this->bookingService->rescheduleBooking($booking, $rescheduleData);

            return response()->json([
                'message' => 'Booking rescheduled successfully',
                'data' => new BookingResource($updatedBooking),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to reschedule booking',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Cancel the specified booking
     */
    public function cancel(CancelBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->authorize('delete', $booking);

        try {
            $cancelData = $request->validated();

            $this->bookingService->cancelBooking(
                $booking,
                $cancelData['reason'],
                auth()->id(),
                $cancelData['force_cancel'] ?? false
            );

            return response()->json([
                'message' => 'Booking cancelled successfully',
                'data' => new BookingResource($booking->fresh()),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to cancel booking',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Mark booking as completed
     */
    public function complete(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        $request->validate([
            'actual_duration' => 'nullable|integer|min:1',
            'staff_notes' => 'nullable|string|max:1000',
            'service_notes' => 'nullable|string|max:1000',
        ]);

        try {
            $this->bookingService->completeBooking($booking, $request->only([
                'actual_duration',
                'staff_notes',
                'service_notes',
            ]));

            return response()->json([
                'message' => 'Booking marked as completed',
                'data' => new BookingResource($booking->fresh()),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to complete booking',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Check in customer for booking
     */
    public function checkIn(Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        if ($booking->status !== Booking::STATUS_CONFIRMED) {
            return response()->json([
                'message' => 'Only confirmed bookings can be checked in',
            ], 422);
        }

        try {
            $booking->checkIn();

            return response()->json([
                'message' => 'Customer checked in successfully',
                'data' => new BookingResource($booking->fresh()),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to check in customer',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Start service for booking
     */
    public function startService(Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        if (!in_array($booking->status, [Booking::STATUS_CONFIRMED, Booking::STATUS_CHECKED_IN])) {
            return response()->json([
                'message' => 'Service can only be started for confirmed or checked-in bookings',
            ], 422);
        }

        try {
            $booking->startService();

            return response()->json([
                'message' => 'Service started successfully',
                'data' => new BookingResource($booking->fresh()),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to start service',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Mark booking as no-show
     */
    public function markNoShow(Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        if (!in_array($booking->status, [Booking::STATUS_CONFIRMED, Booking::STATUS_PENDING])) {
            return response()->json([
                'message' => 'Only confirmed or pending bookings can be marked as no-show',
            ], 422);
        }

        try {
            $booking->markAsNoShow();

            return response()->json([
                'message' => 'Booking marked as no-show',
                'data' => new BookingResource($booking->fresh()),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to mark booking as no-show',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Add customer feedback to booking
     */
    public function addFeedback(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'feedback' => 'nullable|string|max:1000',
        ]);

        if ($booking->status !== Booking::STATUS_COMPLETED) {
            return response()->json([
                'message' => 'Feedback can only be added to completed bookings',
            ], 422);
        }

        try {
            $booking->addFeedback(
                $request->rating,
                $request->feedback
            );

            return response()->json([
                'message' => 'Feedback added successfully',
                'data' => new BookingResource($booking->fresh()),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to add feedback',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Get booking statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Booking::class);

        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'location_id' => 'nullable|integer|exists:locations,id',
            'service_id' => 'nullable|integer|exists:services,id',
            'staff_id' => 'nullable|integer|exists:users,id',
        ]);

        $startDate = Carbon::parse($request->date_from);
        $endDate = Carbon::parse($request->date_to);

        $filters = $request->only(['location_id', 'service_id', 'staff_id']);

        $stats = $this->bookingService->getBookingStats($startDate, $endDate, $filters);

        return response()->json([
            'data' => $stats,
            'period' => [
                'from' => $startDate->toDateString(),
                'to' => $endDate->toDateString(),
            ],
        ]);
    }
}