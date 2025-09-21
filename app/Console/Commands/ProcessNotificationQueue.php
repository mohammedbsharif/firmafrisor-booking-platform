<?php

namespace App\Console\Commands;

use App\Models\Tenant\NotificationQueue;
use App\Services\Notifications\NotificationDeliveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Process notification queue - Main cron job for sending notifications
 * Designed to run every minute via cPanel cron jobs
 */
class ProcessNotificationQueue extends Command
{
    protected $signature = 'notifications:process-queue
                           {--queue=standard : Queue name to process}
                           {--batch-size=100 : Number of notifications to process per batch}
                           {--max-runtime=300 : Maximum runtime in seconds}
                           {--worker-id= : Worker ID for distributed processing}';

    protected $description = 'Process pending notifications from the queue';

    protected NotificationDeliveryService $deliveryService;
    protected string $workerId;
    protected int $maxRuntime;
    protected int $batchSize;
    protected Carbon $startTime;

    public function __construct(NotificationDeliveryService $deliveryService)
    {
        parent::__construct();
        $this->deliveryService = $deliveryService;
    }

    public function handle(): int
    {
        $this->startTime = now();
        $this->maxRuntime = (int) $this->option('max-runtime');
        $this->batchSize = (int) $this->option('batch-size');
        $this->workerId = $this->option('worker-id') ?: $this->generateWorkerId();

        $queueName = $this->option('queue');

        $this->info("Starting notification queue processor for queue: {$queueName}");
        $this->info("Worker ID: {$this->workerId}");
        $this->info("Batch size: {$this->batchSize}");
        $this->info("Max runtime: {$this->maxRuntime} seconds");

        try {
            // Clean up stale locks first
            $this->cleanupStaleLocks();

            $totalProcessed = 0;
            $totalErrors = 0;

            while ($this->shouldContinueProcessing()) {
                // Get next batch of notifications to process
                $batch = $this->getNextBatch($queueName);

                if ($batch->isEmpty()) {
                    $this->info('No notifications ready to process');
                    break;
                }

                $this->info("Processing batch of {$batch->count()} notifications");

                // Process the batch
                $results = $this->processBatch($batch);
                $totalProcessed += $results['processed'];
                $totalErrors += $results['errors'];

                $this->info("Batch completed: {$results['processed']} processed, {$results['errors']} errors");

                // Brief pause between batches to avoid overwhelming the system
                if ($this->shouldContinueProcessing()) {
                    usleep(100000); // 0.1 second
                }
            }

            $this->info("Queue processing completed");
            $this->info("Total processed: {$totalProcessed}");
            $this->info("Total errors: {$totalErrors}");

            // Log completion
            Log::info('Notification queue processing completed', [
                'queue' => $queueName,
                'worker_id' => $this->workerId,
                'total_processed' => $totalProcessed,
                'total_errors' => $totalErrors,
                'runtime_seconds' => $this->startTime->diffInSeconds(now()),
            ]);

            return $totalErrors > 0 ? 1 : 0;

        } catch (\Exception $e) {
            $this->error("Queue processing failed: {$e->getMessage()}");
            Log::error('Notification queue processing failed', [
                'queue' => $queueName,
                'worker_id' => $this->workerId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return 1;
        }
    }

    /**
     * Get the next batch of notifications to process
     */
    protected function getNextBatch(string $queueName): \Illuminate\Database\Eloquent\Collection
    {
        return NotificationQueue::getNextBatch($queueName, $this->batchSize);
    }

    /**
     * Process a batch of notifications
     */
    protected function processBatch(\Illuminate\Database\Eloquent\Collection $batch): array
    {
        $processed = 0;
        $errors = 0;

        foreach ($batch as $notification) {
            if (!$this->shouldContinueProcessing()) {
                break;
            }

            try {
                $this->processNotification($notification);
                $processed++;
            } catch (\Exception $e) {
                $errors++;
                $this->error("Failed to process notification {$notification->id}: {$e->getMessage()}");

                // Mark as failed and log error
                $notification->markAsFailed($e->getMessage());

                Log::error('Notification processing failed', [
                    'notification_id' => $notification->id,
                    'error' => $e->getMessage(),
                    'tenant_id' => $notification->tenant_id,
                ]);
            }
        }

        return [
            'processed' => $processed,
            'errors' => $errors,
        ];
    }

    /**
     * Process a single notification
     */
    protected function processNotification(NotificationQueue $notification): void
    {
        // Try to lock the notification for processing
        if (!$notification->lock($this->workerId)) {
            $this->warn("Could not acquire lock for notification {$notification->id}");
            return;
        }

        try {
            // Mark as processing
            $notification->markAsProcessing();

            // Deliver the notification
            $success = $this->deliveryService->deliverNotification($notification);

            if ($success) {
                $notification->markAsCompleted();
                $this->info("✓ Notification {$notification->id} delivered successfully");
            } else {
                $notification->markAsFailed('Delivery failed');
                $this->warn("✗ Notification {$notification->id} delivery failed");
            }

        } catch (\Exception $e) {
            // Release lock and let the exception bubble up
            $notification->releaseLock();
            throw $e;
        }
    }

    /**
     * Clean up stale locks from previous runs
     */
    protected function cleanupStaleLocks(): void
    {
        $cleaned = NotificationQueue::cleanupStaleLocks(15); // 15 minutes timeout

        if ($cleaned > 0) {
            $this->info("Cleaned up {$cleaned} stale locks");
            Log::info('Cleaned up stale notification locks', ['count' => $cleaned]);
        }
    }

    /**
     * Check if we should continue processing
     */
    protected function shouldContinueProcessing(): bool
    {
        // Stop if we've exceeded max runtime
        if ($this->startTime->diffInSeconds(now()) >= $this->maxRuntime) {
            $this->warn('Max runtime exceeded, stopping processing');
            return false;
        }

        // Stop if we receive a termination signal (for graceful shutdown)
        if (function_exists('pcntl_signal_dispatch')) {
            pcntl_signal_dispatch();
        }

        return true;
    }

    /**
     * Generate unique worker ID
     */
    protected function generateWorkerId(): string
    {
        return 'worker_' . gethostname() . '_' . getmypid() . '_' . time();
    }
}

/**
 * High Priority Queue Processor
 * Processes urgent notifications (booking confirmations, cancellations, etc.)
 */
class ProcessHighPriorityQueue extends ProcessNotificationQueue
{
    protected $signature = 'notifications:process-high-priority
                           {--batch-size=50 : Number of notifications to process per batch}
                           {--max-runtime=120 : Maximum runtime in seconds}
                           {--worker-id= : Worker ID for distributed processing}';

    protected $description = 'Process high priority notifications';

    public function handle(): int
    {
        // Override queue to high priority
        $this->input->setOption('queue', NotificationQueue::QUEUE_HIGH_PRIORITY);
        return parent::handle();
    }
}

/**
 * Retry Failed Notifications
 * Processes notifications that failed but can be retried
 */
class RetryFailedNotifications extends Command
{
    protected $signature = 'notifications:retry-failed
                           {--max-age=1440 : Maximum age in minutes for retry attempts}
                           {--batch-size=50 : Number of notifications to retry per batch}';

    protected $description = 'Retry failed notifications that are eligible for retry';

    public function handle(): int
    {
        $maxAge = (int) $this->option('max-age');
        $batchSize = (int) $this->option('batch-size');

        $this->info("Retrying failed notifications (max age: {$maxAge} minutes)");

        try {
            // Get failed notifications that are eligible for retry
            $failedNotifications = NotificationQueue::where('status', NotificationQueue::STATUS_FAILED)
                ->where('attempts', '<', 3) // Max retry attempts
                ->where('last_attempt_at', '>', now()->subMinutes($maxAge))
                ->orderBy('created_at')
                ->limit($batchSize)
                ->get();

            if ($failedNotifications->isEmpty()) {
                $this->info('No failed notifications eligible for retry');
                return 0;
            }

            $this->info("Found {$failedNotifications->count()} notifications to retry");

            $retried = 0;
            foreach ($failedNotifications as $notification) {
                try {
                    // Reset status to pending for retry
                    $notification->update([
                        'status' => NotificationQueue::STATUS_PENDING,
                        'scheduled_for' => now()->addMinutes(5), // Retry in 5 minutes
                        'locked_at' => null,
                        'worker_id' => null,
                    ]);

                    $retried++;
                    $this->info("✓ Queued notification {$notification->id} for retry");

                } catch (\Exception $e) {
                    $this->error("Failed to retry notification {$notification->id}: {$e->getMessage()}");
                }
            }

            $this->info("Successfully queued {$retried} notifications for retry");

            Log::info('Failed notifications retry completed', [
                'total_found' => $failedNotifications->count(),
                'retried' => $retried,
            ]);

            return 0;

        } catch (\Exception $e) {
            $this->error("Retry process failed: {$e->getMessage()}");
            Log::error('Failed notifications retry process failed', [
                'error' => $e->getMessage(),
            ]);

            return 1;
        }
    }
}

/**
 * Queue Maintenance Command
 * Cleans up old notifications and maintains queue health
 */
class NotificationQueueMaintenance extends Command
{
    protected $signature = 'notifications:maintenance
                           {--cleanup-days=30 : Days to keep completed notifications}
                           {--vacuum : Run database optimization}';

    protected $description = 'Maintain notification queue by cleaning up old records';

    public function handle(): int
    {
        $cleanupDays = (int) $this->option('cleanup-days');
        $vacuum = $this->option('vacuum');

        $this->info("Running notification queue maintenance");

        try {
            // Clean up old completed notifications
            $deleted = $this->cleanupOldNotifications($cleanupDays);
            $this->info("Cleaned up {$deleted} old notifications");

            // Clean up orphaned queue items
            $orphaned = $this->cleanupOrphanedQueueItems();
            $this->info("Cleaned up {$orphaned} orphaned queue items");

            // Clean up stale locks
            $staleLocks = NotificationQueue::cleanupStaleLocks(60); // 1 hour timeout for maintenance
            $this->info("Cleaned up {$staleLocks} stale locks");

            // Optimize database if requested
            if ($vacuum) {
                $this->optimizeDatabase();
            }

            $this->info("Queue maintenance completed successfully");

            Log::info('Notification queue maintenance completed', [
                'old_notifications_deleted' => $deleted,
                'orphaned_items_deleted' => $orphaned,
                'stale_locks_cleaned' => $staleLocks,
                'vacuum_performed' => $vacuum,
            ]);

            return 0;

        } catch (\Exception $e) {
            $this->error("Queue maintenance failed: {$e->getMessage()}");
            Log::error('Notification queue maintenance failed', [
                'error' => $e->getMessage(),
            ]);

            return 1;
        }
    }

    protected function cleanupOldNotifications(int $days): int
    {
        return NotificationQueue::where('status', NotificationQueue::STATUS_COMPLETED)
            ->where('processed_at', '<', now()->subDays($days))
            ->delete();
    }

    protected function cleanupOrphanedQueueItems(): int
    {
        return NotificationQueue::whereNotNull('reminder_id')
            ->whereDoesntHave('reminder')
            ->delete();
    }

    protected function optimizeDatabase(): void
    {
        $this->info("Optimizing notification queue tables...");

        // This would be database-specific optimization
        // For MySQL:
        DB::statement('OPTIMIZE TABLE notification_queue');
        DB::statement('OPTIMIZE TABLE reminders');

        $this->info("Database optimization completed");
    }
}