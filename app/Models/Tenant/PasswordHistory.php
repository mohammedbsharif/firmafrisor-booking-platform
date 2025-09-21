<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;

class PasswordHistory extends Model
{
    protected $connection = 'tenant';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'password_hash',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    /**
     * Get the user that owns the password history
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope for recent passwords
     */
    public function scopeRecent(Builder $query, int $count = 5): Builder
    {
        return $query->orderBy('created_at', 'desc')->limit($count);
    }

    /**
     * Add password to history
     */
    public static function addPassword(int $userId, string $password): void
    {
        self::create([
            'user_id' => $userId,
            'password_hash' => Hash::make($password),
            'created_at' => now(),
        ]);

        // Keep only the last N passwords
        self::cleanupOldPasswords($userId);
    }

    /**
     * Check if password was used recently
     */
    public static function wasPasswordUsedRecently(int $userId, string $password, int $count = 5): bool
    {
        $recentPasswords = self::where('user_id', $userId)
            ->recent($count)
            ->pluck('password_hash');

        foreach ($recentPasswords as $hashedPassword) {
            if (Hash::check($password, $hashedPassword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clean up old passwords (keep only the last N)
     */
    public static function cleanupOldPasswords(int $userId, int $keepCount = 5): int
    {
        $keepIds = self::where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->limit($keepCount)
            ->pluck('id');

        return self::where('user_id', $userId)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    /**
     * Get password age in days
     */
    public function getAgeInDaysAttribute(): int
    {
        return $this->created_at->diffInDays(now());
    }
}