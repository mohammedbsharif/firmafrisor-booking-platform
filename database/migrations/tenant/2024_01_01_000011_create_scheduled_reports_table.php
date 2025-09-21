<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scheduled_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('report_type'); // executive_dashboard, daily_operations, etc.
            $table->enum('schedule_type', ['daily', 'weekly', 'monthly', 'quarterly', 'yearly']);
            $table->json('schedule_config')->nullable(); // hour, minute, day_of_week, day_of_month, etc.
            $table->enum('format', ['pdf', 'excel', 'csv', 'json'])->default('pdf');
            $table->json('recipients'); // array of email addresses with names
            $table->json('filters')->nullable(); // report-specific filters
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->integer('run_count')->default(0);
            $table->enum('last_status', ['success', 'failed', 'running'])->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'next_run_at']);
            $table->index(['schedule_type', 'is_active']);
            $table->index(['report_type', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_reports');
    }
};