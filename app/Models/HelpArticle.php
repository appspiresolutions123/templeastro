<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Guarded(['id'])]
class HelpArticle extends Model
{
    use HasTranslations;

    public const CATEGORIES = [
        'booking' => 'Booking a service',
        'preparation' => 'Preparing for your service',
        'payments' => 'Payments, cancellation and refunds',
        'account' => 'Account and privacy',
        'content' => 'Content and data corrections',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Published articles.
     *
     * @param  Builder<HelpArticle>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }
}
