<?php

namespace Tests\Unit\Services\Auth;

use Tests\TestCase;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\TwoFactorService;
use App\Services\Auth\SessionService;
use App\Services\Auth\PasswordService;
use App\Models\Tenant\User;
use App\Models\Tenant\LoginAttempt;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Carbon\Carbon;

class AuthenticationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected AuthenticationService $authService;
    protected $twoFactorService;
    protected $sessionService;
    protected $passwordService;
    protected $tenant;
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTestTenant();

        // Mock dependencies
        $this->twoFactorService = Mockery::mock(TwoFactorService::class);
        $this->sessionService = Mockery::mock(SessionService::class);
        $this->passwordService = Mockery::mock(PasswordService::class);

        $this->authService = new AuthenticationService(
            $this->twoFactorService,
            $this->sessionService,
            $this->passwordService
        );

        // Create test user
        $this->user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'failed_login_attempts' => 0,
            'account_locked_until' => null,
        ]);

        Cache::flush();
    }

    /** @test */
    public function it_can_authenticate_user_with_valid_credentials()
    {
        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        // Mock session creation
        $mockSession = (object) [
            'session_id' => 'test-session-id',
            'device_info' => 'Test Device'
        ];

        $this->sessionService
            ->shouldReceive('createSession')
            ->once()
            ->with($this->user, $request, false)
            ->andReturn($mockSession);

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertTrue($result['success']);
        $this->assertEquals($this->user->id, $result['user']->id);
        $this->assertEquals('test-session-id', $result['token']);

        // Verify login attempt was recorded
        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'success',
            'ip_address' => '192.168.1.1',
        ]);

        // Verify security event was logged
        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGIN,
        ]);
    }

    /** @test */
    public function it_rejects_invalid_credentials()
    {
        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'wrongpassword',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Invalid credentials.', $result['error']);
        $this->assertEquals('INVALID_CREDENTIALS', $result['code']);

        // Verify failed login attempt was recorded
        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'failed',
            'reason' => 'Invalid password',
        ]);

        // Verify user's failed attempts counter was incremented
        $this->assertEquals(1, $this->user->fresh()->failed_login_attempts);
    }

    /** @test */
    public function it_rejects_login_for_nonexistent_user()
    {
        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'nonexistent@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Invalid credentials.', $result['error']);
        $this->assertEquals('INVALID_CREDENTIALS', $result['code']);

        // Verify failed login attempt was recorded
        $this->assertDatabaseHas('login_attempts', [
            'email' => 'nonexistent@example.com',
            'status' => 'failed',
            'reason' => 'User not found',
        ]);
    }

    /** @test */
    public function it_blocks_login_for_inactive_account()
    {
        $this->user->update(['is_active' => false]);
        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Account is inactive.', $result['error']);
        $this->assertEquals('ACCOUNT_INACTIVE', $result['code']);

        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'blocked',
            'reason' => 'Account inactive',
        ]);
    }

    /** @test */
    public function it_blocks_login_for_locked_account()
    {
        $this->user->update([
            'account_locked_until' => now()->addHours(1),
            'failed_login_attempts' => 5,
        ]);

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Account is locked. Please contact support.', $result['error']);
        $this->assertEquals('ACCOUNT_LOCKED', $result['code']);

        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'blocked',
            'reason' => 'Account locked',
        ]);

        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_SUSPICIOUS_ACTIVITY,
            'severity' => SecurityEvent::SEVERITY_HIGH,
        ]);
    }

    /** @test */
    public function it_enforces_rate_limiting_by_email()
    {
        // Create multiple failed attempts to trigger rate limiting
        for ($i = 0; $i < 6; $i++) {
            LoginAttempt::factory()->create([
                'email' => 'test@example.com',
                'status' => 'failed',
                'attempted_at' => now()->subMinutes(5),
            ]);
        }

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Too many login attempts. Please try again later.', $result['error']);
        $this->assertEquals('RATE_LIMITED', $result['code']);

        $this->assertDatabaseHas('login_attempts', [
            'email' => 'test@example.com',
            'status' => 'blocked',
            'reason' => 'Rate limited',
        ]);
    }

    /** @test */
    public function it_enforces_rate_limiting_by_ip()
    {
        // Create multiple failed attempts from same IP
        for ($i = 0; $i < 11; $i++) {
            LoginAttempt::factory()->create([
                'ip_address' => '192.168.1.1',
                'status' => 'failed',
                'attempted_at' => now()->subMinutes(5),
            ]);
        }

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('RATE_LIMITED', $result['code']);
    }

    /** @test */
    public function it_requires_password_change_when_expired()
    {
        $this->user->update([
            'password_expires_at' => now()->subDays(1),
        ]);

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Password must be changed.', $result['error']);
        $this->assertEquals('PASSWORD_EXPIRED', $result['code']);
        $this->assertEquals($this->user->id, $result['user_id']);
    }

    /** @test */
    public function it_requires_two_factor_authentication_when_enabled()
    {
        $this->user->update([
            'two_factor_enabled' => true,
            'requires_2fa' => true,
        ]);

        $this->twoFactorService
            ->shouldReceive('hasBackupCodes')
            ->once()
            ->with($this->user)
            ->andReturn(true);

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertTrue($result['requires_2fa']);
        $this->assertTrue($result['backup_codes_available']);
        $this->assertEquals('TWO_FACTOR_REQUIRED', $result['code']);
        $this->assertNotNull($result['temp_token']);

        // Verify temp session was created in cache
        $cacheKey = "temp_2fa_session:{$result['temp_token']}";
        $sessionData = Cache::get($cacheKey);
        $this->assertNotNull($sessionData);
        $this->assertEquals($this->user->id, $sessionData['user_id']);
    }

    /** @test */
    public function it_requires_two_factor_setup_when_not_configured()
    {
        $this->user->update([
            'two_factor_enabled' => false,
            'requires_2fa' => true,
        ]);

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertTrue($result['requires_2fa_setup']);
        $this->assertEquals('TWO_FACTOR_SETUP_REQUIRED', $result['code']);
        $this->assertNotNull($result['temp_token']);
    }

    /** @test */
    public function it_can_verify_2fa_and_complete_login()
    {
        // Setup user with 2FA
        $this->user->update([
            'two_factor_enabled' => true,
            'requires_2fa' => true,
        ]);

        // Create temp session
        $tempToken = 'test-temp-token';
        Cache::put("temp_2fa_session:{$tempToken}", [
            'user_id' => $this->user->id,
            'ip_address' => '192.168.1.1',
            'user_agent' => 'Mozilla/5.0',
            'created_at' => now()->timestamp
        ], 300);

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        // Mock 2FA verification
        $this->twoFactorService
            ->shouldReceive('verifyCode')
            ->once()
            ->with($this->user, '123456')
            ->andReturn(['valid' => true, 'method' => 'totp']);

        // Mock session creation
        $mockSession = (object) [
            'session_id' => 'test-session-id',
            'device_info' => 'Test Device'
        ];

        $this->sessionService
            ->shouldReceive('createSession')
            ->once()
            ->with($this->user, $request, false)
            ->andReturn($mockSession);

        $result = $this->authService->verify2FAAndLogin(
            $tempToken,
            '123456',
            $request
        );

        $this->assertTrue($result['success']);
        $this->assertEquals($this->user->id, $result['user']->id);
        $this->assertEquals('test-session-id', $result['token']);

        // Verify temp session was cleared
        $this->assertNull(Cache::get("temp_2fa_session:{$tempToken}"));
    }

    /** @test */
    public function it_rejects_invalid_2fa_code()
    {
        $tempToken = 'test-temp-token';
        Cache::put("temp_2fa_session:{$tempToken}", [
            'user_id' => $this->user->id,
            'ip_address' => '192.168.1.1',
            'user_agent' => 'Mozilla/5.0',
            'created_at' => now()->timestamp
        ], 300);

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        // Mock 2FA verification failure
        $this->twoFactorService
            ->shouldReceive('verifyCode')
            ->once()
            ->with($this->user, '000000')
            ->andReturn(['valid' => false, 'error' => 'Invalid code', 'method' => 'totp']);

        $result = $this->authService->verify2FAAndLogin(
            $tempToken,
            '000000',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Invalid code', $result['error']);
        $this->assertEquals('INVALID_2FA_CODE', $result['code']);

        // Verify failed attempt was logged
        $this->assertDatabaseHas('login_attempts', [
            'email' => $this->user->email,
            'status' => 'failed',
            'reason' => '2FA verification failed',
        ]);

        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_2FA_FAILED,
        ]);
    }

    /** @test */
    public function it_rejects_expired_temp_token()
    {
        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        $result = $this->authService->verify2FAAndLogin(
            'invalid-token',
            '123456',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('Invalid or expired session.', $result['error']);
        $this->assertEquals('INVALID_SESSION', $result['code']);
    }

    /** @test */
    public function it_can_logout_user_successfully()
    {
        $sessionId = 'test-session-id';
        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');
        $request->setUserResolver(function () {
            return $this->user;
        });

        // Mock bearer token
        $request->headers->set('Authorization', 'Bearer ' . $sessionId);

        $this->sessionService
            ->shouldReceive('invalidateSession')
            ->once()
            ->with($sessionId);

        $result = $this->authService->logout($request);

        $this->assertTrue($result);

        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGOUT,
        ]);
    }

    /** @test */
    public function it_can_logout_from_all_devices()
    {
        $this->sessionService
            ->shouldReceive('invalidateAllUserSessions')
            ->once()
            ->with($this->user->id);

        $this->authService->logoutFromAllDevices($this->user);

        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGOUT,
        ]);
    }

    /** @test */
    public function it_detects_suspicious_login_from_new_ip()
    {
        // Create existing sessions from known IPs
        UserSession::factory()->create([
            'user_id' => $this->user->id,
            'ip_address' => '192.168.1.100',
            'created_at' => now()->subDays(5),
        ]);

        UserSession::factory()->create([
            'user_id' => $this->user->id,
            'ip_address' => '192.168.1.101',
            'created_at' => now()->subDays(10),
        ]);

        $request = $this->createMockRequest('10.0.0.1', 'Mozilla/5.0'); // New IP

        // Mock session creation
        $mockSession = (object) [
            'session_id' => 'test-session-id',
            'device_info' => 'Test Device'
        ];

        $this->sessionService
            ->shouldReceive('createSession')
            ->once()
            ->andReturn($mockSession);

        $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        // Should log suspicious activity for new IP
        $this->assertDatabaseHas('security_events', [
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_SUSPICIOUS_ACTIVITY,
            'severity' => SecurityEvent::SEVERITY_MEDIUM,
        ]);
    }

    /** @test */
    public function it_detects_multiple_rapid_logins_from_different_ips()
    {
        // Create multiple recent login events
        SecurityEvent::factory()->create([
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGIN,
            'ip_address' => '192.168.1.1',
            'occurred_at' => now()->subMinutes(30),
        ]);

        SecurityEvent::factory()->create([
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGIN,
            'ip_address' => '192.168.1.2',
            'occurred_at' => now()->subMinutes(20),
        ]);

        SecurityEvent::factory()->create([
            'user_id' => $this->user->id,
            'event_type' => SecurityEvent::EVENT_LOGIN,
            'ip_address' => '192.168.1.3',
            'occurred_at' => now()->subMinutes(10),
        ]);

        $request = $this->createMockRequest('192.168.1.4', 'Mozilla/5.0'); // 4th different IP

        // Mock session creation
        $mockSession = (object) [
            'session_id' => 'test-session-id',
            'device_info' => 'Test Device'
        ];

        $this->sessionService
            ->shouldReceive('createSession')
            ->once()
            ->andReturn($mockSession);

        $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        // Should log high severity suspicious activity
        $suspiciousEvents = SecurityEvent::where('user_id', $this->user->id)
            ->where('event_type', SecurityEvent::EVENT_SUSPICIOUS_ACTIVITY)
            ->where('severity', SecurityEvent::SEVERITY_HIGH)
            ->get();

        $this->assertGreaterThan(0, $suspiciousEvents->count());
    }

    /** @test */
    public function it_resets_failed_login_attempts_on_successful_login()
    {
        $this->user->update(['failed_login_attempts' => 3]);

        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        // Mock session creation
        $mockSession = (object) [
            'session_id' => 'test-session-id',
            'device_info' => 'Test Device'
        ];

        $this->sessionService
            ->shouldReceive('createSession')
            ->once()
            ->andReturn($mockSession);

        $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertEquals(0, $this->user->fresh()->failed_login_attempts);
    }

    /** @test */
    public function it_provides_authentication_statistics()
    {
        // Create some test data
        LoginAttempt::factory()->count(5)->create([
            'attempted_at' => now()->subHours(12),
        ]);

        SecurityEvent::factory()->count(3)->create([
            'occurred_at' => now()->subHours(6),
        ]);

        $stats = $this->authService->getAuthStats(24);

        $this->assertArrayHasKey('login_attempts', $stats);
        $this->assertArrayHasKey('security_events', $stats);
    }

    /** @test */
    public function it_handles_remember_me_functionality()
    {
        $request = $this->createMockRequest('192.168.1.1', 'Mozilla/5.0');

        // Mock session creation with remember flag
        $mockSession = (object) [
            'session_id' => 'test-session-id',
            'device_info' => 'Test Device'
        ];

        $this->sessionService
            ->shouldReceive('createSession')
            ->once()
            ->with($this->user, $request, true) // remember = true
            ->andReturn($mockSession);

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request,
            true // remember = true
        );

        $this->assertTrue($result['success']);
    }

    protected function createMockRequest(string $ip, string $userAgent): Request
    {
        $request = Request::create('/', 'POST', [], [], [], [
            'REMOTE_ADDR' => $ip,
            'HTTP_USER_AGENT' => $userAgent,
        ]);

        return $request;
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}