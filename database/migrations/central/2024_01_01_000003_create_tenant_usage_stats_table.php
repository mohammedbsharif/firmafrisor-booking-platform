<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_usage_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->date('date')->index();
            $table->string('metric', 50)->index(); // bookings, users, storage, api_calls, etc.
            $table->bigInteger('value')->default(0);
            $table->json('metadata')->nullable(); // Additional metric data
            $table->timestamps();

            // Ensure unique metric per tenant per day
            $table->unique(['tenant_id', 'date', 'metric']);

            // Performance indexes
            $table->index(['tenant_id', 'date']);
            $table->index(['date', 'metric']);
            $table->index(['tenant_id', 'metric', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_usage_stats');
    }
};