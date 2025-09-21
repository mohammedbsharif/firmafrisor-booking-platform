<?php

namespace App\Mail\Auth;

use App\Models\Tenant\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LoginNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public array $loginData
    ) {}

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject('New login to your account')
            ->markdown('emails.auth.login-notification')
            ->with([
                'user' => $this->user,
                'loginData' => $this->loginData,
                'appName' => config('app.name'),
            ]);
    }
}