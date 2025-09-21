<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->index();
            $table->string('slug', 50)->unique();
            $table->string('database', 100)->unique();
            $table->string('email', 191)->index();
            $table->string('phone', 20)->nullable();
            $table->string('business_type', 50)->default('salon')->index();
            $table->string('timezone', 50)->default('Europe/Copenhagen');
            $table->string('currency', 3)->default('DKK');
            $table->string('locale', 5)->default('da_DK');

            // Subscription and billing
            $table->enum('status', ['active', 'suspended', 'cancelled', 'trial'])->default('trial')->index();
            $table->string('plan', 50)->default('basic')->index();
            $table->decimal('monthly_price', 8, 2)->default(0);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('subscription_ends_at')->nullable();
            $table->timestamp('last_payment_at')->nullable();

            // Limits and quotas
            $table->unsignedInteger('max_users')->default(5);
            $table->unsignedInteger('max_locations')->default(1);
            $table->unsignedInteger('max_services')->default(50);
            $table->unsignedInteger('max_monthly_bookings')->default(1000);

            // Feature flags
            $table->json('features')->nullable(); // SMS, email, online booking, etc.
            $table->json('settings')->nullable(); // Company-specific settings
            $table->json('branding')->nullable(); // Logo, colors, etc.

            // Performance and monitoring
            $table->unsignedInteger('current_monthly_bookings')->default(0);
            $table->decimal('storage_used_mb', 10, 2)->default(0);
            $table->timestamp('last_activity_at')->nullable()->index();

            // GDPR and compliance
            $table->string('data_processor_agreement', 500)->nullable();
            $table->timestamp('gdpr_accepted_at')->nullable();
            $table->json('gdpr_settings')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Indexes for performance
            $table->index(['status', 'plan']);
            $table->index(['created_at', 'status']);
            $table->index(['trial_ends_at', 'status']);
            $table->index(['subscription_ends_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};