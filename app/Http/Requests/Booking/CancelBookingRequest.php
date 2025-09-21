<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelBookingRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:500'],
            'cancel_type' => ['nullable', 'string', Rule::in(['customer', 'staff', 'system'])],
            'refund_requested' => ['nullable', 'boolean'],
            'force_cancel' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'reason' => 'cancellation reason',
            'cancel_type' => 'cancellation type',
            'refund_requested' => 'refund request',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'A cancellation reason is required.',
            'reason.max' => 'The cancellation reason cannot exceed 500 characters.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Convert string booleans to actual booleans
        $this->merge([
            'refund_requested' => $this->boolean('refund_requested'),
            'force_cancel' => $this->boolean('force_cancel'),
        ]);

        // Set default cancel type based on authenticated user
        if (!$this->has('cancel_type')) {
            $this->merge(['cancel_type' => 'staff']); // Default for staff cancellations
        }
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $booking = $this->route('booking');

            if ($booking && !$this->boolean('force_cancel')) {
                // Check if booking can be cancelled
                $this->validateCancellationPolicy($validator, $booking);
            }
        });
    }

    /**
     * Validate cancellation policy
     */
    protected function validateCancellationPolicy($validator, $booking): void
    {
        if (!$booking->canBeCancelled()) {
            $cancellationHours = $booking->service->cancellation_hours ?? 24;
            $validator->errors()->add('booking', "This booking cannot be cancelled less than {$cancellationHours} hours before the appointment time.");
        }
    }
}