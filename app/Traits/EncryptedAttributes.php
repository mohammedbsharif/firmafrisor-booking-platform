<?php

namespace App\Traits;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

trait EncryptedAttributes
{
    /**
     * Encrypt an attribute before saving to database
     */
    public function setEncryptedAttribute(string $attribute, ?string $value): void
    {
        if ($value !== null) {
            $this->attributes[$attribute] = Crypt::encryptString($value);
        } else {
            $this->attributes[$attribute] = null;
        }
    }

    /**
     * Decrypt an attribute when retrieving from database
     */
    public function getEncryptedAttribute(string $attribute): ?string
    {
        if (isset($this->attributes[$attribute]) && $this->attributes[$attribute] !== null) {
            try {
                return Crypt::decryptString($this->attributes[$attribute]);
            } catch (DecryptException $e) {
                return null;
            }
        }
        return null;
    }

    /**
     * Create a searchable hash for encrypted fields
     */
    public function createSearchableHash(string $value): string
    {
        return hash('sha256', strtolower(trim($value)) . config('app.key'));
    }

    /**
     * Encrypt multiple attributes at once
     */
    public function encryptAttributes(array $attributes): void
    {
        foreach ($attributes as $attribute) {
            if (isset($this->attributes[$attribute])) {
                $this->setEncryptedAttribute($attribute, $this->attributes[$attribute]);
            }
        }
    }

    /**
     * Decrypt multiple attributes at once
     */
    public function decryptAttributes(array $attributes): array
    {
        $decrypted = [];
        foreach ($attributes as $attribute) {
            $decrypted[$attribute] = $this->getEncryptedAttribute($attribute);
        }
        return $decrypted;
    }

    /**
     * Get the list of encrypted attributes for this model
     */
    public function getEncryptedAttributes(): array
    {
        return property_exists($this, 'encrypted') ? $this->encrypted : [];
    }

    /**
     * Boot the trait
     */
    public static function bootEncryptedAttributes(): void
    {
        static::saving(function ($model) {
            if (method_exists($model, 'getEncryptedAttributes')) {
                foreach ($model->getEncryptedAttributes() as $attribute) {
                    if (isset($model->attributes[$attribute]) && !empty($model->attributes[$attribute])) {
                        $model->setEncryptedAttribute($attribute, $model->attributes[$attribute]);
                    }
                }
            }
        });
    }
}