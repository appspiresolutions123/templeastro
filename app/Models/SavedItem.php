<?php

namespace App\Models;

use Database\Factories\SavedItemFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A temple, provider, service, article or festival a devotee bookmarked in their family hub.
 */
#[Guarded(['id', 'user_id'])]
class SavedItem extends Model
{
    /** @use HasFactory<SavedItemFactory> */
    use HasFactory;

    /**
     * Saveable types and the public model behind each.
     *
     * @var array<string, class-string<Model>>
     */
    public const TYPES = [
        'temple' => Temple::class,
        'provider' => Provider::class,
        'service' => Service::class,
        'article' => Article::class,
        'festival' => Festival::class,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Compact key used by the save buttons, e.g. "temple:12".
     */
    public function key(): string
    {
        return $this->type.':'.$this->item_id;
    }
}
