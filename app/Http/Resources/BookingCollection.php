<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class BookingCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection,
            'meta' => [
                'total_bookings' => $this->collection->count(),
                'status_breakdown' => $this->getStatusBreakdown(),
                'payment_status_breakdown' => $this->getPaymentStatusBreakdown(),
                'total_revenue' => $this->getTotalRevenue(),
                'average_booking_value' => $this->getAverageBookingValue(),
            ],
        ];
    }

    /**
     * Get status breakdown
     */
    protected function getStatusBreakdown(): array
    {
        return $this->collection->groupBy('status')->map(function ($bookings, $status) {
            return [
                'count' => $bookings->count(),
                'percentage' => round(($bookings->count() / $this->collection->count()) * 100, 1),
            ];
        })->toArray();
    }

    /**
     * Get payment status breakdown
     */
    protected function getPaymentStatusBreakdown(): array
    {
        return $this->collection->groupBy('payment_status')->map(function ($bookings, $status) {
            return [
                'count' => $bookings->count(),
                'percentage' => round(($bookings->count() / $this->collection->count()) * 100, 1),
                'total_amount' => $bookings->sum('total_amount'),
            ];
        })->toArray();
    }

    /**
     * Get total revenue
     */
    protected function getTotalRevenue(): array
    {
        $paidBookings = $this->collection->where('payment_status', 'paid');
        $totalAmount = $paidBookings->sum('total_amount');

        return [
            'amount' => $totalAmount,
            'formatted' => number_format($totalAmount, 0) . ' DKK',
            'booking_count' => $paidBookings->count(),
        ];
    }

    /**
     * Get average booking value
     */
    protected function getAverageBookingValue(): array
    {
        $paidBookings = $this->collection->where('payment_status', 'paid');
        $averageAmount = $paidBookings->count() > 0 ? $paidBookings->avg('total_amount') : 0;

        return [
            'amount' => round($averageAmount, 2),
            'formatted' => number_format($averageAmount, 0) . ' DKK',
        ];
    }
}