<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Carbon\Carbon;

class DataSubjectRequest extends Model
{
    protected $connection = 'tenant';
    
    protected $fillable = [
        'request_uuid',
        'customer_id',
        'request_type',
        'status',
        'description',
        'request_details',
        'identity_verified',
        'identity_verified_at',
        'verification_method',
        'assigned_to',
        'assigned_at',
        'processing_notes',
        'rejection_reason',
        'response_data',
        'export_file_path',
        'response_sent_at',
        'request_ip',
        'user_agent',
        'due_date',
        'completed_at',
    ];
    
    protected $casts = [
        'request_details' => 'array',
        'response_data' => 'array',
        'identity_verified_at' => 'datetime',
        'assigned_at' => 'datetime',
        'response_sent_at' => 'datetime',
        'due_date' => 'datetime',
        'completed_at' => 'datetime',
    ];
    
    // Request types constants
    public const TYPE_ACCESS = 'access';
    public const TYPE_RECTIFICATION = 'rectification';
    public const TYPE_ERASURE = 'erasure';
    public const TYPE_PORTABILITY = 'portability';
    public const TYPE_RESTRICT = 'restrict';
    public const TYPE_OBJECT = 'object';
    
    // Status constants
    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';
    
    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($model) {
            if (!$model->request_uuid) {
                $model->request_uuid = (string) Str::uuid();
            }
            if (!$model->due_date) {
                $model->due_date = now()->addDays(30); // GDPR requirement: 30 days
            }
        });
    }
    
    /**
     * Get the customer that owns the request
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
    
    /**
     * Get the assigned staff member
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
    
    /**
     * Scope for pending requests
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }
    
    /**
     * Scope for overdue requests
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('due_date', '<', now())
                    ->whereNotIn('status', [self::STATUS_COMPLETED, self::STATUS_REJECTED]);
    }
    
    /**
     * Scope for requests due soon
     */
    public function scopeDueSoon(Builder $query, int $days = 7): Builder
    {
        return $query->where('due_date', '<=', now()->addDays($days))
                    ->whereNotIn('status', [self::STATUS_COMPLETED, self::STATUS_REJECTED]);
    }
    
    /**
     * Scope for specific request type
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('request_type', $type);
    }
    
    /**
     * Check if request is overdue
     */
    public function isOverdue(): bool
    {
        return $this->due_date->isPast() && 
               !in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_REJECTED]);
    }
    
    /**
     * Check if request is due soon
     */
    public function isDueSoon(int $days = 7): bool
    {
        return $this->due_date->isBefore(now()->addDays($days)) && 
               !in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_REJECTED]);
    }
    
    /**
     * Assign request to staff member
     */
    public function assignTo(int $userId): bool
    {
        return $this->update([
            'assigned_to' => $userId,
            'assigned_at' => now(),
            'status' => self::STATUS_IN_PROGRESS,
        ]);
    }
    
    /**
     * Mark identity as verified
     */
    public function verifyIdentity(string $method): bool
    {
        return $this->update([
            'identity_verified' => 'verified',
            'identity_verified_at' => now(),
            'verification_method' => $method,
        ]);
    }
    
    /**
     * Mark identity verification as failed
     */
    public function failIdentityVerification(string $reason): bool
    {
        return $this->update([
            'identity_verified' => 'failed',
            'processing_notes' => $this->processing_notes . "\n\nIdentity verification failed: {$reason}",
        ]);
    }
    
    /**
     * Complete the request
     */
    public function complete(array $responseData = null, string $exportFilePath = null): bool
    {
        return $this->update([
            'status' => self::STATUS_COMPLETED,
            'completed_at' => now(),
            'response_data' => $responseData,
            'export_file_path' => $exportFilePath,
            'response_sent_at' => now(),
        ]);
    }
    
    /**
     * Reject the request
     */
    public function reject(string $reason): bool
    {
        return $this->update([
            'status' => self::STATUS_REJECTED,
            'rejection_reason' => $reason,
            'completed_at' => now(),
        ]);
    }
    
    /**
     * Add processing note
     */
    public function addNote(string $note): bool
    {
        $existingNotes = $this->processing_notes ? $this->processing_notes . "\n\n" : '';
        return $this->update([
            'processing_notes' => $existingNotes . '[' . now()->format('Y-m-d H:i:s') . '] ' . $note,
        ]);
    }
    
    /**
     * Get request type label
     */
    public function getRequestTypeLabel(): string
    {
        $labels = [
            self::TYPE_ACCESS => 'Data Access Request',
            self::TYPE_RECTIFICATION => 'Data Rectification Request',
            self::TYPE_ERASURE => 'Data Erasure Request (Right to be Forgotten)',
            self::TYPE_PORTABILITY => 'Data Portability Request',
            self::TYPE_RESTRICT => 'Restrict Processing Request',
            self::TYPE_OBJECT => 'Object to Processing Request',
        ];
        
        return $labels[$this->request_type] ?? $this->request_type;
    }
    
    /**
     * Get status label
     */
    public function getStatusLabel(): string
    {
        $labels = [
            self::STATUS_PENDING => 'Pending',
            self::STATUS_IN_PROGRESS => 'In Progress',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_EXPIRED => 'Expired',
        ];
        
        return $labels[$this->status] ?? $this->status;
    }
    
    /**
     * Create new data subject request
     */
    public static function createRequest(
        int $customerId,
        string $requestType,
        ?string $description = null,
        ?array $requestDetails = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): self {
        return static::create([
            'customer_id' => $customerId,
            'request_type' => $requestType,
            'description' => $description,
            'request_details' => $requestDetails,
            'request_ip' => $ip,
            'user_agent' => $userAgent,
        ]);
    }
}