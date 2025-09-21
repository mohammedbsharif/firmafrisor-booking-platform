<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSecuritySettingsRequest extends FormRequest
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
            'max_concurrent_sessions' => [
                'nullable',
                'integer',
                'min:1',
                'max:10',
            ],
            'security_notifications' => [
                'nullable',
                'array',
            ],
            'security_notifications.login_alerts' => [
                'boolean',
            ],
            'security_notifications.failed_login_alerts' => [
                'boolean',
            ],
            'security_notifications.password_changes' => [
                'boolean',
            ],
            'security_notifications.two_factor_changes' => [
                'boolean',
            ],
            'security_notifications.suspicious_activity' => [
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
            'max_concurrent_sessions.integer' => 'Maximum concurrent sessions must be a number.',
            'max_concurrent_sessions.min' => 'Maximum concurrent sessions must be at least 1.',
            'max_concurrent_sessions.max' => 'Maximum concurrent sessions cannot exceed 10.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'max_concurrent_sessions' => 'maximum concurrent sessions',
        ];
    }
}