<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Tenant\User;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\TwoFactorService;
use App\Services\Auth\PasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected AuthenticationService $authService;
    protected TwoFactorService $twoFactorService;
    protected PasswordService $passwordService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->authService = app(AuthenticationService::class);
        $this->twoFactorService = app(TwoFactorService::class);
        $this->passwordService = app(PasswordService::class);
    }

    /** @test */
    public function user_can_login_with_valid_credentials()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $request = Request::create('/login', 'POST');
        $request->merge([
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('user', $result);
        $this->assertArrayHasKey('session', $result);
        $this->assertEquals($user->id, $result['user']->id);
    }

    /** @test */
    public function user_cannot_login_with_invalid_credentials()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $request = Request::create('/login', 'POST');
        $request->merge([
            'email' => 'test@example.com',
            'password' => 'wrongpassword',
        ]);

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'wrongpassword',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('INVALID_CREDENTIALS', $result['code']);
    }

    /** @test */
    public function locked_user_cannot_login()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'account_locked' => true,
        ]);

        $request = Request::create('/login', 'POST');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('ACCOUNT_LOCKED', $result['code']);
    }

    /** @test */
    public function inactive_user_cannot_login()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => false,
        ]);

        $request = Request::create('/login', 'POST');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('ACCOUNT_INACTIVE', $result['code']);
    }

    /** @test */
    public function user_with_2fa_required_gets_redirected_to_2fa()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'role' => 'admin', // Admins require 2FA
            'two_factor_enabled' => true,
            'two_factor_confirmed_at' => now(),
        ]);

        $request = Request::create('/login', 'POST');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertFalse($result['success']);
        $this->assertTrue($result['requires_2fa']);
        $this->assertEquals('TWO_FACTOR_REQUIRED', $result['code']);
        $this->assertArrayHasKey('temp_token', $result);
    }

    /** @test */
    public function password_strength_validation_works()
    {
        $weakPasswords = [
            '123456',
            'password',
            'abc123',
            'qwerty',
        ];

        foreach ($weakPasswords as $password) {
            $validation = $this->passwordService->validatePasswordStrength($password);
            $this->assertFalse($validation['valid'], "Password '{$password}' should be invalid");
        }

        $strongPasswords = [
            'StrongP@ssw0rd123',
            'MySecure!Pass2023',
            'C0mpl3x#Password!',
        ];

        foreach ($strongPasswords as $password) {
            $validation = $this->passwordService->validatePasswordStrength($password);
            $this->assertTrue($validation['valid'], "Password '{$password}' should be valid");
        }
    }

    /** @test */
    public function password_history_prevents_reuse()
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        // Add password to history
        $this->passwordService->addPasswordToHistory($user, 'OldPassword123!');

        // Try to use the same password again
        $wasUsed = $this->passwordService->wasPasswordUsedRecently($user, 'OldPassword123!');
        $this->assertTrue($wasUsed);

        // New password should be allowed
        $wasUsed = $this->passwordService->wasPasswordUsedRecently($user, 'NewPassword123!');
        $this->assertFalse($wasUsed);
    }

    /** @test */
    public function two_factor_setup_generates_secret_and_backup_codes()
    {
        $user = User::factory()->create();

        $setup = $this->twoFactorService->setupTwoFactor($user);

        $this->assertArrayHasKey('secret', $setup);
        $this->assertArrayHasKey('qr_code_url', $setup);
        $this->assertArrayHasKey('backup_codes', $setup);
        $this->assertCount(8, $setup['backup_codes']); // Default backup code count
    }

    /** @test */
    public function two_factor_confirmation_enables_2fa()
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'test_secret_key',
        ]);

        // Mock Google2FA verification
        $mockGoogle2FA = $this->createMock(\PragmaRX\Google2FA\Google2FA::class);
        $mockGoogle2FA->method('verifyKey')->willReturn(true);

        $this->app->instance(\PragmaRX\Google2FA\Google2FA::class, $mockGoogle2FA);

        $result = $this->twoFactorService->confirmSetup($user, '123456');

        $this->assertTrue($result['success']);

        $user->refresh();
        $this->assertTrue($user->two_factor_enabled);
        $this->assertNotNull($user->two_factor_confirmed_at);
    }

    /** @test */
    public function failed_login_attempts_are_tracked()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $request = Request::create('/login', 'POST');

        // Make multiple failed attempts
        for ($i = 0; $i < 3; $i++) {
            $this->authService->attemptLogin(
                'test@example.com',
                'wrongpassword',
                $request
            );
        }

        $user->refresh();
        $this->assertEquals(3, $user->failed_login_attempts);
    }

    /** @test */
    public function account_gets_locked_after_max_failed_attempts()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $request = Request::create('/login', 'POST');

        // Make max failed attempts (default is 5)
        for ($i = 0; $i < 5; $i++) {
            $this->authService->attemptLogin(
                'test@example.com',
                'wrongpassword',
                $request
            );
        }

        $user->refresh();
        $this->assertTrue($user->account_locked);
        $this->assertNotNull($user->account_locked_at);
    }

    /** @test */
    public function successful_login_resets_failed_attempts()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
            'failed_login_attempts' => 3,
        ]);

        $request = Request::create('/login', 'POST');

        $result = $this->authService->attemptLogin(
            'test@example.com',
            'password123',
            $request
        );

        $this->assertTrue($result['success']);

        $user->refresh();
        $this->assertEquals(0, $user->failed_login_attempts);
    }
}