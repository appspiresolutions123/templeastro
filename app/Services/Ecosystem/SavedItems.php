<?php

namespace App\Services\Ecosystem;

use App\Exceptions\DomainRuleException;
use App\Models\Article;
use App\Models\Festival;
use App\Models\Provider;
use App\Models\SavedItem;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Devotee bookmarks of public content. Only published (or bookable) records can be saved;
 * saved records that are later withdrawn stay listed as unavailable until removed.
 */
class SavedItems
{
    /**
     * Maximum saved items per devotee.
     */
    public const LIMIT = 200;

    /**
     * "type:id" keys for the save buttons.
     *
     * @return list<string>
     */
    public function keysFor(User $user): array
    {
        return $user->savedItems()->get(['type', 'item_id'])->map->key()->values()->all();
    }

    /**
     * Save or un-save a public record. Returns whether it is now saved.
     */
    public function toggle(User $user, string $type, int $id): bool
    {
        $existing = $user->savedItems()->where('type', $type)->where('item_id', $id)->first();

        if ($existing) {
            $existing->delete();

            return false;
        }

        if (! $this->publicQuery($type)->whereKey($id)->exists()) {
            throw DomainRuleException::because('NOT_AVAILABLE', __('This page is no longer available to save.'));
        }

        if ($user->savedItems()->count() >= self::LIMIT) {
            throw DomainRuleException::because('LIMIT_REACHED', __('You can save up to :count items. Remove some to save more.', ['count' => self::LIMIT]));
        }

        $user->savedItems()->create(['type' => $type, 'item_id' => $id]);

        return true;
    }

    /**
     * Saved items with public links, newest first.
     *
     * @return list<array{id: int, type: string, key: string, title: string, meta: string|null, url: string|null, available: bool, saved_at: string|null}>
     */
    public function listFor(User $user): array
    {
        $saved = $user->savedItems()->latest('id')->get();
        $locale = app()->getLocale();

        $models = $saved->groupBy('type')->map(fn ($items, string $type) => $this->publicQuery($type)
            ->whereKey($items->pluck('item_id'))->get()->keyBy('id'));

        return $saved->map(function (SavedItem $item) use ($models, $locale): array {
            $model = $models[$item->type][$item->item_id] ?? null;

            return [
                'id' => $item->id,
                'type' => $item->type,
                'key' => $item->key(),
                'title' => $model ? (string) $this->title($model) : __('No longer available'),
                'meta' => $model ? $this->meta($model) : null,
                'url' => $model ? '/'.$locale.$this->path($model) : null,
                'available' => $model !== null,
                'saved_at' => $item->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /**
     * Records of a type that may be saved and shown.
     *
     * @return Builder<Model>
     */
    public function publicQuery(string $type): Builder
    {
        return match ($type) {
            'temple' => Temple::query()->published()->with('city'),
            'provider' => Provider::query()->bookable()->with('city'),
            'service' => Service::query()->published(),
            'article' => Article::query()->published()->with('category'),
            'festival' => app(CrossLinks::class)->publishedFestivals(),
            default => abort(404),
        };
    }

    /**
     * Public path (without locale) of a saveable record.
     */
    public function path(Model $model): string
    {
        return match (true) {
            $model instanceof Temple => '/temples/'.$model->slug,
            $model instanceof Provider => match ($model->type->value) {
                'priest' => '/priests/'.$model->slug,
                'astrologer' => '/astrology/experts/'.$model->slug,
                default => '/vastu/experts/'.$model->slug,
            },
            $model instanceof Service => $model->domain->value === 'pooja' ? '/poojas/'.$model->slug : '/'.$model->domain->value.'/services/'.$model->slug,
            $model instanceof Article => '/dharma/'.$model->slug,
            $model instanceof Festival => '/festivals/'.(app(CrossLinks::class)->nextOccurrence($model)?->year ?? now()->year).'/'.$model->slug,
            default => '/',
        };
    }

    private function title(Model $model): mixed
    {
        return match (true) {
            $model instanceof Temple, $model instanceof Provider, $model instanceof Festival => $model->translated('name'),
            $model instanceof Service, $model instanceof Article => $model->translated('title'),
            default => '',
        };
    }

    private function meta(Model $model): ?string
    {
        return match (true) {
            $model instanceof Temple => trim($model->deity.' · '.$model->city?->translated('name'), ' ·'),
            $model instanceof Provider => trim(__($model->type->label()).' · '.$model->city?->translated('name'), ' ·'),
            $model instanceof Service => __($model->domain->label()).' · '.$model->priceLabel(),
            $model instanceof Article => $model->category?->translated('name'),
            $model instanceof Festival => $model->deity,
            default => null,
        };
    }
}
