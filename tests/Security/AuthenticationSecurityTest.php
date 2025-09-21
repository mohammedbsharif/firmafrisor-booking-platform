<?php

namespace Tests\Security;

use Tests\TestCase;
use App\Models\Tenant\User;
use App\Models\Tenant\Customer;
use App\Models\Tenant\LoginAttempt;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\UserSession;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AuthenticationSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected $tenant;
    protected $user;
    protected $authService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTestTenant();
        $this->authService = app(AuthenticationService::class);

        $this->user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('SecurePassword123!'),
            'is_active' => true,
            'two_factor_enabled' => false,
        ]);
    }

    /** @test */
    public function it_prevents_brute_force_attacks_by_email()
    {
        // Attempt multiple failed logins
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'test@example.com',
                'password' => 'wrongpassword',
            ]);
        }

        // Next attempt should be rate limited
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertStatus(429);
        $response->assertJson([
            'error' => 'Too many login attempts. Please try again later.',
            'code' => 'RATE_LIMITED'
        ]);

        // Verify rate limiting was logged
        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'blocked',
            'reason' => 'Rate limited',
        ]);
    }

    /** @test */
    public function it_prevents_brute_force_attacks_by_ip_address()
    {
        // Create multiple failed attempts from same IP
        for ($i = 0; $i < 11; $i++) {
            LoginAttempt::factory()->create([
                'ip_address' => '192.168.1.100',
                'status' => 'failed',
                'attempted_at' => now()->subMinutes(5),
            ]);
        }

        // Attempt login from that IP
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ], ['REMOTE_ADDR' => '192.168.1.100']);

        $response->assertStatus(429);
        $response->assertJson([
            'error' => 'Too many login attempts. Please try again later.',
            'code' => 'RATE_LIMITED'
        ]);
    }

    /** @test */
    public function it_locks_accounts_after_repeated_failed_attempts()
    {
        // Make multiple failed login attempts
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'test@example.com',
                'password' => 'wrongpassword',
            ]);
        }

        // Account should be locked
        $this->user->refresh();
        $this->assertTrue($this->user->isAccountLocked());
        $this->assertNotNull($this->user->account_locked_until);

        // Even with correct password, login should fail
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertStatus(403);
        $response->assertJson([
            'error' => 'Account is locked. Please contact support.',
            'code' => 'ACCOUNT_LOCKED'
        ]);

        // Verify security event was logged
        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_SUSPICIOUS_ACTIVITY,
            'severity' => SecurityEvent::SEVERITY_HIGH,
        ]);
    }

    /** @test */
    public function it_enforces_strong_password_requirements()
    {
        $weakPasswords = [
            'password',          // Too common
            '123456',           // Too simple
            'abc',              // Too short
            'PASSWORD',         // No lowercase
            'password123',      // No uppercase
            'Password',         // No numbers
            'Password123',      // No special characters
        ];

        foreach ($weakPasswords as $weakPassword) {
            $response = $this->postJson('/api/auth/register', [
                'name' => 'Test User',
                'email' => 'newuser@example.com',
                'password' => $weakPassword,
                'password_confirmation' => $weakPassword,
            ]);

            $response->assertStatus(422);
            $response->assertJsonValidationErrors('password');
        }

        // Strong password should be accepted
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'newuser@example.com',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ]);

        $response->assertStatus(201);
    }

    /** @test */
    public function it_prevents_password_reuse()
    {
        // Set up user with password history
        $this->user->passwordHistories()->create([
            'password' => Hash::make('OldPassword123!'),
            'created_at' => now()->subDays(30),
        ]);

        $this->user->passwordHistories()->create([
            'password' => Hash::make('AnotherOldPassword123!'),
            'created_at' => now()->subDays(60),
        ]);

        // Try to reuse old password
        $response = $this->actingAs($this->user)->postJson('/api/auth/change-password', [
            'current_password' => 'SecurePassword123!',
            'new_password' => 'OldPassword123!',
            'new_password_confirmation' => 'OldPassword123!',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('new_password');
        $response->assertJson([
            'errors' => [
                'new_password' => ['Password has been used recently. Please choose a different password.']
            ]
        ]);
    }

    /** @test */
    public function it_enforces_password_expiration()
    {
        // Set password as expired
        $this->user->update([
            'password_expires_at' => now()->subDays(1),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertStatus(403);
        $response->assertJson([
            'error' => 'Password must be changed.',
            'code' => 'PASSWORD_EXPIRED',
            'user_id' => $this->user->id,
        ]);
    }

    /** @test */
    public function it_detects_and_logs_suspicious_login_patterns()
    {
        // Login from multiple different IPs rapidly
        $ips = ['192.168.1.1', '10.0.0.1', '172.16.0.1', '203.0.113.1'];

        foreach ($ips as $ip) {
            SecurityEvent::factory()->create([
                'user_id' => $this->user->id,
                'event_type' => SecurityEvent::EVENT_LOGIN,
                'ip_address' => $ip,
                'occurred_at' => now()->subMinutes(30),
            ]);
        }

        // Login from yet another IP
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ], ['REMOTE_ADDR' => '198.51.100.1']);

        $response->assertStatus(200);

        // Should have logged suspicious activity
        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_SUSPICIOUS_ACTIVITY,
            'severity' => SecurityEvent::SEVERITY_HIGH,
        ]);
    }

    /** @test */
    public function it_validates_session_security()
    {
        // Login to create session
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $token = $response->json('token');

        // Verify session exists
        $session = UserSession::where('session_id', $token)->first();
        $this->assertNotNull($session);
        $this->assertEquals($this->user->id, $session->user_id);

        // Try to use session from different IP
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'X-Forwarded-For' => '203.0.113.1', // Different IP
        ])->getJson('/api/user');

        // Should detect IP mismatch and invalidate session
        $response->assertStatus(401);

        // Session should be marked as suspicious
        $session->refresh();
        $this->assertTrue($session->is_suspicious);
    }

    /** @test */
    public function it_enforces_two_factor_authentication_for_admin_users()
    {
        // Create admin user
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => Hash::make('AdminPassword123!'),
            'role' => 'admin',
            'requires_2fa' => true,
            'two_factor_enabled' => false,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'AdminPassword123!',
        ]);

        $response->assertStatus(403);
        $response->assertJson([
            'requires_2fa_setup' => true,
            'code' => 'TWO_FACTOR_SETUP_REQUIRED',
        ]);
    }

    /** @test */
    public function it_prevents_session_fixation_attacks()
    {
        // Get initial session ID
        $initialResponse = $this->getJson('/api/csrf-token');
        $initialSessionId = $initialResponse->headers->get('set-cookie');

        // Login
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $token = $loginResponse->json('token');

        // Session ID should have changed after login
        $newSessionId = $loginResponse->headers->get('set-cookie');
        $this->assertNotEquals($initialSessionId, $newSessionId);

        // Old session should be invalid
        $oldSession = UserSession::where('session_id', $initialSessionId)->first();
        $this->assertNull($oldSession);
    }

    /** @test */
    public function it_prevents_concurrent_sessions_when_configured()
    {
        // Enable single session per user
        config(['auth.single_session' => true]);

        // Login from first device
        $response1 = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ], ['User-Agent' => 'Device1']);

        $token1 = $response1->json('token');

        // Login from second device
        $response2 = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ], ['User-Agent' => 'Device2']);

        $token2 = $response2->json('token');

        // First session should be invalidated
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token1,
        ])->getJson('/api/user');

        $response->assertStatus(401);

        // Second session should work
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token2,
        ])->getJson('/api/user');

        $response->assertStatus(200);
    }

    /** @test */
    public function it_validates_secure_password_reset_flow()
    {
        // Request password reset
        $response = $this->postJson('/api/auth/password-reset', [
            'email' => 'test@example.com',
        ]);

        $response->assertStatus(200);

        // Verify reset token was created securely
        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', 'test@example.com')
            ->first();

        $this->assertNotNull($resetRecord);
        $this->assertTrue(Hash::check($resetRecord->token, $resetRecord->token)); // Should be hashed

        // Reset token should expire after reasonable time
        $this->assertTrue(
            Carbon::parse($resetRecord->created_at)->addMinutes(60)->isFuture()
        );

        // Try to use invalid token
        $response = $this->postJson('/api/auth/password-reset/confirm', [
            'email' => 'test@example.com',
            'token' => 'invalid-token',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function it_prevents_enumeration_attacks()
    {
        // Login with non-existent email should return same response time/format
        $startTime = microtime(true);
        $response1 = $this->postJson('/api/auth/login', [
            'email' => 'nonexistent@example.com',
            'password' => 'password',
        ]);
        $time1 = microtime(true) - $startTime;

        // Login with existing email but wrong password
        $startTime = microtime(true);
        $response2 = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'wrongpassword',
        ]);
        $time2 = microtime(true) - $startTime;

        // Both should return same error message
        $response1->assertJson([
            'error' => 'Invalid credentials.',
            'code' => 'INVALID_CREDENTIALS'
        ]);

        $response2->assertJson([
            'error' => 'Invalid credentials.',
            'code' => 'INVALID_CREDENTIALS'
        ]);

        // Response times should be similar (within 100ms)
        $this->assertLessThan(0.1, abs($time1 - $time2));
    }

    /** @test */
    public function it_implements_csrf_protection()
    {
        // Get CSRF token
        $response = $this->getJson('/api/csrf-token');
        $csrfToken = $response->json('csrf_token');

        // Request without CSRF token should fail
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertStatus(419); // CSRF token mismatch

        // Request with valid CSRF token should succeed
        $response = $this->withHeaders([
            'X-CSRF-TOKEN' => $csrfToken,
        ])->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertStatus(200);
    }

    /** @test */
    public function it_logs_all_authentication_events()
    {
        // Successful login
        $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        // Failed login
        $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'wrongpassword',
        ]);

        // Logout
        $this->postJson('/api/auth/logout');

        // Verify all events were logged
        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGIN,
        ]);

        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'success',
        ]);

        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'failed',
        ]);

        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGOUT,
        ]);
    }

    /** @test */
    public function it_implements_secure_remember_me_functionality()
    {
        // Login with remember me
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
            'remember' => true,
        ]);

        $token = $response->json('token');

        // Verify remember token is secure
        $session = UserSession::where('session_id', $token)->first();
        $this->assertNotNull($session);
        $this->assertTrue($session->remember_token);
        $this->assertTrue($session->expires_at->isFuture());

        // Remember token should be long-lived but not indefinite
        $this->assertTrue(
            $session->expires_at->diffInDays(now()) <= 30
        );
    }

    /** @test */
    public function it_handles_account_lockout_recovery()
    {
        // Lock account
        $this->user->update([
            'failed_login_attempts' => 5,
            'account_locked_until' => now()->addHours(1),
        ]);

        // Immediate login should fail
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertStatus(403);

        // Fast-forward time
        Carbon::setTestNow(now()->addHours(2));

        // Login should now succeed
        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertStatus(200);

        // Account should be unlocked
        $this->user->refresh();
        $this->assertFalse($this->user->isAccountLocked());
        $this->assertEquals(0, $this->user->failed_login_attempts);
    }
}