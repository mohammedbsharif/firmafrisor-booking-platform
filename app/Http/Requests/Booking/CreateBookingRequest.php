<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class CreateBookingRequest extends FormRequest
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
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'assigned_staff_id' => ['nullable', 'integer', 'exists:users,id'],
            'start_time' => ['required', 'date', 'after:now'],
            'end_time' => ['required', 'date', 'after:start_time'],
            'timezone' => ['nullable', 'string', 'timezone'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
            'staff_notes' => ['nullable', 'string', 'max:1000'],
            'booking_source' => ['nullable', 'string', Rule::in(['online', 'phone', 'walk_in', 'app', 'staff'])],
            'booking_channel' => ['nullable', 'string', 'max:50'],
            'additional_charges' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'is_first_visit' => ['nullable', 'boolean'],
            'vip_treatment' => ['nullable', 'boolean'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
            'payment_required' => ['nullable', 'boolean'],
            'payment_data' => ['nullable', 'array'],
            'payment_data.payment_method' => ['required_if:payment_required,true', 'string'],
            'payment_data.amount' => ['required_if:payment_required,true', 'numeric', 'min:0'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'customer_id' => 'customer',
            'service_id' => 'service',
            'location_id' => 'location',
            'assigned_staff_id' => 'staff member',
            'start_time' => 'start time',
            'end_time' => 'end time',
            'customer_notes' => 'customer notes',
            'staff_notes' => 'staff notes',
            'booking_source' => 'booking source',
            'additional_charges' => 'additional charges',
            'discount_amount' => 'discount amount',
            'is_first_visit' => 'first visit',
            'vip_treatment' => 'VIP treatment',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'start_time.after' => 'The booking must be scheduled for a future time.',
            'end_time.after' => 'The end time must be after the start time.',
            'customer_id.exists' => 'The selected customer does not exist.',
            'service_id.exists' => 'The selected service does not exist.',
            'location_id.exists' => 'The selected location does not exist.',
            'assigned_staff_id.exists' => 'The selected staff member does not exist.',
            'payment_data.payment_method.required_if' => 'Payment method is required when payment is required.',
            'payment_data.amount.required_if' => 'Payment amount is required when payment is required.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Ensure timezone is set
        if (!$this->has('timezone')) {
            $this->merge(['timezone' => config('app.timezone')]);
        }

        // Convert string booleans to actual booleans
        $this->merge([
            'is_first_visit' => $this->boolean('is_first_visit'),
            'vip_treatment' => $this->boolean('vip_treatment'),
            'payment_required' => $this->boolean('payment_required'),
        ]);

        // Ensure numeric fields are properly formatted
        if ($this->has('additional_charges')) {
            $this->merge(['additional_charges' => floatval($this->input('additional_charges'))]);
        }
        if ($this->has('discount_amount')) {
            $this->merge(['discount_amount' => floatval($this->input('discount_amount'))]);
        }
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Custom validation: Check if start_time is in business hours
            if (!$validator->errors()->has('start_time') && !$validator->errors()->has('location_id')) {
                $this->validateBusinessHours($validator);
            }

            // Custom validation: Check minimum advance booking time
            if (!$validator->errors()->has('start_time')) {
                $this->validateAdvanceBookingTime($validator);
            }

            // Custom validation: Validate duration consistency with service
            if (!$validator->errors()->has('start_time') && !$validator->errors()->has('end_time') && !$validator->errors()->has('service_id')) {
                $this->validateServiceDuration($validator);
            }
        });
    }

    /**
     * Validate business hours
     */
    protected function validateBusinessHours($validator): void
    {
        try {
            $location = \App\Models\Tenant\Location::find($this->input('location_id'));
            $startTime = Carbon::parse($this->input('start_time'));

            if ($location) {
                $dayOfWeek = $startTime->dayOfWeek;
                $operatingHours = $location->getOperatingHours($dayOfWeek);

                if (!$operatingHours) {
                    $validator->errors()->add('start_time', 'The location is closed on this day.');
                    return;
                }

                $openTime = Carbon::parse($startTime->format('Y-m-d') . ' ' . $operatingHours['open']);
                $closeTime = Carbon::parse($startTime->format('Y-m-d') . ' ' . $operatingHours['close']);

                if ($startTime->lt($openTime) || $startTime->gt($closeTime)) {
                    $validator->errors()->add('start_time', 'The booking time is outside business hours.');
                }
            }
        } catch (\Exception $e) {
            // Ignore validation errors here, they'll be caught by the service layer
        }
    }

    /**
     * Validate minimum advance booking time
     */
    protected function validateAdvanceBookingTime($validator): void
    {
        $startTime = Carbon::parse($this->input('start_time'));
        $minAdvanceHours = 2; // This could come from settings

        if ($startTime->diffInHours(now()) < $minAdvanceHours) {
            $validator->errors()->add('start_time', "Bookings must be made at least {$minAdvanceHours} hours in advance.");
        }
    }

    /**
     * Validate service duration
     */
    protected function validateServiceDuration($validator): void
    {
        try {
            $service = \App\Models\Tenant\Service::find($this->input('service_id'));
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
}