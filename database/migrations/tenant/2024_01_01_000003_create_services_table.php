<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->string('category', 50)->nullable()->index(); // Hair, nails, spa, etc.
            $table->boolean('is_active')->default(true)->index();

            // Pricing
            $table->decimal('base_price', 8, 2);
            $table->decimal('min_price', 8, 2)->nullable(); // For variable pricing
            $table->decimal('max_price', 8, 2)->nullable();
            $table->enum('pricing_type', ['fixed', 'variable', 'consultation'])->default('fixed');

            // Time and scheduling
            $table->unsignedInteger('duration_minutes');
            $table->unsignedInteger('buffer_time_minutes')->default(0); // Extra time after service
            $table->unsignedInteger('preparation_time_minutes')->default(0); // Time before service

            // Booking settings
            $table->boolean('online_booking_enabled')->default(true);
            $table->boolean('requires_consultation')->default(false);
            $table->unsignedInteger('advance_booking_hours')->default(24);
            $table->unsignedInteger('cancellation_hours')->default(24);

            // Service details
            $table->string('color_code', 7)->nullable(); // Hex color for calendar
            $table->json('tags')->nullable(); // Service tags/keywords
            $table->json('requirements')->nullable(); // Special requirements
            $table->json('aftercare_instructions')->nullable();

            // Staff and equipment
            $table->json('required_skills')->nullable(); // Skills needed to perform service
            $table->json('required_equipment')->nullable(); // Equipment needed
            $table->unsignedInteger('staff_count_required')->default(1);

            // Images and media
            $table->json('images')->nullable(); // Service images
            $table->string('featured_image')->nullable();

            // Analytics and performance
            $table->unsignedInteger('popularity_score')->default(0)->index();
            $table->decimal('average_rating', 3, 2)->default(0)->index();
            $table->unsignedInteger('total_bookings')->default(0);

            // Display and sorting
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_featured')->default(false)->index();

            $table->timestamps();
            $table->softDeletes();

            // Performance indexes
            $table->index(['is_active', 'category']);
            $table->index(['is_active', 'sort_order']);
            $table->index(['category', 'is_active', 'sort_order']);
            $table->index(['online_booking_enabled', 'is_active']);
            $table->index(['duration_minutes', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};