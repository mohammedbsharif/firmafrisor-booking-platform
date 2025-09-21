<?php

namespace App\Mail\Auth;

use App\Models\Tenant\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SuspiciousActivityMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public array $activityData
    ) {}

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject('Suspicious activity detected on your account')
            ->markdown('emails.auth.suspicious-activity')
            ->with([
                'user' => $this->user,
                'activityData' => $this->activityData,
                'appName' => config('app.name'),
            ]);
    }
}