<?php

namespace App\Services\Audit;

use App\Models\Tenant\AuditLog;
use App\Models\Tenant\SecurityEvent;
use App\Models\Tenant\LoginAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use ZipArchive;

class LogRetentionService
{
    // Retention periods (in days)
    const AUDIT_LOG_RETENTION = 365;        // 1 year
    const SECURITY_EVENT_RETENTION = 90;    // 3 months
    const LOGIN_ATTEMPT_RETENTION = 30;     // 1 month
    const GDPR_LOG_RETENTION = 2555;        // 7 years (legal requirement)
    const CRITICAL_LOG_RETENTION = 2555;    // 7 years

    // Archive settings
    const ARCHIVE_BATCH_SIZE = 1000;
    const COMPRESSION_ENABLED = true;

    protected array $retentionPolicies;
    protected array $archiveConfig;

    public function __construct()
    {
        $this->initializeRetentionPolicies();
        $this->initializeArchiveConfig();
    }

    /**
     * Execute log retention and cleanup process
     */
    public function executeRetention(): array
    {
        $results = [
            'processed_at' => now()->toISOString(),
            'audit_logs' => $this->processAuditLogRetention(),
            'security_events' => $this->processSecurityEventRetention(),
            'login_attempts' => $this->processLoginAttemptRetention(),
            'archives_created' => 0,
            'storage_freed_mb' => 0,
        ];

        // Create archives for old data
        $archiveResults = $this->archiveOldData();
        $results['archives_created'] = $archiveResults['archives_created'];
        $results['storage_freed_mb'] = $archiveResults['storage_freed_mb'];

        // Clean up temporary files
        $this->cleanupTemporaryFiles();

        // Update retention statistics
        $this->updateRetentionStatistics($results);

        Log::channel('audit')->info('Log retention process completed', $results);

        return $results;
    }

    /**
     * Process audit log retention
     */
    protected function processAuditLogRetention(): array
    {
        $results = [
            'total_processed' => 0,
            'archived' => 0,
            'deleted' => 0,
            'retained' => 0,
        ];

        foreach ($this->retentionPolicies as $policy) {
            $policyResult = $this->applyRetentionPolicy(AuditLog::class, $policy);

            $results['total_processed'] += $policyResult['total_processed'];
            $results['archived'] += $policyResult['archived'];
            $results['deleted'] += $policyResult['deleted'];
            $results['retained'] += $policyResult['retained'];
        }

        return $results;
    }

    /**
     * Process security event retention
     */
    protected function processSecurityEventRetention(): array
    {
        $policy = [
            'model' => SecurityEvent::class,
            'retention_days' => self::SECURITY_EVENT_RETENTION,
            'date_field' => 'occurred_at',
            'archive_before_delete' => true,
            'conditions' => [
                // Keep critical events longer
                'critical_extended' => [
                    'where' => ['severity' => SecurityEvent::SEVERITY_CRITICAL],
                    'retention_days' => self::CRITICAL_LOG_RETENTION,
                ],
            ],
        ];

        return $this->applyRetentionPolicy(SecurityEvent::class, $policy);
    }

    /**
     * Process login attempt retention
     */
    protected function processLoginAttemptRetention(): array
    {
        $policy = [
            'model' => LoginAttempt::class,
            'retention_days' => self::LOGIN_ATTEMPT_RETENTION,
            'date_field' => 'created_at',
            'archive_before_delete' => false, // Don't archive login attempts
            'conditions' => [],
        ];

        return $this->applyRetentionPolicy(LoginAttempt::class, $policy);
    }

    /**
     * Apply retention policy to a model
     */
    protected function applyRetentionPolicy(string $modelClass, array $policy): array
    {
        $results = [
            'total_processed' => 0,
            'archived' => 0,
            'deleted' => 0,
            'retained' => 0,
        ];

        // Get base query
        $query = $modelClass::query();

        // Apply standard retention
        $cutoffDate = now()->subDays($policy['retention_days']);
        $recordsToProcess = $query->where($policy['date_field'], '<', $cutoffDate);

        // Handle special conditions
        foreach ($policy['conditions'] ?? [] as $condition) {
            $specialQuery = $modelClass::query();
            $specialCutoff = now()->subDays($condition['retention_days']);

            // Apply condition filters
            foreach ($condition['where'] as $field => $value) {
                $specialQuery->where($field, $value);
            }

            $specialQuery->where($policy['date_field'], '<', $specialCutoff);

            // Process special condition records
            $specialResult = $this->processRecordsBatch($specialQuery, $policy);
            $results['total_processed'] += $specialResult['total_processed'];
            $results['archived'] += $specialResult['archived'];
            $results['deleted'] += $specialResult['deleted'];

            // Exclude these records from main processing
            $recordsToProcess->where(function ($q) use ($condition) {
                foreach ($condition['where'] as $field => $value) {
                    $q->where($field, '!=', $value);
                }
            });
        }

        // Process remaining records
        $mainResult = $this->processRecordsBatch($recordsToProcess, $policy);
        $results['total_processed'] += $mainResult['total_processed'];
        $results['archived'] += $mainResult['archived'];
        $results['deleted'] += $mainResult['deleted'];

        // Count retained records
        $results['retained'] = $modelClass::count() - $results['deleted'];

        return $results;
    }

    /**
     * Process records in batches
     */
    protected function processRecordsBatch($query, array $policy): array
    {
        $results = [
            'total_processed' => 0,
            'archived' => 0,
            'deleted' => 0,
        ];

        $totalCount = $query->count();
        $results['total_processed'] = $totalCount;

        if ($totalCount === 0) {
            return $results;
        }

        $batchNumber = 0;

        $query->chunk(self::ARCHIVE_BATCH_SIZE, function ($records) use (&$results, &$batchNumber, $policy) {
            $batchNumber++;

            // Archive records if required
            if ($policy['archive_before_delete'] ?? false) {
                $archiveResult = $this->archiveRecordsBatch($records, $batchNumber);
                if ($archiveResult['success']) {
                    $results['archived'] += $records->count();
                }
            }

            // Delete records
            $deletedCount = $this->deleteRecordsBatch($records);
            $results['deleted'] += $deletedCount;

            Log::channel('audit')->debug("Processed batch {$batchNumber}", [
                'model' => get_class($records->first()),
                'batch_size' => $records->count(),
                'deleted' => $deletedCount,
            ]);
        });

        return $results;
    }

    /**
     * Archive records batch to storage
     */
    protected function archiveRecordsBatch($records, int $batchNumber): array
    {
        try {
            $modelClass = get_class($records->first());
            $modelName = class_basename($modelClass);
            $date = now()->format('Y-m-d');

            $filename = "audit_archives/{$modelName}/{$date}/batch_{$batchNumber}.json";

            // Prepare data for archiving
            $archiveData = [
                'metadata' => [
                    'model' => $modelClass,
                    'archived_at' => now()->toISOString(),
                    'batch_number' => $batchNumber,
                    'record_count' => $records->count(),
                    'tenant_id' => tenant('id'),
                ],
                'records' => $records->toArray(),
            ];

            // Compress if enabled
            $content = json_encode($archiveData, JSON_PRETTY_PRINT);
            if (self::COMPRESSION_ENABLED) {
                $content = gzcompress($content, 9);
                $filename .= '.gz';
            }

            // Store to configured storage
            $stored = Storage::disk('audit_archives')->put($filename, $content);

            if ($stored) {
                Log::channel('audit')->info("Archived batch to storage", [
                    'filename' => $filename,
                    'record_count' => $records->count(),
                    'compressed' => self::COMPRESSION_ENABLED,
                ]);
            }

            return [
                'success' => $stored,
                'filename' => $filename,
                'size_bytes' => strlen($content),
            ];

        } catch (\Exception $e) {
            Log::channel('audit')->error("Failed to archive records batch", [
                'batch_number' => $batchNumber,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete records batch
     */
    protected function deleteRecordsBatch($records): int
    {
        try {
            $ids = $records->pluck('id')->toArray();
            $modelClass = get_class($records->first());

            return $modelClass::whereIn('id', $ids)->delete();

        } catch (\Exception $e) {
            Log::channel('audit')->error("Failed to delete records batch", [
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Archive old data to long-term storage
     */
    protected function archiveOldData(): array
    {
        $results = [
            'archives_created' => 0,
            'storage_freed_mb' => 0,
        ];

        // Create monthly archives for data older than 90 days
        $archiveDate = now()->subDays(90);

        $archiveResults = [
            $this->createMonthlyArchive(AuditLog::class, $archiveDate),
            $this->createMonthlyArchive(SecurityEvent::class, $archiveDate),
        ];

        foreach ($archiveResults as $result) {
            $results['archives_created'] += $result['archives_created'];
            $results['storage_freed_mb'] += $result['storage_freed_mb'];
        }

        return $results;
    }

    /**
     * Create monthly archive for a model
     */
    protected function createMonthlyArchive(string $modelClass, Carbon $archiveDate): array
    {
        $results = [
            'archives_created' => 0,
            'storage_freed_mb' => 0,
        ];

        $modelName = class_basename($modelClass);
        $dateField = $this->getDateField($modelClass);

        // Get months to archive
        $monthsToArchive = $this->getMonthsToArchive($modelClass, $archiveDate, $dateField);

        foreach ($monthsToArchive as $month) {
            $archiveResult = $this->createSingleMonthArchive($modelClass, $month, $dateField);

            if ($archiveResult['success']) {
                $results['archives_created']++;
                $results['storage_freed_mb'] += $archiveResult['storage_freed_mb'];
            }
        }

        return $results;
    }

    /**
     * Create archive for a single month
     */
    protected function createSingleMonthArchive(string $modelClass, array $month, string $dateField): array
    {
        try {
            $modelName = class_basename($modelClass);
            $startDate = Carbon::create($month['year'], $month['month'], 1);
            $endDate = $startDate->copy()->endOfMonth();

            // Check if archive already exists
            $monthPadded = str_pad($month['month'], 2, '0', STR_PAD_LEFT);
            $archiveFilename = "monthly_archives/{$modelName}/{$month['year']}/{$monthPadded}.zip";

            if (Storage::disk('audit_archives')->exists($archiveFilename)) {
                return ['success' => true, 'storage_freed_mb' => 0, 'message' => 'Archive already exists'];
            }

            // Get records for the month
            $records = $modelClass::whereBetween($dateField, [$startDate, $endDate])->get();

            if ($records->isEmpty()) {
                return ['success' => true, 'storage_freed_mb' => 0, 'message' => 'No records to archive'];
            }

            // Create ZIP archive
            $zipPath = $this->createZipArchive($records, $modelName, $month);

            if ($zipPath) {
                // Upload to storage
                $content = file_get_contents($zipPath);
                $stored = Storage::disk('audit_archives')->put($archiveFilename, $content);

                if ($stored) {
                    // Calculate storage freed
                    $originalSize = $this->calculateRecordsSize($records);
                    $compressedSize = filesize($zipPath);
                    $storageFreed = round(($originalSize - $compressedSize) / 1024 / 1024, 2);

                    // Clean up temporary file
                    unlink($zipPath);

                    Log::channel('audit')->info("Created monthly archive", [
                        'model' => $modelName,
                        'month' => "{$month['year']}-{$monthPadded}",
                        'record_count' => $records->count(),
                        'storage_freed_mb' => $storageFreed,
                    ]);

                    return [
                        'success' => true,
                        'storage_freed_mb' => $storageFreed,
                        'archive_filename' => $archiveFilename,
                    ];
                }
            }

            return ['success' => false, 'error' => 'Failed to create or store archive'];

        } catch (\Exception $e) {
            Log::channel('audit')->error("Failed to create monthly archive", [
                'model' => $modelName,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Create ZIP archive from records
     */
    protected function createZipArchive($records, string $modelName, array $month): ?string
    {
        $tempDir = sys_get_temp_dir();
        $monthPadded = str_pad($month['month'], 2, '0', STR_PAD_LEFT);
        $zipFilename = "{$tempDir}/audit_archive_{$modelName}_{$month['year']}_{$monthPadded}_" . uniqid() . ".zip";

        $zip = new ZipArchive();
        if ($zip->open($zipFilename, ZipArchive::CREATE) !== TRUE) {
            return null;
        }

        // Add metadata
        $metadata = [
            'created_at' => now()->toISOString(),
            'model' => get_class($records->first()),
            'period' => "{$month['year']}-{$monthPadded}",
            'record_count' => $records->count(),
            'tenant_id' => tenant('id'),
        ];
        $zip->addFromString('metadata.json', json_encode($metadata, JSON_PRETTY_PRINT));

        // Add records in chunks
        $chunkSize = 1000;
        $chunkNumber = 0;

        foreach ($records->chunk($chunkSize) as $chunk) {
            $chunkData = [
                'chunk_number' => ++$chunkNumber,
                'record_count' => $chunk->count(),
                'records' => $chunk->toArray(),
            ];

            $chunkPadded = str_pad($chunkNumber, 4, '0', STR_PAD_LEFT);
            $zip->addFromString(
                "data/chunk_{$chunkPadded}.json",
                json_encode($chunkData, JSON_PRETTY_PRINT)
            );
        }

        $zip->close();

        return $zipFilename;
    }

    /**
     * Get months that need archiving
     */
    protected function getMonthsToArchive(string $modelClass, Carbon $archiveDate, string $dateField): array
    {
        $months = [];

        // Get the oldest record date
        $oldestRecord = $modelClass::orderBy($dateField)->first();
        if (!$oldestRecord) {
            return $months;
        }

        $startDate = Carbon::parse($oldestRecord->$dateField)->startOfMonth();
        $endDate = $archiveDate->copy()->startOfMonth();

        while ($startDate->lte($endDate)) {
            $months[] = [
                'year' => $startDate->year,
                'month' => $startDate->month,
            ];
            $startDate->addMonth();
        }

        return $months;
    }

    /**
     * Get date field for model
     */
    protected function getDateField(string $modelClass): string
    {
        return match($modelClass) {
            SecurityEvent::class => 'occurred_at',
            default => 'created_at',
        };
    }

    /**
     * Calculate approximate size of records in bytes
     */
    protected function calculateRecordsSize($records): int
    {
        $sampleRecord = $records->first();
        $sampleSize = strlen(json_encode($sampleRecord->toArray()));

        return $sampleSize * $records->count();
    }

    /**
     * Clean up temporary files
     */
    protected function cleanupTemporaryFiles(): void
    {
        $tempDir = sys_get_temp_dir();
        $pattern = $tempDir . '/audit_archive_*';

        foreach (glob($pattern) as $file) {
            if (is_file($file) && filemtime($file) < time() - 3600) { // Older than 1 hour
                unlink($file);
            }
        }
    }

    /**
     * Restore archived data
     */
    public function restoreArchivedData(string $archiveFilename, ?Carbon $dateFrom = null, ?Carbon $dateTo = null): array
    {
        try {
            // Download archive from storage
            $content = Storage::disk('audit_archives')->get($archiveFilename);
            $tempFile = tempnam(sys_get_temp_dir(), 'restore_');
            file_put_contents($tempFile, $content);

            $results = [
                'success' => false,
                'records_restored' => 0,
                'archive_filename' => $archiveFilename,
            ];

            // Extract and restore
            if (str_ends_with($archiveFilename, '.zip')) {
                $results = $this->restoreFromZipArchive($tempFile, $dateFrom, $dateTo);
            } elseif (str_ends_with($archiveFilename, '.json') || str_ends_with($archiveFilename, '.json.gz')) {
                $results = $this->restoreFromJsonArchive($tempFile, $dateFrom, $dateTo);
            }

            // Clean up
            unlink($tempFile);

            Log::channel('audit')->info("Archive restoration completed", $results);

            return $results;

        } catch (\Exception $e) {
            Log::channel('audit')->error("Failed to restore archive", [
                'archive' => $archiveFilename,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Restore from ZIP archive
     */
    protected function restoreFromZipArchive(string $zipFile, ?Carbon $dateFrom, ?Carbon $dateTo): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== TRUE) {
            return ['success' => false, 'error' => 'Failed to open ZIP archive'];
        }

        $recordsRestored = 0;

        // Read metadata
        $metadataContent = $zip->getFromName('metadata.json');
        $metadata = json_decode($metadataContent, true);
        $modelClass = $metadata['model'];

        // Process data chunks
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);

            if (str_starts_with($filename, 'data/chunk_')) {
                $chunkContent = $zip->getFromIndex($i);
                $chunkData = json_decode($chunkContent, true);

                foreach ($chunkData['records'] as $recordData) {
                    if ($this->shouldRestoreRecord($recordData, $dateFrom, $dateTo)) {
                        $modelClass::create($recordData);
                        $recordsRestored++;
                    }
                }
            }
        }

        $zip->close();

        return [
            'success' => true,
            'records_restored' => $recordsRestored,
            'metadata' => $metadata,
        ];
    }

    /**
     * Restore from JSON archive
     */
    protected function restoreFromJsonArchive(string $jsonFile, ?Carbon $dateFrom, ?Carbon $dateTo): array
    {
        $content = file_get_contents($jsonFile);

        // Decompress if needed
        if (str_ends_with($jsonFile, '.gz')) {
            $content = gzuncompress($content);
        }

        $archiveData = json_decode($content, true);
        $metadata = $archiveData['metadata'];
        $modelClass = $metadata['model'];

        $recordsRestored = 0;

        foreach ($archiveData['records'] as $recordData) {
            if ($this->shouldRestoreRecord($recordData, $dateFrom, $dateTo)) {
                $modelClass::create($recordData);
                $recordsRestored++;
            }
        }

        return [
            'success' => true,
            'records_restored' => $recordsRestored,
            'metadata' => $metadata,
        ];
    }

    /**
     * Check if record should be restored based on date filters
     */
    protected function shouldRestoreRecord(array $recordData, ?Carbon $dateFrom, ?Carbon $dateTo): bool
    {
        if (!$dateFrom && !$dateTo) {
            return true;
        }

        $dateField = $recordData['created_at'] ?? $recordData['occurred_at'] ?? null;
        if (!$dateField) {
            return false;
        }

        $recordDate = Carbon::parse($dateField);

        if ($dateFrom && $recordDate->lt($dateFrom)) {
            return false;
        }

        if ($dateTo && $recordDate->gt($dateTo)) {
            return false;
        }

        return true;
    }

    /**
     * Get retention statistics
     */
    public function getRetentionStatistics(): array
    {
        return [
            'current_counts' => [
                'audit_logs' => AuditLog::count(),
                'security_events' => SecurityEvent::count(),
                'login_attempts' => LoginAttempt::count(),
            ],
            'storage_usage' => $this->calculateStorageUsage(),
            'archive_info' => $this->getArchiveInfo(),
            'retention_policies' => $this->retentionPolicies,
            'next_cleanup' => $this->getNextCleanupDate(),
        ];
    }

    /**
     * Calculate current storage usage
     */
    protected function calculateStorageUsage(): array
    {
        return [
            'database_size_mb' => $this->getDatabaseSize(),
            'archive_size_mb' => $this->getArchiveSize(),
            'total_size_mb' => $this->getDatabaseSize() + $this->getArchiveSize(),
        ];
    }

    /**
     * Get database size (approximate)
     */
    protected function getDatabaseSize(): float
    {
        try {
            $tables = ['audit_logs', 'security_events', 'login_attempts'];
            $totalSize = 0;

            foreach ($tables as $table) {
                $result = DB::select("SELECT
                    (data_length + index_length) as size
                    FROM information_schema.TABLES
                    WHERE table_schema = DATABASE()
                    AND table_name = ?", [$table]);

                if (!empty($result)) {
                    $totalSize += $result[0]->size;
                }
            }

            return round($totalSize / 1024 / 1024, 2);

        } catch (\Exception $e) {
            return 0.0;
        }
    }

    /**
     * Get archive storage size
     */
    protected function getArchiveSize(): float
    {
        try {
            $archives = Storage::disk('audit_archives')->allFiles();
            $totalSize = 0;

            foreach ($archives as $archive) {
                $totalSize += Storage::disk('audit_archives')->size($archive);
            }

            return round($totalSize / 1024 / 1024, 2);

        } catch (\Exception $e) {
            return 0.0;
        }
    }

    /**
     * Get archive information
     */
    protected function getArchiveInfo(): array
    {
        try {
            $archives = Storage::disk('audit_archives')->allFiles();

            return [
                'total_archives' => count($archives),
                'monthly_archives' => count(array_filter($archives, fn($f) => str_contains($f, 'monthly_archives'))),
                'daily_archives' => count(array_filter($archives, fn($f) => str_contains($f, 'audit_archives'))),
                'oldest_archive' => $this->getOldestArchive($archives),
                'newest_archive' => $this->getNewestArchive($archives),
            ];

        } catch (\Exception $e) {
            return [
                'total_archives' => 0,
                'monthly_archives' => 0,
                'daily_archives' => 0,
                'oldest_archive' => null,
                'newest_archive' => null,
            ];
        }
    }

    /**
     * Initialize retention policies
     */
    protected function initializeRetentionPolicies(): void
    {
        $this->retentionPolicies = [
            'standard' => [
                'model' => AuditLog::class,
                'retention_days' => self::AUDIT_LOG_RETENTION,
                'date_field' => 'created_at',
                'archive_before_delete' => true,
                'conditions' => [
                    'gdpr_extended' => [
                        'where' => ['gdpr_relevant' => true],
                        'retention_days' => self::GDPR_LOG_RETENTION,
                    ],
                    'critical_extended' => [
                        'where' => ['severity' => 'critical'],
                        'retention_days' => self::CRITICAL_LOG_RETENTION,
                    ],
                ],
            ],
        ];
    }

    /**
     * Initialize archive configuration
     */
    protected function initializeArchiveConfig(): void
    {
        $this->archiveConfig = [
            'storage_disk' => 'audit_archives',
            'compression_enabled' => self::COMPRESSION_ENABLED,
            'batch_size' => self::ARCHIVE_BATCH_SIZE,
            'monthly_archive_threshold_days' => 90,
        ];
    }

    /**
     * Update retention statistics
     */
    protected function updateRetentionStatistics(array $results): void
    {
        $stats = [
            'last_run' => now()->toISOString(),
            'results' => $results,
        ];

        Storage::disk('local')->put('audit_retention_stats.json', json_encode($stats, JSON_PRETTY_PRINT));
    }

    /**
     * Get next cleanup date
     */
    protected function getNextCleanupDate(): string
    {
        // Typically run weekly
        return now()->next('Sunday')->toDateString();
    }

    /**
     * Get oldest archive filename
     */
    protected function getOldestArchive(array $archives): ?string
    {
        if (empty($archives)) return null;

        $oldest = null;
        $oldestTime = PHP_INT_MAX;

        foreach ($archives as $archive) {
            try {
                $time = Storage::disk('audit_archives')->lastModified($archive);
                if ($time < $oldestTime) {
                    $oldestTime = $time;
                    $oldest = $archive;
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        return $oldest;
    }

    /**
     * Get newest archive filename
     */
    protected function getNewestArchive(array $archives): ?string
    {
        if (empty($archives)) return null;

        $newest = null;
        $newestTime = 0;

        foreach ($archives as $archive) {
            try {
                $time = Storage::disk('audit_archives')->lastModified($archive);
                if ($time > $newestTime) {
                    $newestTime = $time;
                    $newest = $archive;
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        return $newest;
    }
}