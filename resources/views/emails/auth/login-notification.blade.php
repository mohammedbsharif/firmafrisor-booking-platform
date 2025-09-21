@component('mail::message')
# New Login Detected

Hello {{ $user->first_name }},

We detected a new login to your {{ $appName }} account.

## Login Details
- **Time:** {{ $loginData['timestamp'] ?? 'Unknown' }}
- **IP Address:** {{ $loginData['ip_address'] ?? 'Unknown' }}
- **Device:** {{ $loginData['device'] ?? 'Unknown' }}
- **Location:** {{ $loginData['location'] ?? 'Unknown' }}

@if ($loginData['is_new_device'] ?? false)
@component('mail::panel')
**New Device Alert**
This login was from a device we haven't seen before. If this was you, you can safely ignore this message.
@endcomponent
@endif

If this was you, no action is needed. If you don't recognize this login, please secure your account immediately:

@component('mail::button', ['url' => route('profile.security')])
Review Security Settings
@endcomponent

## What to do if this wasn't you:
1. Change your password immediately
2. Review your account activity
3. Enable two-factor authentication if not already enabled
4. Contact support if you need assistance

Thanks,<br>
{{ $appName }} Security Team

---
*This is an automated security notification. For your protection, please do not reply to this email.*
@endcomponent