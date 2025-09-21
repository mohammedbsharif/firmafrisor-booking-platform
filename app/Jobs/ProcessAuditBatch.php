<?php

namespace App\Jobs;

use App\Models\Tenant\AuditLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessAuditBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $batchKey;

    public function __construct(string $batchKey)
    {
        $this->batchKey = $batchKey;
    }

    /**
     * Execute the job
     */
    public function handle(): void
    {
        try {
            $batch = Cache::get($this->batchKey);

            if (!$batch) {
                Log::warning("Audit batch not found", ['batch_key' => $this->batchKey]);
                return;
            }

            $this->processBatch($batch);

            // Clear the batch from cache
            Cache::forget($this->batchKey);

            Log::info("Audit batch processed successfully", [
                'batch_key' => $this->batchKey,
                'record_count' => count($batch),
            ]);

        } catch (\Exception $e) {
            Log::error("Failed to process audit batch", [
                'batch_key' => $this->batchKey,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Process the batch of audit records
     */
    protected function processBatch(array $batch): void
    {
        $chunks = array_chunk($batch, 100); // Process in smaller chunks

        DB::transaction(function () use ($chunks) {
            foreach ($chunks as $chunk) {
                $this->processChunk($chunk);
            }
        });
    }

    /**
     * Process a chunk of audit records
     */
    protected function processChunk(array $chunk): void
    {
        $records = [];

        foreach ($chunk as $data) {
            $records[] = array_merge($data, [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Batch insert for better performance
        AuditLog::insert($records);

        // Queue individual processing for threat analysis
        foreach ($records as $record) {
            if (isset($record['id'])) {
                ProcessAuditEvent::dispatch($record['id']);
            }
        }
    }

    /**
     * Handle job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Audit batch processing job failed", [
            'batch_key' => $this->batchKey,
            'error' => $exception->getMessage(),
        ]);
    }
}