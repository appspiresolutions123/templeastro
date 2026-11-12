<?php

namespace App\Services\Content;

use App\Models\Article;
use App\Models\ContentPlacement;
use App\Models\Festival;
use App\Models\HelpArticle;
use App\Models\Page;
use App\Models\PolicyVersion;
use App\Models\Temple;
use Illuminate\Database\Eloquent\Model;

/**
 * Registry of editorial content types and the fields an editor may change.
 */
class ContentTypes
{
    /**
     * @return array<string, array{model: class-string<Model>, label: string, title: string, fields: list<string>, translatable: list<string>}>
     */
    public static function all(): array
    {
        return [
            'temple' => [
                'model' => Temple::class,
                'label' => 'Temple',
                'title' => 'name',
                'fields' => ['name', 'local_name', 'deity', 'tradition', 'category', 'city_id', 'address', 'introduction', 'etiquette', 'accessibility_info', 'opening_notes', 'contact_phone', 'official_url', 'official_url_verified', 'sources', 'aliases', 'image_path', 'related_festival_ids', 'related_service_ids', 'related_article_ids'],
                'translatable' => ['name', 'introduction', 'etiquette', 'accessibility_info', 'opening_notes'],
            ],
            'festival' => [
                'model' => Festival::class,
                'label' => 'Festival',
                'title' => 'name',
                'fields' => ['name', 'deity', 'summary', 'significance', 'observances', 'image_path', 'related_service_ids', 'related_temple_ids', 'related_article_ids'],
                'translatable' => ['name', 'summary', 'significance'],
            ],
            'article' => [
                'model' => Article::class,
                'label' => 'Library article',
                'title' => 'title',
                'fields' => ['title', 'library_category_id', 'type', 'summary', 'body', 'tradition', 'author_name', 'content_nature', 'references', 'tags', 'reading_minutes', 'rights', 'image_path', 'related_service_ids', 'related_temple_ids', 'related_festival_ids'],
                'translatable' => ['title', 'summary', 'body'],
            ],
            'help' => [
                'model' => HelpArticle::class,
                'label' => 'Help article',
                'title' => 'title',
                'fields' => ['title', 'category', 'summary', 'body', 'support_action'],
                'translatable' => ['title', 'summary', 'body'],
            ],
            'placement' => [
                'model' => ContentPlacement::class,
                'label' => 'Homepage section',
                'title' => 'title',
                'fields' => ['title', 'subtitle', 'settings', 'items'],
                'translatable' => ['title', 'subtitle', 'eyebrow', 'cta_label'],
            ],
            'page' => [
                'model' => Page::class,
                'label' => 'Page',
                'title' => 'title',
                'fields' => ['title', 'summary', 'body', 'seo_description', 'image_path'],
                'translatable' => ['title', 'summary', 'body', 'seo_description'],
            ],
            'policy' => [
                'model' => PolicyVersion::class,
                'label' => 'Policy',
                'title' => 'title',
                'fields' => ['title', 'summary', 'body', 'rules'],
                'translatable' => ['title', 'summary', 'body'],
            ],
        ];
    }

    /**
     * Types managed in the general content editor (homepage sections have their own manager).
     *
     * @return array<string, array{model: class-string<Model>, label: string, title: string, fields: list<string>, translatable: list<string>}>
     */
    public static function editorial(): array
    {
        return array_diff_key(static::all(), ['placement' => true]);
    }

    /**
     * Definition for a type key.
     *
     * @return array{model: class-string<Model>, label: string, title: string, fields: list<string>, translatable: list<string>}
     */
    public static function get(string $type): array
    {
        return static::all()[$type] ?? abort(404);
    }

    /**
     * Type key for a model instance.
     */
    public static function keyFor(Model $model): ?string
    {
        foreach (static::all() as $key => $definition) {
            if ($model instanceof $definition['model']) {
                return $key;
            }
        }

        return null;
    }
}
