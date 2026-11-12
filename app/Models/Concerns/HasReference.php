<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Human-friendly reference codes such as TA-7K2Q9M.
 */
trait HasReference
{
    /**
     * Boot the trait.
     */
    public static function bootHasReference(): void
    {
        static::creating(function ($model): void {
            if (blank($model->reference)) {
                $model->reference = static::referencePrefix().'-'.Str::upper(Str::random(6));
            }
        });
    }

    /**
     * Prefix used for the reference code.
     */
    abstract public static function referencePrefix(): string;
}
