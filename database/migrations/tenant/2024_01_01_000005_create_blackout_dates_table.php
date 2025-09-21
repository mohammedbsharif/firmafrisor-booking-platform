<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blackout_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->nullable()->constrained('locations')->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('cascade');
            $table->string('name', 100); // Holiday name, vacation, etc.

            // Date range
            $table->date('start_date')->index();
            $table->date('end_date')->index();
            $table->time('start_time')->nullable(); // For partial day blackouts
            $table->time('end_time')->nullable();

            // Blackout type and reason
            $table->enum('type', ['holiday', 'vacation', 'maintenance', 'training', 'personal', 'other'])->index();
            $table->string('reason', 255)->nullable();
            $table->text('notes')->nullable();

            // Recurrence for annual holidays
            $table->boolean('is_recurring')->default(false)->index();
            $table->enum('recurrence_type', ['none', 'yearly', 'monthly'])->default('none');

            // Approval workflow
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('approved')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();

            // Impact on existing bookings
            $table->enum('booking_action', ['block_new', 'cancel_existing', 'move_existing'])->default('block_new');
            $table->boolean('notify_customers')->default(true);

            $table->timestamps();

            // Performance indexes
            $table->index(['start_date', 'end_date']);
            $table->index(['location_id', 'start_date', 'end_date']);
            $table->index(['user_id', 'start_date', 'end_date']);
            $table->index(['type', 'start_date']);
            $table->index(['status', 'start_date']);
            $table->index(['is_recurring', 'recurrence_type']);

            // Composite indexes for common queries
            $table->index(['location_id', 'user_id', 'start_date']);
            $table->index(['start_date', 'end_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blackout_dates');
    }
};