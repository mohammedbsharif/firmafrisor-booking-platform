<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_number', 20)->unique()->index(); // Human-readable booking reference

            // Relationships
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
            $table->foreignId('service_id')->constrained('services')->onDelete('restrict');
            $table->foreignId('location_id')->constrained('locations')->onDelete('restrict');
            $table->foreignId('assigned_staff_id')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->onDelete('set null');

            // Date and time scheduling
            $table->datetime('start_time')->index();
            $table->datetime('end_time')->index();
            $table->string('timezone', 50)->default('Europe/Copenhagen');
            $table->unsignedInteger('duration_minutes'); // Actual service duration

            // Booking status and lifecycle
            $table->enum('status', [
                'pending',      // Awaiting confirmation
                'confirmed',    // Confirmed booking
                'checked_in',   // Customer has arrived
                'in_progress',  // Service is being performed
                'completed',    // Service completed
                'cancelled',    // Cancelled by customer or staff
                'no_show'       // Customer didn't show up
            ])->default('pending')->index();

            // Cancellation and rescheduling
            $table->timestamp('cancelled_at')->nullable()->index();
            $table->string('cancellation_reason', 255)->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->unsignedInteger('reschedule_count')->default(0);
            $table->foreignId('original_booking_id')->nullable()->constrained('bookings')->onDelete('set null');

            // Pricing and payment
            $table->decimal('service_price', 8, 2); // Price at time of booking
            $table->decimal('additional_charges', 8, 2)->default(0); // Extra charges
            $table->decimal('discount_amount', 8, 2)->default(0);
            $table->string('discount_reason', 100)->nullable();
            $table->decimal('total_amount', 8, 2); // Final amount
            $table->enum('payment_status', ['pending', 'paid', 'partial', 'refunded'])->default('pending')->index();
            $table->string('payment_method', 50)->nullable();
            $table->string('payment_reference', 100)->nullable();

            // Customer experience and service
            $table->text('customer_notes')->nullable(); // Customer's special requests
            $table->text('staff_notes')->nullable(); // Internal staff notes
            $table->text('service_notes')->nullable(); // Notes about the service performed
            $table->json('service_details')->nullable(); // Custom service modifications

            // Check-in and timing
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('service_started_at')->nullable();
            $table->timestamp('service_completed_at')->nullable();
            $table->unsignedInteger('actual_duration_minutes')->nullable();

            // Source and attribution
            $table->enum('booking_source', ['online', 'phone', 'walk_in', 'app', 'staff'])->default('staff')->index();
            $table->string('booking_channel', 50)->nullable(); // Website, Facebook, etc.
            $table->string('utm_source', 100)->nullable(); // Marketing attribution
            $table->string('utm_campaign', 100)->nullable();

            // Reminders and communications
            $table->boolean('confirmation_sent')->default(false);
            $table->boolean('reminder_sent')->default(false);
            $table->boolean('follow_up_sent')->default(false);
            $table->timestamp('last_reminder_sent_at')->nullable();

            // Customer feedback and rating
            $table->unsignedTinyInteger('customer_rating')->nullable()->index(); // 1-5 stars
            $table->text('customer_feedback')->nullable();
            $table->timestamp('feedback_requested_at')->nullable();
            $table->timestamp('feedback_received_at')->nullable();

            // Special flags and attributes
            $table->boolean('is_recurring')->default(false)->index();
            $table->foreignId('recurring_group_id')->nullable()->index(); // Groups recurring bookings
            $table->boolean('requires_consultation')->default(false);
            $table->boolean('is_first_visit')->default(false)->index();
            $table->boolean('vip_treatment')->default(false);

            $table->timestamps();
            $table->softDeletes();

            // Critical performance indexes for booking calendar
            $table->index(['location_id', 'start_time', 'status']);
            $table->index(['assigned_staff_id', 'start_time', 'status']);
            $table->index(['start_time', 'end_time', 'status']);
            $table->index(['customer_id', 'start_time']);

            // Status and lifecycle indexes
            $table->index(['status', 'start_time']);
            $table->index(['booking_source', 'start_time']);
            $table->index(['payment_status', 'total_amount']);

            // Business analytics indexes
            $table->index(['service_id', 'start_time', 'status']);
            $table->index(['created_at', 'status']);
            $table->index(['is_first_visit', 'start_time']);
            $table->index(['customer_rating', 'feedback_received_at']);

            // Recurring bookings
            $table->index(['is_recurring', 'recurring_group_id']);
            $table->index(['original_booking_id', 'reschedule_count']);

            // Composite indexes for complex queries
            $table->index(['location_id', 'assigned_staff_id', 'start_time']);
            $table->index(['customer_id', 'status', 'start_time']);
            $table->index(['start_time', 'location_id', 'assigned_staff_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};