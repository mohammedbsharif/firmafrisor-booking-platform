@component('mail::message')
# Reset Your Password

Hello {{ $user->first_name }},

You are receiving this email because we received a password reset request for your {{ $appName }} account.

@component('mail::button', ['url' => $resetUrl])
Reset Password
@endcomponent

This password reset link will expire in {{ $expiresIn }} minutes.

## Request Details
- **Time:** {{ $requestData['timestamp'] ?? 'Unknown' }}
- **IP Address:** {{ $requestData['ip_address'] ?? 'Unknown' }}
- **User Agent:** {{ Str::limit($requestData['user_agent'] ?? 'Unknown', 50) }}

@component('mail::panel')
**Security Notice**
If you did not request a password reset, no further action is required. Your account remains secure.
@endcomponent

## For your security:
- Never share this reset link with anyone
- The link is only valid for {{ $expiresIn }} minutes
- If you didn't request this, you can safely ignore this email
- Consider enabling two-factor authentication for extra security

If you're having trouble clicking the "Reset Password" button, copy and paste the URL below into your web browser:

{{ $resetUrl }}

Thanks,<br>
{{ $appName }} Team

---
*This is an automated message. Please do not reply to this email.*
@endcomponent