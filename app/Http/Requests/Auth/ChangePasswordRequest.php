<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use App\Services\Auth\PasswordService;
use Illuminate\Validation\Rule;

class ChangePasswordRequest extends FormRequest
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
            'current_password' => [
                'required',
                'string',
                'current_password',
            ],
            'new_password' => [
                'required',
                'string',
                'min:8',
                'max:128',
                'confirmed',
                'different:current_password',
                function ($attribute, $value, $fail) {
                    $passwordService = app(PasswordService::class);

                    // Check password strength
                    $validation = $passwordService->validatePasswordStrength($value, $this->user());
                    if (!$validation['valid']) {
                        $fail($validation['message']);
                        return;
                    }

                    // Check password history
                    if ($passwordService->wasPasswordUsedRecently($this->user(), $value)) {
                        $fail('This password was used recently. Please choose a different password.');
                    }
                },
            ],
            'new_password_confirmation' => [
                'required',
                'string',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Current password is required.',
            'current_password.current_password' => 'Current password is incorrect.',
            'new_password.required' => 'New password is required.',
            'new_password.min' => 'New password must be at least 8 characters.',
            'new_password.max' => 'New password cannot exceed 128 characters.',
            'new_password.confirmed' => 'Password confirmation does not match.',
            'new_password.different' => 'New password must be different from current password.',
            'new_password_confirmation.required' => 'Password confirmation is required.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'new_password' => 'new password',
            'new_password_confirmation' => 'password confirmation',
        ];
    }
}