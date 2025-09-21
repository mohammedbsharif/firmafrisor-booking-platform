@component('mail::message')
# Security Alert: Suspicious Activity Detected

Hello {{ $user->first_name }},

We've detected unusual activity on your {{ $appName }} account that requires your attention.

@component('mail::panel')
**{{ $activityData['event_type'] ?? 'Security Event' }}**

{{ $activityData['description'] ?? 'Suspicious activity was detected on your account.' }}
@endcomponent

## Activity Details
- **Time:** {{ $activityData['timestamp'] ?? 'Unknown' }}
- **Event:** {{ $activityData['event_type'] ?? 'Unknown' }}
- **IP Address:** {{ $activityData['ip_address'] ?? 'Unknown' }}
- **Severity:** {{ ucfirst($activityData['severity'] ?? 'medium') }}

@if (isset($activityData['additional_info']) && !empty($activityData['additional_info']))
## Additional Information
@foreach ($activityData['additional_info'] as $key => $value)
- **{{ ucfirst(str_replace('_', ' ', $key)) }}:** {{ is_array($value) ? implode(', ', $value) : $value }}
@endforeach
@endif

## Immediate Actions Required

@component('mail::button', ['url' => route('profile.security')])
Review Security Settings
@endcomponent

### What you should do now:
1. **Review your account activity** - Check for any unauthorized access
2. **Verify your login sessions** - End any sessions you don't recognize
3. **Update your password** - Use a strong, unique password
4. **Enable 2FA** - Add two-factor authentication if not already enabled
5. **Check trusted devices** - Remove any devices you don't recognize

### If this activity was not authorized:
- Change your password immediately
- Review and revoke any suspicious sessions
- Contact our support team for assistance
- Consider enabling additional security features

## Account Protection Tips
- Use a unique, strong password
- Enable two-factor authentication
- Keep your contact information up to date
- Be cautious of phishing attempts
- Log out from shared or public devices

@if ($activityData['severity'] === 'high')
@component('mail::panel')
**High Priority Security Alert**
This is a high-priority security alert. Please take immediate action to secure your account.
@endcomponent
@endif

If you have any questions or need assistance, please contact our support team immediately.

Thanks,<br>
{{ $appName }} Security Team

---
*This is an automated security alert. For your protection, please verify any requests for account information.*
@endcomponent