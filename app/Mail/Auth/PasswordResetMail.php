<?php

namespace App\Mail\Auth;

use App\Models\Tenant\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $token,
        public array $requestData
    ) {}

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject('Reset your password')
            ->markdown('emails.auth.password-reset')
            ->with([
                'user' => $this->user,
                'token' => $this->token,
                'requestData' => $this->requestData,
                'appName' => config('app.name'),
                'resetUrl' => route('password.reset', ['token' => $this->token, 'email' => $this->user->email]),
                'expiresIn' => config('auth_security.recovery.password_reset.token_lifetime_minutes', 60),
            ]);
    }
}