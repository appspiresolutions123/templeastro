<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

#[Guarded(['id'])]
class NotificationTemplate extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Active template for a key and locale.
     */
    public static function active(string $key, string $locale = 'en'): ?self
    {
        return static::query()->where('key', $key)->where('is_active', true)
            ->whereIn('locale', array_unique([$locale, 'en']))
            ->orderByRaw('locale = ? desc', [$locale])
            ->orderByDesc('version')
            ->first();
    }

    /**
     * Render the subject and body with placeholders like {reference}.
     *
     * @param  array<string, string>  $data
     * @return array{subject: string, body: string}
     */
    public function render(array $data): array
    {
        $replace = collect($data)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => $v])->all();

        return [
            'subject' => strtr($this->subject, $replace),
            'body' => strtr($this->body, $replace),
        ];
    }
}
