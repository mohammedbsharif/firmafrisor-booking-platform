<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

trait GdprCompliant
{
    use SoftDeletes;

    /**
     * Anonymize the model data for GDPR compliance
     */
    public function anonymize(): bool
    {
        $anonymizedData = [];

        foreach ($this->getGdprFields() as $field) {
            switch ($field) {
                case 'email':
                    $anonymizedData[$field] = 'anonymized_' . $this->id . '@deleted.local';
                    $anonymizedData['email_hash'] = $this->createSearchableHash($anonymizedData[$field]);
                    break;
                case 'first_name':
                case 'last_name':
                    $anonymizedData[$field] = 'ANONYMIZED';
                    break;
                case 'phone':
                    $anonymizedData[$field] = '00000000';
                    break;
                default:
                    $anonymizedData[$field] = 'ANONYMIZED';
            }
        }

        $anonymizedData['gdpr_anonymized_at'] = now();

        return $this->update($anonymizedData);
    }

    /**
     * Get GDPR sensitive fields for this model
     */
    public function getGdprFields(): array
    {
        return property_exists($this, 'gdprFields') ? $this->gdprFields : [];
    }

    /**
     * Check if the model has been anonymized
     */
    public function isAnonymized(): bool
    {
        return !is_null($this->gdpr_anonymized_at);
    }

    /**
     * Get the retention period for this model in days
     */
    public function getRetentionPeriod(): int
    {
        return property_exists($this, 'retentionPeriod') ? $this->retentionPeriod : 2555; // 7 years default
    }

    /**
     * Check if the model is eligible for deletion based on retention policy
     */
    public function isEligibleForDeletion(): bool
    {
        if (!$this->trashed()) {
            return false;
        }

        return $this->deleted_at->addDays($this->getRetentionPeriod())->isPast();
    }

    /**
     * Scope to get models eligible for permanent deletion
     */
    public function scopeEligibleForPermanentDeletion($query)
    {
        return $query->onlyTrashed()
            ->where('deleted_at', '<=', Carbon::now()->subDays($this->getRetentionPeriod()));
    }

    /**
     * Scope to get anonymized records
     */
    public function scopeAnonymized($query)
    {
        return $query->whereNotNull('gdpr_anonymized_at');
    }

    /**
     * Export personal data for GDPR data portability
     */
    public function exportPersonalData(): array
    {
        $data = [];
        $encryptedFields = $this->getEncryptedAttributes();

        foreach ($this->getGdprFields() as $field) {
            if (in_array($field, $encryptedFields)) {
                $data[$field] = $this->getEncryptedAttribute($field);
            } else {
                $data[$field] = $this->attributes[$field] ?? null;
            }
        }

        return [
            'model' => class_basename($this),
            'id' => $this->id,
            'data' => $data,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}