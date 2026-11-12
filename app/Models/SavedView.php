<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff member's named filter set on a console list. `query` is the list's query string
 * without paging, applied by visiting the list URL with it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $list
 * @property string $name
 * @property string $query
 */
#[Fillable(['list', 'name', 'query'])]
class SavedView extends Model
{
    /**
     * Lists that support saved views and the check that guards each one.
     *
     * @var array<string, string>
     */
    public const LISTS = [
        'bookings' => 'bookings.view',
        'support' => 'support.manage',
        'providers' => 'providers.manage',
        'content' => 'content',
    ];

    /**
     * Saved views allowed per person and list.
     */
    public const LIMIT = 20;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the user may use saved views on this list.
     */
    public static function allows(User $user, string $list): bool
    {
        $check = self::LISTS[$list] ?? null;

        return match ($check) {
            null => false,
            'content' => $user->editableContentTypes() !== [],
            default => $user->hasPermission(Permission::from($check)),
        };
    }
}
