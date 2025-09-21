<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 50);
            $table->string('last_name', 50);
            $table->string('email', 191)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('phone', 20)->nullable();
            $table->string('avatar')->nullable();

            // Role and permissions
            $table->enum('role', ['admin', 'manager', 'staff'])->default('staff')->index();
            $table->json('permissions')->nullable(); // Additional granular permissions

            // Employment details
            $table->string('employee_id', 20)->nullable()->unique();
            $table->decimal('hourly_rate', 8, 2)->nullable();
            $table->json('commission_rates')->nullable(); // Service-based commission
            $table->date('hire_date')->nullable();
            $table->boolean('is_active')->default(true)->index();

            // Working preferences
            $table->json('working_hours')->nullable(); // Default weekly schedule
            $table->json('break_preferences')->nullable();
            $table->json('service_specialties')->nullable(); // Services this user specializes in

            // Authentication and security
            $table->string('remember_token')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->boolean('two_factor_enabled')->default(false);
            $table->timestamp('two_factor_disabled_at')->nullable();
            $table->json('backup_codes_used')->nullable();
            $table->timestamp('backup_codes_generated_at')->nullable();
            $table->boolean('require_2fa')->default(false);
            $table->json('trusted_devices')->nullable();
            $table->timestamp('last_login_at')->nullable()->index();
            $table->string('last_login_ip', 45)->nullable();
            $table->timestamp('last_security_check')->nullable();

            // Account security
            $table->boolean('account_locked')->default(false);
            $table->timestamp('account_locked_at')->nullable();
            $table->string('account_locked_reason')->nullable();
            $table->integer('failed_login_attempts')->default(0);
            $table->timestamp('last_failed_login_at')->nullable();

            // Password security
            $table->timestamp('password_changed_at')->nullable();
            $table->boolean('password_expired')->default(false);
            $table->timestamp('password_expires_at')->nullable();
            $table->boolean('must_change_password')->default(false);

            // Session management
            $table->integer('max_concurrent_sessions')->default(3);
            $table->timestamp('force_logout_at')->nullable();

            // Notifications and preferences
            $table->json('notification_preferences')->nullable();
            $table->string('timezone', 50)->default('Europe/Copenhagen');
            $table->string('locale', 5)->default('da_DK');

            $table->timestamps();
            $table->softDeletes();

            // Performance indexes
            $table->index(['email', 'is_active']);
            $table->index(['role', 'is_active']);
            $table->index(['created_at', 'role']);
            $table->index(['employee_id', 'is_active']);
            $table->index(['account_locked', 'is_active']);
            $table->index(['two_factor_enabled', 'require_2fa']);
            $table->index(['password_expires_at', 'must_change_password']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};