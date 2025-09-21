<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class RescheduleBookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization handled by middleware/policies
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'start_time' => ['required', 'date', 'after:now'],
            'end_time' => ['required', 'date', 'after:start_time'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'assigned_staff_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:500'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'start_time' => 'new start time',
            'end_time' => 'new end time',
            'service_id' => 'service',
            'location_id' => 'location',
            'assigned_staff_id' => 'staff member',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'start_time.after' => 'The new booking time must be in the future.',
            'end_time.after' => 'The end time must be after the start time.',
            'service_id.exists' => 'The selected service does not exist.',
            'location_id.exists' => 'The selected location does not exist.',
            'assigned_staff_id.exists' => 'The selected staff member does not exist.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Get the booking being rescheduled
            $booking = $this->route('booking');

            if ($booking) {
                // Check minimum advance booking time
                $this->validateAdvanceBookingTime($validator);

                // Validate service duration consistency
                $this->validateServiceDuration($validator, $booking);

                // Check reschedule limits
                $this->validateRescheduleLimit($validator, $booking);
            }
        });
    }

    /**
     * Validate minimum advance booking time
     */
    protected function validateAdvanceBookingTime($validator): void
    {
        $startTime = Carbon::parse($this->input('start_time'));
        $minAdvanceHours = 2; // This could come from settings

        if ($startTime->diffInHours(now()) < $minAdvanceHours) {
            $validator->errors()->add('start_time', "Rescheduled bookings must be at least {$minAdvanceHours} hours in advance.");
        }
    }

    /**
     * Validate service duration
     */
    protected function validateServiceDuration($validator, $booking): void
    {
        try {
            $serviceId = $this->input('service_id', $booking->service_id);
            $service = \App\Models\Tenant\Service::find($serviceId);
            $startTime = Carbon::parse($this->input('start_time'));
            $endTime = Carbon::parse($this->input('end_time'));

            if ($service) {
                $expectedDuration = $service->duration_minutes;
                $actualDuration = $startTime->diffInMinutes($endTime);

                if ($actualDuration !== $expectedDuration) {
                    $validator->errors()->add('end_time', "The booking duration must be {$expectedDuration} minutes for this service.");
                }
            }
        } catch (\Exception $e) {
            // Ignore validation errors here, they'll be caught by the service layer
        }
    }

    /**
     * Validate reschedule limit
     */
    protected function validateRescheduleLimit($validator, $booking): void
    {
        $maxReschedules = 2; // This could come from settings

        if ($booking->reschedule_count >= $maxReschedules) {
            $validator->errors()->add('booking', 'This booking has reached the maximum number of reschedules allowed.');
        }
    }
}