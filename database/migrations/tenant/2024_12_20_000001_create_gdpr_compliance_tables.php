<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Consent records for granular GDPR consent tracking
        Schema::create('consent_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
            
            // Consent details
            $table->string('consent_type'); // 'service', 'marketing_email', 'marketing_sms', 'analytics', 'cookies'
            $table->enum('consent_status', ['granted', 'withdrawn', 'expired'])->default('granted');
            $table->json('consent_details')->nullable(); // Specific consent details
            
            // Legal basis for processing
            $table->enum('legal_basis', [
                'consent',
                'contract',
                'legal_obligation', 
                'vital_interests',
                'public_task',
                'legitimate_interests'
            ]);
            
            // Audit trail
            $table->string('consent_ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('granted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            
            // Version tracking for policy changes
            $table->string('privacy_policy_version', 20)->default('1.0');
            $table->string('terms_version', 20)->default('1.0');
            
            $table->timestamps();
            
            // Indexes
            $table->index(['customer_id', 'consent_type']);
            $table->index(['consent_status', 'expires_at']);
            $table->index(['granted_at', 'consent_type']);
            $table->index(['legal_basis', 'consent_status']);
        });
        
        // Data retention policies
        Schema::create('data_retention_policies', function (Blueprint $table) {
            $table->id();
            $table->string('data_type'); // 'customer', 'booking', 'communication', 'audit'
            $table->string('category'); // 'personal', 'transactional', 'marketing', 'legal'
            $table->text('description');
            
            // Retention settings
            $table->integer('retention_days');
            $table->boolean('auto_delete')->default(true);
            $table->boolean('anonymize_before_delete')->default(true);
            
            // Legal requirements
            $table->string('legal_basis')->nullable();
            $table->text('justification')->nullable();
            
            // Policy metadata
            $table->boolean('is_active')->default(true);
            $table->string('created_by')->nullable();
            $table->timestamp('effective_from');
            $table->timestamp('effective_until')->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index(['data_type', 'is_active']);
            $table->index(['effective_from', 'effective_until']);
        });
        
        // Data subject access requests (DSAR)
        Schema::create('data_subject_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_uuid')->unique();
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
            
            // Request details
            $table->enum('request_type', [
                'access',           // Right to access
                'rectification',    // Right to rectification
                'erasure',         // Right to be forgotten
                'portability',     // Right to data portability
                'restrict',        // Right to restrict processing
                'object'           // Right to object
            ]);
            
            $table->enum('status', [
                'pending',
                'in_progress', 
                'completed',
                'rejected',
                'expired'
            ])->default('pending');
            
            $table->text('description')->nullable();
            $table->json('request_details')->nullable(); // Specific data requested
            
            // Identity verification
            $table->enum('identity_verified', ['pending', 'verified', 'failed'])->default('pending');
            $table->timestamp('identity_verified_at')->nullable();
            $table->string('verification_method')->nullable();
            
            // Processing details
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('assigned_at')->nullable();
            $table->text('processing_notes')->nullable();
            $table->text('rejection_reason')->nullable();
            
            // Response details
            $table->json('response_data')->nullable(); // Exported data or response
            $table->string('export_file_path')->nullable();
            $table->timestamp('response_sent_at')->nullable();
            
            // Audit trail
            $table->string('request_ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            
            // Legal compliance
            $table->timestamp('due_date'); // 30 days from request
            $table->timestamp('completed_at')->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index(['customer_id', 'request_type']);
            $table->index(['status', 'due_date']);
            $table->index(['assigned_to', 'status']);
            $table->index(['request_type', 'status']);
        });
        
        // Data breaches tracking
        Schema::create('data_breaches', function (Blueprint $table) {
            $table->id();
            $table->uuid('breach_uuid')->unique();
            
            // Breach details
            $table->string('title');
            $table->text('description');
            $table->enum('severity', ['low', 'medium', 'high', 'critical']);
            $table->enum('status', ['detected', 'investigating', 'contained', 'resolved']);
            
            // Affected data
            $table->json('affected_data_types'); // Types of data affected
            $table->integer('affected_records_count')->nullable();
            $table->json('affected_customers')->nullable(); // Customer IDs if known
            
            // Timeline
            $table->timestamp('detected_at');
            $table->timestamp('occurred_at')->nullable(); // When breach actually happened
            $table->timestamp('contained_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            
            // Notifications
            $table->boolean('authorities_notified')->default(false);
            $table->timestamp('authorities_notified_at')->nullable();
            $table->boolean('customers_notified')->default(false);
            $table->timestamp('customers_notified_at')->nullable();
            
            // Risk assessment
            $table->enum('risk_level', ['low', 'medium', 'high']);
            $table->text('risk_assessment')->nullable();
            $table->text('mitigation_actions')->nullable();
            
            // Response team
            $table->foreignId('incident_commander')->nullable()->constrained('users');
            $table->json('response_team')->nullable(); // User IDs of response team
            
            $table->timestamps();
            
            // Indexes
            $table->index(['status', 'severity']);
            $table->index(['detected_at', 'severity']);
            $table->index(['authorities_notified', 'detected_at']);
        });
        
        // Privacy settings per customer
        Schema::create('privacy_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
            
            // Communication preferences
            $table->boolean('allow_email_marketing')->default(false);
            $table->boolean('allow_sms_marketing')->default(false);
            $table->boolean('allow_phone_marketing')->default(false);
            $table->boolean('allow_postal_marketing')->default(false);
            
            // Data processing preferences
            $table->boolean('allow_analytics')->default(true);
            $table->boolean('allow_personalization')->default(true);
            $table->boolean('allow_third_party_sharing')->default(false);
            $table->boolean('allow_automated_decisions')->default(true);
            
            // Cookie preferences
            $table->json('cookie_preferences')->nullable();
            
            // Data retention preferences
            $table->enum('data_retention_preference', ['minimum', 'standard', 'extended'])->default('standard');
            
            // Communication frequency
            $table->enum('email_frequency', ['never', 'weekly', 'monthly', 'quarterly'])->default('monthly');
            $table->enum('sms_frequency', ['never', 'urgent_only', 'monthly'])->default('urgent_only');
            
            $table->timestamps();
            
            // Indexes
            $table->unique('customer_id');
            $table->index('allow_email_marketing');
            $table->index('allow_sms_marketing');
        });
        
        // Data processing activities (Article 30 GDPR)
        Schema::create('processing_activities', function (Blueprint $table) {
            $table->id();
            $table->string('activity_name');
            $table->text('purpose');
            $table->json('data_categories'); // Categories of personal data
            $table->json('data_subjects'); // Categories of data subjects
            $table->json('recipients')->nullable(); // Categories of recipients
            
            // Legal basis
            $table->string('legal_basis');
            $table->text('legitimate_interests')->nullable();
            
            // International transfers
            $table->boolean('international_transfers')->default(false);
            $table->json('transfer_countries')->nullable();
            $table->text('transfer_safeguards')->nullable();
            
            // Retention
            $table->text('retention_periods');
            
            // Technical and organizational measures
            $table->text('security_measures')->nullable();
            
            $table->boolean('is_active')->default(true);
            $table->string('responsible_person')->nullable();
            $table->timestamp('last_reviewed_at')->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index('is_active');
            $table->index('last_reviewed_at');
        });
    }
    
    public function down(): void
    {
        Schema::dropIfExists('processing_activities');
        Schema::dropIfExists('privacy_settings');
        Schema::dropIfExists('data_breaches');
        Schema::dropIfExists('data_subject_requests');
        Schema::dropIfExists('data_retention_policies');
        Schema::dropIfExists('consent_records');
    }
};