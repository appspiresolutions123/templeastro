<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\TempleCorrectionRequest;
use App\Models\CorrectionRequest;
use App\Models\Temple;
use App\Services\Public\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T S04 — suggest a correction. Submissions enter the editorial queue and never edit the live record.
 */
class TempleCorrectionController extends Controller
{
    public function create(Request $request, string $locale, string $slug): Response
    {
        $temple = Temple::query()->published()->with('city')->where('slug', $slug)->firstOrFail();

        return Inertia::render('public/temples/SuggestCorrection', [
            'seo' => Seo::make(__('Suggest a correction: :name', ['name' => $temple->translated('name')]), __('Tell our editors what is wrong or out of date. Corrections are reviewed before publishing.'), ['noindex' => true]),
            'temple' => $temple->toCard(),
            'fields' => collect(TempleCorrectionRequest::FIELDS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => __($label)])->values(),
            'submittedReference' => $request->session()->get('correction_reference'),
            'prefillEmail' => $request->user()?->email,
        ]);
    }

    public function store(TempleCorrectionRequest $request, string $locale, string $slug): RedirectResponse
    {
        $temple = Temple::query()->published()->where('slug', $slug)->firstOrFail();
        $validated = $request->validated();

        $duplicate = CorrectionRequest::query()
            ->whereMorphedTo('subject', $temple)
            ->where('field', $validated['field'])
            ->where('proposed_text', $validated['proposed_text'])
            ->where('created_at', '>=', now()->subMinutes(30))
            ->first();

        $correction = $duplicate ?? CorrectionRequest::create([
            'subject_type' => $temple->getMorphClass(),
            'subject_id' => $temple->id,
            'field' => $validated['field'],
            'proposed_text' => $validated['proposed_text'],
            'source_url' => $validated['source_url'] ?? null,
            'contact_email' => ($validated['contact_permission'] ?? false) ? ($validated['contact_email'] ?? null) : null,
            'contact_permission' => (bool) ($validated['contact_permission'] ?? false),
            'status' => 'submitted',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. Your correction reference is :reference.', ['reference' => $correction->reference])]);

        return to_route('temples.correction', ['slug' => $temple->slug])->with('correction_reference', $correction->reference);
    }
}
