<?php

namespace App\Models\Concerns;

/**
 * Locale variants stored in a `translations` JSON column keyed by locale.
 *
 * Each locale entry may carry an `approved` flag; unapproved variants never render publicly.
 */
trait HasTranslations
{
    /**
     * Get a field in the requested locale, falling back to the base (English) value.
     */
    public function translated(string $field, ?string $locale = null): mixed
    {
        $locale ??= app()->getLocale();

        if ($locale !== 'en') {
            $variant = $this->translations[$locale] ?? null;

            if (is_array($variant) && ($variant['approved'] ?? false) && filled($variant[$field] ?? null)) {
                return $variant[$field];
            }
        }

        return $this->getAttribute($field);
    }

    /**
     * Whether an approved variant exists for the locale.
     */
    public function hasApprovedTranslation(?string $locale = null): bool
    {
        $locale ??= app()->getLocale();

        if ($locale === 'en') {
            return true;
        }

        return (bool) ($this->translations[$locale]['approved'] ?? false);
    }
}
