<?php

namespace App\Http\Requests\Admin\Editorial;

use App\Services\Content\HomepageSections;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveHomepageSectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('content.edit') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $definition = HomepageSections::definitions()[(string) $this->route('section')] ?? [];

        return [
            'locale' => ['required', Rule::in(array_keys(config('temple.locales')))],
            'eyebrow' => ['nullable', 'string', 'max:120'],
            'title' => [$this->input('locale') === 'en' ? 'required' : 'nullable', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'string', 'max:255', 'regex:#^(storage|images)/[A-Za-z0-9/_\-.]+\.(webp|jpe?g|png)$#'],
            'video' => [($definition['video'] ?? null) !== null && $this->input('locale') === 'en' ? 'nullable' : 'prohibited', 'string', Rule::in(HomepageSections::videoPaths())],
            'words' => [($definition['items'] ?? null) === 'words' ? 'array' : 'prohibited', 'max:'.($definition['max_items'] ?? 0)],
            'words.*' => ['string', 'max:40'],
            'items' => [in_array($definition['items'] ?? null, ['poojas', 'temples', 'articles', 'astrologers'], true) ? 'array' : 'prohibited', 'max:'.($definition['max_items'] ?? 0)],
            'items.*' => ['integer', 'distinct'],
            'change_summary' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * Custom messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.regex' => 'Choose an image from the media library.',
            'video.in' => 'Choose one of the bundled background videos.',
            'video.prohibited' => 'This section has no background video.',
            'items.max' => 'Too many featured items for this section.',
        ];
    }
}
