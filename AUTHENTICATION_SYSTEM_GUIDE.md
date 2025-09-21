# Firmafrisør Authentication System

## Overview

This comprehensive authentication system provides enterprise-level security features for the Firmafrisør booking platform, including two-factor authentication (2FA), advanced password policies, session management, and detailed audit logging.

## Features

### 🔐 Core Authentication
- **Email/password authentication** with advanced validation
- **Time-based One-Time Password (TOTP)** 2FA support
- **Backup codes** for account recovery
- **Role-based access control** (admin, manager, staff)
- **Secure session management** with tenant isolation

### 🛡️ Security Features
- **Password policies** with complexity requirements
- **Password history** prevention (last 5 passwords)
- **Account lockout** after failed attempts
- **Rate limiting** for login attempts
- **Suspicious activity detection**
- **Device tracking and management**
- **IP-based monitoring**

### 📱 Two-Factor Authentication
- **Google Authenticator/Authy** compatible
- **QR code generation** for easy setup
- **Backup codes** with usage tracking
- **Grace period** for 2FA setup
- **Admin emergency disable**

### 🔄 Session Management
- **Secure session cookies** (HttpOnly, Secure, SameSite)
- **Configurable session timeout**
- **Concurrent session limits**
- **Device fingerprinting**
- **Session activity tracking**

### 📊 Audit & Monitoring
- **Comprehensive login logging**
- **Security event tracking**
- **Failed attempt monitoring**
- **Password change auditing**
- **2FA event logging**

## Installation & Setup

### 1. Install Dependencies

```bash
composer require pragmarx/google2fa bacon/bacon-qr-code spatie/laravel-rate-limiting
```

### 2. Run Migrations

```bash
php artisan migrate --path=database/migrations/tenant
```

### 3. Publish Configuration

```bash
php artisan vendor:publish --tag=auth-security-config
```

### 4. Environment Configuration

Add these environment variables to your `.env` file:

```env
# Authentication Security
AUTH_2FA_ENABLED=true
AUTH_2FA_REQUIRED_FOR_ADMINS=true
AUTH_PASSWORD_MIN_LENGTH=8
AUTH_PASSWORD_REQUIRE_UPPERCASE=true
AUTH_PASSWORD_REQUIRE_LOWERCASE=true
AUTH_PASSWORD_REQUIRE_NUMBERS=true
AUTH_PASSWORD_REQUIRE_SYMBOLS=true
AUTH_PASSWORD_HISTORY_COUNT=5
AUTH_SESSION_LIFETIME=120
AUTH_SESSION_MAX_CONCURRENT=3
AUTH_LOCKOUT_MAX_ATTEMPTS=5
AUTH_RATE_LIMIT_LOGIN_ATTEMPTS=5
AUTH_AUDIT_ENABLED=true
```

## Configuration

### Password Policy

Configure password requirements in `config/auth_security.php`:

```php
'passwords' => [
    'policy' => [
        'min_length' => 8,
        'max_length' => 128,
        'require_uppercase' => true,
        'require_lowercase' => true,
        'require_numbers' => true,
        'require_symbols' => true,
        'min_unique_chars' => 4,
        'max_consecutive_chars' => 3,
    ],
    'history' => [
        'enabled' => true,
        'count' => 5,
    ],
],
```

### Two-Factor Authentication

```php
'two_factor' => [
    'enabled' => true,
    'required_for_admins' => true,
    'grace_period_hours' => 24,
    'totp' => [
        'window' => 1,
        'algorithm' => 'sha1',
        'digits' => 6,
        'period' => 30,
    ],
],
```

### Rate Limiting

```php
'rate_limiting' => [
    'login' => [
        'max_attempts' => 5,
        'decay_minutes' => 15,
    ],
    '2fa' => [
        'max_attempts' => 3,
        'decay_minutes' => 10,
    ],
],
```

## Usage Examples

### Basic Authentication

```php
use App\Services\Auth\AuthenticationService;

$authService = app(AuthenticationService::class);

// Attempt login
$result = $authService->attemptLogin($email, $password, $request, $remember);

if ($result['success']) {
    // Login successful
    $user = $result['user'];
    $session = $result['session'];
} else {
    // Handle different error codes
    switch ($result['code']) {
        case 'TWO_FACTOR_REQUIRED':
            // Redirect to 2FA verification
            break;
        case 'ACCOUNT_LOCKED':
            // Show account locked message
            break;
        // ... handle other cases
    }
}
```

### Two-Factor Authentication Setup

```php
use App\Services\Auth\TwoFactorService;

$twoFactorService = app(TwoFactorService::class);

// Generate setup data
$setup = $twoFactorService->setupTwoFactor($user);

// Display QR code: $setup['qr_code_url']
// Show backup codes: $setup['backup_codes']

// Confirm setup with verification code
$result = $twoFactorService->confirmSetup($user, $verificationCode);
```

### Password Management

```php
use App\Services\Auth\PasswordService;

$passwordService = app(PasswordService::class);

// Change password with validation
$result = $passwordService->changePassword($user, $currentPassword, $newPassword);

// Check password strength
$strength = $passwordService->validatePasswordStrength($password, $user);

// Generate secure password
$password = $passwordService->generateSecurePassword(12, true);
```

### Session Management

```php
use App\Services\Auth\SessionService;

$sessionService = app(SessionService::class);

// Create new session
$session = $sessionService->createSession($user, $request, $remember);

// Get user's active sessions
$sessions = $sessionService->getUserActiveSessions($userId);

// Invalidate session
$sessionService->invalidateSession($sessionId);
```

## API Endpoints

### Authentication

```http
POST /api/auth/login
Content-Type: application/json

{
    "email": "user@example.com",
    "password": "password",
    "remember": false
}
```

### Two-Factor Authentication

```http
POST /api/auth/2fa/verify
Content-Type: application/json

{
    "temp_token": "...",
    "code": "123456"
}
```

### Profile Management

```http
GET /api/auth/me
Authorization: Bearer {token}

PUT /api/auth/profile
Authorization: Bearer {token}
Content-Type: application/json

{
    "first_name": "John",
    "last_name": "Doe",
    "timezone": "Europe/Copenhagen"
}
```

## Middleware

### RequireAuth

Protects routes requiring authentication:

```php
Route::middleware(['auth:sanctum'])->group(function () {
    // Protected routes
});
```

### RequireTwoFactor

Ensures 2FA is set up for required users:

```php
Route::middleware(['auth:sanctum', '2fa'])->group(function () {
    // Routes requiring 2FA
});
```

### RoleAuthorization

Restricts access based on user roles:

```php
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    // Admin-only routes
});

Route::middleware(['auth:sanctum', 'role:admin,manager'])->group(function () {
    // Admin or manager routes
});
```

### Rate Limiting

Prevents brute force attacks:

```php
Route::middleware(['throttle:login'])->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
});
```

## Security Best Practices

### 1. Password Security
- Enforce strong password policies
- Implement password history to prevent reuse
- Use bcrypt with appropriate cost factor
- Require password changes for new accounts

### 2. Two-Factor Authentication
- Require 2FA for administrative accounts
- Generate secure backup codes
- Implement proper TOTP validation
- Provide clear setup instructions

### 3. Session Management
- Use secure session cookies
- Implement session timeout
- Limit concurrent sessions
- Track device fingerprints

### 4. Rate Limiting
- Implement progressive delays
- Use both IP and email-based limiting
- Log all rate limit violations
- Provide clear error messages

### 5. Audit Logging
- Log all authentication events
- Include IP addresses and user agents
- Implement log retention policies
- Monitor for suspicious patterns

## Monitoring & Alerts

### Key Metrics to Monitor

1. **Failed login attempts** - Spikes may indicate attacks
2. **Account lockouts** - May indicate credential stuffing
3. **2FA failures** - Could indicate compromise attempts
4. **Password resets** - Unusual frequency may indicate issues
5. **Session anomalies** - Multiple IPs, unusual times

### Automated Alerts

The system can send notifications for:
- Multiple failed login attempts
- Account lockouts
- New device logins
- 2FA setup/disable events
- Suspicious activity patterns

### Log Analysis

```php
// Get authentication statistics
$authService = app(AuthenticationService::class);
$stats = $authService->getAuthStats(24); // Last 24 hours

// Get security events
$events = SecurityEvent::getStatistics(24);

// Get password metrics (admin only)
$passwordService = app(PasswordService::class);
$metrics = $passwordService->getSecurityMetrics();
```

## Troubleshooting

### Common Issues

1. **2FA codes not working**
   - Check device time synchronization
   - Verify TOTP window configuration
   - Ensure correct secret key

2. **Sessions expiring too quickly**
   - Check session lifetime configuration
   - Verify timezone settings
   - Review activity tracking

3. **Rate limiting too aggressive**
   - Adjust max attempts and decay time
   - Check for legitimate traffic patterns
   - Review IP-based limiting

4. **Email notifications not working**
   - Verify mail configuration
   - Check queue processing
   - Review notification settings

### Debug Mode

Enable debug logging in development:

```env
LOG_LEVEL=debug
AUTH_DEBUG=true
```

### Testing

Run the authentication test suite:

```bash
php artisan test --filter=Authentication
```

## Security Considerations

### Data Protection
- All sensitive data is encrypted at rest
- Passwords are hashed using bcrypt
- 2FA secrets are encrypted
- Session data is secure

### GDPR Compliance
- User data export functionality
- Account deletion capabilities
- Audit trail for data access
- Consent tracking

### Penetration Testing
- Regular security assessments
- Automated vulnerability scanning
- Code security reviews
- Compliance audits

## Support & Maintenance

### Regular Tasks
- Review and clean up old sessions
- Analyze security logs
- Update rate limiting rules
- Review password policies

### Updates
- Keep dependencies updated
- Monitor security advisories
- Test security patches
- Review configuration changes

### Backup & Recovery
- Regular database backups
- Session data backup
- Audit log archival
- Disaster recovery procedures

## Integration with Existing System

### Tenant Integration
The authentication system is fully integrated with the existing tenant system:

- Each tenant has isolated user data
- Authentication sessions are tenant-scoped
- Security policies can be tenant-specific
- Audit logs are tenant-separated

### Booking System Integration
- Staff authentication for admin panel
- Role-based access to booking features
- Service assignment based on permissions
- Calendar access control

### Notification Integration
- Email notifications for security events
- SMS alerts for critical events
- Slack integration for admin alerts
- Push notifications for mobile apps

For additional support or questions, please refer to the system documentation or contact the development team.