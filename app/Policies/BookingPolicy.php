<?php

namespace App\Policies;

use App\Models\Tenant\Booking;
use App\Models\Tenant\User;
use Illuminate\Auth\Access\Response;

class BookingPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('bookings.view') ||
               $user->hasRole(['admin', 'staff', 'manager']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Booking $booking): bool
    {
        // Admins and managers can view all bookings
        if ($user->hasRole(['admin', 'manager'])) {
            return true;
        }

        // Staff can view bookings they're assigned to
        if ($user->hasRole('staff') && $booking->assigned_staff_id === $user->id) {
            return true;
        }

        // Users with explicit permission
        if ($user->hasPermission('bookings.view')) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('bookings.create') ||
               $user->hasRole(['admin', 'staff', 'manager']);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Booking $booking): bool
    {
        // Cannot update completed or cancelled bookings (unless admin)
        if (in_array($booking->status, [Booking::STATUS_COMPLETED, Booking::STATUS_CANCELLED]) && !$user->hasRole('admin')) {
            return false;
        }

        // Admins and managers can update all bookings
        if ($user->hasRole(['admin', 'manager'])) {
            return true;
        }

        // Staff can update bookings they're assigned to
        if ($user->hasRole('staff') && $booking->assigned_staff_id === $user->id) {
            return true;
        }

        // Users with explicit permission
        if ($user->hasPermission('bookings.update')) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Booking $booking): bool
    {
        // Only admins can delete bookings
        if ($user->hasRole('admin')) {
            return true;
        }

        // Managers can cancel bookings (soft delete)
        if ($user->hasRole('manager') && $user->hasPermission('bookings.cancel')) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can cancel the booking.
     */
    public function cancel(User $user, Booking $booking): bool
    {
        // Cannot cancel already cancelled or completed bookings
        if (in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_COMPLETED])) {
            return false;
        }

        // Admins and managers can cancel any booking
        if ($user->hasRole(['admin', 'manager'])) {
            return true;
        }

        // Staff can cancel bookings they're assigned to
        if ($user->hasRole('staff') && $booking->assigned_staff_id === $user->id) {
            return true;
        }

        // Users with explicit permission
        if ($user->hasPermission('bookings.cancel')) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can reschedule the booking.
     */
    public function reschedule(User $user, Booking $booking): bool
    {
        // Cannot reschedule cancelled, completed, or no-show bookings
        if (in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_COMPLETED, Booking::STATUS_NO_SHOW])) {
            return false;
        }

        // Check reschedule limit (unless admin)
        if ($booking->reschedule_count >= 2 && !$user->hasRole('admin')) {
            return false;
        }

        // Admins and managers can reschedule any booking
        if ($user->hasRole(['admin', 'manager'])) {
            return true;
        }

        // Staff can reschedule bookings they're assigned to
        if ($user->hasRole('staff') && $booking->assigned_staff_id === $user->id) {
            return true;
        }

        // Users with explicit permission
        if ($user->hasPermission('bookings.reschedule')) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can mark booking as completed.
     */
    public function complete(User $user, Booking $booking): bool
    {
        // Only in-progress or checked-in bookings can be completed
        if (!in_array($booking->status, [Booking::STATUS_IN_PROGRESS, Booking::STATUS_CHECKED_IN, Booking::STATUS_CONFIRMED])) {
            return false;
        }

        // Admins and managers can complete any booking
        if ($user->hasRole(['admin', 'manager'])) {
            return true;
        }

        // Staff can complete bookings they're assigned to
        if ($user->hasRole('staff') && $booking->assigned_staff_id === $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can mark booking as no-show.
     */
    public function markNoShow(User $user, Booking $booking): bool
    {
        // Only confirmed or pending bookings can be marked as no-show
        if (!in_array($booking->status, [Booking::STATUS_CONFIRMED, Booking::STATUS_PENDING])) {
            return false;
        }

        // Booking must be in the past to mark as no-show
        if ($booking->start_time->isFuture()) {
            return false;
        }

        // Admins and managers can mark any booking as no-show
        if ($user->hasRole(['admin', 'manager'])) {
            return true;
        }

        // Staff can mark bookings as no-show for their assignments
        if ($user->hasRole('staff') && $booking->assigned_staff_id === $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can check in the booking.
     */
    public function checkIn(User $user, Booking $booking): bool
    {
        // Only confirmed bookings can be checked in
        if ($booking->status !== Booking::STATUS_CONFIRMED) {
            return false;
        }

        // Check-in should only be allowed on the day of or shortly before the appointment
        if ($booking->start_time->diffInHours(now()) > 2 && $booking->start_time->isFuture()) {
            return false;
        }

        // Admins, managers, and reception staff can check in
        if ($user->hasRole(['admin', 'manager', 'reception'])) {
            return true;
        }

        // Staff can check in their own bookings
        if ($user->hasRole('staff') && $booking->assigned_staff_id === $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can start service for the booking.
     */
    public function startService(User $user, Booking $booking): bool
    {
        // Only confirmed or checked-in bookings can have service started
        if (!in_array($booking->status, [Booking::STATUS_CONFIRMED, Booking::STATUS_CHECKED_IN])) {
            return false;
        }

        // Service should only be started on or after the appointment time
        if ($booking->start_time->isFuture()) {
            return false;
        }

        // Only assigned staff member can start their service
        if ($booking->assigned_staff_id === $user->id) {
            return true;
        }

        // Admins and managers can start any service
        if ($user->hasRole(['admin', 'manager'])) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can add feedback to the booking.
     */
    public function addFeedback(User $user, Booking $booking): bool
    {
        // Only completed bookings can receive feedback
        if ($booking->status !== Booking::STATUS_COMPLETED) {
            return false;
        }

        // Admins can add feedback to any booking
        if ($user->hasRole('admin')) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can force operations (bypass business rules).
     */
    public function forceOperations(User $user): bool
    {
        return $user->hasRole('admin') && $user->hasPermission('bookings.force_operations');
    }
}