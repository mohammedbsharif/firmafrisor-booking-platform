<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();

            // Encrypted personal information (GDPR compliance)
            $table->text('first_name'); // Encrypted
            $table->text('last_name'); // Encrypted
            $table->text('email'); // Encrypted
            $table->string('email_hash', 64)->unique()->index(); // Searchable hash
            $table->text('phone')->nullable(); // Encrypted
            $table->string('phone_hash', 64)->nullable()->index(); // Searchable hash

            // Non-encrypted customer data
            $table->enum('gender', ['male', 'female', 'other', 'prefer_not_to_say'])->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('preferred_language', 5)->default('da_DK');

            // Contact preferences
            $table->boolean('email_notifications')->default(true);
            $table->boolean('sms_notifications')->default(true);
            $table->boolean('marketing_emails')->default(false);
            $table->boolean('marketing_sms')->default(false);

            // Customer profile and preferences
            $table->json('service_preferences')->nullable(); // Preferred services, staff, etc.
            $table->json('allergies_conditions')->nullable(); // Health information
            $table->text('notes')->nullable(); // Staff notes about customer
            $table->string('referral_source', 100)->nullable(); // How they found the business

            // Customer status and behavior
            $table->enum('status', ['active', 'inactive', 'blocked'])->default('active')->index();
            $table->boolean('is_vip')->default(false)->index();
            $table->unsignedInteger('loyalty_points')->default(0);
            $table->decimal('total_spent', 10, 2)->default(0)->index();
            $table->unsignedInteger('total_visits')->default(0)->index();

            // Last interaction tracking
            $table->timestamp('last_visit_at')->nullable()->index();
            $table->timestamp('last_booking_at')->nullable()->index();
            $table->timestamp('last_contact_at')->nullable();

            // GDPR compliance
            $table->timestamp('gdpr_consent_at')->nullable();
            $table->string('gdpr_consent_ip', 45)->nullable();
            $table->timestamp('gdpr_anonymized_at')->nullable()->index();
            $table->json('consent_preferences')->nullable(); // Granular consent tracking

            // Customer acquisition and lifetime value
            $table->date('first_visit_date')->nullable()->index();
            $table->decimal('average_booking_value', 8, 2)->default(0);
            $table->unsignedInteger('days_since_last_visit')->default(0)->index();

            $table->timestamps();
            $table->softDeletes();

            // Performance indexes
            $table->index(['status', 'last_visit_at']);
            $table->index(['is_vip', 'status']);
            $table->index(['total_spent', 'status']);
            $table->index(['total_visits', 'status']);
            $table->index(['last_booking_at', 'status']);
            $table->index(['created_at', 'status']);
            $table->index(['days_since_last_visit', 'status']);

            // GDPR indexes
            $table->index(['gdpr_anonymized_at', 'deleted_at']);
            $table->index(['gdpr_consent_at', 'status']);

            // Composite indexes for segmentation
            $table->index(['status', 'total_spent', 'last_visit_at']);
            $table->index(['is_vip', 'total_visits', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};