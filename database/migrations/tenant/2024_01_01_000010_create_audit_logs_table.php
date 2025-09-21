<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            // Actor information
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('user_type', 50)->nullable(); // customer, staff, admin, system
            $table->string('user_name', 100)->nullable(); // Cached for performance
            $table->string('user_email', 191)->nullable(); // Cached for reporting

            // Action details
            $table->string('action', 50)->index(); // created, updated, deleted, viewed, etc.
            $table->string('description', 255)->nullable(); // Human-readable description
            $table->enum('severity', ['low', 'medium', 'high', 'critical'])->default('medium')->index();

            // Target resource
            $table->string('model_type', 100)->index(); // Booking, Customer, User, etc.
            $table->unsignedBigInteger('model_id')->nullable()->index();
            $table->string('model_identifier', 255)->nullable(); // Human-readable identifier

            // Change tracking
            $table->json('old_values')->nullable(); // Previous values
            $table->json('new_values')->nullable(); // New values
            $table->json('changes')->nullable(); // Only the changed fields
            $table->json('metadata')->nullable(); // Additional context data

            // Request context
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('user_agent', 500)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('method', 10)->nullable(); // GET, POST, PUT, DELETE
            $table->string('route', 100)->nullable(); // Laravel route name

            // Session and security
            $table->string('session_id', 100)->nullable()->index();
            $table->string('request_id', 100)->nullable()->index(); // For request tracing
            $table->json('headers')->nullable(); // Important headers

            // Business context
            $table->string('business_process', 100)->nullable()->index(); // booking_flow, customer_management
            $table->string('source', 50)->nullable()->index(); // web, api, mobile_app, system
            $table->boolean('is_sensitive')->default(false)->index(); // Contains PII or sensitive data

            // Performance tracking
            $table->unsignedInteger('execution_time_ms')->nullable(); // How long the action took
            $table->unsignedInteger('memory_usage_mb')->nullable(); // Memory used

            // Compliance and reporting
            $table->boolean('gdpr_relevant')->default(false)->index(); // GDPR compliance tracking
            $table->string('legal_basis', 100)->nullable(); // GDPR legal basis
            $table->boolean('requires_notification')->default(false); // For security incidents

            // Tags and categorization
            $table->json('tags')->nullable(); // For categorization and filtering
            $table->string('category', 50)->nullable()->index(); // security, compliance, business

            $table->timestamp('created_at')->index();

            // Critical indexes for audit trail queries
            $table->index(['model_type', 'model_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['action', 'model_type', 'created_at']);
            $table->index(['severity', 'created_at']);

            // Security and compliance indexes
            $table->index(['is_sensitive', 'created_at']);
            $table->index(['gdpr_relevant', 'created_at']);
            $table->index(['ip_address', 'created_at']);
            $table->index(['session_id', 'created_at']);

            // Business intelligence indexes
            $table->index(['business_process', 'created_at']);
            $table->index(['source', 'action', 'created_at']);
            $table->index(['category', 'severity', 'created_at']);

            // Performance and monitoring indexes
            $table->index(['execution_time_ms', 'created_at']);
            $table->index(['requires_notification', 'created_at']);

            // Composite indexes for complex audit queries
            $table->index(['user_id', 'model_type', 'action', 'created_at']);
            $table->index(['model_type', 'model_id', 'action', 'created_at']);
            $table->index(['user_id', 'action', 'severity', 'created_at']);

            // Cleanup and archival indexes
            $table->index(['created_at', 'is_sensitive']);
            $table->index(['created_at', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};