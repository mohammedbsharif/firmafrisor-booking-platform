<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'first_name' => [
                'required',
                'string',
                'max:50',
                'regex:/^[a-zA-Z\s\-\'\.]+$/',
            ],
            'last_name' => [
                'required',
                'string',
                'max:50',
                'regex:/^[a-zA-Z\s\-\'\.]+$/',
            ],
            'phone' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^[\+]?[0-9\s\-\(\)\.]+$/',
            ],
            'timezone' => [
                'required',
                'string',
                Rule::in(timezone_identifiers_list()),
            ],
            'locale' => [
                'required',
                'string',
                Rule::in(['da_DK', 'en_US', 'en_GB', 'sv_SE', 'no_NO']),
            ],
            'notification_preferences' => [
                'nullable',
                'array',
            ],
            'notification_preferences.email_bookings' => [
                'boolean',
            ],
            'notification_preferences.email_reminders' => [
                'boolean',
            ],
            'notification_preferences.email_security' => [
                'boolean',
            ],
            'notification_preferences.sms_bookings' => [
                'boolean',
            ],
            'notification_preferences.sms_reminders' => [
                'boolean',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'First name is required.',
            'first_name.max' => 'First name cannot exceed 50 characters.',
            'first_name.regex' => 'First name contains invalid characters.',
            'last_name.required' => 'Last name is required.',
            'last_name.max' => 'Last name cannot exceed 50 characters.',
            'last_name.regex' => 'Last name contains invalid characters.',
            'phone.max' => 'Phone number cannot exceed 20 characters.',
            'phone.regex' => 'Phone number format is invalid.',
            'timezone.required' => 'Timezone is required.',
            'timezone.in' => 'Invalid timezone selected.',
            'locale.required' => 'Language is required.',
            'locale.in' => 'Invalid language selected.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'first_name' => 'first name',
            'last_name' => 'last name',
            'phone' => 'phone number',
            'timezone' => 'timezone',
            'locale' => 'language',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => trim($this->first_name ?? ''),
            'last_name' => trim($this->last_name ?? ''),
            'phone' => $this->phone ? trim($this->phone) : null,
        ]);
    }
}