<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();

            // Address information
            $table->string('address_line_1', 255);
            $table->string('address_line_2', 255)->nullable();
            $table->string('city', 100);
            $table->string('postal_code', 20);
            $table->string('state_province', 100)->nullable();
            $table->string('country', 2)->default('DK'); // ISO country code

            // Contact information
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('website', 255)->nullable();

            // Geographic coordinates for mapping
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();

            // Operating information
            $table->json('operating_hours')->nullable(); // Weekly schedule
            $table->json('holiday_hours')->nullable(); // Special hours for holidays
            $table->unsignedInteger('capacity')->default(1); // Concurrent bookings capacity
            $table->unsignedInteger('advance_booking_days')->default(30); // How far ahead bookings allowed

            // Features and amenities
            $table->json('amenities')->nullable(); // Parking, wheelchair access, etc.
            $table->json('equipment')->nullable(); // Available equipment/stations
            $table->json('settings')->nullable(); // Location-specific settings

            // Booking preferences
            $table->unsignedInteger('buffer_time_minutes')->default(15); // Between bookings
            $table->boolean('allow_online_booking')->default(true);
            $table->boolean('require_confirmation')->default(false);
            $table->unsignedInteger('cancellation_hours')->default(24); // Cancellation policy

            $table->timestamps();
            $table->softDeletes();

            // Performance indexes
            $table->index(['is_active', 'created_at']);
            $table->index(['city', 'is_active']);
            $table->index(['postal_code', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};