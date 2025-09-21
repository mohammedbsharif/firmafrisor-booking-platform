<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->nullable()->constrained('locations')->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('cascade');
            $table->string('name', 100); // Rule name for identification

            // Rule type and priority
            $table->enum('type', ['regular', 'override', 'exception'])->default('regular')->index();
            $table->unsignedInteger('priority')->default(0)->index(); // Higher number = higher priority

            // Time-based rules
            $table->unsignedTinyInteger('day_of_week')->nullable()->index(); // 0=Sunday, 6=Saturday
            $table->date('specific_date')->nullable()->index(); // For specific date rules
            $table->date('effective_from')->nullable()->index();
            $table->date('effective_until')->nullable()->index();

            // Time slots
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('slot_duration_minutes')->default(30);
            $table->unsignedInteger('break_duration_minutes')->default(0);

            // Capacity and availability
            $table->unsignedInteger('capacity')->default(1); // How many concurrent bookings
            $table->boolean('is_available')->default(true)->index(); // Available or blocked
            $table->boolean('is_break')->default(false); // Is this a break period

            // Recurrence settings
            $table->enum('recurrence_type', ['none', 'weekly', 'biweekly', 'monthly'])->default('none');
            $table->json('recurrence_settings')->nullable(); // Additional recurrence parameters

            // Service restrictions
            $table->json('allowed_services')->nullable(); // Specific services allowed during this time
            $table->json('blocked_services')->nullable(); // Services not allowed during this time

            // Notes and reason
            $table->string('reason', 255)->nullable(); // Why this rule exists
            $table->text('notes')->nullable();

            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            // Performance indexes
            $table->index(['location_id', 'day_of_week', 'is_active']);
            $table->index(['user_id', 'day_of_week', 'is_active']);
            $table->index(['specific_date', 'is_active']);
            $table->index(['effective_from', 'effective_until']);
            $table->index(['type', 'priority', 'is_active']);
            $table->index(['start_time', 'end_time', 'is_available']);

            // Composite indexes for common queries
            $table->index(['location_id', 'user_id', 'day_of_week']);
            $table->index(['day_of_week', 'start_time', 'end_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_rules');
    }
};