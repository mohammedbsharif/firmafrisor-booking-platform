<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class VerifyTwoFactorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'temp_token' => [
                'required',
                'string',
                'size:64',
            ],
            'code' => [
                'required',
                'string',
                'regex:/^[0-9A-Z]{6,8}$/',
            ],
            'remember' => [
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
            'temp_token.required' => 'Session token is required.',
            'temp_token.size' => 'Invalid session token.',
            'code.required' => '2FA code is required.',
            'code.regex' => '2FA code must be 6-8 characters (numbers or letters only).',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(preg_replace('/[^0-9A-Z]/', '', $this->code ?? '')),
            'remember' => $this->boolean('remember', false),
        ]);
    }
}