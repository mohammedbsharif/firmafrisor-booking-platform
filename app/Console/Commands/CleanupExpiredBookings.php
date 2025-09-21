<?php

namespace App\Console\Commands;

use App\Models\Tenant\Booking;
use App\Models\Tenant\ActionToken;
use App\Models\Tenant\Reminder;
use Illuminate\Console\Command;
use Carbon\Carbon;

class CleanupExpiredBookings extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'bookings:cleanup {--tenant=} {--dry-run}';

    /**
     * The console command description.
     */
    protected $description = 'Cleanup expired bookings and related data';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Starting booking cleanup process...');

        $tenantId = $this->option('tenant');
        $dryRun = $this->option('dry-run');

        if ($tenantId) {
            $this->processTenantCleanup($tenantId, $dryRun);
        } else {
            $this->processAllTenants($dryRun);
        }

        $this->info('Booking cleanup process completed.');

        return 0;
    }

    /**
     * Process cleanup for all tenants
     */
    protected function processAllTenants(bool $dryRun): void
    {
        $tenants = \App\Models\Central\Tenant::where('status', 'active')->get();

        foreach ($tenants as $tenant) {
            $this->info("Processing cleanup for tenant: {$tenant->slug}");
            $this->processTenantCleanup($tenant->id, $dryRun);
        }
    }

    /**
     * Process cleanup for a specific tenant
     */
    protected function processTenantCleanup(string $tenantId, bool $dryRun): void
    {
        // Switch to tenant context
        tenancy()->initialize($tenantId);

        $this->cleanupExpiredPendingBookings($dryRun);
        $this->cleanupExpiredActionTokens($dryRun);
        $this->cleanupOldReminders($dryRun);
        $this->markNoShowBookings($dryRun);

        // Clean up tenant context
        tenancy()->end();
    }

    /**
     * Cleanup expired pending bookings
     */
    protected function cleanupExpiredPendingBookings(bool $dryRun): void
    {
        $cutoffTime = now()->subHours(2); // Pending bookings expire after 2 hours

        $expiredBookings = Booking::where('status', Booking::STATUS_PENDING)
            ->where('start_time', '<', $cutoffTime)
            ->get();

        $this->line("Found {$expiredBookings->count()} expired pending bookings");

        foreach ($expiredBookings as $booking) {
            if ($dryRun) {
                $this->line("Would cancel expired booking: {$booking->booking_number}");
                continue;
            }

            $booking->update([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => 'Expired - not confirmed in time',
                'cancelled_by_user_id' => null,
            ]);

            $this->line("✓ Cancelled expired booking: {$booking->booking_number}");
        }
    }

    /**
     * Cleanup expired action tokens
     */
    protected function cleanupExpiredActionTokens(bool $dryRun): void
    {
        $expiredTokens = ActionToken::where('expires_at', '<', now())
            ->where('used_at', null);

        $count = $expiredTokens->count();
        $this->line("Found {$count} expired action tokens");

        if (!$dryRun && $count > 0) {
            $deleted = $expiredTokens->delete();
            $this->line("✓ Deleted {$deleted} expired action tokens");
        } elseif ($dryRun && $count > 0) {
            $this->line("Would delete {$count} expired action tokens");
        }
    }

    /**
     * Cleanup old reminders
     */
    protected function cleanupOldReminders(bool $dryRun): void
    {
        $cutoffDate = now()->subDays(30); // Keep reminders for 30 days

        $oldReminders = Reminder::where('created_at', '<', $cutoffDate)
            ->where('is_active', false);

        $count = $oldReminders->count();
        $this->line("Found {$count} old inactive reminders");

        if (!$dryRun && $count > 0) {
            $deleted = $oldReminders->delete();
            $this->line("✓ Deleted {$deleted} old reminders");
        } elseif ($dryRun && $count > 0) {
            $this->line("Would delete {$count} old reminders");
        }
    }

    /**
     * Mark confirmed bookings as no-show if they're past due
     */
    protected function markNoShowBookings(bool $dryRun): void
    {
        $gracePeriod = 30; // 30 minutes grace period
        $cutoffTime = now()->subMinutes($gracePeriod);

        $noShowBookings = Booking::where('status', Booking::STATUS_CONFIRMED)
            ->where('start_time', '<', $cutoffTime)
            ->get();

        $this->line("Found {$noShowBookings->count()} bookings to mark as no-show");

        foreach ($noShowBookings as $booking) {
            if ($dryRun) {
                $this->line("Would mark as no-show: {$booking->booking_number}");
                continue;
            }

            $booking->markAsNoShow();
            $this->line("✓ Marked as no-show: {$booking->booking_number}");
        }
    }
}