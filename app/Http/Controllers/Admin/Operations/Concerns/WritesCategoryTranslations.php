<?php

namespace App\Http\Controllers\Admin\Operations\Concerns;

/**
 * Telugu name/description variants for categories, stored in `translations.te` as approved copy.
 */
trait WritesCategoryTranslations
{
    /**
     * Merge the Telugu fields into the existing translations, keeping other locales and keys.
     *
     * @param  array<string, mixed>|null  $translations
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    protected function mergeTelugu(?array $translations, array $data): ?array
    {
        $translations ??= [];
        $variant = is_array($translations['te'] ?? null) ? $translations['te'] : [];

        foreach (['name' => 'name_te', 'description' => 'description_te'] as $field => $input) {
            $value = trim((string) ($data[$input] ?? ''));

            if ($value !== '') {
                $variant[$field] = $value;
            } else {
                unset($variant[$field]);
            }
        }

        unset($variant['approved']);

        if ($variant === []) {
            unset($translations['te']);
        } else {
            $translations['te'] = [...$variant, 'approved' => true];
        }

        return $translations === [] ? null : $translations;
    }
}
