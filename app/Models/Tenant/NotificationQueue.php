<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class NotificationQueue extends Model
{
    protected $connection = 'tenant';
    protected $table = 'notification_queue';

    protected $fillable = [
        'tenant_id',
        'reminder_id',
        'queue_name',
        'priority',
        'scheduled_for',
        'locked_at',
        'processed_at',
        'worker_id',
        'notification_type',
        'channels',
        'recipient',
        'payload',
        'status',
        'attempts',
        'last_attempt_at',
        'error_message',
    ];

    protected $casts = [
        'scheduled_for' => 'datetime',
        'locked_at' => 'datetime',
        'processed_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'channels' => 'array',
        'recipient' => 'array',
        'payload' => 'array',
    ];

    // Queue names
    const QUEUE_HIGH_PRIORITY = 'high_priority';
    const QUEUE_STANDARD = 'standard';
    const QUEUE_PROMOTIONAL = 'promotional';
    const QUEUE_BULK = 'bulk';

    // Priority levels
    const PRIORITY_HIGH = 'high';
    const PRIORITY_NORMAL = 'normal';
    const PRIORITY_LOW = 'low';

    // Status values
    const STATUS_PENDING = 'pending';
    const STATUS_LOCKED = 'locked';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';

    /**
     * Get the reminder this queue item belongs to
     */
    public function reminder(): BelongsTo
    {
        return $this->belongsTo(Reminder::class);
    }

    /**
     * Lock this queue item for processing
     */
    public function lock(string $workerId): bool
    {
        return $this->where('id', $this->id)
            ->where('status', self::STATUS_PENDING)
            ->whereNull('locked_at')
            ->update([
                'status' => self::STATUS_LOCKED,
                'locked_at' => now(),
                'worker_id' => $workerId,
            ]) > 0;
    }

    /**
     * Mark as processing
     */
    public function markAsProcessing(): void
    {
        $this->update([
            'status' => self::STATUS_PROCESSING,
            'last_attempt_at' => now(),
        ]);
    }

    /**
     * Mark as completed
     */
    public function markAsCompleted(): void
    {
        $this->update([
            'status' => self::STATUS_COMPLETED,
            'processed_at' => now(),
        ]);
    }

    /**
     * Mark as failed
     */
    public function markAsFailed(string $error): void
    {
        $this->increment('attempts');

        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => $error,
            'last_attempt_at' => now(),
        ]);
    }

    /**
     * Release lock (for retry)
     */
    public function releaseLock(): void
    {
        $this->update([
            'status' => self::STATUS_PENDING,
            'locked_at' => null,
            'worker_id' => null,
        ]);
    }

    /**
     * Check if this item is ready to process
     */
    public function isReadyToProcess(): bool
    {
        return $this->status === self::STATUS_PENDING &&
               $this->scheduled_for <= now() &&
               is_null($this->locked_at);
    }

    /**
     * Check if this item is locked and stale
     */
    public function isStale(int $timeoutMinutes = 15): bool
    {
        return $this->status === self::STATUS_LOCKED &&
               $this->locked_at &&
               $this->locked_at->addMinutes($timeoutMinutes) < now();
    }

    /**
     * Scope for pending items
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Scope for locked items
     */
    public function scopeLocked(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_LOCKED);
    }

    /**
     * Scope for ready to process
     */
    public function scopeReadyToProcess(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING)
                    ->where('scheduled_for', '<=', now())
                    ->whereNull('locked_at');
    }

    /**
     * Scope for stale locks
     */
    public function scopeStale(Builder $query, int $timeoutMinutes = 15): Builder
    {
        return $query->where('status', self::STATUS_LOCKED)
                    ->where('locked_at', '<', now()->subMinutes($timeoutMinutes));
    }

    /**
     * Scope by queue name
     */
    public function scopeForQueue(Builder $query, string $queueName): Builder
    {
        return $query->where('queue_name', $queueName);
    }

    /**
     * Scope by priority
     */
    public function scopeByPriority(Builder $query, string $priority): Builder
    {
        return $query->where('priority', $priority);
    }

    /**
     * Order by priority and schedule
     */
    public function scopeOrderByPriority(Builder $query): Builder
    {
        return $query->orderByRaw("
            CASE priority
                WHEN 'high' THEN 1
                WHEN 'normal' THEN 2
                WHEN 'low' THEN 3
                ELSE 4
            END
        ")->orderBy('scheduled_for');
    }

    /**
     * Get next batch of items to process
     */
    public static function getNextBatch(string $queueName, int $batchSize = 100): \Illuminate\Database\Eloquent\Collection
    {
        return static::readyToProcess()
            ->forQueue($queueName)
            ->orderByPriority()
            ->limit($batchSize)
            ->get();
    }

    /**
     * Clean up stale locks
     */
    public static function cleanupStaleLocks(int $timeoutMinutes = 15): int
    {
        return static::stale($timeoutMinutes)->update([
            'status' => self::STATUS_PENDING,
            'locked_at' => null,
            'worker_id' => null,
        ]);
    }

    /**
     * Create a queue item from a reminder
     */
    public static function createFromReminder(Reminder $reminder): self
    {
        return static::create([
            'tenant_id' => $reminder->tenant_id,
            'reminder_id' => $reminder->id,
            'queue_name' => static::determineQueueName($reminder),
            'priority' => static::determinePriority($reminder),
            'scheduled_for' => $reminder->scheduled_for,
            'notification_type' => $reminder->notification_type,
            'channels' => $reminder->channels,
            'recipient' => static::buildRecipientData($reminder),
            'payload' => static::buildPayloadData($reminder),
        ]);
    }

    /**
     * Determine appropriate queue for reminder
     */
    protected static function determineQueueName(Reminder $reminder): string
    {
        switch ($reminder->priority) {
            case 'high':
                return self::QUEUE_HIGH_PRIORITY;
            case 'low':
                return $reminder->is_promotional ? self::QUEUE_PROMOTIONAL : self::QUEUE_BULK;
            default:
                return self::QUEUE_STANDARD;
        }
    }

    /**
     * Determine priority for reminder
     */
    protected static function determinePriority(Reminder $reminder): string
    {
        return $reminder->priority ?? self::PRIORITY_NORMAL;
    }

    /**
     * Build recipient data
     */
    protected static function buildRecipientData(Reminder $reminder): array
    {
        if ($reminder->booking && $reminder->customer) {
            return [
                'customer_id' => $reminder->customer_id,
                'customer_name' => decrypt($reminder->customer->name_encrypted),
                'customer_email' => decrypt($reminder->customer->email_encrypted),
                'customer_phone' => $reminder->customer->phone_encrypted ? decrypt($reminder->customer->phone_encrypted) : null,
            ];
        }

        return [];
    }

    /**
     * Build payload data
     */
    protected static function buildPayloadData(Reminder $reminder): array
    {
        $payload = [
            'template_name' => $reminder->template_name,
            'template_variables' => $reminder->template_variables ?? [],
            'subject' => $reminder->subject,
            'message' => $reminder->message,
        ];

        // Add booking-specific data if available
        if ($reminder->booking) {
            $payload['booking'] = [
                'id' => $reminder->booking->id,
                'uuid' => $reminder->booking->uuid,
                'booking_number' => $reminder->booking->booking_number ?? $reminder->booking->id,
                'scheduled_at' => $reminder->booking->scheduled_at,
                'duration_minutes' => $reminder->booking->duration_minutes,
                'notes' => $reminder->booking->notes,
            ];

            // Add related data
            if ($reminder->booking->service) {
                $payload['service'] = [
                    'name' => $reminder->booking->service->name,
                    'duration_minutes' => $reminder->booking->service->duration_minutes,
                ];
            }

            if ($reminder->booking->location) {
                $payload['location'] = [
                    'name' => $reminder->booking->location->name,
                    'address' => $reminder->booking->location->address,
                ];
            }

            if ($reminder->booking->assignedStaff) {
                $payload['staff'] = [
                    'name' => decrypt($reminder->booking->assignedStaff->name_encrypted),
                ];
            }
        }

        return $payload;
    }
}